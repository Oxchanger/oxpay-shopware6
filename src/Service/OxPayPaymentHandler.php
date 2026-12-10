<?php
/**
 * OxPay Asynchronous Payment Handler for Shopware 6.5 / 6.6.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace OxLabs\OxPayPayment\Service;

use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Payment\Cart\AsyncPaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AsynchronousPaymentHandlerInterface;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

class OxPayPaymentHandler implements AsynchronousPaymentHandlerInterface
{
    private OxPayClient $oxPayClient;
    private OrderTransactionStateHandler $transactionStateHandler;
    private EntityRepository $orderTransactionRepository;
    private RouterInterface $router;

    public function __construct(
        OxPayClient $oxPayClient,
        OrderTransactionStateHandler $transactionStateHandler,
        EntityRepository $orderTransactionRepository,
        RouterInterface $router
    ) {
        $this->oxPayClient = $oxPayClient;
        $this->transactionStateHandler = $transactionStateHandler;
        $this->orderTransactionRepository = $orderTransactionRepository;
        $this->router = $router;
    }

    public function pay(
        AsyncPaymentTransactionStruct $transaction,
        RequestDataBag $dataBag,
        SalesChannelContext $salesChannelContext
    ): RedirectResponse {
        $order = $transaction->getOrder();
        $orderTransaction = $transaction->getOrderTransaction();
        $salesChannelId = $salesChannelContext->getSalesChannelId();
        $currency = $order->getCurrency() ? strtoupper($order->getCurrency()->getIsoCode()) : 'USD';
        $amount = number_format($orderTransaction->getAmount()->getTotalPrice(), 2, '.', '');
        $orderNumber = (string) ($order->getOrderNumber() ?? $order->getId());

        $orderCustomer = $order->getOrderCustomer();
        $customerEmail = $orderCustomer ? (string) $orderCustomer->getEmail() : '';
        $customerName = $orderCustomer
            ? trim((string) $orderCustomer->getFirstName() . ' ' . (string) $orderCustomer->getLastName())
            : '';

        $returnUrl = $transaction->getReturnUrl();
        $separator = str_contains($returnUrl, '?') ? '&' : '?';
        $cancelUrl = $returnUrl . $separator . 'cancel=1';
        $webhookUrl = $this->router->generate(
            'frontend.oxpay.webhook',
            [],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $shopName = (string) ($salesChannelContext->getSalesChannel()->getName() ?? 'Shopware Store');

        $payload = [
            'amount' => $amount,
            'currency' => $currency,
            'orderId' => $orderTransaction->getId(),
            'title' => sprintf('%s Order #%s', $shopName, $orderNumber),
            'custodyMode' => $this->oxPayClient->getCustodyMode($salesChannelId),
            'returnUrl' => $returnUrl,
            'cancelUrl' => $cancelUrl,
            'webhookUrl' => $webhookUrl,
            'customer' => [
                'email' => $customerEmail,
                'name' => $customerName,
            ],
            'metadata' => [
                'platform' => 'shopware6',
                'pluginVersion' => OxPayClient::PLUGIN_VERSION,
                'orderNumber' => $orderNumber,
            ],
        ];

        try {
            $invoice = $this->oxPayClient->createInvoice($payload, $salesChannelId);
        } catch (\Throwable $e) {
            throw PaymentException::asyncProcessInterrupted(
                $orderTransaction->getId(),
                'OxPay invoice creation failed: ' . $e->getMessage(),
                $e
            );
        }

        $invoiceCode = (string) ($invoice['invoiceCode'] ?? '');
        $checkoutUrl = (string) ($invoice['checkoutUrl'] ?? '');

        $existingCustomFields = $orderTransaction->getCustomFields() ?? [];
        $this->orderTransactionRepository->update([
            [
                'id' => $orderTransaction->getId(),
                'customFields' => array_merge($existingCustomFields, [
                    'oxpay_invoice_code' => $invoiceCode,
                    'oxpay_checkout_url' => $checkoutUrl,
                    'oxpay_status' => (string) ($invoice['status'] ?? 'PENDING'),
                ]),
            ],
        ], $salesChannelContext->getContext());

        return new RedirectResponse($checkoutUrl);
    }

    public function finalize(
        AsyncPaymentTransactionStruct $transaction,
        Request $request,
        SalesChannelContext $salesChannelContext
    ): void {
        $transactionId = $transaction->getOrderTransaction()->getId();
        $context = $salesChannelContext->getContext();

        if ($request->query->getBoolean('cancel')) {
            throw PaymentException::customerCanceled(
                $transactionId,
                'Customer cancelled payment on OxPay checkout.'
            );
        }

        $customFields = $transaction->getOrderTransaction()->getCustomFields() ?? [];
        $invoiceCode = (string) ($customFields['oxpay_invoice_code'] ?? '');
        if ($invoiceCode === '') {
            return;
        }

        try {
            $invoice = $this->oxPayClient->getInvoice($invoiceCode, $salesChannelContext->getSalesChannelId());
        } catch (\Throwable $e) {
            return;
        }

        $status = strtoupper((string) ($invoice['status'] ?? ''));
        $txHash = (string) ($invoice['txHash'] ?? '');

        $this->orderTransactionRepository->update([
            [
                'id' => $transactionId,
                'customFields' => array_merge($customFields, [
                    'oxpay_status' => $status,
                    'oxpay_tx_hash' => $txHash,
                ]),
            ],
        ], $context);

        if ($status === 'PAID' || $status === 'OVERPAID') {
            $this->transactionStateHandler->paid($transactionId, $context);
        } elseif ($status === 'PARTIALLY_PAID') {
            $this->transactionStateHandler->payPartially($transactionId, $context);
        } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
            $this->transactionStateHandler->cancel($transactionId, $context);
            throw PaymentException::asyncFinalizeInterrupted(
                $transactionId,
                'OxPay invoice ended with status: ' . $status
            );
        }
    }
}

<?php
/**
 * OxPay HMAC-SHA256 Verified Webhook Controller for Shopware 6.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace OxLabs\OxPayPayment\Controller;

use OxLabs\OxPayPayment\Service\OxPayClient;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

#[Route(defaults: ['_routeScope' => ['storefront']])]
class WebhookController extends AbstractController
{
    private OxPayClient $oxPayClient;
    private EntityRepository $orderTransactionRepository;
    private OrderTransactionStateHandler $transactionStateHandler;
    private LoggerInterface $logger;

    public function __construct(
        OxPayClient $oxPayClient,
        EntityRepository $orderTransactionRepository,
        OrderTransactionStateHandler $transactionStateHandler,
        LoggerInterface $logger
    ) {
        $this->oxPayClient = $oxPayClient;
        $this->orderTransactionRepository = $orderTransactionRepository;
        $this->transactionStateHandler = $transactionStateHandler;
        $this->logger = $logger;
    }

    #[Route(path: '/oxpay/webhook', name: 'frontend.oxpay.webhook', methods: ['POST'])]
    public function webhook(Request $request): JsonResponse
    {
        $rawBody = (string) $request->getContent();
        $headerEvent = trim((string) $request->headers->get('X-OxPay-Event', ''));
        $timestamp = trim((string) $request->headers->get('X-OxPay-Timestamp', ''));
        $signature = trim((string) $request->headers->get('X-OxPay-Signature', ''));

        if (!$this->oxPayClient->verifyWebhookSignature($rawBody, $timestamp, $signature)) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid HMAC signature'], 401);
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid JSON payload'], 400);
        }

        $event = (string) ($data['event'] ?? $headerEvent);
        if ($event === 'webhook.test') {
            return new JsonResponse([
                'ok' => true,
                'message' => 'OxPay Shopware 6 webhook verified',
            ], 200);
        }

        $invoice = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : [];
        $transactionId = (string) ($invoice['externalOrderId'] ?? $invoice['orderId'] ?? '');
        if ($transactionId === '') {
            return new JsonResponse(['ok' => false, 'error' => 'Missing orderId in webhook payload'], 400);
        }

        $context = Context::createDefaultContext();
        $criteria = (new Criteria([$transactionId]))
            ->addAssociation('order')
            ->addAssociation('stateMachineState');

        /** @var OrderTransactionEntity|null $orderTransaction */
        $orderTransaction = $this->orderTransactionRepository->search($criteria, $context)->first();
        if ($orderTransaction === null) {
            return new JsonResponse(['ok' => false, 'error' => 'Order transaction not found'], 404);
        }

        $salesChannelId = $orderTransaction->getOrder()
            ? $orderTransaction->getOrder()->getSalesChannelId()
            : null;
        if (!$this->oxPayClient->verifyWebhookSignature($rawBody, $timestamp, $signature, $salesChannelId)) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid HMAC signature for sales channel'], 401);
        }

        $status = strtoupper((string) ($invoice['status'] ?? ''));
        $invoiceCode = (string) ($invoice['invoiceCode'] ?? '');
        $txHash = (string) ($invoice['txHash'] ?? '');
        $receivedCrypto = (string) ($invoice['receivedCrypto'] ?? '');
        $symbol = (string) ($invoice['symbol'] ?? '');

        $customFields = $orderTransaction->getCustomFields() ?? [];
        $this->orderTransactionRepository->update([
            [
                'id' => $transactionId,
                'customFields' => array_merge($customFields, [
                    'oxpay_invoice_code' => $invoiceCode,
                    'oxpay_tx_hash' => $txHash,
                    'oxpay_status' => $status,
                    'oxpay_received_crypto' => trim($receivedCrypto . ' ' . $symbol),
                ]),
            ],
        ], $context);

        $currentState = $orderTransaction->getStateMachineState()
            ? $orderTransaction->getStateMachineState()->getTechnicalName()
            : '';

        try {
            if ($status === 'PAID' || $status === 'OVERPAID') {
                if ($currentState !== OrderTransactionStates::STATE_PAID) {
                    $this->transactionStateHandler->paid($transactionId, $context);
                }
            } elseif ($status === 'PARTIALLY_PAID') {
                if ($currentState !== OrderTransactionStates::STATE_PAID && $currentState !== OrderTransactionStates::STATE_PARTIALLY_PAID) {
                    $this->transactionStateHandler->payPartially($transactionId, $context);
                }
            } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
                if (in_array($currentState, [OrderTransactionStates::STATE_OPEN, OrderTransactionStates::STATE_IN_PROGRESS], true)) {
                    $this->transactionStateHandler->cancel($transactionId, $context);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('OxPay Shopware 6 state transition failed', [
                'transaction_id' => $transactionId,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);
            return new JsonResponse(['ok' => false, 'error' => 'Failed to update transaction state'], 500);
        }

        return new JsonResponse([
            'ok' => true,
            'transactionId' => $transactionId,
            'status' => $status,
        ], 200);
    }
}

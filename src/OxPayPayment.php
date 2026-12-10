<?php
/**
 * OxPay Crypto Payment Gateway Plugin Bootstrap for Shopware 6.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace OxLabs\OxPayPayment;

use OxLabs\OxPayPayment\Service\OxPayPaymentHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\DeactivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Util\PluginIdProvider;

class OxPayPayment extends Plugin
{
    public const TECHNICAL_NAME = 'oxlabs_oxpay_crypto';

    public function install(InstallContext $installContext): void
    {
        $this->addPaymentMethod($installContext->getContext());
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        $this->setPaymentMethodIsActive(false, $uninstallContext->getContext());
    }

    public function activate(ActivateContext $activateContext): void
    {
        $this->addPaymentMethod($activateContext->getContext());
        $this->setPaymentMethodIsActive(true, $activateContext->getContext());
        parent::activate($activateContext);
    }

    public function deactivate(DeactivateContext $deactivateContext): void
    {
        $this->setPaymentMethodIsActive(false, $deactivateContext->getContext());
        parent::deactivate($deactivateContext);
    }

    private function addPaymentMethod(Context $context): void
    {
        if ($this->getPaymentMethodId($context) !== null) {
            return;
        }

        /** @var PluginIdProvider $pluginIdProvider */
        $pluginIdProvider = $this->container->get(PluginIdProvider::class);
        $pluginId = $pluginIdProvider->getPluginIdByBaseClass(static::class, $context);

        $paymentData = [
            'handlerIdentifier' => OxPayPaymentHandler::class,
            'technicalName' => self::TECHNICAL_NAME,
            'name' => 'Pay with Crypto (OxPay)',
            'description' => 'Pay with USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, or BTC via OxPay / OxWallet.',
            'pluginId' => $pluginId,
            'afterOrderEnabled' => true,
            'active' => false,
        ];

        /** @var EntityRepository $paymentRepository */
        $paymentRepository = $this->container->get('payment_method.repository');
        $paymentRepository->create([$paymentData], $context);
    }

    private function setPaymentMethodIsActive(bool $active, Context $context): void
    {
        $paymentMethodId = $this->getPaymentMethodId($context);
        if ($paymentMethodId === null) {
            return;
        }

        /** @var EntityRepository $paymentRepository */
        $paymentRepository = $this->container->get('payment_method.repository');
        $paymentRepository->update([
            [
                'id' => $paymentMethodId,
                'active' => $active,
            ],
        ], $context);
    }

    private function getPaymentMethodId(Context $context): ?string
    {
        /** @var EntityRepository $paymentRepository */
        $paymentRepository = $this->container->get('payment_method.repository');
        $criteria = (new Criteria())->addFilter(
            new EqualsFilter('handlerIdentifier', OxPayPaymentHandler::class)
        );

        return $paymentRepository->searchIds($criteria, $context)->firstId();
    }
}

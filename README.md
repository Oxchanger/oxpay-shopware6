# OxPay Crypto Payment Gateway for Shopware 6

[![Live Gateway](https://img.shields.io/badge/Live-oxwallet.app%2Foxpay-7c3aed)](https://oxwallet.app/oxpay)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Accept **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, BTC & more** in **Shopware 6.5 / 6.6** with **0.5% flat fee**, **zero KYC**, and **optional Non-Custodial Direct Wallet settlement** via **OxPay / OxWallet**.

## Features

- **Native `AsynchronousPaymentHandlerInterface` Integration:** Seamlessly redirects Shopware checkout orders to OxPay hosted checkout and reconciles status on return.
- **HMAC-SHA256 Verified Webhook (`/oxpay/webhook`):** Validates `X-OxPay-Timestamp` and `X-OxPay-Signature` with constant-time `hash_equals`.
- **Automatic Order Transaction State Transitions:**
  - `PAID` / `OVERPAID` -> transitions transaction to `paid` idempotently and stores `oxpay_tx_hash` in `customFields`.
  - `PARTIALLY_PAID` -> transitions transaction to `paid_partially`.
  - `EXPIRED` / `FAILED` -> cancels open or in-progress transactions.
  - `webhook.test` -> returns HTTP 200 verification JSON.
- **Custody Mode Flexibility:** Store Default, Non-Custodial, or Custodial Merchant Vault.

## Installation

```bash
composer require oxlabs/oxpay-shopware6
bin/console plugin:refresh
bin/console plugin:install --activate OxPayPayment
bin/console cache:clear
```

## Configuration

1. Open **[OxWallet Merchant Hub](https://oxwallet.app/oxpay)** to get your **API Key (`X-OxPay-Key`)** and **Webhook Secret**.
2. In Shopware Administration, go to **Extensions -> My Extensions -> OxPay Crypto Payment Gateway -> Configure**.
3. Enter your **OxPay API Base URL** (`https://oxwallet.app`), **API Key**, **Webhook Secret**, and **Custody Mode**.
4. Assign **Pay with Crypto (OxPay)** to your Sales Channel under **Sales Channel -> Payment and shipping**.
5. Set your Webhook URL in OxPay Merchant Hub to `https://yourstore.com/oxpay/webhook` and click **Test Webhook**.

## Links

- **OxPay Merchant Portal:** [https://oxwallet.app/oxpay](https://oxwallet.app/oxpay)
- **Repository:** [https://github.com/Oxchanger/oxpay-shopware6](https://github.com/Oxchanger/oxpay-shopware6)

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Founding 50 Offer (0% up to $10K, then 0.5% flat):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_shopware6)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_shopware6)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_shopware6)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_shopware6)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

MIT License — see [LICENSE](LICENSE).

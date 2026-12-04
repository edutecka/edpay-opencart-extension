# EDPay for OpenCart

This source now contains the payment catalog view, an administration settings page and lifecycle model, an OpenCart Extension Installer package builder, and a signed webhook handler with payment mapping and duplicate settlement protection.

## Compatibility status

- **Target:** OpenCart 3.0.3.8.
- **Disposable integration check:** OpenCart 3.0.3.8, PHP 7.3.33, and MariaDB 11.4. The `.ocmod.zip` was uploaded through Extension Installer, enabled from Payments, and configured in admin. A local Partner API stub exercised payment creation/hosted checkout and signed webhook settlement, duplicate and concurrent delivery, amount/currency rejection, and migration from the earlier mapping schema.
- This does not include a live EDPay Partner API transaction or a broader production deployment check. OpenCart 4.x is not supported by this package.

## Build and install

Build an OpenCart `.ocmod.zip` package:

```bash
./scripts/build-ocmod.sh /tmp/edpay-opencart.ocmod.zip
```

In an OpenCart 3.0.3.8 test store, upload that archive from **Extensions → Installer**, refresh modifications, then install **EDPay** from **Extensions → Payments**. Grant the relevant administrator group permission to modify `extension/payment/edpay` first.

Configure the paired EDPay public/private keys, Partner API base URL, webhook signing secret, paid order status, and optional geo zone. The private key and webhook secret are write-only in the form: leaving either password input blank retains the saved secret. Use test keys with a test API environment and matching webhook secret before attempting live transactions.

The extension creates one EDPay payment for the OpenCart order and attaches a hosted checkout session to it. The customer is redirected to `https://pay.edutecka.com/pay/{token}?pk=...`; gateway selection and EDPay Wallet authorization remain inside EDPay-hosted checkout. Hosted checkout collects an eight-digit email code for EDPay account-number confirmation and manages QR confirmation. After an authenticated payer scans the QR, EDPay requires a six-digit TOTP when configured, otherwise an eight-digit email code. This extension does not implement wallet codes, scanning, or approval.

## Webhook

Configure this endpoint in EDPay:

```text
https://store.example/index.php?route=extension/payment/edpay/webhook
```

The callback verifies the `Payment-Signature` timestamp and HMAC, then checks the order reference, created payment ID, status, amount, and currency. It locks the mapping row while claiming settlement and writing order history in one database transaction. A verified duplicate success event returns HTTP success without adding another order-history entry. Unknown or mismatched events are rejected.

The mapping table is retained when the extension is uninstalled so payment/order audit data is not silently discarded. Reinstalling uses the same table and upgrades older preview schemas in place.

Always rely on the verified server-side webhook to mark an order paid; the browser redirect is not proof of settlement.

## Checks

Run the standalone webhook signature checks:

```bash
php tests/webhook_verifier_test.php
```

PHP syntax checks can be run with:

```bash
find admin catalog system tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

These checks do not replace an installation and payment integration test on OpenCart 3.0.3.8 with an EDPay test account.

## Partner API docs

- [OpenCart integration guide](https://docs-pay.edutecka.com/plugins/opencart/)
- [Payments API](https://docs-pay.edutecka.com/api/payments/)
- [Webhooks](https://docs-pay.edutecka.com/api/webhooks/)
- [API authentication](https://docs-pay.edutecka.com/guides/authentication/)

## License

MIT.

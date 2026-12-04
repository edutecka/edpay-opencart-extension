<?php
require_once __DIR__ . '/../system/library/edpay_webhook_verifier.php';

function check(bool $condition, string $message): void {
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

$payload = '{"type":"payment.succeeded","data":{"id":"pay_123"}}';
$secret = 'whsec_test_secret';
$now = 1800000000;
$signature = hash_hmac('sha256', $now . '.' . $payload, $secret);
$header = 't=' . $now . ',v1=' . $signature;

check(EdpayWebhookVerifier::verify($payload, $header, $secret, $now, 300), 'valid signature is accepted');
check(!EdpayWebhookVerifier::verify($payload, $header, 'wrong-secret', $now, 300), 'wrong secret is rejected');
check(!EdpayWebhookVerifier::verify($payload, $header, $secret, $now + 301, 300), 'expired signature is rejected');
check(!EdpayWebhookVerifier::verify($payload, 't=' . $now . ',t=' . $now . ',v1=' . $signature, $secret, $now, 300), 'duplicate timestamp field is rejected');
check(!EdpayWebhookVerifier::verify($payload, $header . ',v1=' . $signature, $secret, $now, 300), 'duplicate signature field is rejected');
check(!EdpayWebhookVerifier::verify('', $header, $secret, $now, 300), 'empty payload is rejected');
check(!EdpayWebhookVerifier::verify($payload, $header, $secret, $now, -1), 'negative tolerance is rejected');

echo "Webhook signature checks passed (7 assertions).\n";

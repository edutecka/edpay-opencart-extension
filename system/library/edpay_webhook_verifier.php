<?php
/** Signature verification for EDPay's `t=...,v1=...` webhook header. */
class EdpayWebhookVerifier {
	public static function verify(string $payload, string $header, string $secret, int $now, int $tolerance): bool {
		if ($payload === '' || $header === '' || $secret === '' || $tolerance < 0) return false;
		$fields = [];
		foreach (explode(',', $header) as $field) {
			$parts = explode('=', trim($field), 2);
			if (count($parts) !== 2 || !in_array($parts[0], ['t', 'v1'], true)) continue;
			if (array_key_exists($parts[0], $fields)) return false;
			$fields[$parts[0]] = trim($parts[1]);
		}
		$timestamp = $fields['t'] ?? '';
		$signature = $fields['v1'] ?? '';
		if (!preg_match('/^\d+$/D', $timestamp) || !preg_match('/^[a-f0-9]{64}$/iD', $signature)) return false;
		$signedAt = filter_var($timestamp, FILTER_VALIDATE_INT);
		if ($signedAt === false || abs($now - $signedAt) > $tolerance) return false;
		$expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
		return hash_equals($expected, strtolower($signature));
	}
}

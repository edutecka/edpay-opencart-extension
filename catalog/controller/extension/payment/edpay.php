<?php
/**
 * EDPay OpenCart Payment Controller
 */
class ControllerExtensionPaymentEdpay extends Controller {
    public function index() {
        $this->load->language('extension/payment/edpay');
        $data['button_confirm'] = $this->language->get('button_confirm');
        $data['text_loading'] = $this->language->get('text_loading');
        $data['text_error'] = $this->language->get('text_error');
        $data['action'] = $this->url->link('extension/payment/edpay/checkout', '', true);

        return $this->load->view('extension/payment/edpay', $data);
    }

    public function checkout() {
        $this->load->model('checkout/order');
        $order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

        if (!$order_info) {
            $this->checkoutError($this->language->get('text_error'));
            return;
        }

        $publicKey = trim((string) $this->config->get('payment_edpay_public_key'));
        $privateKey = trim((string) $this->config->get('payment_edpay_private_key'));
        $publicMode = preg_match('/^pk_(test|live)_[a-fA-F0-9]{24}$/D', $publicKey, $publicMatch) ? $publicMatch[1] : null;
        $privateMode = preg_match('/^sk_(test|live)_[a-fA-F0-9]{64}$/D', $privateKey, $privateMatch) ? $privateMatch[1] : null;
        if ($publicMode === null || $privateMode === null || $publicMode !== $privateMode) {
            $this->checkoutError($this->language->get('text_error'));
            return;
        }
        $apiUrl = rtrim($this->config->get('payment_edpay_api_url') ?: 'https://api-pay.edutecka.com', '/');

        $orderId = $order_info['order_id'];
        $amountCentavos = (int) round($order_info['total'] * 100);

        $headers = [
            'Content-Type: application/json',
            "X-EDPay-Public-Key: {$publicKey}",
            "X-EDPay-Private-Key: {$privateKey}",
        ];
        $request = function ($url, $body, $idempotencyKey) use ($headers) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
                CURLOPT_HTTPHEADER => array_merge($headers, ["Idempotency-Key: {$idempotencyKey}"]),
                CURLOPT_POSTFIELDS => ($body === [] ? '{}' : json_encode($body)),
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return [$httpCode, json_decode((string) $response, true)];
        };
        $prefix = 'opencart-order-' . $orderId;
        [$httpCode, $payment] = $request("{$apiUrl}/v1/payments", [
            'amount_minor' => $amountCentavos,
            'currency' => $order_info['currency_code'] ?: 'MZN',
            'reference' => (string) $orderId,
            'description' => 'Order ' . $orderId,
        ], "{$prefix}-payment-create");
        $paymentId = $payment['data']['id'] ?? null;
        if ($httpCode >= 200 && $httpCode < 300 && is_string($paymentId) && $paymentId !== '') {
            $this->load->model('extension/payment/edpay');
            $saved = $this->model_extension_payment_edpay->saveOrderPayment(
                (string) $orderId, (int) $orderId, $amountCentavos,
                (string) ($order_info['currency_code'] ?: 'MZN'), $paymentId
            );
            if (!$saved) {
                $this->checkoutError($this->language->get('text_error'));
                return;
            }
            [$sessionCode, $session] = $request("{$apiUrl}/v1/payments/" . rawurlencode($paymentId) . "/public-checkout", [], "{$prefix}-public-checkout");
            $token = $session['data']['token'] ?? $session['token'] ?? null;
            if ($sessionCode >= 200 && $sessionCode < 300 && is_string($token) && $token !== '') {
                $checkoutUrl = 'https://pay.edutecka.com/pay/' . rawurlencode($token) . '?' . http_build_query([
                    'pk' => $publicKey,
                ], '', '&', PHP_QUERY_RFC3986);
                if ($this->isAjaxRequest()) {
                    $this->response->addHeader('Content-Type: application/json');
                    $this->response->setOutput(json_encode(['redirect' => $checkoutUrl]));
                } else {
                    $this->response->redirect($checkoutUrl);
                }
                return;
            }
        }

        $this->checkoutError($this->language->get('text_error'));
    }

    private function isAjaxRequest(): bool {
        return strtolower((string) ($this->request->server['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    private function checkoutError(string $message): void {
        if ($this->isAjaxRequest()) {
            $this->response->addHeader('Content-Type: application/json');
            $this->response->setOutput(json_encode(['error' => $message]));
            return;
        }
        $this->response->redirect($this->url->link('checkout/checkout', 'error=edpay_failed', true));
    }

    public function webhook() {
        $this->load->language('extension/payment/edpay');
        require_once DIR_SYSTEM . 'library/edpay_webhook_verifier.php';
        $payload = file_get_contents('php://input');
        $signatureHeader = $this->request->server['HTTP_PAYMENT_SIGNATURE'] ?? '';
        $secret = trim((string) $this->config->get('payment_edpay_webhook_secret'));
        $toleranceConfig = $this->config->get('payment_edpay_webhook_tolerance_seconds');
        $tolerance = filter_var($toleranceConfig === null || $toleranceConfig === '' ? 300 : $toleranceConfig, FILTER_VALIDATE_INT);
        $tolerance = $tolerance !== false && $tolerance >= 0 ? $tolerance : 300;
        if (!EdpayWebhookVerifier::verify((string) $payload, $signatureHeader, $secret, time(), $tolerance)) {
            $this->response->addHeader('HTTP/1.1 401 Unauthorized');
            $this->response->addHeader('Content-Type: application/json');
            $this->response->setOutput(json_encode(['error' => 'Invalid webhook signature']));
            return;
        }

        $event = json_decode($payload, true);
        if ($event && ($event['type'] ?? '') === 'payment.succeeded') {
            $data = $event['data'] ?? [];
            $reference = (string) ($data['reference'] ?? '');
            $paymentId = (string) ($data['id'] ?? '');
            $this->load->model('extension/payment/edpay');
            $mapping = $reference !== '' ? $this->model_extension_payment_edpay->getOrderReference($reference) : [];
            $expectedPaymentId = $mapping['created_payment_id'] ?? ($mapping['payment_id'] ?? '');
            if (!$mapping || ($data['status'] ?? '') !== 'succeeded' || $paymentId === ''
                || $expectedPaymentId === '' || !hash_equals((string) $expectedPaymentId, $paymentId)
                || !isset($data['amount_minor']) || (int) $data['amount_minor'] !== (int) $mapping['amount_minor']
                || strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $mapping['currency'])) {
                $this->response->addHeader('HTTP/1.1 409 Conflict');
                $this->response->setOutput(json_encode(['error' => 'Payment reference, status, amount, or currency mismatch']));
                return;
            }
            if (!empty($mapping['settled_at']) || !empty($mapping['payment_id'])) {
                if (!empty($mapping['payment_id']) && !hash_equals((string) $mapping['payment_id'], $paymentId)) {
                    $this->response->addHeader('HTTP/1.1 409 Conflict');
                    $this->response->setOutput(json_encode(['error' => 'Payment already processed with a different payment ID']));
                    return;
                }
                $this->response->addHeader('Content-Type: application/json');
                $this->response->setOutput(json_encode(['status' => 'success', 'duplicate' => true]));
                return;
            }
            $orderId = (int) $mapping['order_id'];
            $this->load->model('checkout/order');
            $order_info = $this->model_checkout_order->getOrder($orderId);
            if (!$order_info || (int) round((float) $order_info['total'] * 100) !== (int) $data['amount_minor']
                || strtoupper((string) $order_info['currency_code']) !== strtoupper((string) $data['currency'])
                || (int) $order_info['order_status_id'] === (int) ($this->config->get('payment_edpay_order_status_id') ?: 2)) {
                $this->response->addHeader('HTTP/1.1 409 Conflict');
                $this->response->setOutput(json_encode(['error' => 'Mapped order amount or currency mismatch']));
                return;
            }
            // Hold the mapping row lock through the settlement and order-history write.
            // A duplicate webhook waits for this transaction, then observes settled_at.
            $this->db->query('START TRANSACTION');
            $locked = $this->model_extension_payment_edpay->getOrderReferenceForUpdate($reference);
            if (!$locked || !empty($locked['settled_at']) || !empty($locked['payment_id']) || empty($locked['created_payment_id'])
                || !hash_equals((string) $locked['created_payment_id'], $paymentId)
                || !$this->model_extension_payment_edpay->claimOrderPayment($reference, $paymentId)) {
                $this->db->query('ROLLBACK');
                // A verified duplicate is already complete and should be acknowledged so it is not retried forever.
                if ($locked && (!empty($locked['settled_at']) || !empty($locked['payment_id']))
                    && !empty($locked['payment_id']) && hash_equals((string) $locked['payment_id'], $paymentId)) {
                    $this->response->addHeader('Content-Type: application/json');
                    $this->response->setOutput(json_encode(['status' => 'success', 'duplicate' => true]));
                    return;
                }
                $this->response->addHeader('HTTP/1.1 409 Conflict');
                $this->response->setOutput(json_encode(['error' => 'Payment already processed or mapping changed']));
                return;
            }
            try {
                $orderStatusId = $this->config->get('payment_edpay_order_status_id') ?: 2;
                $this->model_checkout_order->addOrderHistory($orderId, $orderStatusId, $this->language->get('text_payment_confirmed'), true);
                $this->db->query('COMMIT');
            } catch (\Throwable $error) {
                $this->db->query('ROLLBACK');
                throw $error;
            }
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode(['status' => 'success']));
    }
}

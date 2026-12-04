<?php
/**
 * EDPay OpenCart Payment Model
 */
class ModelExtensionPaymentEdpay extends Model {
    private $tableEnsured = false;

    private function ensureOrderLinkTable(): void {
        if ($this->tableEnsured) return;
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "edpay_order_payment` (
            `reference` varchar(100) NOT NULL,
            `order_id` int NOT NULL,
            `amount_minor` bigint unsigned NOT NULL,
            `currency` char(3) NOT NULL,
            `created_payment_id` varchar(100) DEFAULT NULL,
            `payment_id` varchar(100) DEFAULT NULL,
            `settled_at` datetime DEFAULT NULL,
            PRIMARY KEY (`reference`), UNIQUE KEY `created_payment_id` (`created_payment_id`), UNIQUE KEY `payment_id` (`payment_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Upgrade tables created by the earlier preview without dropping order data.
        $columns = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "edpay_order_payment`");
        $names = array_column($columns->rows, 'Field');
        if (!in_array('created_payment_id', $names, true)) {
            $this->db->query("ALTER TABLE `" . DB_PREFIX . "edpay_order_payment` ADD `created_payment_id` varchar(100) DEFAULT NULL, ADD UNIQUE KEY `created_payment_id` (`created_payment_id`)");
        }
        if (!in_array('settled_at', $names, true)) {
            $this->db->query("ALTER TABLE `" . DB_PREFIX . "edpay_order_payment` ADD `settled_at` datetime DEFAULT NULL");
        }
        // In the existing schema, payment_id was written only after settlement.
        // Preserve that state; new checkouts store their ID separately in created_payment_id.
        $this->db->query("UPDATE `" . DB_PREFIX . "edpay_order_payment` SET settled_at = NOW() WHERE payment_id IS NOT NULL AND settled_at IS NULL");
        $this->tableEnsured = true;
    }

    public function install(): void {
        $this->ensureOrderLinkTable();
    }

    public function uninstall(): void {
        // Keep payment/order mapping for audit and recovery after an extension is disabled.
    }

    public function saveOrderPayment(string $reference, int $orderId, int $amountMinor, string $currency, string $paymentId): bool {
        $this->ensureOrderLinkTable();
        $this->db->query("INSERT INTO `" . DB_PREFIX . "edpay_order_payment` SET reference = '" . $this->db->escape($reference) . "', order_id = '" . (int) $orderId . "', amount_minor = '" . (int) $amountMinor . "', currency = '" . $this->db->escape(strtoupper($currency)) . "', created_payment_id = '" . $this->db->escape($paymentId) . "' ON DUPLICATE KEY UPDATE order_id = IF((created_payment_id IS NULL AND payment_id IS NULL) OR created_payment_id = VALUES(created_payment_id), VALUES(order_id), order_id), amount_minor = IF((created_payment_id IS NULL AND payment_id IS NULL) OR created_payment_id = VALUES(created_payment_id), VALUES(amount_minor), amount_minor), currency = IF((created_payment_id IS NULL AND payment_id IS NULL) OR created_payment_id = VALUES(created_payment_id), VALUES(currency), currency), created_payment_id = IF((created_payment_id IS NULL AND payment_id IS NULL) OR created_payment_id = VALUES(created_payment_id), VALUES(created_payment_id), created_payment_id)");
        $mapping = $this->getOrderReference($reference);
        return isset($mapping['created_payment_id']) && hash_equals((string) $mapping['created_payment_id'], $paymentId);
    }

    public function getOrderReference(string $reference): array {
        $this->ensureOrderLinkTable();
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "edpay_order_payment` WHERE reference = '" . $this->db->escape($reference) . "' LIMIT 1");
        return $query->row;
    }

    public function getOrderReferenceForUpdate(string $reference): array {
        $this->ensureOrderLinkTable();
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "edpay_order_payment` WHERE reference = '" . $this->db->escape($reference) . "' LIMIT 1 FOR UPDATE");
        return $query->row;
    }

    public function claimOrderPayment(string $reference, string $paymentId): bool {
        $this->ensureOrderLinkTable();
        $this->db->query("UPDATE `" . DB_PREFIX . "edpay_order_payment` SET payment_id = '" . $this->db->escape($paymentId) . "', settled_at = NOW() WHERE reference = '" . $this->db->escape($reference) . "' AND created_payment_id = '" . $this->db->escape($paymentId) . "' AND payment_id IS NULL AND settled_at IS NULL");
        return $this->db->countAffected() === 1;
    }

    public function getMethod($address, $total) {
        $this->load->language('extension/payment/edpay');

        $status = true;
        if ($this->config->get('payment_edpay_geo_zone_id')) {
            $query = $this->db->query("SELECT * FROM " . DB_PREFIX . "zone_to_geo_zone WHERE geo_zone_id = '" . (int)$this->config->get('payment_edpay_geo_zone_id') . "' AND country_id = '" . (int)$address['country_id'] . "' AND (zone_id = '" . (int)$address['zone_id'] . "' OR zone_id = '0')");
            if (!$query->num_rows) {
                $status = false;
            }
        }

        $method_data = [];
        if ($status) {
            $method_data = [
                'code'       => 'edpay',
                'title'      => $this->config->get('payment_edpay_title') ?: $this->language->get('text_title'),
                'terms'      => '',
                'sort_order' => $this->config->get('payment_edpay_sort_order')
            ];
        }

        return $method_data;
    }
}

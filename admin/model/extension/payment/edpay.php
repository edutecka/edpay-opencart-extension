<?php
class ModelExtensionPaymentEdpay extends Model {
	public function install() {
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
	}

	public function uninstall() {
		// Keep the payment/order mapping for audit and recovery.
	}
}

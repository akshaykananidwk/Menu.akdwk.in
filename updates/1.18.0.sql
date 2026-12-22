-- =============================================================================
-- AK Menu System — Migration 1.18.0  (POS, Khata, Day close, Inventory,
--                                     Kitchen stations, Delivery)
-- =============================================================================
-- Idempotent: CREATE TABLE IF NOT EXISTS + one ENUM MODIFY (adds 'rider').
-- No ADD COLUMN (see 1.11.0): extra order facts live in order_meta.
-- =============================================================================

-- Staff can now be delivery riders.
ALTER TABLE `{PREFIX}staff` MODIFY `role` ENUM('waiter','kitchen','reception','rider') NOT NULL DEFAULT 'waiter';

-- Per-restaurant key/value settings (bill, POS, delivery ...).
CREATE TABLE IF NOT EXISTS `{PREFIX}tenant_settings` (
  `tenant_id` INT UNSIGNED NOT NULL,
  `k` VARCHAR(60) NOT NULL,
  `v` TEXT NULL,
  PRIMARY KEY (`tenant_id`, `k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Extra facts about an order (source, NC, round-off, delivery, schedule, tracking).
CREATE TABLE IF NOT EXISTS `{PREFIX}order_meta` (
  `order_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `source` VARCHAR(20) NOT NULL DEFAULT 'qr',
  `nc` TINYINT(1) NOT NULL DEFAULT 0,
  `nc_reason` VARCHAR(160) DEFAULT NULL,
  `discount_note` VARCHAR(160) DEFAULT NULL,
  `round_off` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `khata_id` INT UNSIGNED DEFAULT NULL,
  `track_token` VARCHAR(40) DEFAULT NULL,
  `scheduled_for` DATETIME DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `landmark` VARCHAR(160) DEFAULT NULL,
  `lat` DECIMAL(10,7) DEFAULT NULL,
  `lng` DECIMAL(10,7) DEFAULT NULL,
  `distance_km` DECIMAL(6,2) DEFAULT NULL,
  `delivery_charge` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `rider_id` INT UNSIGNED DEFAULT NULL,
  `delivery_status` VARCHAR(20) DEFAULT NULL,
  `rider_lat` DECIMAL(10,7) DEFAULT NULL,
  `rider_lng` DECIMAL(10,7) DEFAULT NULL,
  `rider_seen_at` DATETIME DEFAULT NULL,
  `cod` TINYINT(1) NOT NULL DEFAULT 0,
  `inv_done` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  KEY `idx_om_tenant` (`tenant_id`),
  KEY `idx_om_track` (`track_token`),
  KEY `idx_om_rider` (`rider_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Several payments for one order (split bill / part cash part UPI).
CREATE TABLE IF NOT EXISTS `{PREFIX}order_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `mode` VARCHAR(20) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `ref` VARCHAR(120) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_op_order` (`order_id`),
  KEY `idx_op_tenant` (`tenant_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every status change with time (prep-time report).
CREATE TABLE IF NOT EXISTS `{PREFIX}order_status_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(20) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_osl_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Khata (credit) accounts and entries.
CREATE TABLE IF NOT EXISTS `{PREFIX}khata_accounts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `mobile` VARCHAR(20) DEFAULT NULL,
  `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `credit_limit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_kh_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}khata_entries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `account_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `type` ENUM('debit','credit') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `mode` VARCHAR(20) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ke_acc` (`account_id`),
  KEY `idx_ke_tenant` (`tenant_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Day open / close (cash tally).
CREATE TABLE IF NOT EXISTS `{PREFIX}day_closes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `business_date` DATE NOT NULL,
  `opening_cash` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `cash_sales` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `cash_in` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `cash_out` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `expected_cash` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `counted_cash` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `difference` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `summary_json` TEXT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `closed_by` VARCHAR(120) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dc_day` (`tenant_id`, `business_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inventory.
CREATE TABLE IF NOT EXISTS `{PREFIX}inv_materials` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `unit` VARCHAR(20) NOT NULL DEFAULT 'kg',
  `stock` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `min_stock` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `cost_per_unit` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `alerted_at` DATETIME DEFAULT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_im_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}inv_recipes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `material_id` INT UNSIGNED NOT NULL,
  `qty` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ir` (`item_id`, `material_id`),
  KEY `idx_ir_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}inv_transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `material_id` INT UNSIGNED NOT NULL,
  `type` ENUM('purchase','consume','return','waste','adjust') NOT NULL,
  `qty` DECIMAL(12,3) NOT NULL,
  `cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `ref_type` VARCHAR(20) DEFAULT NULL,
  `ref_id` INT UNSIGNED DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_it_tenant` (`tenant_id`, `created_at`),
  KEY `idx_it_mat` (`material_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}inv_suppliers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `mobile` VARCHAR(20) DEFAULT NULL,
  `gst_no` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_is_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}inv_purchases` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED DEFAULT NULL,
  `bill_no` VARCHAR(60) DEFAULT NULL,
  `bill_date` DATE DEFAULT NULL,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `image` VARCHAR(255) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ip_tenant` (`tenant_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Items the system marked sold-out because stock ran out (re-enabled after purchase).
CREATE TABLE IF NOT EXISTS `{PREFIX}inv_auto_soldout` (
  `item_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kitchen stations (Tandoor, Chinese, Bar ...) and which category goes where.
CREATE TABLE IF NOT EXISTS `{PREFIX}kitchen_stations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ks_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}category_stations` (
  `category_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `station_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`category_id`),
  KEY `idx_cs_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

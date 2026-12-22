-- v1.21.0 — Business, Online presence & AI pack (features 76–100).
-- Idempotent: CREATE TABLE IF NOT EXISTS only. Nothing existing is changed.

-- 76 Cloud-kitchen brands: one kitchen, many brand menus.
CREATE TABLE IF NOT EXISTS `{PREFIX}brands` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `code` VARCHAR(40) NOT NULL,
  `tagline` VARCHAR(160) DEFAULT NULL,
  `logo` VARCHAR(255) DEFAULT NULL,
  `color` VARCHAR(20) DEFAULT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_brand_code` (`tenant_id`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}brand_categories` (
  `category_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `brand_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`category_id`),
  KEY `idx_bc_brand` (`brand_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}order_brands` (
  `order_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `brand_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`order_id`),
  KEY `idx_ob_tenant` (`tenant_id`, `brand_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 77 Owner approval requests (big discount, refund/void, cancel).
CREATE TABLE IF NOT EXISTS `{PREFIX}approvals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(20) NOT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `detail` VARCHAR(255) DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `payload` TEXT DEFAULT NULL,
  `by_type` VARCHAR(12) NOT NULL DEFAULT 'owner',
  `by_id` INT UNSIGNED DEFAULT NULL,
  `by_name` VARCHAR(120) DEFAULT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'pending',
  `token` CHAR(32) NOT NULL,
  `decided_at` DATETIME DEFAULT NULL,
  `decided_via` VARCHAR(12) DEFAULT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appr_token` (`token`),
  KEY `idx_appr_tenant` (`tenant_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 78 Corporate / office accounts with a monthly bill.
CREATE TABLE IF NOT EXISTS `{PREFIX}corporates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(160) NOT NULL,
  `gstin` VARCHAR(20) DEFAULT NULL,
  `contact_name` VARCHAR(120) DEFAULT NULL,
  `mobile` VARCHAR(15) DEFAULT NULL,
  `email` VARCHAR(160) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `discount_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `credit_limit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_corp_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}corporate_orders` (
  `order_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `corporate_id` INT UNSIGNED NOT NULL,
  `emp_name` VARCHAR(120) DEFAULT NULL,
  `invoice_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  KEY `idx_co_corp` (`corporate_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}corporate_invoices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `corporate_id` INT UNSIGNED NOT NULL,
  `month` CHAR(7) NOT NULL,
  `inv_no` VARCHAR(40) NOT NULL,
  `orders` INT NOT NULL DEFAULT 0,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` VARCHAR(10) NOT NULL DEFAULT 'unpaid',
  `paid_on` DATE DEFAULT NULL,
  `pay_mode` VARCHAR(20) DEFAULT NULL,
  `pay_ref` VARCHAR(120) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ci_month` (`corporate_id`, `month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 79 / 80 Catering, party & banquet hall bookings.
CREATE TABLE IF NOT EXISTS `{PREFIX}halls` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `capacity` INT NOT NULL DEFAULT 0,
  `rent` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `note` VARCHAR(255) DEFAULT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_hall_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}event_packages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `per_plate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `min_guests` INT NOT NULL DEFAULT 0,
  `menu_text` TEXT DEFAULT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_pkg_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(12) NOT NULL DEFAULT 'party',
  `title` VARCHAR(160) NOT NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `mobile` VARCHAR(15) DEFAULT NULL,
  `event_date` DATE NOT NULL,
  `slot` VARCHAR(10) NOT NULL DEFAULT 'dinner',
  `start_time` TIME DEFAULT NULL,
  `end_time` TIME DEFAULT NULL,
  `hall_id` INT UNSIGNED DEFAULT NULL,
  `venue` VARCHAR(255) DEFAULT NULL,
  `guests` INT NOT NULL DEFAULT 0,
  `package_id` INT UNSIGNED DEFAULT NULL,
  `per_plate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `hall_rent` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `extras_json` TEXT DEFAULT NULL,
  `discount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `tax_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `menu_text` TEXT DEFAULT NULL,
  `note` VARCHAR(500) DEFAULT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'enquiry',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ev_tenant` (`tenant_id`, `event_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}event_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `mode` VARCHAR(20) NOT NULL DEFAULT 'cash',
  `ref` VARCHAR(120) DEFAULT NULL,
  `paid_on` DATE NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ep_event` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 81 Mini website gallery.
CREATE TABLE IF NOT EXISTS `{PREFIX}site_gallery` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `image` VARCHAR(255) NOT NULL,
  `caption` VARCHAR(160) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sg_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 82 Custom domains.
CREATE TABLE IF NOT EXISTS `{PREFIX}custom_domains` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `domain` VARCHAR(190) NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'pending',
  `verify_token` CHAR(24) NOT NULL,
  `checked_at` DATETIME DEFAULT NULL,
  `check_note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cd_tenant` (`tenant_id`),
  UNIQUE KEY `uq_cd_domain` (`domain`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 88 Events / live music announcements.
CREATE TABLE IF NOT EXISTS `{PREFIX}site_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `details` VARCHAR(500) DEFAULT NULL,
  `event_date` DATE NOT NULL,
  `end_date` DATE DEFAULT NULL,
  `start_time` TIME DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `show_days` INT NOT NULL DEFAULT 7,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_se_tenant` (`tenant_id`, `event_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 96 Original photo kept when a dish photo is enhanced (undo).
CREATE TABLE IF NOT EXISTS `{PREFIX}photo_backups` (
  `item_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `original` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 98 Guest recognition: VIP flag, tags, likes.
CREATE TABLE IF NOT EXISTS `{PREFIX}guest_extra` (
  `tenant_id` INT UNSIGNED NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `vip` TINYINT(1) NOT NULL DEFAULT 0,
  `tags` VARCHAR(160) DEFAULT NULL,
  `prefs` VARCHAR(255) DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`tenant_id`, `mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 100 Offline POS bills synced later (one row per offline bill, no duplicates).
CREATE TABLE IF NOT EXISTS `{PREFIX}offline_bills` (
  `tenant_id` INT UNSIGNED NOT NULL,
  `local_id` VARCHAR(40) NOT NULL,
  `order_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`tenant_id`, `local_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

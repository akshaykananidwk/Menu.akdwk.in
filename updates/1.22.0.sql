-- v1.22.0 — Conversion tracking, homepage proof, local landing pages.
-- Idempotent: CREATE TABLE IF NOT EXISTS only. Nothing existing is changed.

-- Key events (trial_start, purchase) queued once on the server, fired once in the browser.
CREATE TABLE IF NOT EXISTS `{PREFIX}conversions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `event` VARCHAR(40) NOT NULL,
  `txn_id` VARCHAR(80) NOT NULL,
  `value` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `currency` CHAR(3) NOT NULL DEFAULT 'INR',
  `params` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `fired_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conv` (`event`, `txn_id`),
  KEY `idx_conv_pending` (`tenant_id`, `fired_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Homepage proof: real restaurants with their permission (Admin → Homepage Proof).
CREATE TABLE IF NOT EXISTS `{PREFIX}home_proofs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED DEFAULT NULL,
  `restaurant_name` VARCHAR(120) NOT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `person_name` VARCHAR(80) DEFAULT NULL,
  `person_role` VARCHAR(60) DEFAULT NULL,
  `quote` VARCHAR(160) NOT NULL,
  `photo` VARCHAR(255) DEFAULT NULL,
  `permission_note` VARCHAR(255) DEFAULT NULL,
  `permission_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

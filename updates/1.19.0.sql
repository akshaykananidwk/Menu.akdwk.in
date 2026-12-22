-- =============================================================================
-- AK Menu System — Migration 1.19.0  (Growth pack: marketing, rewards, menu boost)
-- =============================================================================
-- Idempotent: only CREATE TABLE IF NOT EXISTS. Nothing existing is altered.
-- =============================================================================

-- Customer profile per restaurant (birthday, anniversary, opt-out from offers).
CREATE TABLE IF NOT EXISTS `{PREFIX}cust_profiles` (
  `tenant_id` INT UNSIGNED NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `name` VARCHAR(120) DEFAULT NULL,
  `birthday` DATE DEFAULT NULL,
  `anniversary` DATE DEFAULT NULL,
  `opt_out` TINYINT(1) NOT NULL DEFAULT 0,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`tenant_id`, `mobile`),
  KEY `idx_cp_bday` (`tenant_id`, `birthday`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Diner "My orders" sessions (after a WhatsApp OTP).
CREATE TABLE IF NOT EXISTS `{PREFIX}diner_sessions` (
  `token_hash` CHAR(64) NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`token_hash`),
  KEY `idx_ds_tenant` (`tenant_id`, `mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bulk WhatsApp / SMS campaigns.
CREATE TABLE IF NOT EXISTS `{PREFIX}mkt_campaigns` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `channel` VARCHAR(10) NOT NULL DEFAULT 'whatsapp',
  `segment` VARCHAR(30) NOT NULL DEFAULT 'all',
  `message` TEXT NOT NULL,
  `coupon_code` VARCHAR(40) DEFAULT NULL,
  `status` VARCHAR(15) NOT NULL DEFAULT 'queued',
  `total` INT NOT NULL DEFAULT 0,
  `sent` INT NOT NULL DEFAULT 0,
  `failed` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mc_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}mkt_queue` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `campaign_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `channel` VARCHAR(10) NOT NULL DEFAULT 'whatsapp',
  `mobile` VARCHAR(15) NOT NULL,
  `message` TEXT NOT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'pending',
  `error` VARCHAR(255) DEFAULT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mq_status` (`status`, `id`),
  KEY `idx_mq_campaign` (`campaign_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Automatic messages already sent (birthday, anniversary, win-back, review) — no repeats.
CREATE TABLE IF NOT EXISTS `{PREFIX}mkt_auto_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(20) NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `ref` VARCHAR(40) NOT NULL DEFAULT '',
  `coupon_code` VARCHAR(40) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mal` (`tenant_id`, `kind`, `mobile`, `ref`),
  KEY `idx_mal_tenant` (`tenant_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gift cards / vouchers.
CREATE TABLE IF NOT EXISTS `{PREFIX}gift_cards` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `code` VARCHAR(20) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `buyer_name` VARCHAR(120) DEFAULT NULL,
  `buyer_mobile` VARCHAR(15) DEFAULT NULL,
  `to_name` VARCHAR(120) DEFAULT NULL,
  `to_mobile` VARCHAR(15) DEFAULT NULL,
  `message` VARCHAR(255) DEFAULT NULL,
  `pay_mode` VARCHAR(20) DEFAULT 'cash',
  `expires_on` DATE DEFAULT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gc_code` (`code`),
  KEY `idx_gc_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}gift_card_txns` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `card_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `note` VARCHAR(160) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gct_card` (`card_id`),
  KEY `idx_gct_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Membership / prepaid packs (e.g. 30 teas for ₹999).
CREATE TABLE IF NOT EXISTS `{PREFIX}mem_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `item_id` INT UNSIGNED DEFAULT NULL,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `units` INT NOT NULL DEFAULT 1,
  `valid_days` INT NOT NULL DEFAULT 30,
  `per_day` INT NOT NULL DEFAULT 0,
  `description` VARCHAR(255) DEFAULT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mp_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}mem_subs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `plan_id` INT UNSIGNED NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `name` VARCHAR(120) DEFAULT NULL,
  `units_total` INT NOT NULL DEFAULT 0,
  `units_left` INT NOT NULL DEFAULT 0,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `pay_mode` VARCHAR(20) DEFAULT 'cash',
  `starts_on` DATE NOT NULL,
  `expires_on` DATE NOT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ms_tenant` (`tenant_id`, `mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}mem_usage` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `sub_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `units` INT NOT NULL DEFAULT 1,
  `value` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `note` VARCHAR(160) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mu_sub` (`sub_id`),
  KEY `idx_mu_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stamp card ("buy 9, 10th free").
CREATE TABLE IF NOT EXISTS `{PREFIX}stamp_ledger` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `stamps` INT NOT NULL,
  `kind` VARCHAR(10) NOT NULL DEFAULT 'earn',
  `order_id` INT UNSIGNED DEFAULT NULL,
  `note` VARCHAR(160) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_st_mobile` (`tenant_id`, `mobile`),
  KEY `idx_st_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Diner refers a friend.
CREATE TABLE IF NOT EXISTS `{PREFIX}diner_ref_codes` (
  `tenant_id` INT UNSIGNED NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `code` VARCHAR(12) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`tenant_id`, `mobile`),
  UNIQUE KEY `uq_drc_code` (`tenant_id`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}diner_referrals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `referrer_mobile` VARCHAR(15) NOT NULL,
  `friend_mobile` VARCHAR(15) NOT NULL,
  `friend_name` VARCHAR(120) DEFAULT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `friend_discount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` VARCHAR(12) NOT NULL DEFAULT 'pending',
  `reward_note` VARCHAR(160) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dr_friend` (`tenant_id`, `friend_mobile`),
  KEY `idx_dr_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Combos / meal builder.
CREATE TABLE IF NOT EXISTS `{PREFIX}combos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `sort_order` INT NOT NULL DEFAULT 0,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cb_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}combo_slots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `combo_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `item_ids` TEXT NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_cs_combo` (`combo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Add garlic bread?" suggestions.
CREATE TABLE IF NOT EXISTS `{PREFIX}item_upsells` (
  `tenant_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `suggest_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`item_id`, `suggest_id`),
  KEY `idx_up_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Happy hours / time-based prices.
CREATE TABLE IF NOT EXISTS `{PREFIX}happy_hours` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `days` VARCHAR(20) NOT NULL DEFAULT '0,1,2,3,4,5,6',
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `type` VARCHAR(10) NOT NULL DEFAULT 'percent',
  `value` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `scope` VARCHAR(10) NOT NULL DEFAULT 'all',
  `ref_ids` TEXT DEFAULT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hh_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dish info: calories, allergens, video, spice choice.
CREATE TABLE IF NOT EXISTS `{PREFIX}item_extras` (
  `item_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `calories` INT DEFAULT NULL,
  `allergens` VARCHAR(255) DEFAULT NULL,
  `video_url` VARCHAR(255) DEFAULT NULL,
  `spice_choice` TINYINT(1) NOT NULL DEFAULT 0,
  `serves` VARCHAR(40) DEFAULT NULL,
  PRIMARY KEY (`item_id`),
  KEY `idx_ie_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dish ratings & reviews.
CREATE TABLE IF NOT EXISTS `{PREFIX}item_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `name` VARCHAR(120) DEFAULT NULL,
  `rating` TINYINT NOT NULL DEFAULT 5,
  `comment` VARCHAR(500) DEFAULT NULL,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ir_order_item` (`order_id`, `item_id`),
  KEY `idx_ir_item` (`tenant_id`, `item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Menu translations (Hindi, Marathi, Tamil …) for items and categories.
CREATE TABLE IF NOT EXISTS `{PREFIX}menu_translations` (
  `tenant_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(4) NOT NULL,
  `ref_id` INT UNSIGNED NOT NULL,
  `lang` VARCHAR(5) NOT NULL,
  `name` VARCHAR(200) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  PRIMARY KEY (`kind`, `ref_id`, `lang`),
  KEY `idx_mt_tenant` (`tenant_id`, `lang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

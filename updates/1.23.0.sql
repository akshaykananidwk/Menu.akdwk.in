-- v1.23.0 — Full traffic report: one row per visitor, day and page (site page or
-- restaurant menu), with source, campaign, device and QR / table. Visitors are counted
-- with a daily-salted hash (no cookie, no IP stored). Idempotent.

CREATE TABLE IF NOT EXISTS `{PREFIX}traffic` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `hit_date` DATE NOT NULL,
  `hit_hour` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `kind` VARCHAR(6) NOT NULL,                       -- 'site' (marketing pages) | 'menu' (restaurant menu)
  `tenant_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `table_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `path` VARCHAR(190) NOT NULL DEFAULT '',
  `visitor` CHAR(16) NOT NULL,
  `source` VARCHAR(20) NOT NULL DEFAULT 'direct',
  `ref_host` VARCHAR(100) DEFAULT NULL,
  `utm_source` VARCHAR(100) DEFAULT NULL,
  `utm_medium` VARCHAR(100) DEFAULT NULL,
  `utm_campaign` VARCHAR(150) DEFAULT NULL,
  `device` VARCHAR(8) NOT NULL DEFAULT 'mobile',
  `views` INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_traffic` (`hit_date`, `visitor`, `kind`, `tenant_id`, `table_id`, `path`),
  KEY `idx_tr_kind_date` (`kind`, `hit_date`),
  KEY `idx_tr_tenant_date` (`tenant_id`, `hit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What guests type in the menu search box (per restaurant per day).
CREATE TABLE IF NOT EXISTS `{PREFIX}menu_searches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `search_date` DATE NOT NULL,
  `term` VARCHAR(60) NOT NULL,
  `hits` INT UNSIGNED NOT NULL DEFAULT 1,
  `no_result` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ms` (`tenant_id`, `search_date`, `term`),
  KEY `idx_ms_date` (`search_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Google Search Console results cache (and its access token), refreshed every few hours.
CREATE TABLE IF NOT EXISTS `{PREFIX}gsc_cache` (
  `cache_key` VARCHAR(64) NOT NULL,
  `payload` MEDIUMTEXT,
  `fetched_at` DATETIME NOT NULL,
  PRIMARY KEY (`cache_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

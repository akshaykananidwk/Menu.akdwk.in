-- v1.22.1 — Server-side purchase (GA4 Measurement Protocol), cookie consent,
-- campaign attribution (utm / gclid / fbclid) on restaurants and invoices.
-- Idempotent: ADD COLUMN IF NOT EXISTS only (MariaDB, like 1.0.1 / 1.0.6).
-- Old code ignores these columns, so rolling the code back needs no SQL.

-- Server-side sending state for each queued conversion.
ALTER TABLE `{PREFIX}conversions`
    ADD COLUMN IF NOT EXISTS `channel` VARCHAR(10) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `server_status` VARCHAR(12) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `server_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `server_sent_at` DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `server_error` VARCHAR(255) DEFAULT NULL;

-- Where the restaurant came from (last campaign click before sign-up) + analytics consent at sign-up.
ALTER TABLE `{PREFIX}tenants`
    ADD COLUMN IF NOT EXISTS `utm_source` VARCHAR(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `utm_medium` VARCHAR(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `utm_campaign` VARCHAR(150) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `gclid` VARCHAR(255) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `fbclid` VARCHAR(255) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `ga_client_id` VARCHAR(64) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `analytics_consent` VARCHAR(10) DEFAULT NULL;

-- Campaign that led to each plan invoice.
ALTER TABLE `{PREFIX}invoices`
    ADD COLUMN IF NOT EXISTS `utm_source` VARCHAR(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `utm_medium` VARCHAR(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `utm_campaign` VARCHAR(150) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `gclid` VARCHAR(255) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `fbclid` VARCHAR(255) DEFAULT NULL;

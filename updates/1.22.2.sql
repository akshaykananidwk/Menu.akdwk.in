-- v1.22.2 — Meta Conversions API for purchases (server-side, once per invoice number).
-- Idempotent: ADD COLUMN IF NOT EXISTS only (MariaDB). Old code ignores these columns,
-- so rolling the code back needs no SQL.

-- Meta sending state for each queued conversion (GA4 state stays in channel / server_*).
ALTER TABLE `{PREFIX}conversions`
    ADD COLUMN IF NOT EXISTS `meta_status` VARCHAR(12) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `meta_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `meta_sent_at` DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `meta_error` VARCHAR(255) DEFAULT NULL;

-- Meta browser IDs (_fbp / _fbc cookies) and browser user agent of the owner, saved only
-- after the owner accepted cookies; used to match server purchases to the ad click.
ALTER TABLE `{PREFIX}tenants`
    ADD COLUMN IF NOT EXISTS `meta_fbp` VARCHAR(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `meta_fbc` VARCHAR(400) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `meta_ua` VARCHAR(255) DEFAULT NULL;

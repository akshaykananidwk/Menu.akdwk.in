-- v1.20.0 — Staff, Reports & Multi-outlet pack (features 51–75).
-- Idempotent: CREATE TABLE IF NOT EXISTS only.

-- Staff extra details: salary, permissions, assigned tables.
CREATE TABLE IF NOT EXISTS `{PREFIX}staff_profiles` (
  `staff_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `salary_type` VARCHAR(10) NOT NULL DEFAULT 'monthly',
  `salary_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `weekly_off` VARCHAR(20) DEFAULT NULL,
  `perms_json` TEXT DEFAULT NULL,
  `tables_csv` VARCHAR(500) DEFAULT NULL,
  `joined_on` DATE DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`staff_id`),
  KEY `idx_sp_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Attendance (selfie + location check-in / check-out).
CREATE TABLE IF NOT EXISTS `{PREFIX}staff_attendance` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `staff_id` INT UNSIGNED NOT NULL,
  `work_date` DATE NOT NULL,
  `in_at` DATETIME DEFAULT NULL,
  `out_at` DATETIME DEFAULT NULL,
  `in_photo` VARCHAR(255) DEFAULT NULL,
  `out_photo` VARCHAR(255) DEFAULT NULL,
  `in_lat` DECIMAL(10,7) DEFAULT NULL,
  `in_lng` DECIMAL(10,7) DEFAULT NULL,
  `in_dist_m` INT DEFAULT NULL,
  `out_lat` DECIMAL(10,7) DEFAULT NULL,
  `out_lng` DECIMAL(10,7) DEFAULT NULL,
  `out_dist_m` INT DEFAULT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'present',
  `note` VARCHAR(255) DEFAULT NULL,
  `marked_by` VARCHAR(10) NOT NULL DEFAULT 'self',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_att_day` (`staff_id`, `work_date`),
  KEY `idx_att_tenant` (`tenant_id`, `work_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Advances / bonus / deductions.
CREATE TABLE IF NOT EXISTS `{PREFIX}staff_money` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `staff_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(12) NOT NULL DEFAULT 'advance',
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `on_date` DATE NOT NULL,
  `mode` VARCHAR(12) DEFAULT 'cash',
  `note` VARCHAR(255) DEFAULT NULL,
  `payroll_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sm_staff` (`staff_id`, `on_date`),
  KEY `idx_sm_tenant` (`tenant_id`, `on_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Monthly salary slips.
CREATE TABLE IF NOT EXISTS `{PREFIX}staff_payroll` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `staff_id` INT UNSIGNED NOT NULL,
  `month` CHAR(7) NOT NULL,
  `days_in_month` INT NOT NULL DEFAULT 30,
  `present` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `paid_leave` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `gross` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `bonus` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `advance` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `meals` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `net` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `paid_on` DATE DEFAULT NULL,
  `mode` VARCHAR(12) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_month` (`staff_id`, `month`),
  KEY `idx_pay_tenant` (`tenant_id`, `month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tips.
CREATE TABLE IF NOT EXISTS `{PREFIX}order_tips` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `staff_id` INT UNSIGNED DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `mode` VARCHAR(12) NOT NULL DEFAULT 'cash',
  `note` VARCHAR(160) DEFAULT NULL,
  `payout_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tip_tenant` (`tenant_id`, `created_at`),
  KEY `idx_tip_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}tip_payouts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `date_from` DATE NOT NULL,
  `date_to` DATE NOT NULL,
  `total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `method` VARCHAR(12) NOT NULL DEFAULT 'equal',
  `split_json` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tp_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cancel / void log (who, what, why).
CREATE TABLE IF NOT EXISTS `{PREFIX}order_voids` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED NOT NULL,
  `order_no` VARCHAR(40) DEFAULT NULL,
  `kind` VARCHAR(10) NOT NULL DEFAULT 'order',
  `item_name` VARCHAR(190) DEFAULT NULL,
  `qty` INT NOT NULL DEFAULT 0,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `reason` VARCHAR(255) DEFAULT NULL,
  `by_type` VARCHAR(12) NOT NULL DEFAULT 'owner',
  `by_id` INT UNSIGNED DEFAULT NULL,
  `by_name` VARCHAR(120) DEFAULT NULL,
  `prev_status` VARCHAR(20) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_void_tenant` (`tenant_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Shifts.
CREATE TABLE IF NOT EXISTS `{PREFIX}staff_shifts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `staff_id` INT UNSIGNED NOT NULL,
  `shift_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `label` VARCHAR(60) DEFAULT NULL,
  `notified` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_shift` (`staff_id`, `shift_date`),
  KEY `idx_shift_tenant` (`tenant_id`, `shift_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Daily checklist.
CREATE TABLE IF NOT EXISTS `{PREFIX}checklist_tasks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `due_time` TIME DEFAULT NULL,
  `role` VARCHAR(12) NOT NULL DEFAULT 'all',
  `need_photo` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ct_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}checklist_done` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `task_id` INT UNSIGNED NOT NULL,
  `work_date` DATE NOT NULL,
  `staff_id` INT UNSIGNED DEFAULT NULL,
  `photo` VARCHAR(255) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `done_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cd` (`task_id`, `work_date`),
  KEY `idx_cd_tenant` (`tenant_id`, `work_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Staff meals.
CREATE TABLE IF NOT EXISTS `{PREFIX}staff_meals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `staff_id` INT UNSIGNED DEFAULT NULL,
  `on_date` DATE NOT NULL,
  `items` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `deduct` TINYINT(1) NOT NULL DEFAULT 0,
  `note` VARCHAR(160) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_meal_tenant` (`tenant_id`, `on_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Expenses (rent, electricity, gas …).
CREATE TABLE IF NOT EXISTS `{PREFIX}expenses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `on_date` DATE NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Other',
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `mode` VARCHAR(12) NOT NULL DEFAULT 'cash',
  `paid_to` VARCHAR(120) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `photo` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exp_tenant` (`tenant_id`, `on_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bank / UPI settlement entries for reconciliation.
CREATE TABLE IF NOT EXISTS `{PREFIX}bank_recon` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `on_date` DATE NOT NULL,
  `mode` VARCHAR(12) NOT NULL,
  `bank_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `charges` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_recon` (`tenant_id`, `on_date`, `mode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Multi-outlet: HQ → branch links.
CREATE TABLE IF NOT EXISTS `{PREFIX}outlet_links` (
  `child_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(80) DEFAULT NULL,
  `royalty_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `royalty_on` VARCHAR(10) NOT NULL DEFAULT 'net',
  `own_prices` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`child_id`),
  KEY `idx_ol_parent` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}royalty_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id` INT UNSIGNED NOT NULL,
  `child_id` INT UNSIGNED NOT NULL,
  `month` CHAR(7) NOT NULL,
  `sales` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_on` DATE DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roy` (`child_id`, `month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Central kitchen → outlet stock transfers.
CREATE TABLE IF NOT EXISTS `{PREFIX}stock_transfers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `group_id` INT UNSIGNED NOT NULL,
  `from_id` INT UNSIGNED NOT NULL,
  `to_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'sent',
  `value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `note` VARCHAR(255) DEFAULT NULL,
  `received_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_st_group` (`group_id`),
  KEY `idx_st_to` (`to_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{PREFIX}stock_transfer_lines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transfer_id` INT UNSIGNED NOT NULL,
  `material_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `unit` VARCHAR(20) NOT NULL DEFAULT 'kg',
  `qty` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `cost` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `recv_qty` DECIMAL(12,3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_stl_t` (`transfer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

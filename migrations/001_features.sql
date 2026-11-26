-- Feature expansion migration for payslip_system
-- Run against the live database (e.g. ikwortgw_intern_management_db)

ALTER TABLE `users`
  ADD COLUMN `mfa_secret` VARCHAR(255) DEFAULT NULL AFTER `role`,
  ADD COLUMN `mfa_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `mfa_secret`;

ALTER TABLE `employees`
  ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `email`;

ALTER TABLE `payslips`
  ADD COLUMN `payment_status` ENUM('paid','overdue') NOT NULL DEFAULT 'paid' AFTER `net_salary`;

UPDATE `payslips`
SET `payment_status` = IF(`salary_due` > 0, 'overdue', 'paid');

CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) DEFAULT NULL,
  `username` VARCHAR(100) DEFAULT NULL,
  `action` VARCHAR(50) NOT NULL,
  `entity_type` VARCHAR(50) DEFAULT NULL,
  `entity_id` VARCHAR(100) DEFAULT NULL,
  `old_values` LONGTEXT DEFAULT NULL,
  `new_values` LONGTEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_entity` (`entity_type`, `entity_id`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Payment arrangements for outstanding / overdue salary
-- Run after prior migrations. Local XAMPP also auto-creates via includes/schema.php.

CREATE TABLE IF NOT EXISTS `payment_arrangements` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `employee_id` VARCHAR(50) NOT NULL,
  `original_amount` DECIMAL(12,2) NOT NULL,
  `instalment_type` ENUM('fixed','percentage') NOT NULL DEFAULT 'fixed',
  `payment_percentage` DECIMAL(7,3) DEFAULT NULL,
  `instalment_amount` DECIMAL(12,2) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `outstanding_balance` DECIMAL(12,2) NOT NULL,
  `status` ENUM('draft','approved','active','completed','cancelled') NOT NULL DEFAULT 'draft',
  `notes` TEXT DEFAULT NULL,
  `cancel_reason` TEXT DEFAULT NULL,
  `created_by` INT(11) DEFAULT NULL,
  `approved_by` INT(11) DEFAULT NULL,
  `cancelled_by` INT(11) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `approved_at` DATETIME DEFAULT NULL,
  `cancelled_at` DATETIME DEFAULT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pa_employee` (`employee_id`),
  KEY `idx_pa_status` (`status`),
  KEY `idx_pa_dates` (`start_date`, `end_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `payment_arrangement_payments` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `arrangement_id` INT(11) NOT NULL,
  `payslip_id` INT(11) DEFAULT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `balance_before` DECIMAL(12,2) NOT NULL,
  `balance_after` DECIMAL(12,2) NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT(11) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pap_arrangement` (`arrangement_id`),
  KEY `idx_pap_payslip` (`payslip_id`),
  CONSTRAINT `fk_pap_arrangement`
    FOREIGN KEY (`arrangement_id`) REFERENCES `payment_arrangements` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

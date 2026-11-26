-- Work-time tracking on payslips (days / hours / leave).
-- Defaults match the create-payslip form. Safe to skip if columns already exist
-- (schema_ensure also adds them).

ALTER TABLE `payslips`
  ADD COLUMN `standard_working_days` DECIMAL(10,2) NOT NULL DEFAULT 21.00 AFTER `payment_status`,
  ADD COLUMN `standard_working_hours` DECIMAL(10,2) NOT NULL DEFAULT 9.00 AFTER `standard_working_days`,
  ADD COLUMN `hours_worked` DECIMAL(10,2) NOT NULL DEFAULT 9.00 AFTER `standard_working_hours`,
  ADD COLUMN `overtime_hours` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `hours_worked`,
  ADD COLUMN `overtime_holiday_hours` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `overtime_hours`,
  ADD COLUMN `night_shifts` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `overtime_holiday_hours`,
  ADD COLUMN `leave_days` DECIMAL(10,2) NOT NULL DEFAULT 1.00 AFTER `night_shifts`;

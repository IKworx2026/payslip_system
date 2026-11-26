-- General-purpose deduction amount (anything not covered by medical/PAYE/UIF/advance).
-- Default R0. Safe to skip if the column already exists (schema_ensure also adds it).

ALTER TABLE `payslips`
  ADD COLUMN `other_deductions` DECIMAL(10,2) NOT NULL DEFAULT 0.00
  AFTER `advance_salary`;

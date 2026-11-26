-- Separate interns from permanent employees.
-- Safe to skip if the column already exists (schema_ensure also adds it).

ALTER TABLE `employees`
  ADD COLUMN `employment_type` ENUM('employee','intern') NOT NULL DEFAULT 'intern'
  AFTER `position`;

UPDATE `employees`
SET `employment_type` = CASE
  WHEN LOWER(COALESCE(`position`, '')) LIKE '%intern%' THEN 'intern'
  ELSE 'employee'
END;

-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 27, 2025 at 07:47 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `intern_management`
--

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

CREATE TABLE `employees` (
  `user_id` int(11) NOT NULL,
  `employee_id` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `position` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `contact_no` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `monthly_salary` decimal(12,2) NOT NULL DEFAULT 3800.00,
  `annual_salary` decimal(12,2) NOT NULL DEFAULT 45600.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `employees`
--

INSERT INTO `employees` (`user_id`, `employee_id`, `first_name`, `last_name`, `position`, `address`, `contact_no`, `email`, `is_active`, `created_at`, `updated_at`) VALUES
(11, '9804045589088', 'Nsuku', 'Makamu', 'Intern', '161 Baian Street Lotus Gardens 1459', '0719795271', 'nsumakamu@gmail.com\r\n', 1, '2025-10-22 08:07:31', '2025-10-22 09:58:06'),
(12, '0009151115087', 'Onothando', 'Velaphi', 'Intern', '43 Ndiphe Str, Phumula, Roodekop,Germiston 1401', '0635379047', 'onothandovelaphi@gmail.com', 1, '2025-10-22 08:07:31', '2025-10-27 06:29:12'),
(13, '0206240818081', 'Tiyiso', 'Baloyi', 'Intern', '2525 Thereso Boloka STREET, Nellmapius, Pretoria,0182', '0795810517', 'tiyisoalen@gmail.com', 1, '2025-10-22 08:07:31', '2025-10-22 09:58:53'),
(14, '0307040931080', 'Minehle', 'Sibisi', 'Intern', '493 Dikole Street, Katlehong, Germiston,1431', '0638080197', 'sibisiminenhle44@gmail.com ', 1, '2025-10-22 08:07:31', '2025-10-22 09:59:44'),
(15, '9512230604089', 'Maria', 'Tlabela', 'Intern', '660 oupa moeti street Umfuyaneng Tembisa 1632', '0649431232', 'mmanokotlabela95@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(16, '0105130570085', 'Ntsako Precious', 'Mashibye', 'Intern', '3rd avenue  Alexandra  2090', '0713399681', 'ntsakoprecious52@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(17, '0202030127080', 'Nonkululeko Khanyisile', 'Dhlamini', 'Intern', 'Bompas Rod, Dunkeld, Johannesburg, Gauteng', '0608235537', 'Nonkululekoaf94@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-27 06:35:59'),
(18, '0405265649088', 'Sydney', 'Ramushowane', 'Intern', 'birch acress ext 29 ,Umlumalama street,  Kempton park,1619', '0609171188', 'ramushowanasydney0@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(19, '0009200859081', 'Masingita', 'Shivambu', 'Intern', 'Hlakola Street Sauslville Pretoria', '0794434434', 'singitashivambu@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(20, '9711125930083', 'Azwianzelwi', 'Munyai', 'Intern', '4106 Cameroun street Tswelapele ext 6  Tembisa  1632', '0818227075', 'azwianzelwim@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(21, '9312091139089', 'Lutendo', 'Segwadi', 'Intern', 'MEADOWLANDS YENDE STREET, ZONE 5 SOWETO 1852', '0815170650', 'sigwadilutendo@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(22, '0301040695084', 'Cecelia', 'Nzina', 'Intern', '38875 Extension 18 Mamelodi East Pretoria 0122', '0782025224', 'nzimacecelia@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(23, '9811010862085', 'Confidence', 'Mutshinya', 'Intern', 'safari recedence at 7 yettah street 2001', '0765544211', 'mutshinyaconfidence@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(24, '0305060822080', 'Kgadi Ramilar', 'Mojela', 'Intern', '694 skylab St, Tembisa, 1632, South Africa', '0665834059', 'kgadiramilar@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31'),
(25, '9606080939080', 'Zoleka Collen', 'Dhludhlu', 'Intern', 'tiger road Monument park Pretoria 0181', '0676964997', 'zolekacollendhludhlu@gmail.com', 1, '2025-10-22 09:37:31', '2025-10-22 09:37:31');

-- --------------------------------------------------------

--
-- Table structure for table `payslips`
--

CREATE TABLE `payslips` (
  `payslip_id` int(11) NOT NULL,
  `employee_id` varchar(50) NOT NULL,
  `pay_period` date NOT NULL,
  `gross_salary` decimal(10,2) NOT NULL,
  `overtime` decimal(10,2) DEFAULT 0.00,
  `travel_allowance` decimal(10,2) DEFAULT 0.00,
  `overdue_bf` decimal(10,2) NOT NULL DEFAULT 0.00,
  `salary_due` decimal(10,2) DEFAULT 0.00,
  `medical_aid` decimal(10,2) DEFAULT 0.00,
  `paye` decimal(10,2) DEFAULT 0.00,
  `uif` decimal(10,2) DEFAULT 0.00,
  `advance_salary` decimal(10,2) DEFAULT 0.00,
  `other_deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_deductions` decimal(10,2) DEFAULT 0.00,
  `net_salary` decimal(10,2) NOT NULL,
  `payment_status` enum('paid','overdue') NOT NULL DEFAULT 'paid',
  `standard_working_days` decimal(10,2) NOT NULL DEFAULT 21.00,
  `standard_working_hours` decimal(10,2) NOT NULL DEFAULT 9.00,
  `hours_worked` decimal(10,2) NOT NULL DEFAULT 9.00,
  `overtime_hours` decimal(10,2) NOT NULL DEFAULT 0.00,
  `overtime_holiday_hours` decimal(10,2) NOT NULL DEFAULT 0.00,
  `night_shifts` decimal(10,2) NOT NULL DEFAULT 0.00,
  `leave_days` decimal(10,2) NOT NULL DEFAULT 1.00,
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payslips`
--

INSERT INTO `payslips` (`payslip_id`, `employee_id`, `pay_period`, `gross_salary`, `overtime`, `travel_allowance`, `salary_due`, `medical_aid`, `paye`, `uif`, `advance_salary`, `total_deductions`, `net_salary`, `payment_status`, `generated_at`, `updated_at`) VALUES
(20, '0206240818081', '2025-10-22', 3500.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 3500.00, 'paid', '2025-10-22 08:08:35', '2025-10-22 08:08:35'),
(21, '9804045589088', '2025-10-22', 3500.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 3500.00, 'paid', '2025-10-22 09:45:29', '2025-10-22 09:45:29'),
(22, '9804045589088', '2025-10-27', 3800.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 3800.00, 'paid', '2025-10-27 06:41:45', '2025-10-27 06:41:45');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `role` enum('admin','employee') DEFAULT 'employee',
  `mfa_secret` varchar(255) DEFAULT NULL,
  `mfa_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `audit_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `username` varchar(100) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` varchar(100) DEFAULT NULL,
  `old_values` longtext DEFAULT NULL,
  `new_values` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password`, `email`, `role`, `mfa_secret`, `mfa_enabled`, `created_at`, `updated_at`) VALUES
(6, 'musa mpapane', '$2y$10$6hkgGUyiT39BX5mbDcHW1eUblR2MvSnTDTrPhmWJWvNOHWKafNsOK', 'musa@ikworx.co.za', 'admin', NULL, 0, '2025-10-22 08:00:59', '2025-10-22 08:00:59'),
(7, 'synthia@ikworx.co.za', '$2y$10$iaNb39QJ5C/NQ3liNDm.mOl9dOk8/eLqB.W.ekqleyOaZzr3QxzsS', 'synthia@ikworx.co.za', 'admin', NULL, 0, '2025-10-27 06:39:50', '2025-10-27 06:39:50');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `employee_id` (`employee_id`);

--
-- Indexes for table `payslips`
--
ALTER TABLE `payslips`
  ADD PRIMARY KEY (`payslip_id`),
  ADD KEY `idx_employee_id` (`employee_id`),
  ADD KEY `idx_pay_period` (`pay_period`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`);

ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_action` (`action`),
  ADD KEY `idx_audit_entity` (`entity_type`, `entity_id`),
  ADD KEY `idx_audit_created` (`created_at`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `payslips`
--
ALTER TABLE `payslips`
  MODIFY `payslip_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

ALTER TABLE `audit_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `payslips`
--
ALTER TABLE `payslips`
  ADD CONSTRAINT `payslips_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

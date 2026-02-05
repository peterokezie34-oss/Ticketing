-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jan 17, 2026 at 10:46 PM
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
-- Database: `buk_shuttle`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(191) NOT NULL DEFAULT 'Admin',
  `email` varchar(191) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `name`, `email`, `password`, `created_at`) VALUES
(1, 'BUK Admin', 'BSBETS@admin.com', '$2y$10$mZMSdvdjDMuRLe/ugOSSPuISZoXZIPUA0fTHTqQZqvAQGk5aGVcUe', '2025-12-28 12:36:56'),
(3, 'BUK Admin', 'BSBETS2@admin.com', '$2y$10$XEbmkkxrATw/tfzO3hlZruFozexqmSAJF4LcyYngHc6eaz8zJjA7q', '2025-12-28 13:14:05');

-- --------------------------------------------------------

--
-- Table structure for table `drivers`
--

CREATE TABLE `drivers` (
  `id` int(10) UNSIGNED NOT NULL,
  `driver_id` varchar(100) NOT NULL,
  `name` varchar(191) NOT NULL,
  `email` varchar(191) NOT NULL,
  `password` varchar(255) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `bus_number` varchar(50) DEFAULT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `tickets_scanned` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('active','suspended') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `drivers`
--

INSERT INTO `drivers` (`id`, `driver_id`, `name`, `email`, `password`, `phone`, `bus_number`, `avatar`, `tickets_scanned`, `status`, `created_at`) VALUES
(2, 'BUKDVR1', 'mannir sani', 'alisaadammar1@gmail.com', '$2y$10$C7jfb7PqsuiFQ7kC291k2ew4to9OvzIPBq5BVK6WoJ51g8v6PetSm', NULL, NULL, 'driver_2.jpg', 6, 'active', '2025-12-28 16:40:25');

-- --------------------------------------------------------

--
-- Table structure for table `passengers`
--

CREATE TABLE `passengers` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(191) NOT NULL,
  `email` varchar(191) NOT NULL,
  `password` varchar(255) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `wallet_balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('active','suspended') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `passengers`
--

INSERT INTO `passengers` (`id`, `name`, `email`, `password`, `phone`, `wallet_balance`, `status`, `created_at`) VALUES
(3, 'ali ali saad', 'aa0059770@gmail.com', '$2y$10$MUT4a7YyM69buZAuGl4oH.RVSZNSzJmtYk1pISADtVwaTpPsD59U.', NULL, 20200.00, 'active', '2025-12-28 16:38:59');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `k` varchar(100) NOT NULL,
  `v` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tickets`
--

CREATE TABLE `tickets` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `ticket_code` char(6) DEFAULT NULL,
  `passenger_id` int(10) UNSIGNED NOT NULL,
  `driver_id` int(10) UNSIGNED DEFAULT NULL,
  `trip_id` int(10) UNSIGNED DEFAULT NULL,
  `route` varchar(255) NOT NULL,
  `fare` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('active','used','cancelled','refunded') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tickets`
--

INSERT INTO `tickets` (`id`, `ticket_code`, `passenger_id`, `driver_id`, `trip_id`, `route`, `fare`, `status`, `created_at`) VALUES
(17, '295625', 3, NULL, NULL, 'Old Site → New Site', 200.00, 'active', '2026-01-13 20:19:27'),
(18, '889448', 3, NULL, 7, 'New Site → Old Site', 200.00, 'refunded', '2026-01-14 18:22:41'),
(19, '289057', 3, NULL, 7, 'Old Site → New Site', 200.00, 'used', '2026-01-14 18:26:29'),
(20, '924168', 3, NULL, 7, 'New Site → Old Site', 200.00, 'used', '2026-01-14 18:58:12'),
(21, '274158', 3, NULL, 7, 'New Site → Old Site', 200.00, 'used', '2026-01-14 19:28:29'),
(22, '558347', 3, NULL, 7, 'New Site → Old Site', 200.00, 'used', '2026-01-14 19:33:03'),
(23, '047795', 3, NULL, NULL, 'New Site → Old Site', 200.00, 'active', '2026-01-16 16:10:56'),
(24, '703552', 3, NULL, 7, 'New Site → Old Site', 200.00, 'used', '2026-01-16 16:59:28'),
(25, '310370', 3, NULL, NULL, 'New Site → Old Site', 200.00, 'active', '2026-01-17 18:15:56'),
(26, '159203', 3, NULL, NULL, 'Old Site → New Site', 200.00, 'active', '2026-01-17 18:51:50');

-- --------------------------------------------------------

--
-- Table structure for table `ticket_scans`
--

CREATE TABLE `ticket_scans` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `ticket_id` bigint(20) UNSIGNED NOT NULL,
  `driver_id` int(10) UNSIGNED NOT NULL,
  `trip_id` int(10) UNSIGNED NOT NULL,
  `scanned_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ticket_scans`
--

INSERT INTO `ticket_scans` (`id`, `ticket_id`, `driver_id`, `trip_id`, `scanned_at`) VALUES
(9, 18, 2, 7, '2026-01-14 19:24:42'),
(10, 22, 2, 7, '2026-01-14 20:33:15'),
(11, 19, 2, 7, '2026-01-14 21:48:18'),
(12, 21, 2, 7, '2026-01-14 21:48:59'),
(13, 20, 2, 7, '2026-01-14 21:49:28'),
(14, 24, 2, 7, '2026-01-16 17:59:50');

-- --------------------------------------------------------

--
-- Table structure for table `trips`
--

CREATE TABLE `trips` (
  `id` int(10) UNSIGNED NOT NULL,
  `driver_id` int(10) UNSIGNED NOT NULL,
  `bus_number` varchar(50) DEFAULT NULL,
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ended_at` datetime DEFAULT NULL,
  `status` enum('active','ended') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `trips`
--

INSERT INTO `trips` (`id`, `driver_id`, `bus_number`, `started_at`, `ended_at`, `status`) VALUES
(2, 2, 'Unknown', '2025-12-28 17:47:02', '2025-12-29 16:59:09', 'ended'),
(3, 2, 'Unknown', '2025-12-29 16:59:12', '2026-01-03 07:07:34', 'ended'),
(4, 2, 'Unknown', '2026-01-03 07:07:39', '2026-01-03 08:35:57', 'ended'),
(5, 2, 'Unknown', '2026-01-03 08:36:02', '2026-01-05 14:19:48', 'ended'),
(6, 2, 'Unknown', '2026-01-05 14:19:53', '2026-01-14 19:24:31', 'ended'),
(7, 2, 'Unknown', '2026-01-14 19:24:35', NULL, 'active');

-- --------------------------------------------------------

--
-- Table structure for table `wallet_transactions`
--

CREATE TABLE `wallet_transactions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `passenger_id` int(10) UNSIGNED NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `type` enum('topup','debit','refund') NOT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `wallet_transactions`
--

INSERT INTO `wallet_transactions` (`id`, `passenger_id`, `amount`, `type`, `reference`, `created_at`) VALUES
(11, 3, 1000.00, 'topup', NULL, '2025-12-28 16:46:16'),
(12, 3, 200.00, 'debit', 'ticket:7', '2025-12-28 16:46:42'),
(13, 3, 200.00, 'debit', 'ticket:685267', '2025-12-28 16:49:31'),
(14, 3, 200.00, 'debit', 'ticket:157408', '2025-12-28 17:13:42'),
(15, 3, 200.00, 'debit', 'ticket:636414', '2025-12-29 16:00:10'),
(16, 3, 1000.00, 'topup', NULL, '2026-01-03 06:07:15'),
(17, 3, 200.00, 'debit', 'ticket:802185', '2026-01-03 06:07:26'),
(18, 3, 200.00, 'refund', 'ticket:802185', '2026-01-03 06:09:28'),
(19, 3, 200.00, 'debit', 'ticket:027606', '2026-01-03 07:33:48'),
(20, 3, 200.00, 'debit', 'ticket:188094', '2026-01-03 07:46:42'),
(21, 3, 200.00, 'refund', 'ticket:188094', '2026-01-03 07:48:22'),
(22, 3, 200.00, 'debit', 'ticket:864578', '2026-01-03 08:00:53'),
(23, 3, 1000.00, 'topup', NULL, '2026-01-05 13:06:28'),
(24, 3, 200.00, 'debit', 'ticket:590668', '2026-01-05 13:19:36'),
(25, 3, 20000.00, 'topup', NULL, '2026-01-13 19:21:26'),
(26, 3, 200.00, 'debit', 'ticket:686992', '2026-01-13 19:21:39'),
(27, 3, 200.00, 'debit', 'ticket:295625', '2026-01-13 20:19:27'),
(28, 3, 200.00, 'debit', 'ticket:889448', '2026-01-14 18:22:41'),
(29, 3, 200.00, 'refund', 'ticket:889448', '2026-01-14 18:25:09'),
(30, 3, 200.00, 'debit', 'ticket:289057', '2026-01-14 18:26:29'),
(31, 3, 200.00, 'debit', 'ticket:924168', '2026-01-14 18:58:12'),
(32, 3, 200.00, 'debit', 'ticket:274158', '2026-01-14 19:28:29'),
(33, 3, 200.00, 'debit', 'ticket:558347', '2026-01-14 19:33:03'),
(34, 3, 200.00, 'debit', 'ticket:047795', '2026-01-16 16:10:56'),
(35, 3, 200.00, 'debit', 'ticket:703552', '2026-01-16 16:59:28'),
(36, 3, 200.00, 'debit', 'ticket:310370', '2026-01-17 18:15:56'),
(37, 3, 200.00, 'debit', 'ticket:159203', '2026-01-17 18:51:50');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `drivers`
--
ALTER TABLE `drivers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `driver_id` (`driver_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `passengers`
--
ALTER TABLE `passengers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`k`);

--
-- Indexes for table `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ticket_code` (`ticket_code`),
  ADD KEY `driver_id` (`driver_id`),
  ADD KEY `trip_id` (`trip_id`),
  ADD KEY `passenger_id` (`passenger_id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tickets_created_at` (`created_at`);

--
-- Indexes for table `ticket_scans`
--
ALTER TABLE `ticket_scans`
  ADD PRIMARY KEY (`id`),
  ADD KEY `trip_id` (`trip_id`),
  ADD KEY `driver_id` (`driver_id`),
  ADD KEY `ticket_id` (`ticket_id`);

--
-- Indexes for table `trips`
--
ALTER TABLE `trips`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_trips_driver_status` (`driver_id`,`status`);

--
-- Indexes for table `wallet_transactions`
--
ALTER TABLE `wallet_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `passenger_id` (`passenger_id`),
  ADD KEY `created_at` (`created_at`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `drivers`
--
ALTER TABLE `drivers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `passengers`
--
ALTER TABLE `passengers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `tickets`
--
ALTER TABLE `tickets`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `ticket_scans`
--
ALTER TABLE `ticket_scans`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `trips`
--
ALTER TABLE `trips`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `wallet_transactions`
--
ALTER TABLE `wallet_transactions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`passenger_id`) REFERENCES `passengers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tickets_ibfk_2` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `tickets_ibfk_3` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `ticket_scans`
--
ALTER TABLE `ticket_scans`
  ADD CONSTRAINT `ticket_scans_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_scans_ibfk_2` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_scans_ibfk_3` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `trips`
--
ALTER TABLE `trips`
  ADD CONSTRAINT `trips_ibfk_1` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `wallet_transactions`
--
ALTER TABLE `wallet_transactions`
  ADD CONSTRAINT `wallet_transactions_ibfk_1` FOREIGN KEY (`passenger_id`) REFERENCES `passengers` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

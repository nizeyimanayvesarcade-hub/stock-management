-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jun 24, 2026 at 11:00 AM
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
-- Database: `stock_management`
--

-- --------------------------------------------------------

--
-- Table structure for table `cherries_received`
--

CREATE TABLE `cherries_received` (
  `id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `parchment_type_id` int(11) NOT NULL,
  `cherry_weight_kg` decimal(10,2) NOT NULL,
  `conversion_factor` decimal(5,3) NOT NULL,
  `expected_parchment_kg` decimal(10,2) GENERATED ALWAYS AS (`cherry_weight_kg` * `conversion_factor`) STORED,
  `date` date NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cherries_received`
--

INSERT INTO `cherries_received` (`id`, `station_id`, `user_id`, `parchment_type_id`, `cherry_weight_kg`, `conversion_factor`, `date`, `notes`, `created_at`) VALUES
(8, 6, 7, 6, 11000.00, 0.200, '2026-06-14', 'igitumbwe', '2026-06-14 19:36:39'),
(9, 5, 6, 6, 10000.00, 0.200, '2026-03-18', 'igitumbwe imodoka', '2026-06-14 19:43:56');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `username` varchar(50) NOT NULL,
  `attempted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `parchment_types`
--

CREATE TABLE `parchment_types` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `conversion_factor` decimal(5,3) NOT NULL DEFAULT 0.200,
  `cost_per_kg` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `parchment_types`
--

INSERT INTO `parchment_types` (`id`, `name`, `description`, `conversion_factor`, `cost_per_kg`, `created_at`) VALUES
(1, 'A1 imodoka', 'Imodoka', 0.000, 4500.00, '2026-06-07 08:28:10'),
(2, 'A1 Umuturage', 'Umuturage', 0.000, 4500.00, '2026-06-07 08:28:54'),
(3, 'A2 Imodoka', 'Imodoka', 0.000, 0.00, '2026-06-07 08:29:34'),
(4, 'A2 Umuturage', '', 0.000, 0.00, '2026-06-07 08:30:00'),
(5, 'C', '', 0.000, 1000.00, '2026-06-07 08:30:25'),
(6, 'Itumbwe', '', 0.200, 1000.00, '2026-06-07 08:39:12');

-- --------------------------------------------------------

--
-- Table structure for table `production`
--

CREATE TABLE `production` (
  `id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `parchment_type_id` int(11) NOT NULL,
  `quantity_kg` decimal(10,2) NOT NULL,
  `date` date NOT NULL,
  `cherries_received_id` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `production`
--

INSERT INTO `production` (`id`, `station_id`, `user_id`, `parchment_type_id`, `quantity_kg`, `date`, `cherries_received_id`, `notes`, `created_at`) VALUES
(7, 6, 7, 1, 2030.00, '2026-07-30', 8, 'ikawayumye', '2026-06-14 19:38:53'),
(8, 6, 7, 3, 200.00, '2026-07-30', 8, 'ikwayumye', '2026-06-14 19:39:33'),
(9, 6, 7, 5, 50.00, '2026-07-30', 8, 'c zumye', '2026-06-14 19:40:13'),
(10, 5, 6, 1, 1750.00, '2026-06-14', 9, 'ikawayumye', '2026-06-14 19:45:53'),
(11, 5, 6, 3, 200.00, '2026-06-14', 9, 'ikwayumye', '2026-06-14 19:46:25'),
(12, 5, 6, 5, 50.00, '2026-06-14', 9, '', '2026-06-14 19:46:42');

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` int(11) NOT NULL,
  `date` date NOT NULL,
  `buyer_name` varchar(100) DEFAULT NULL,
  `parchment_type_id` int(11) NOT NULL,
  `quantity_kg` decimal(10,2) NOT NULL,
  `unit_selling_price` decimal(10,2) NOT NULL,
  `total_selling_value` decimal(10,2) NOT NULL,
  `cost_per_kg` decimal(10,2) NOT NULL,
  `total_cost` decimal(10,2) NOT NULL,
  `profit_loss` decimal(10,2) NOT NULL,
  `user_id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`) VALUES
(1, 'currency', 'RWF'),
(2, 'default_conversion_factor', '0.200'),
(3, 'season_start_month', '1'),
(4, 'backup_last', '');

-- --------------------------------------------------------

--
-- Table structure for table `stations`
--

CREATE TABLE `stations` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `type` enum('cws','main_stock') NOT NULL DEFAULT 'cws',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stations`
--

INSERT INTO `stations` (`id`, `name`, `location`, `type`, `created_at`) VALUES
(4, 'wherehouse1', 'kigali', 'main_stock', '2026-06-14 19:30:13'),
(5, 'gakenke', 'GAKENKE DISTRICT', 'cws', '2026-06-14 19:30:45'),
(6, 'cws1', 'musanze', 'cws', '2026-06-14 19:31:34');

-- --------------------------------------------------------

--
-- Table structure for table `stock_adjustments`
--

CREATE TABLE `stock_adjustments` (
  `id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `parchment_type_id` int(11) NOT NULL,
  `quantity_kg` decimal(10,2) NOT NULL,
  `adjustment_type` enum('in','out') NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `date` date NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_transactions`
--

CREATE TABLE `stock_transactions` (
  `id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `parchment_type_id` int(11) NOT NULL,
  `quantity_kg` decimal(10,2) NOT NULL,
  `transaction_type` varchar(50) NOT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `unit_price` decimal(10,2) DEFAULT NULL,
  `total_value` decimal(10,2) DEFAULT NULL,
  `date` date NOT NULL,
  `user_id` int(11) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stock_transactions`
--

INSERT INTO `stock_transactions` (`id`, `station_id`, `parchment_type_id`, `quantity_kg`, `transaction_type`, `reference_id`, `unit_price`, `total_value`, `date`, `user_id`, `notes`, `created_at`) VALUES
(14, 6, 1, 2030.00, 'production', 7, NULL, NULL, '2026-07-30', 7, 'ikawayumye', '2026-06-14 19:38:53'),
(15, 6, 3, 200.00, 'production', 8, NULL, NULL, '2026-07-30', 7, 'ikwayumye', '2026-06-14 19:39:33'),
(16, 6, 5, 50.00, 'production', 9, NULL, NULL, '2026-07-30', 7, 'c zumye', '2026-06-14 19:40:13'),
(17, 5, 1, 1750.00, 'production', 10, NULL, NULL, '2026-06-14', 6, 'ikawayumye', '2026-06-14 19:45:53'),
(18, 5, 3, 200.00, 'production', 11, NULL, NULL, '2026-06-14', 6, 'ikwayumye', '2026-06-14 19:46:25'),
(19, 5, 5, 50.00, 'production', 12, NULL, NULL, '2026-06-14', 6, '', '2026-06-14 19:46:42'),
(20, 5, 1, -1750.00, 'transfer_out', 4, NULL, NULL, '2026-06-14', 6, 'Transfer out #4', '2026-06-14 19:56:06'),
(21, 5, 3, -200.00, 'transfer_out', 5, NULL, NULL, '2026-06-14', 6, 'Transfer out #5', '2026-06-14 19:56:08'),
(22, 5, 5, -50.00, 'transfer_out', 6, NULL, NULL, '2026-06-14', 6, 'Transfer out #6', '2026-06-14 19:56:09'),
(23, 4, 1, 1750.00, 'transfer_in', 4, NULL, NULL, '2026-06-14', 1, 'Transfer in #4', '2026-06-14 19:58:43'),
(24, 4, 3, 200.00, 'transfer_in', 5, NULL, NULL, '2026-06-14', 1, 'Transfer in #5', '2026-06-14 19:58:44'),
(25, 4, 5, 50.00, 'transfer_in', 6, NULL, NULL, '2026-06-14', 1, 'Transfer in #6', '2026-06-14 19:58:46');

-- --------------------------------------------------------

--
-- Table structure for table `transfers`
--

CREATE TABLE `transfers` (
  `id` int(11) NOT NULL,
  `from_station_id` int(11) NOT NULL,
  `to_station_id` int(11) NOT NULL,
  `parchment_type_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `quantity_kg` decimal(10,2) NOT NULL,
  `plate_number` varchar(20) DEFAULT NULL,
  `driver_name` varchar(100) DEFAULT NULL,
  `driver_phone` varchar(20) DEFAULT NULL,
  `transfer_date` date NOT NULL,
  `status` enum('pending','in_transit','completed') DEFAULT 'pending',
  `created_by` int(11) NOT NULL,
  `confirmed_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transfers`
--

INSERT INTO `transfers` (`id`, `from_station_id`, `to_station_id`, `parchment_type_id`, `vehicle_id`, `quantity_kg`, `plate_number`, `driver_name`, `driver_phone`, `transfer_date`, `status`, `created_by`, `confirmed_by`, `notes`, `created_at`) VALUES
(4, 5, 4, 1, NULL, 1750.00, 'rad245b', 'habimana', '078854322', '2026-06-14', 'completed', 1, 6, NULL, '2026-06-14 19:52:39'),
(5, 5, 4, 3, NULL, 200.00, 'rad245b', 'habimana', '078854323', '2026-06-14', 'completed', 1, 6, NULL, '2026-06-14 19:53:40'),
(6, 5, 4, 5, NULL, 50.00, 'rad245b', 'habimana', '078886665', '2026-06-14', 'completed', 1, 6, NULL, '2026-06-14 19:54:15');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','user') NOT NULL DEFAULT 'user',
  `station_id` int(11) DEFAULT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `role`, `station_id`, `full_name`, `email`, `created_at`) VALUES
(1, 'admin', '$2y$10$.og8UKubdeIM31SO.1IF5OZRE/y6sZ3hrCfAe87jpDfJ2jvR4IrFG', 'admin', NULL, 'System Administrator', 'admin@gmail.com', '2026-06-07 08:22:20'),
(5, 'stockmanager', '$2y$10$/eTMgmXfP4qYGY829rpM6uHSaTf6emK5Bjg55PCIWqAyts8vh9zI6', 'user', 4, 'stockmanager wherehouse', NULL, '2026-06-14 19:32:38'),
(6, 'stockmanager gakenke', '$2y$10$ayoM.6I52lqBH8Z2TaVo5ufNVHB4oizYZ2kQz55Kj2NWUgWjmMxpW', 'user', 5, 'stockmanager gakenke', NULL, '2026-06-14 19:33:26'),
(7, 'stockmanager musanze', '$2y$10$1WK1rBq7qY.m/wJDi.nXEeBS8oGBdoVHH6Vu3io.mXuZ8j.gJE0q2', 'user', 6, 'stockmanager musanze', NULL, '2026-06-14 19:34:19');

-- --------------------------------------------------------

--
-- Table structure for table `vehicles`
--

CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL,
  `plate_number` varchar(20) NOT NULL,
  `driver_name` varchar(100) DEFAULT NULL,
  `driver_phone` varchar(20) DEFAULT NULL,
  `vehicle_type` varchar(50) DEFAULT NULL,
  `capacity_kg` decimal(10,2) DEFAULT 0.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `added_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `cherries_received`
--
ALTER TABLE `cherries_received`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_date` (`date`),
  ADD KEY `idx_station` (`station_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ip_time` (`ip_address`,`attempted_at`);

--
-- Indexes for table `parchment_types`
--
ALTER TABLE `parchment_types`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `production`
--
ALTER TABLE `production`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_date` (`date`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `stations`
--
ALTER TABLE `stations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stock_adjustments`
--
ALTER TABLE `stock_adjustments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stock_transactions`
--
ALTER TABLE `stock_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_date` (`date`),
  ADD KEY `idx_station` (`station_id`);

--
-- Indexes for table `transfers`
--
ALTER TABLE `transfers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_date` (`transfer_date`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `station_id` (`station_id`);

--
-- Indexes for table `vehicles`
--
ALTER TABLE `vehicles`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `cherries_received`
--
ALTER TABLE `cherries_received`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `parchment_types`
--
ALTER TABLE `parchment_types`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `production`
--
ALTER TABLE `production`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `stations`
--
ALTER TABLE `stations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `stock_adjustments`
--
ALTER TABLE `stock_adjustments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `stock_transactions`
--
ALTER TABLE `stock_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `transfers`
--
ALTER TABLE `transfers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `vehicles`
--
ALTER TABLE `vehicles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

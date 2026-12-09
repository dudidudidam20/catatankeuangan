-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 04, 2026 at 02:34 AM
-- Server version: 8.0.19
-- PHP Version: 7.4.7

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `catatankeuangan_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `accounts`
--

CREATE TABLE `accounts` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'general',
  `balance` decimal(15,2) NOT NULL DEFAULT '0.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `accounts`
--

INSERT INTO `accounts` (`id`, `user_id`, `name`, `type`, `balance`, `is_active`, `created_at`) VALUES
(1, 1, 'Tunai (Cash)', 'cash', 3025000.00, 1, '2026-10-23 23:05:11'),
(2, 1, 'Rekening Bank BCA', 'bank', 60000.00, 1, '2026-10-23 23:05:11'),
(3, 1, 'Bank Mandiri', 'bank', 0.00, 1, '2026-10-23 23:05:11'),
(4, 1, 'GoPay / OVO', 'ewallet', 415000.00, 1, '2026-10-23 23:05:11');

-- --------------------------------------------------------

--
-- Table structure for table `budgets`
--

CREATE TABLE `budgets` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `category_id` int DEFAULT NULL,
  `month` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `budgets`
--

INSERT INTO `budgets` (`id`, `user_id`, `category_id`, `month`, `amount`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, '2026-10', 5000000.00, '2026-10-23 23:05:11', '2026-10-23 23:05:11'),
(2, 1, 6, '2026-10', 1800000.00, '2026-10-23 23:05:11', '2026-10-23 23:05:11'),
(3, 1, 7, '2026-10', 700000.00, '2026-10-23 23:05:11', '2026-10-23 23:05:11'),
(4, 1, 8, '2026-10', 800000.00, '2026-10-23 23:05:11', '2026-10-23 23:05:11'),
(5, 1, 9, '2026-10', 1000000.00, '2026-10-23 23:05:11', '2026-10-23 23:05:11');

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('income','expense') COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'bi-tag',
  `color` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT '#2563eb',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `user_id`, `name`, `type`, `icon`, `color`, `created_at`) VALUES
(1, 1, 'Gaji', 'income', 'bi-cash-stack', '#10b981', '2026-10-23 23:05:11'),
(2, 1, 'Usaha', 'income', 'bi-shop', '#059669', '2026-10-23 23:05:11'),
(3, 1, 'Bonus', 'income', 'bi-gift', '#14b8a6', '2026-10-23 23:05:11'),
(4, 1, 'Hadiah', 'income', 'bi-award', '#06b6d4', '2026-10-23 23:05:11'),
(5, 1, 'Pemasukan Lainnya', 'income', 'bi-wallet2', '#3b82f6', '2026-10-23 23:05:11'),
(6, 1, 'Makanan & Minuman', 'expense', 'bi-cup-hot', '#ef4444', '2026-10-23 23:05:11'),
(7, 1, 'Transportasi', 'expense', 'bi-car-front', '#f97316', '2026-10-23 23:05:11'),
(8, 1, 'Belanja', 'expense', 'bi-bag', '#e11d48', '2026-10-23 23:05:11'),
(9, 1, 'Tagihan & Utilitas', 'expense', 'bi-receipt', '#8b5cf6', '2026-10-23 23:05:11'),
(10, 1, 'Pendidikan', 'expense', 'bi-book', '#6366f1', '2026-10-23 23:05:11'),
(11, 1, 'Kesehatan', 'expense', 'bi-heart-pulse', '#ec4899', '2026-10-23 23:05:11'),
(12, 1, 'Hiburan', 'expense', 'bi-controller', '#a855f7', '2026-10-23 23:05:11'),
(13, 1, 'Tabungan & Investasi', 'expense', 'bi-piggy-bank', '#10b981', '2026-10-23 23:05:11'),
(14, 1, 'Pengeluaran Lainnya', 'expense', 'bi-box', '#64748b', '2026-10-23 23:05:11');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `setting_key` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transactions`
--

CREATE TABLE `transactions` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `category_id` int DEFAULT NULL,
  `account_id` int NOT NULL,
  `to_account_id` int DEFAULT NULL,
  `type` enum('income','expense','transfer') COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `payment_method` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Tunai',
  `date` date NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `transactions`
--

INSERT INTO `transactions` (`id`, `user_id`, `category_id`, `account_id`, `to_account_id`, `type`, `title`, `amount`, `payment_method`, `date`, `notes`, `created_at`, `updated_at`, `deleted_at`) VALUES
(1, 1, 1, 2, NULL, 'income', 'Gaji Pokok Bulanan', 7500000.00, 'Transfer Bank', '2026-10-03', 'Gaji bulan ini', '2026-10-23 23:05:11', '2026-12-02 05:13:55', '2026-12-02 05:13:55'),
(2, 1, 2, 2, NULL, 'income', 'Projek Freelance Website', 2500000.00, 'Transfer Bank', '2026-10-11', 'Pembayaran klien A', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(3, 1, 3, 4, NULL, 'income', 'Bonus Kinerja', 800000.00, 'E-Wallet', '2026-10-18', 'Bonus reward tim', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(4, 1, 6, 1, NULL, 'expense', 'Belanja Mingguan Supermarket', 450000.00, 'Tunai', '2026-10-05', 'Bahan makanan mingguan', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(5, 1, 9, 2, NULL, 'expense', 'Tagihan Listrik & WiFi', 620000.00, 'Transfer Bank', '2026-10-08', 'Listrik PLN dan IndiHome', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(6, 1, 7, 4, NULL, 'expense', 'Bensin & Saldo Tol Mingguan', 250000.00, 'E-Wallet', '2026-10-13', 'Transport harian', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(7, 1, 6, 4, NULL, 'expense', 'Makan Siang & Kopi Kafe', 135000.00, 'E-Wallet', '2026-10-16', 'Pertemuan tim', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(8, 1, 8, 2, NULL, 'expense', 'Beli Kebutuhan Rumah Tangga', 320000.00, 'Transfer Bank', '2026-10-19', 'Perlengkapan mandi & cuci', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(9, 1, 6, 1, NULL, 'expense', 'Makan Malam Keluarga', 280000.00, 'Tunai', '2026-10-21', 'Restoran lokal', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(10, 1, 13, 2, NULL, 'expense', 'Transfer Tabungan Rutin', 1500000.00, 'Transfer Bank', '2026-10-22', 'Alokasi ke reksadana/tabungan', '2026-10-23 23:05:11', '2026-10-23 23:05:11', NULL),
(13, 1, NULL, 4, 3, 'transfer', 'TF', 100000.00, 'Transfer Bank', '2026-12-01', '', '2026-12-02 05:11:26', '2026-12-03 20:22:09', '2026-12-03 20:22:09'),
(14, 1, 1, 1, NULL, 'income', 'Gaji Bulan Desember', 3855000.00, 'Transfer Bank', '2026-12-01', '', '2026-12-02 05:43:51', '2026-12-02 05:43:51', NULL),
(15, 1, 8, 1, NULL, 'expense', 'Top up ff', 100000.00, 'Tunai', '2026-12-02', '', '2026-12-02 09:00:44', '2026-12-02 09:00:44', NULL),
(16, 1, NULL, 1, 3, 'transfer', 'cash tf ke bank mandiri', 100000.00, 'Tunai', '2026-12-03', '', '2026-12-03 20:26:14', '2026-12-03 20:26:30', '2026-12-03 20:26:30');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `avatar` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `recovery_code` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `savings_target` decimal(15,2) DEFAULT '1000000.00',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `avatar`, `password`, `recovery_code`, `savings_target`, `created_at`, `updated_at`) VALUES
(1, 'Pengguna Demo', 'democatatankeuangan@gmail.com', NULL, '$2y$10$Sz/xYE7wUnY.g/AzhG7wEuWjl4QmwtoPNSev8iy.onZZDGEtj3anS', NULL, 2500000.00, '2026-10-23 23:05:11', '2026-12-03 20:38:14');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `accounts`
--
ALTER TABLE `accounts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_acc_user` (`user_id`);

--
-- Indexes for table `budgets`
--
ALTER TABLE `budgets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_user_cat_month` (`user_id`,`category_id`,`month`),
  ADD KEY `fk_budget_cat` (`category_id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cat_user` (`user_id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_user_setting` (`user_id`,`setting_key`);

--
-- Indexes for table `transactions`
--
ALTER TABLE `transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tx_user_date` (`user_id`,`date`),
  ADD KEY `idx_tx_user_type` (`user_id`,`type`),
  ADD KEY `fk_tx_cat` (`category_id`),
  ADD KEY `fk_tx_acc` (`account_id`),
  ADD KEY `fk_tx_to_acc` (`to_account_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `accounts`
--
ALTER TABLE `accounts`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `budgets`
--
ALTER TABLE `budgets`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `transactions`
--
ALTER TABLE `transactions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `accounts`
--
ALTER TABLE `accounts`
  ADD CONSTRAINT `fk_acc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `budgets`
--
ALTER TABLE `budgets`
  ADD CONSTRAINT `fk_budget_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_budget_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `categories`
--
ALTER TABLE `categories`
  ADD CONSTRAINT `fk_cat_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `settings`
--
ALTER TABLE `settings`
  ADD CONSTRAINT `fk_setting_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `transactions`
--
ALTER TABLE `transactions`
  ADD CONSTRAINT `fk_tx_acc` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_tx_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_tx_to_acc` FOREIGN KEY (`to_account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_tx_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

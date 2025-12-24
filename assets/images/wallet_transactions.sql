-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 22, 2025 at 09:04 PM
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
-- Database: `ecom`
--

-- --------------------------------------------------------

--
-- Table structure for table `wallet_transactions`
--

CREATE TABLE `wallet_transactions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` enum('deposit','withdraw') NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `transaction_id` varchar(100) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `wallet_transactions`
--

INSERT INTO `wallet_transactions` (`id`, `user_id`, `type`, `amount`, `transaction_id`, `created_at`) VALUES
(10, 9, '', 0.40, 'dp_69499a15a7ad0', '2025-12-23 00:20:53'),
(11, 9, '', 0.40, 'dp_69499a84cbc76', '2025-12-23 00:22:44'),
(12, 9, '', 0.40, 'dp_69499a9d7b71c', '2025-12-23 00:23:09'),
(13, 9, '', 0.40, 'dp_69499aa55e28e', '2025-12-23 00:23:17'),
(14, 9, '', 0.40, 'dp_69499aa9282bb', '2025-12-23 00:23:21'),
(15, 9, '', 0.40, 'dp_69499aab1477b', '2025-12-23 00:23:23'),
(16, 9, '', 0.40, 'dp_69499aacaa14d', '2025-12-23 00:23:24'),
(17, 9, '', 0.40, 'dp_69499aaf1aea3', '2025-12-23 00:23:27'),
(18, 9, '', 0.40, 'dp_69499ae3e461e', '2025-12-23 00:24:19'),
(19, 9, '', 0.40, 'dp_69499ae65ea2b', '2025-12-23 00:24:22'),
(20, 9, '', 0.40, 'dp_69499ae917ab1', '2025-12-23 00:24:25'),
(21, 9, '', 0.40, 'dp_69499aeb87380', '2025-12-23 00:24:27'),
(22, 9, '', 0.40, 'dp_69499aedd3a4e', '2025-12-23 00:24:29'),
(23, 9, '', 0.40, 'dp_69499c9446638', '2025-12-23 00:31:32'),
(24, 9, '', 803.56, 'dp_69499e7247c6b', '2025-12-23 00:39:30'),
(25, 9, '', 883.92, 'dp_69499e89bfdd0', '2025-12-23 00:39:53'),
(26, 9, '', 972.31, 'dp_69499ecdbca53', '2025-12-23 00:41:01'),
(27, 9, '', 1069.54, 'dp_69499ed5286d1', '2025-12-23 00:41:09'),
(28, 9, '', 1176.49, 'dp_69499ed902d42', '2025-12-23 00:41:13'),
(29, 9, '', 1294.14, 'dp_69499fdac2b3c', '2025-12-23 00:45:30'),
(30, 9, '', 1423.56, 'dp_6949a0117fd38', '2025-12-23 00:46:25'),
(31, 9, '', 1565.91, 'dp_6949a0195d0c6', '2025-12-23 00:46:33'),
(32, 9, '', 1722.50, 'dp_6949a01dbd6e5', '2025-12-23 00:46:37'),
(33, 9, '', 1894.75, 'dp_6949a0ac16018', '2025-12-23 00:49:00'),
(34, 12, 'deposit', 4000.00, '12345678987', '2025-12-23 00:51:02'),
(35, 12, '', 400.00, 'dp_6949a12db4f5e', '2025-12-23 00:51:09'),
(36, 12, 'deposit', 30.00, '1234560987654', '2025-12-23 00:59:32');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `wallet_transactions`
--
ALTER TABLE `wallet_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `wallet_transactions`
--
ALTER TABLE `wallet_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `wallet_transactions`
--
ALTER TABLE `wallet_transactions`
  ADD CONSTRAINT `wallet_transactions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

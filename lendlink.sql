-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 08, 2026 at 08:39 PM
-- Server version: 10.11.16-MariaDB
-- PHP Version: 8.3.36

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `lendlink`
--

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `id` int(11) NOT NULL,
  `booking_id` varchar(50) NOT NULL,
  `request_id` varchar(50) DEFAULT NULL,
  `product_id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `customer_name` varchar(255) NOT NULL,
  `customer_email` varchar(255) NOT NULL,
  `customer_phone` varchar(50) NOT NULL,
  `owner_id` int(11) NOT NULL,
  `owner_name` varchar(255) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `price_per_day` decimal(10,2) NOT NULL,
  `total_price` decimal(10,2) NOT NULL,
  `duration_value` int(11) NOT NULL,
  `duration_unit` varchar(10) NOT NULL,
  `duration_text` varchar(50) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'active',
  `start_date` datetime NOT NULL,
  `end_date` datetime NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`id`, `booking_id`, `request_id`, `product_id`, `customer_id`, `customer_name`, `customer_email`, `customer_phone`, `owner_id`, `owner_name`, `product_name`, `price_per_day`, `total_price`, `duration_value`, `duration_unit`, `duration_text`, `status`, `start_date`, `end_date`, `created_at`) VALUES
(2, 'BK-D5165E307E', '6', 7, 15, 'David Nzasengamungu', 'dnzasengamungu@gmail.com', '0798612330', 14, 'Nzasengamungu David', 'test', 50000.00, 4500000.00, 9, 'days', '9 day(s)', 'active', '2026-12-08 19:56:50', '2026-12-17 19:56:50', '2026-12-08 20:56:50');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `customer_name` varchar(255) DEFAULT NULL,
  `customer_phone` varchar(50) DEFAULT NULL,
  `customer_email` varchar(100) DEFAULT NULL,
  `owner_id` int(11) DEFAULT NULL,
  `owner_name` varchar(255) DEFAULT NULL,
  `message_text` text DEFAULT NULL,
  `reply_to_id` int(11) DEFAULT NULL,
  `attachments` text DEFAULT NULL,
  `status` varchar(20) DEFAULT 'sent',
  `sent_time` datetime DEFAULT current_timestamp(),
  `delivered_time` datetime DEFAULT NULL,
  `sender` varchar(20) DEFAULT 'customer',
  `attachment_path` varchar(255) DEFAULT NULL,
  `attachment_type` varchar(50) DEFAULT NULL,
  `attachment_name` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `product_id`, `customer_id`, `customer_name`, `customer_phone`, `customer_email`, `owner_id`, `owner_name`, `message_text`, `reply_to_id`, `attachments`, `status`, `sent_time`, `delivered_time`, `sender`, `attachment_path`, `attachment_type`, `attachment_name`) VALUES
(4, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'New Rental Request: REQ-492E9A238B\nProduct: test\nQuantity: 10\nDuration: 1 week(s)\nTotal: 300,000 FRw\nMessage: okay then I ll procced with with payment', NULL, NULL, 'delivered', '2026-12-08 19:21:15', '2026-12-08 20:01:16', 'customer', NULL, NULL, NULL),
(5, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'New Rental Request: REQ-6395FD9DF2\nProduct: test\nQuantity: 19\nDuration: 8 day(s)\nTotal: 7,600,000 FRw\nMessage: test second same product differe package', NULL, NULL, 'delivered', '2026-12-08 19:47:08', '2026-12-08 20:01:16', 'customer', NULL, NULL, NULL),
(6, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'okay I wll try', 4, NULL, 'delivered', '2026-12-08 20:25:57', '2026-12-08 20:52:56', 'owner', '', '', ''),
(7, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'I think this will help you', 5, NULL, 'delivered', '2026-12-08 20:26:20', '2026-12-08 20:52:56', 'owner', '', '', ''),
(8, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'Resend it again', NULL, NULL, 'delivered', '2026-12-08 20:38:30', '2026-12-08 20:52:56', 'owner', NULL, NULL, NULL),
(9, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'okay You gonna see it again 👌👍', 8, NULL, 'delivered', '2026-12-08 20:53:20', '2026-12-08 20:54:53', 'customer', '', '', ''),
(10, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'i see deal is done', 7, NULL, 'delivered', '2026-12-08 20:54:06', '2026-12-08 20:54:53', 'customer', '', '', ''),
(11, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'okay', 10, NULL, 'sent', '2026-12-08 20:55:04', NULL, 'owner', '', '', ''),
(12, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'yyeye', 11, NULL, 'sent', '2026-12-08 20:55:11', NULL, 'owner', '', '', ''),
(13, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'New Rental Request: REQ-6A9AB7D0DF\nProduct: test\nQuantity: 10\nDuration: 9 day(s)\nTotal: 4,500,000 FRw\nMessage: heye', NULL, NULL, 'sent', '2026-12-08 20:56:08', NULL, 'customer', NULL, NULL, NULL),
(14, 7, 15, 'David Nzasengamungu', NULL, NULL, 14, 'Nzasengamungu David', 'Now we\'d deal', NULL, NULL, 'sent', '2026-12-08 20:56:50', NULL, 'owner', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `product_id` varchar(50) NOT NULL,
  `owner` varchar(100) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `price_hour` decimal(10,2) DEFAULT NULL,
  `price_week` decimal(10,2) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `location` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `image` varchar(255) DEFAULT NULL,
  `images` text DEFAULT NULL,
  `status` varchar(20) DEFAULT 'available',
  `rented_from` datetime DEFAULT NULL,
  `rented_to` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `product_id`, `owner`, `product_name`, `price`, `price_hour`, `price_week`, `details`, `location`, `quantity`, `created_at`, `image`, `images`, `status`, `rented_from`, `rented_to`) VALUES
(7, 'PRD-703766', 'Nzasengamungu David', 'test', 50000.00, 1000.00, 30000.00, 'test to see how they are', 'kigali', 100, '2026-12-08 14:09:12', 'uploads/products/1796738988_DN-Group Logo.png', '[\"uploads\\/products\\/1796738988_DN-Group Logo.png\",\"uploads\\/products\\/1796738952_6b180f8814b40_bbb.png\",\"uploads\\/products\\/1796739249_6b1810b186580_DN-GroupLogoMult-colors.png\",\"uploads\\/products\\/1796739268_6b1810c411bfd_I_mconfident.png\",\"uploads\\/products\\/1796739268_6b1810c413f3f_TheGodwhodid.png\"]', 'rented', '2026-12-08 19:56:50', '2026-12-17 19:56:50');

-- --------------------------------------------------------

--
-- Table structure for table `rental_requests`
--

CREATE TABLE `rental_requests` (
  `id` int(11) NOT NULL,
  `request_id` varchar(50) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `fullname` varchar(255) NOT NULL,
  `phone` varchar(50) NOT NULL,
  `email` varchar(255) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `message` text DEFAULT NULL,
  `status` varchar(20) DEFAULT 'pending',
  `product_id` int(11) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `requested_quantity` int(11) DEFAULT 1,
  `price_per_day` decimal(10,2) DEFAULT NULL,
  `total_price` decimal(10,2) DEFAULT NULL,
  `duration_value` int(11) DEFAULT NULL,
  `duration_unit` varchar(10) DEFAULT NULL,
  `duration_text` varchar(50) DEFAULT NULL,
  `request_date` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rental_requests`
--

INSERT INTO `rental_requests` (`id`, `request_id`, `owner`, `fullname`, `phone`, `email`, `product_name`, `price`, `message`, `status`, `product_id`, `customer_id`, `requested_quantity`, `price_per_day`, `total_price`, `duration_value`, `duration_unit`, `duration_text`, `request_date`, `created_at`) VALUES
(6, 'REQ-6A9AB7D0DF', 'Nzasengamungu David', 'David Nzasengamungu', '0798612330', 'dnzasengamungu@gmail.com', 'test', 0.00, 'heye', 'approved', 7, 15, 10, 50000.00, 4500000.00, 9, 'days', '9 day(s)', '2026-12-08 20:56:08', '2026-12-08 18:56:08');

-- --------------------------------------------------------

--
-- Table structure for table `request_status`
--

CREATE TABLE `request_status` (
  `id` int(11) NOT NULL,
  `request_id` varchar(50) DEFAULT NULL,
  `booking_id` varchar(50) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `owner_id` int(11) DEFAULT NULL,
  `action` varchar(20) NOT NULL,
  `old_status` varchar(20) DEFAULT NULL,
  `new_status` varchar(20) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `request_status`
--

INSERT INTO `request_status` (`id`, `request_id`, `booking_id`, `product_id`, `customer_id`, `owner_id`, `action`, `old_status`, `new_status`, `notes`, `created_at`) VALUES
(2, '5', NULL, 7, 15, 14, 'reject', 'pending', 'rejected', 'Request rejected by owner', '2026-12-08 20:38:30'),
(3, '6', 'BK-D5165E307E', 7, 15, 14, 'approve', 'pending', 'approved', 'Request approved by owner', '2026-12-08 20:56:50');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `fullname` varchar(150) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `email` varchar(150) NOT NULL,
  `location` varchar(150) NOT NULL,
  `id_number` varchar(50) DEFAULT NULL,
  `status` enum('owner','customer') NOT NULL,
  `password` varchar(255) NOT NULL,
  `otp_code` varchar(10) DEFAULT NULL,
  `otp_expiry` datetime DEFAULT NULL,
  `is_verified` tinyint(4) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `profile_picture` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `fullname`, `phone`, `email`, `location`, `id_number`, `status`, `password`, `otp_code`, `otp_expiry`, `is_verified`, `created_at`, `profile_picture`) VALUES
(14, 'Nzasengamungu David', '0798393592', 'nzasengamungudavid@gmail.com', 'Main hole ', '', 'owner', '$2y$10$7Vf0H9gE1T14MygEt7kF6Ou9yH0TCAhDeylY1vx4f8ER79mEDve6C', NULL, NULL, 1, '2026-12-08 12:37:45', 'uploads/profiles/1796737007_m.png'),
(15, 'David Nzasengamungu', '0798612330', 'dnzasengamungu@gmail.com', 'kayonza', '', 'customer', '$2y$10$rfdn5aLY0czj./MxDChT0uiKW67Iws8CT9LC/8AauJzEBhvbFfRzm', NULL, NULL, 1, '2026-12-08 14:47:11', 'uploads/profiles/1796748339_WhatsApp Image 2026-07-10 at 11.47.05 (1).jpeg');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `booking_id` (`booking_id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `product_id` (`product_id`);

--
-- Indexes for table `rental_requests`
--
ALTER TABLE `rental_requests`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `request_status`
--
ALTER TABLE `request_status`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `rental_requests`
--
ALTER TABLE `rental_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `request_status`
--
ALTER TABLE `request_status`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

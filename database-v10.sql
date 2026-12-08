CREATE DATABASE IF NOT EXISTS rental_billing_v3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rental_billing_v3;

CREATE TABLE `customers` (
  `customer_id` int PRIMARY KEY AUTO_INCREMENT,
  `customer_name` varchar(100) NOT NULL,
  `phone_number` varchar(20),
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `membership_tiers` (
  `tier_id` int PRIMARY KEY AUTO_INCREMENT,
  `tier_code` varchar(20) UNIQUE NOT NULL,
  `tier_name` varchar(50) UNIQUE NOT NULL,
  `min_total_hours` int NOT NULL DEFAULT 0,
  `discount_percent` decimal(5,2) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `members` (
  `member_id` int PRIMARY KEY AUTO_INCREMENT,
  `customer_id` int UNIQUE NOT NULL,
  `tier_id` int NOT NULL,
  `is_active` boolean NOT NULL DEFAULT true,
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `playstations` (
  `ps_id` int PRIMARY KEY AUTO_INCREMENT,
  `ps_name` varchar(50) UNIQUE NOT NULL,
  `ps_type` varchar(50) NOT NULL,
  `hourly_rate` decimal(12,2) NOT NULL,
  `status` ENUM ('available', 'maintenance') NOT NULL DEFAULT 'available',
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `rentals` (
  `rental_id` int PRIMARY KEY AUTO_INCREMENT,
  `customer_id` int NOT NULL,
  `ps_id` int NOT NULL,
  `membership_tier_id` int,
  `start_time` datetime NOT NULL,
  `end_time` datetime,
  `planned_hours` decimal(6,2) NOT NULL,
  `base_rental_fee` decimal(12,2) NOT NULL DEFAULT 0,
  `discount_percent` decimal(5,2) NOT NULL DEFAULT 0,
  `discount_amount` decimal(12,2) NOT NULL DEFAULT 0,
  `rental_fee` decimal(12,2) NOT NULL DEFAULT 0,
  `snack_total` decimal(12,2) NOT NULL DEFAULT 0,
  `total_billing` decimal(12,2) NOT NULL DEFAULT 0,
  `rental_status` ENUM ('active', 'finished', 'cancelled') NOT NULL DEFAULT 'active',
  `note` text,
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `products` (
  `product_id` int PRIMARY KEY AUTO_INCREMENT,
  `product_name` varchar(100) UNIQUE NOT NULL,
  `price` decimal(12,2) NOT NULL,
  `stock` int NOT NULL DEFAULT 0,
  `is_active` boolean NOT NULL DEFAULT true,
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `rental_snacks` (
  `rental_snack_id` int PRIMARY KEY AUTO_INCREMENT,
  `rental_id` int NOT NULL,
  `product_id` int NOT NULL,
  `quantity` int NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `payments` (
  `payment_id` int PRIMARY KEY AUTO_INCREMENT,
  `rental_id` int NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `payment_type` ENUM ('down_payment', 'settlement', 'snack', 'other') NOT NULL,
  `paid_at` datetime DEFAULT (CURRENT_TIMESTAMP),
  `note` text
);

CREATE TABLE `users` (
  `user_id` int PRIMARY KEY AUTO_INCREMENT,
  `username` varchar(50) UNIQUE NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` ENUM ('owner', 'cashier') NOT NULL DEFAULT 'cashier',
  `is_active` boolean NOT NULL DEFAULT true,
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `expenses` (
  `expense_id` int PRIMARY KEY AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `expense_name` varchar(100) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `expense_date` datetime NOT NULL,
  `note` text,
  `created_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE TABLE `business_settings` (
  `setting_id` int PRIMARY KEY AUTO_INCREMENT,
  `setting_name` varchar(100) UNIQUE NOT NULL,
  `setting_value` text NOT NULL,
  `description` varchar(255),
  `updated_at` datetime DEFAULT (CURRENT_TIMESTAMP)
);

CREATE INDEX `rentals_index_0` ON `rentals` (`customer_id`, `rental_status`);

CREATE INDEX `rentals_index_1` ON `rentals` (`ps_id`, `start_time`, `rental_status`);

-- v10 (BR11): satu PS tidak boleh memiliki dua rental dengan start_time yang sama.
CREATE UNIQUE INDEX `rentals_ps_start_unique` ON `rentals` (`ps_id`, `start_time`);

CREATE UNIQUE INDEX `rental_snacks_index_2` ON `rental_snacks` (`rental_id`, `product_id`);

ALTER TABLE `members` ADD FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`);

ALTER TABLE `members` ADD FOREIGN KEY (`tier_id`) REFERENCES `membership_tiers` (`tier_id`);

ALTER TABLE `rentals` ADD FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`);

ALTER TABLE `rentals` ADD FOREIGN KEY (`ps_id`) REFERENCES `playstations` (`ps_id`);

ALTER TABLE `rentals` ADD FOREIGN KEY (`membership_tier_id`) REFERENCES `membership_tiers` (`tier_id`);

ALTER TABLE `rental_snacks` ADD FOREIGN KEY (`rental_id`) REFERENCES `rentals` (`rental_id`);

ALTER TABLE `rental_snacks` ADD FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`);

ALTER TABLE `payments` ADD FOREIGN KEY (`rental_id`) REFERENCES `rentals` (`rental_id`);

ALTER TABLE `expenses` ADD FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`);

-- =====================================================================
-- v10: DATA AWAL (sesuai Laporan I, Tahap III 3NF dan contoh data UNF)
-- =====================================================================

-- Tier member sesuai laporan: BRZ 5% (0 jam), SLV 10% (10 jam), GLD 15% (30 jam)
INSERT INTO `membership_tiers` (`tier_id`, `tier_code`, `tier_name`, `min_total_hours`, `discount_percent`) VALUES
  (1, 'BRZ', 'Bronze', 0, 5.00),
  (2, 'SLV', 'Silver', 10, 10.00),
  (3, 'GLD', 'Gold', 30, 15.00);

-- 12 pengaturan usaha sesuai contoh BUSINESS_SETTINGS di laporan,
-- ditambah initial_capital yang dipakai laporan keuangan aplikasi.
INSERT INTO `business_settings` (`setting_name`, `setting_value`, `description`) VALUES
  ('business_name', 'Rentalin', 'Nama usaha'),
  ('business_address', 'Jl. Pendidikan No. 12, Singaraja', 'Alamat usaha'),
  ('business_phone', '0362-123456', 'Nomor telepon usaha'),
  ('opening_time', '09:00', 'Jam buka'),
  ('closing_time', '23:00', 'Jam tutup'),
  ('currency', 'IDR', 'Mata uang'),
  ('default_hourly_rate', '5000', 'Tarif per jam default (Rp)'),
  ('late_fee_per_hour', '3000', 'Denda keterlambatan per jam (Rp)'),
  ('tax_percent', '0', 'Persentase pajak'),
  ('receipt_footer', 'Terima kasih telah berkunjung', 'Teks bawah struk'),
  ('membership_enabled', 'true', 'Sistem membership aktif'),
  ('snack_sales_enabled', 'true', 'Penjualan snack aktif'),
  ('initial_capital', '1500000', 'Modal awal usaha (Rp), dipakai laporan keuangan');

-- Pengguna awal: owner dan kasir (kasir_andi sesuai contoh USERS di laporan).
-- Password berupa hash password_hash(); kata sandi uji tercatat di README-v10.md.
INSERT INTO `users` (`user_id`, `username`, `password`, `full_name`, `role`, `is_active`) VALUES
  (1, 'owner', '$2y$10$IW9Z8LZDg46G6IOkgrXznuDhgIOM2WZ2jrEL7IoZV2Pno/gt7KQFm', 'Owner Rentalin', 'owner', 1),
  (2, 'kasir_andi', '$2y$10$dH0RsKEObfIiPssyO9wXMuewyFClUL.2CAs1KLLbnIwwkFmBy9R0i', 'Andi Wirawan', 'cashier', 1),
  (3, 'test123', '$2y$10$3O/tK0obfwwOIWSnCBEHM.6Km/3Y/UzXPJinwfMVJV.cFE55JQSuC', 'Kasir Test', 'cashier', 1);

-- Unit dan produk yang tercantum di contoh data laporan (stok awal 50 = asumsi).
INSERT INTO `playstations` (`ps_name`, `ps_type`, `hourly_rate`, `status`) VALUES
  ('PS-05', 'PS5 VIP', 10000, 'available');

INSERT INTO `products` (`product_id`, `product_name`, `price`, `stock`) VALUES
  (1, 'Popcorn', 10000, 50),
  (4, 'Es Teh', 6000, 50),
  (6, 'Keripik', 9000, 50);

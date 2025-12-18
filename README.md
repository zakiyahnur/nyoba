# Sistem Informasi Laporan Keamanan Kampus

Sistem web untuk melaporkan dan mengelola insiden keamanan di lingkungan kampus.

## Fitur Utama

### Untuk Mahasiswa
- ✅ Registrasi dan login
- ✅ Buat laporan keamanan
- ✅ Lihat status laporan
- ✅ Edit laporan sendiri
- ✅ Notifikasi status laporan

### Untuk Admin
- ✅ Kelola semua laporan
- ✅ Kelola kategori laporan
- ✅ Update status laporan
- ✅ Analitik dan statistik
- ✅ Export laporan ke CSV
- ✅ Rekomendasi keamanan

## Teknologi

### Backend
- PHP Native (OOP)
- MySQL/MariaDB
- PDO Database Connection

### Frontend
- Bootstrap 5
- Chart.js

### Lainnya
- Google Maps API
- Web Push Notifications
- Composer untuk dependency management

## Instalasi

### 1. Requirements
- PHP 7.4 atau lebih baru
- MySQL/MariaDB
- Composer
- Web server (Apache/Nginx)

### 2. Setup Database

```sql
CREATE DATABASE keamanan_kampus;
USE keamanan_kampus;

-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 16, 2025 at 11:26 AM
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
-- Database: `keamanan_kampus`
--

-- --------------------------------------------------------

--
-- Table structure for table `kategori`
--

CREATE TABLE `kategori` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kategori`
--

INSERT INTO `kategori` (`id`, `name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'Pencurian', 'Laporan mengenai pencurian properti kampus', '2025-11-28 15:58:52', '2025-11-28 15:58:52'),
(2, 'Penganiayaan', 'Laporan mengenai penganiayaan fisik', '2025-11-28 15:58:52', '2025-11-28 15:58:52'),
(3, 'Vandalisme', 'Kerusakan fasilitas dan properti kampus', '2025-11-28 15:58:52', '2025-11-28 15:58:52'),
(4, 'Kendaraan', 'Masalah keamanan terkait kendaraan', '2025-11-28 15:58:52', '2025-11-28 15:58:52'),
(5, 'Cyber Security', 'Keamanan digital dan siber', '2025-11-28 15:58:52', '2025-12-12 06:20:26'),
(6, 'Lainnya', 'Jenis laporan keamanan lainnya', '2025-11-28 15:58:52', '2025-11-28 15:58:52');

-- --------------------------------------------------------

--
-- Table structure for table `laporan`
--

CREATE TABLE `laporan` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `kategori_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `location_address` text NOT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `status` enum('pending','processed','resolved') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `laporan`
--

INSERT INTO `laporan` (`id`, `user_id`, `kategori_id`, `title`, `description`, `location_address`, `latitude`, `longitude`, `status`, `created_at`, `updated_at`) VALUES
(17, 10, 1, 'ddddddddddddddddddddddd', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'Gedung A', -6.36000000, 106.83000000, 'processed', '2025-12-14 06:10:38', '2025-12-16 08:23:32'),
(18, 10, 4, 'Pemberitahuan', 'saya kehilangan kunci motor di sekitaran ubp karawang, ciri-cirinya kunci motor ada gantungan huruf M bewarna pink', 'universitas buana perjuangan karawang', -6.36000000, 106.83000000, 'resolved', '2025-12-14 09:33:03', '2025-12-16 08:23:32'),
(19, 10, 4, 'pemberitahuan', 'saya kehilangan kunci motor di sekiratan parkiran ubp karawang', 'parkiran', -6.36000000, 106.83000000, 'processed', '2025-12-15 17:27:07', '2025-12-16 08:23:32'),
(20, 10, 4, 'Testing Peta Static', 'kunci motor saya hilang', 'Universitas Buana Perjuangan Karawang', NULL, NULL, 'pending', '2025-12-16 08:50:15', '2025-12-16 08:50:15');

-- --------------------------------------------------------

--
-- Table structure for table `notifikasi`
--

CREATE TABLE `notifikasi` (
  `id` int(11) NOT NULL,
  `laporan_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','warning','danger') DEFAULT 'info',
  `status` enum('unread','read') DEFAULT 'unread',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifikasi`
--

INSERT INTO `notifikasi` (`id`, `laporan_id`, `user_id`, `title`, `message`, `type`, `status`, `created_at`) VALUES
(16, NULL, 9, 'Laporan Baru Diterima', 'Laporan &#039;PEMBERITAHUAN&#039; telah dibuat oleh caca', 'info', 'read', '2025-12-14 06:10:38'),
(17, NULL, 9, 'Laporan Baru Diterima', 'Laporan &#039;Pemberitahuan&#039; telah dibuat oleh caca', 'info', 'read', '2025-12-14 09:33:03'),
(18, NULL, 9, 'Laporan Baru Diterima', 'Laporan &#039;pemberitahuan&#039; telah dibuat oleh caca', 'info', 'unread', '2025-12-15 17:27:07'),
(19, NULL, 9, 'Insiden di Area Kampus', 'Terdapat insiden baru di area kampus pada lokasi: Universitas Buana Perjuangan Karawang', 'warning', 'unread', '2025-12-16 08:50:17');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','mahasiswa') DEFAULT 'mahasiswa',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `created_at`, `updated_at`) VALUES
(9, 'lala', 'admin@kampus.com', '$2y$10$B0.o0gu4F9rikAPvTEq5sO0Cy/sXsHz0vZBuIWvPYSBjdz1wxiIOS', 'admin', '2025-12-02 07:18:50', '2025-12-02 07:19:02'),
(10, 'caca', 'caca@kampus.com', '$2y$10$E63VJ12xNp4xepR5FTXGK.5VchSIejPGrxxqvgolymlcdqCu9wdzi', 'mahasiswa', '2025-12-02 09:52:39', '2025-12-02 09:52:39'),
(11, 'Jesen', 'jesenagustian6@gmail.com', '$2y$10$uCtoYewNW3cO4VnIpvT6UOqy7LpCrA57rW.bzOxXorqQ2s2I6xHYK', 'mahasiswa', '2025-12-12 06:56:48', '2025-12-12 06:56:48'),
(12, 'cici', 'melanigumilar2006@gmail.com', '$2y$10$ji1hruSsnMVTbDQiWrR9EOGW3bX1WcPk/zLiUtTWQCYMBlgJfGG6K', 'mahasiswa', '2025-12-12 16:49:53', '2025-12-12 16:49:53');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `laporan`
--
ALTER TABLE `laporan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `category_id` (`kategori_id`);

--
-- Indexes for table `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `laporan_id` (`laporan_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);


ALTER TABLE `kategori`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;


ALTER TABLE `laporan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;


ALTER TABLE `notifikasi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;


ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;


ALTER TABLE `laporan`
  ADD CONSTRAINT `laporan_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `laporan_ibfk_2` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON DELETE SET NULL;


ALTER TABLE `notifikasi`
  ADD CONSTRAINT `notifikasi_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

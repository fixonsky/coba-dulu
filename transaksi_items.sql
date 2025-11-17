-- phpMyAdmin SQL Dump
-- version 4.9.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: May 28, 2025 at 09:44 AM
-- Server version: 8.0.17
-- PHP Version: 7.3.10

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `daftar_akun`
--

-- --------------------------------------------------------

--
-- Table structure for table `transaksi_items`
--

CREATE TABLE `transaksi_items` (
  `id_item` int(11) NOT NULL,
  `id_transaksi` int(11) NOT NULL,
  `id_produk` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `harga_satuan` decimal(12,2) NOT NULL,
  `subtotal` decimal(10,2) DEFAULT NULL,
  `tanggal_peminjaman` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `transaksi_items`
--

INSERT INTO `transaksi_items` (`id_item`, `id_transaksi`, `id_produk`, `quantity`, `harga_satuan`, `subtotal`, `tanggal_peminjaman`) VALUES
(4, 1, 164, 1, '40000.00', NULL, '2025-06-09,2025-06-10,2025-06-11,2025-06-12,2025-06-13'),
(5, 2, 159, 1, '3000.00', NULL, '2025-06-01,2025-06-02,2025-06-03'),
(6, 2, 158, 1, '400.00', NULL, '2025-06-11,2025-06-12,2025-06-13,2025-06-14'),
(7, 3, 125, 1, '400.00', NULL, '2025-05-28,2025-05-29,2025-05-30,2025-05-31'),
(8, 3, 163, 1, '3000.00', NULL, '2025-06-01,2025-06-02,2025-06-03'),
(9, 4, 133, 1, '222.00', NULL, ''),
(10, 4, 134, 1, '3.00', NULL, ''),
(11, 5, 134, 1, '3.00', NULL, ''),
(12, 5, 159, 1, '3000.00', NULL, ''),
(13, 6, 159, 1, '3000.00', NULL, ''),
(14, 6, 134, 1, '3.00', NULL, ''),
(15, 7, 134, 1, '3.00', NULL, '2025-05-29,2025-05-30,2025-05-31'),
(16, 8, 134, 1, '3.00', NULL, ''),
(17, 9, 164, 2, '40000.00', NULL, '2025-06-02,2025-06-03,2025-06-04,2025-06-05,2025-06-06'),
(18, 10, 158, 1, '400.00', NULL, '2025-06-02,2025-06-03,2025-06-04,2025-06-05'),
(19, 11, 163, 2, '3000.00', NULL, ''),
(20, 12, 163, 3, '3000.00', '9000.00', '');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `transaksi_items`
--
ALTER TABLE `transaksi_items`
  ADD PRIMARY KEY (`id_item`),
  ADD KEY `id_transaksi` (`id_transaksi`),
  ADD KEY `id_produk` (`id_produk`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `transaksi_items`
--
ALTER TABLE `transaksi_items`
  MODIFY `id_item` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `transaksi_items`
--
ALTER TABLE `transaksi_items`
  ADD CONSTRAINT `transaksi_items_ibfk_1` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`),
  ADD CONSTRAINT `transaksi_items_ibfk_2` FOREIGN KEY (`id_produk`) REFERENCES `form_katalog` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

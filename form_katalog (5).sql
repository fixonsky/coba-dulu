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
-- Table structure for table `form_katalog`
--

CREATE TABLE `form_katalog` (
  `id` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `judul_post` varchar(255) DEFAULT NULL,
  `kategori` varchar(50) DEFAULT NULL,
  `series` varchar(50) DEFAULT NULL,
  `karakter` varchar(50) DEFAULT NULL,
  `ukuran` varchar(5) DEFAULT NULL,
  `muat_sampai` varchar(5) DEFAULT NULL,
  `gender` varchar(10) DEFAULT NULL,
  `harga_sewa` decimal(10,2) DEFAULT NULL,
  `jumlah_hari` int(11) DEFAULT NULL,
  `deskripsi` text,
  `kebijakan_penyewaan` text,
  `keterangan` enum('aktif','nonAktif') DEFAULT NULL,
  `foto_kostum` varchar(255) DEFAULT NULL,
  `stok` int(11) DEFAULT '1',
  `status` enum('draft','published') DEFAULT 'draft'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `form_katalog`
--

INSERT INTO `form_katalog` (`id`, `id_user`, `judul_post`, `kategori`, `series`, `karakter`, `ukuran`, `muat_sampai`, `gender`, `harga_sewa`, `jumlah_hari`, `deskripsi`, `kebijakan_penyewaan`, `keterangan`, `foto_kostum`, `stok`, `status`) VALUES
(124, 41, 'ateez', 'Adat Daerah', 'sumatera-utara', NULL, 'XL', 'XXL', 'Laki-laki', '3000.00', 4, 'sdfdsdf', 'sdasdsa', 'nonAktif', '1741801708_download_(16).jpeg', 1, 'published'),
(125, 41, 'kara', 'Cosplay', 'demon-slayer', 'tanjiro-kamado', 'S', 'M', 'Laki-laki', '400.00', 4, 'dfdf', 'dfdfd', 'nonAktif', '1741802353_Hamada_Asahi_pict_(^o^).jpeg', 1, 'published'),
(127, 42, 'jopping', 'Adat Daerah', 'sumatera-utara', NULL, 'M', 'L', 'Perempuan', '3444.00', 4, 'jopping', 'jopping', 'nonAktif', '1742041061_download_(14).jpg', 1, 'published'),
(128, 42, 'tolong', 'Adat Daerah', 'sumatera-utara', NULL, 'S', 'L', 'Laki-laki', '3000.00', 9, 'kkkkk', 'kkkkkkkkk', NULL, '1742209772_download_(13).jpg,1742209772_download_(14).jpeg,1742209772_download_(15).jpeg', 2, ''),
(132, 41, 'daniel', 'Cosplay', 'demon-slayer', 'nezuko-kamado', 'S', 'L', 'Laki-laki', '3000.00', 4, 'fidd', 'fsss', 'nonAktif', '1742214226_download_(16).jpg', 1, 'published'),
(133, 41, 'dalam nama Yesus', 'Adat Daerah', 'kalimantan-barat', NULL, 'M', 'L', 'Unisex', '222.00', 2, 'gggggggg', 'ggggggg', NULL, '1742214263_download_(15).jpg,1742214263_download_(16).jpg', 1, 'published'),
(134, 41, 'bsa ni', 'Adat Daerah', 'kalimantan-barat', NULL, 'S', 'M', 'Laki-laki', '3.00', 3, '3', '3', 'nonAktif', '1742214329_download_(17).jpg', 3, 'published'),
(135, 42, 'over', 'Adat Daerah', 'sumatera-utara', NULL, 'XL', 'XXL', 'Laki-laki', '3000.00', 3, 's', 's', '', '1742214637_download_(18).jpg', 6, ''),
(136, 42, 'lieave', 'Cosplay', 'genshin-impact', 'zhongli', 'S', 'M', 'Laki-laki', '30.00', 3, 'g', 'g', '', '1742215605_download_(15).jpg', 1, ''),
(143, 42, 'anak sekecil ituuuu', 'Adat Daerah', 'kalimantan-barat', NULL, 'M', 'L', 'Perempuan', '400000.00', 3, 'hmmmmm', 'aoklah tuuuu', NULL, '1743957076_download_(25).jpg,1743957076_download_(23).jpg,1743957076_download_(24).jpg', 6, ''),
(144, 42, 'jauhhhhhhhhh', 'Cosplay', 'attack-on-titan', 'mikasa-ackerman', 'M', 'L', 'Laki-laki', '4222.00', 2, 'kaaaaaaaaaaaa', 'allllllllllllllllll', 'nonAktif', '1743957259_download_(25).jpg', 0, 'published'),
(145, 42, 'velocity', 'Adat Daerah', 'kalimantan-barat', NULL, 'S', 'L', 'Laki-laki', '10.00', 2, 'ggggggggggggggggggggg', 'gggggggggggggggggggg', 'nonAktif', '1743958180_download_(27).jpg', 1, 'published'),
(146, 42, 'mcr', 'Cosplay', 'attack-on-titan', 'mikasa-ackerman', 'S', 'M', 'Laki-laki', '20000.00', 1, 'agggggg', 'gaaaaaaaaa', NULL, '1745229110_download_(30).jpg', 1, 'published'),
(147, 42, 'green day', 'Adat Daerah', 'kalimantan-barat', NULL, 'S', 'XL', 'Laki-laki', '40000.00', 3, 'tttttttttttt', 'aaaaaaaaa', 'aktif', '1745229272_download_(31).jpg', 5, 'published'),
(148, 42, 'anymore', 'Cosplay', 'genshin-impact', 'keqing', 'S', 'L', 'Laki-laki', '45.00', 2, 'sasd', 'sdasd', NULL, '1745229785_heyyy_buddies_🫶🫀.jpg', 5, ''),
(149, 41, 'kostum adat dayak', 'Adat Daerah', 'kalimantan-barat', NULL, 'M', 'XL', 'Laki-laki', '30000.00', 3, 'dewa', '19', NULL, '1745480786_download_(31).jpg', 2, 'published'),
(150, 41, 'Kostum Minangkabau', 'Cosplay', 'demon-slayer', 'nezuko-kamado', 'S', 'XL', 'Perempuan', '300000.00', 2, 'kostum minangkabau', 'denda 50.000 kalau telat bayar', NULL, '1745810364_Minangkabau_-_Indonesia_traditional_clothes_🇮🇩_(1).jpeg', 1, 'published'),
(154, 42, 'wwwwwww', 'Cosplay', 'demon-slayer', 'nezuko-kamado', 'M', 'L', 'Laki-laki', '20000.00', 3, 'wwwwww', 'wwwww', '', '1745830673_download_(21).jpeg', 4, 'published'),
(156, 42, 'eeeeeee', 'Adat Daerah', 'kalimantan-barat', NULL, 'S', 'L', 'Laki-laki', '3000.00', 2, 'eeeeeee', 'eeee', NULL, '1745833425_download_(17).jpeg', 5, ''),
(157, 42, 'RRRRRRRRRRR', 'Cosplay', 'demon-slayer', 'Tanjiro Kamado', 'S', 'M', 'Laki-laki', '40000.00', 3, 'RRRRRRR', 'RRRRRR', NULL, '1745835451_download_(15).jpg', 3, ''),
(158, 42, 'TTTTTTTTAAAAAAAAA', 'Adat Daerah', 'kalimantan-barat', NULL, 'S', 'M', 'Laki-laki', '400.00', 4, 'TT', 'T', NULL, '1745835485_download_(16).jpg', 1, 'published'),
(159, 41, 'hindia', 'Adat Daerah', 'sumatera-utara', NULL, 'S', 'M', 'Laki-laki', '3000.00', 3, 'everything', 'u are', NULL, '1745923951_download_(32).jpg', 3, 'published'),
(160, 41, 'contoh', 'Cosplay', 'demon-slayer', 'Tanjiro Kamado', 'S', 'L', 'Laki-laki', '20000.00', 2, 'c', 'c', NULL, '1745994953_download_(33).jpg', 0, 'published'),
(161, 41, 'sal', 'Cosplay', 'attack-on-titan', 'Eren Yeager', 'S', 'L', 'Unisex', '50000.00', 3, 'priadi', 'priadi', NULL, '1746685268_adios.jpeg,1746685268_asahi.jpg,1746685268_at_least_you_tried.jpeg', 5, 'published'),
(162, 41, 'aa', 'Adat Daerah', 'sumatera-utara', NULL, 'S', 'M', 'Perempuan', '34.00', 3, 'sd', 'sd', NULL, '1746809439_download_(33).jpg', 0, 'published'),
(163, 41, 'gws', 'Adat Daerah', 'kalimantan-barat', NULL, 'M', 'L', 'Laki-laki', '3000.00', 3, 'gwstress', 'gw stress', NULL, '1747137257_download_(34).jpg', 14, 'published'),
(164, 41, 'coba baru', 'Cosplay', 'demon-slayer', 'Nezuko Kamado', 'S', 'L', 'Laki-laki', '40000.00', 5, 's', 's', NULL, '1748016656_download_(20).jpeg', 3, 'published');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `form_katalog`
--
ALTER TABLE `form_katalog`
  ADD PRIMARY KEY (`id`),
  ADD KEY `form_katalog_ibfk_1` (`id_user`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `form_katalog`
--
ALTER TABLE `form_katalog`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=165;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `form_katalog`
--
ALTER TABLE `form_katalog`
  ADD CONSTRAINT `form_katalog_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `akun_toko` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

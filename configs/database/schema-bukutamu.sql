-- Skema tabel bukutamu (database: db_kevin16178)
-- Sumber: SHOW CREATE TABLE db_kevin16178.bukutamu pada server srv-kevin16178
-- Hanya struktur (tanpa data pendaftar) - aman untuk repositori.

CREATE TABLE `bukutamu` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `keperluan` varchar(50) NOT NULL,
  `pesan` text NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

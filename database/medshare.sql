-- =====================================================================
-- DATABASE MEDSHARE (DATA SIMULASI) - versi 3 (untuk web MedShare)
-- MedShare - Platform Redistribusi Obat Antarfasilitas Kesehatan
--
-- Cara pakai: buka phpMyAdmin > tab SQL (halaman utama) > tempel > Go.
-- File ini aman dijalankan ulang karena database lama dihapus dulu.
-- Butuh MySQL 8.0.16+ atau MariaDB 10.2+ (XAMPP terbaru sudah memenuhi).
--
-- Perubahan versi 3: tabel akun (registrasi + validasi dinkes), status
-- verifikasi fasilitas, konsumsi dihitung dari jendela 92 hari terakhir,
-- dan log audit mencatat nama pengguna web (@app_user).
--
-- Akun contoh:  dinkes / dinkes123   (Dinas Kesehatan)
--               fk01 ... fk07 / medshare123   (Petugas farmasi tiap fasilitas)
--
-- Perubahan dari versi 1:
--  * Tabel jarak DIHAPUS. Fasilitas kini punya alamat, latitude, dan
--    longitude. Jarak antarfasilitas dihitung otomatis dari koordinat
--    (rumus Haversine) di view v_jarak, lalu dikonversi menjadi estimasi
--    jarak jalan dan estimasi waktu tempuh.
--  * Struktur disesuaikan dengan alur kerja proposal (Gambar 2.3):
--    Input stok -> Sinkronisasi/validasi -> Klasifikasi -> Matching ->
--    Notifikasi -> Disetujui? -> Pengiriman (CDOB) -> Serah terima
--    (konfirmasi + audit) -> stok diperbarui -> kembali ke awal.
--
-- Data asli vs simulasi:
--  * Struktur tabel obat mengacu Formularium Nasional (KMK 1199/2025),
--    struktur fasilitas mengacu data registrasi puskesmas Kemenkes.
--  * Nama fasilitas, alamat, koordinat, stok, kedaluwarsa, dan konsumsi
--    = SIMULASI. Koordinat disusun agar jarak hasil hitung mendekati
--    matriks jarak versi 1 (selisih < 2%), sehingga hasil analisis tetap
--    sama. Untuk fasilitas nyata, ganti dengan koordinat dari Google Maps.
--  * Sebaran status stok disetel mendekati penelitian di Kab. Enrekang
--    (aman 56%, berlebih 29,1%, kurang 10,5%, kosong 4,4%).
-- =====================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
DROP DATABASE IF EXISTS medshare;
CREATE DATABASE medshare CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE medshare;

-- ---------------------------------------------------------------------
-- 0. PARAMETER (angka acuan yang dipakai view perhitungan)
-- ---------------------------------------------------------------------
CREATE TABLE parameter (
  id                  TINYINT PRIMARY KEY,
  tanggal_acuan       DATE NOT NULL,          -- "hari ini" untuk perhitungan
  hari_konsumsi       INT  NOT NULL,          -- panjang periode data konsumsi (hari)
  min_sisa_umur_hari  INT  NOT NULL,          -- syarat minimal sisa umur simpan agar boleh di-matching
  peringatan_1_hari   INT  NOT NULL,          -- notifikasi kedaluwarsa tahap 1 (90 hari)
  peringatan_2_hari   INT  NOT NULL,          -- notifikasi kedaluwarsa tahap 2 (60 hari)
  peringatan_3_hari   INT  NOT NULL,          -- notifikasi kedaluwarsa tahap 3 (30 hari)
  faktor_jalan        DECIMAL(3,2) NOT NULL,  -- pengali jarak garis lurus -> jarak jalan (asumsi)
  kecepatan_rata_kmj  INT  NOT NULL           -- kecepatan rata-rata kendaraan pengantar (asumsi)
) ENGINE=InnoDB;

INSERT INTO parameter VALUES (1, '2026-11-01', 92, 30, 90, 60, 30, 1.30, 30);

-- ---------------------------------------------------------------------
-- 1. DATA FASILITAS (identitas, lokasi, kondisi penyimpanan, penanggung jawab)
-- ---------------------------------------------------------------------
CREATE TABLE fasilitas (
  id_fasilitas           VARCHAR(5)    PRIMARY KEY,
  nama_fasilitas         VARCHAR(60)   NOT NULL,
  jenis                  VARCHAR(30)   NOT NULL,
  alamat                 VARCHAR(150)  NOT NULL,
  latitude               DECIMAL(9,6)  NOT NULL CHECK (latitude  BETWEEN -90  AND 90),
  longitude              DECIMAL(9,6)  NOT NULL CHECK (longitude BETWEEN -180 AND 180),
  kategori_wilayah       ENUM('Perkotaan','Perdesaan','Terpencil','Sangat Terpencil') NOT NULL,
  kepemilikan            VARCHAR(20)   NOT NULL,
  hari_menuju_pengadaan  INT           NOT NULL,
  punya_lemari_pendingin ENUM('Ya','Tidak') NOT NULL,
  penanggung_jawab       VARCHAR(30)   NOT NULL,
  terakhir_sinkron       DATETIME      NULL,      -- waktu data fasilitas terakhir terkirim ke server
  status_verifikasi      ENUM('Menunggu','Terverifikasi','Ditolak') NOT NULL DEFAULT 'Menunggu'
) ENGINE=InnoDB;

INSERT INTO fasilitas VALUES
('FK01', 'RSUD Kabupaten (simulasi)',        'RSUD',                     'Jl. Pahlawan No. 1, Kec. Kota, Kabupaten Simulasi',                 -1.900000, 113.600000, 'Perkotaan',        'Pemerintah', 30, 'Ya',    'Apoteker', '2026-11-01 07:45:00', 'Terverifikasi'),
('FK02', 'Puskesmas Kota (simulasi)',        'Puskesmas Rawat Inap',     'Jl. Merdeka No. 25, Kec. Kota, Kabupaten Simulasi',                 -1.934270, 113.605910, 'Perkotaan',        'Pemerintah', 30, 'Ya',    'Apoteker', '2026-11-01 08:10:00', 'Terverifikasi'),
('FK03', 'Puskesmas Pesisir (simulasi)',     'Puskesmas Non Rawat Inap', 'Jl. Pantai Indah No. 7, Kec. Pesisir, Kabupaten Simulasi',          -1.945660, 113.723130, 'Perdesaan',        'Pemerintah', 30, 'Ya',    'Apoteker', '2026-11-01 08:30:00', 'Terverifikasi'),
('FK04', 'Puskesmas Lembah (simulasi)',      'Puskesmas Non Rawat Inap', 'Jl. Poros Lembah Km 3, Kec. Lembah, Kabupaten Simulasi',            -1.905020, 113.462820, 'Perdesaan',        'Pemerintah', 30, 'Tidak', 'Apoteker', '2026-10-31 16:20:00', 'Terverifikasi'),
('FK05', 'Puskesmas Perbukitan (simulasi)',  'Puskesmas Rawat Inap',     'Jl. Bukit Raya No. 12, Kec. Perbukitan, Kabupaten Simulasi',        -1.916730, 113.242490, 'Terpencil',        'Pemerintah', 45, 'Ya',    'Apoteker', '2026-10-30 14:05:00', 'Terverifikasi'),
('FK06', 'Puskesmas Hulu Sungai (simulasi)', 'Puskesmas Non Rawat Inap', 'Jl. Tepian Sungai No. 4, Kec. Hulu Sungai, Kabupaten Simulasi',      -2.342850, 113.651950, 'Terpencil',        'Pemerintah', 45, 'Tidak', 'Apoteker', '2026-10-29 10:40:00', 'Terverifikasi'),
('FK07', 'Puskesmas Pulau (simulasi)',       'Puskesmas Rawat Inap',     'Jl. Dermaga No. 2, Desa Pulau Seberang, Kec. Kepulauan, Kabupaten Simulasi', -1.900000, 114.228060, 'Sangat Terpencil', 'Pemerintah', 60, 'Ya',    'Apoteker', '2026-10-27 09:15:00', 'Terverifikasi');


-- ---------------------------------------------------------------------
-- 1b. AKUN PENGGUNA (registrasi + validasi oleh dinas kesehatan)
-- ---------------------------------------------------------------------
CREATE TABLE akun (
  id_akun          INT AUTO_INCREMENT PRIMARY KEY,
  id_fasilitas     VARCHAR(5)  NULL,             -- NULL untuk akun dinas kesehatan
  nama_lengkap     VARCHAR(60) NOT NULL,
  username         VARCHAR(30) NOT NULL UNIQUE,
  password_hash    VARCHAR(255) NOT NULL,
  peran            ENUM('Petugas Farmasi','Dinas Kesehatan') NOT NULL,
  profesi          ENUM('Apoteker','Tenaga Teknis Kefarmasian','Pegawai Dinkes') NOT NULL,
  no_izin          VARCHAR(40) NULL,             -- SIPA / SIPTTK
  email            VARCHAR(80) NULL,
  no_hp            VARCHAR(20) NULL,
  status           ENUM('Menunggu','Aktif','Ditolak','Nonaktif') NOT NULL DEFAULT 'Menunggu',
  dibuat_pada      DATETIME DEFAULT CURRENT_TIMESTAMP,
  divalidasi_oleh  VARCHAR(30) NULL,
  divalidasi_pada  DATETIME NULL,
  FOREIGN KEY (id_fasilitas) REFERENCES fasilitas(id_fasilitas)
) ENGINE=InnoDB;

-- Password contoh: dinkes123 (dinkes) dan medshare123 (petugas)
INSERT INTO akun (id_fasilitas, nama_lengkap, username, password_hash, peran, profesi, no_izin, status, divalidasi_oleh, divalidasi_pada) VALUES
(NULL,   'Admin Dinas Kesehatan',  'dinkes', '$2y$10$qdZFqwIphIo1EO6UeMzOre3C9IKKTJe0I.NIzUmJ8f6vvZCFuMrXa', 'Dinas Kesehatan', 'Pegawai Dinkes', NULL, 'Aktif', 'sistem', '2026-09-01 08:00:00'),
('FK01', 'Apoteker RSUD (simulasi)',        'fk01', '$2y$10$XhEGNvd0X.J.hjcxrht.1eVnY6jL71PBt6aqBuTwF9xTj8/nK6ayq', 'Petugas Farmasi', 'Apoteker', 'SIPA-SIM-001', 'Aktif', 'dinkes', '2026-09-02 09:00:00'),
('FK02', 'Apoteker PKM Kota (simulasi)',    'fk02', '$2y$10$XhEGNvd0X.J.hjcxrht.1eVnY6jL71PBt6aqBuTwF9xTj8/nK6ayq', 'Petugas Farmasi', 'Apoteker', 'SIPA-SIM-002', 'Aktif', 'dinkes', '2026-09-02 09:00:00'),
('FK03', 'Apoteker PKM Pesisir (simulasi)', 'fk03', '$2y$10$XhEGNvd0X.J.hjcxrht.1eVnY6jL71PBt6aqBuTwF9xTj8/nK6ayq', 'Petugas Farmasi', 'Apoteker', 'SIPA-SIM-003', 'Aktif', 'dinkes', '2026-09-02 09:00:00'),
('FK04', 'Apoteker PKM Lembah (simulasi)',  'fk04', '$2y$10$XhEGNvd0X.J.hjcxrht.1eVnY6jL71PBt6aqBuTwF9xTj8/nK6ayq', 'Petugas Farmasi', 'Apoteker', 'SIPA-SIM-004', 'Aktif', 'dinkes', '2026-09-02 09:00:00'),
('FK05', 'Apoteker PKM Perbukitan (simulasi)', 'fk05', '$2y$10$XhEGNvd0X.J.hjcxrht.1eVnY6jL71PBt6aqBuTwF9xTj8/nK6ayq', 'Petugas Farmasi', 'Apoteker', 'SIPA-SIM-005', 'Aktif', 'dinkes', '2026-09-02 09:00:00'),
('FK06', 'Apoteker PKM Hulu Sungai (simulasi)', 'fk06', '$2y$10$XhEGNvd0X.J.hjcxrht.1eVnY6jL71PBt6aqBuTwF9xTj8/nK6ayq', 'Petugas Farmasi', 'Apoteker', 'SIPA-SIM-006', 'Aktif', 'dinkes', '2026-09-02 09:00:00'),
('FK07', 'Apoteker PKM Pulau (simulasi)',   'fk07', '$2y$10$XhEGNvd0X.J.hjcxrht.1eVnY6jL71PBt6aqBuTwF9xTj8/nK6ayq', 'Petugas Farmasi', 'Apoteker', 'SIPA-SIM-007', 'Aktif', 'dinkes', '2026-09-02 09:00:00');

-- ---------------------------------------------------------------------
-- 2. DATA MASTER OBAT (daftar baku mengacu Fornas)
-- ---------------------------------------------------------------------
CREATE TABLE obat (
  id_obat        VARCHAR(5)  PRIMARY KEY,
  nama_generik   VARCHAR(60) NOT NULL,
  bentuk_sediaan VARCHAR(30) NOT NULL,
  kekuatan       VARCHAR(20) NOT NULL,
  satuan         VARCHAR(15) NOT NULL,
  golongan       VARCHAR(25) NOT NULL,   -- Narkotika/Psikotropika/Prekursor otomatis dikeluarkan dari matching
  rantai_dingin  ENUM('Ya','Tidak') NOT NULL
) ENGINE=InnoDB;

INSERT INTO obat VALUES
('OB01', 'Amoksisilin', 'Tablet', '500 mg', 'Tablet', 'Obat Keras', 'Tidak'),
('OB02', 'Parasetamol', 'Tablet', '500 mg', 'Tablet', 'Obat Bebas', 'Tidak'),
('OB03', 'Parasetamol', 'Sirup', '120 mg/5 mL', 'Botol', 'Obat Bebas', 'Tidak'),
('OB04', 'Albendazol', 'Tablet', '400 mg', 'Tablet', 'Obat Keras', 'Tidak'),
('OB05', 'Amlodipin', 'Tablet', '5 mg', 'Tablet', 'Obat Keras', 'Tidak'),
('OB06', 'Metformin', 'Tablet', '500 mg', 'Tablet', 'Obat Keras', 'Tidak'),
('OB07', 'Antasida DOEN', 'Tablet kunyah', '-', 'Tablet', 'Obat Bebas', 'Tidak'),
('OB08', 'Deksametason', 'Tablet', '0,5 mg', 'Tablet', 'Obat Keras', 'Tidak'),
('OB09', 'Garam oralit', 'Serbuk', '200 mL', 'Sachet', 'Obat Bebas', 'Tidak'),
('OB10', 'Tablet tambah darah (Fe + asam folat)', 'Tablet', '60 mg/0,4 mg', 'Tablet', 'Obat Bebas Terbatas', 'Tidak'),
('OB11', 'Salbutamol', 'Tablet', '2 mg', 'Tablet', 'Obat Keras', 'Tidak'),
('OB12', 'Oksitosin', 'Injeksi', '10 IU/mL', 'Ampul', 'Obat Keras', 'Ya');

-- ---------------------------------------------------------------------
-- 3. DATA INVENTARIS (stok per batch) - tahap "Input stok obat"
--    Satu fasilitas boleh punya beberapa batch untuk obat yang sama
--    (misalnya setelah menerima kiriman redistribusi).
-- ---------------------------------------------------------------------
CREATE TABLE inventaris (
  id_inventaris       INT AUTO_INCREMENT PRIMARY KEY,
  id_fasilitas        VARCHAR(5)  NOT NULL,
  id_obat             VARCHAR(5)  NOT NULL,
  no_batch            VARCHAR(15),
  stok                INT NOT NULL CHECK (stok >= 0),
  tanggal_kedaluwarsa DATE,
  -- metadata administratif (proposal 2.5.2)
  sumber_input        ENUM('Manual','Unggah Excel','Pindai Barcode') NOT NULL DEFAULT 'Manual',
  mode_input          ENUM('Daring','Luring') NOT NULL DEFAULT 'Daring',
  diperbarui_pada     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE (id_fasilitas, id_obat, no_batch),
  -- validasi saat sinkronisasi: stok > 0 wajib punya nomor batch dan tanggal kedaluwarsa
  CHECK (stok = 0 OR (no_batch IS NOT NULL AND tanggal_kedaluwarsa IS NOT NULL)),
  FOREIGN KEY (id_fasilitas) REFERENCES fasilitas(id_fasilitas),
  FOREIGN KEY (id_obat)      REFERENCES obat(id_obat)
) ENGINE=InnoDB;

-- Data awal dianggap diunggah dari berkas Excel secara daring
INSERT INTO inventaris (id_fasilitas, id_obat, no_batch, stok, tanggal_kedaluwarsa, sumber_input) VALUES
('FK01', 'OB01', 'B2701011', 11918, '2027-01-06', 'Unggah Excel'),
('FK01', 'OB02', 'B2806021', 16291, '2028-06-12', 'Unggah Excel'),
('FK01', 'OB03', 'B2703031', 2246, '2027-03-16', 'Unggah Excel'),
('FK01', 'OB04', 'B2701041', 2432, '2027-01-24', 'Unggah Excel'),
('FK01', 'OB05', 'B2701051', 26841, '2027-01-15', 'Unggah Excel'),
('FK01', 'OB06', 'B2712061', 6307, '2027-12-25', 'Unggah Excel'),
('FK01', 'OB07', 'B2708071', 2224, '2027-08-30', 'Unggah Excel'),
('FK01', 'OB08', 'B2707081', 2663, '2027-07-23', 'Unggah Excel'),
('FK01', 'OB09', 'B2701091', 5454, '2027-01-22', 'Unggah Excel'),
('FK01', 'OB10', 'B2612101', 15742, '2026-12-24', 'Unggah Excel'),
('FK01', 'OB11', 'B2804111', 2384, '2028-04-15', 'Unggah Excel'),
('FK01', 'OB12', 'B2804121', 25, '2028-04-09', 'Unggah Excel'),
('FK02', 'OB01', 'B2701012', 5919, '2027-01-16', 'Unggah Excel'),
('FK02', 'OB02', 'B2702022', 24584, '2027-02-26', 'Unggah Excel'),
('FK02', 'OB03', 'B2703032', 1204, '2027-03-23', 'Unggah Excel'),
('FK02', 'OB04', 'B2706042', 299, '2027-06-23', 'Unggah Excel'),
('FK02', 'OB05', 'B2703052', 19024, '2027-03-29', 'Unggah Excel'),
('FK02', 'OB06', 'B2801062', 4097, '2028-01-28', 'Unggah Excel'),
('FK02', 'OB07', 'B2701072', 7114, '2027-01-11', 'Unggah Excel'),
('FK02', 'OB08', 'B2709082', 1678, '2027-09-17', 'Unggah Excel'),
('FK02', 'OB09', 'B2612092', 1883, '2026-12-21', 'Unggah Excel'),
('FK02', 'OB10', 'B2701102', 8378, '2027-01-17', 'Unggah Excel'),
('FK02', 'OB11', 'B2703112', 3265, '2027-03-14', 'Unggah Excel'),
('FK02', 'OB12', 'B2701122', 104, '2027-01-31', 'Unggah Excel'),
('FK03', 'OB01', 'B2702013', 7131, '2027-02-17', 'Unggah Excel'),
('FK03', 'OB02', NULL, 0, NULL, 'Unggah Excel'),
('FK03', 'OB03', 'B2706033', 258, '2027-06-04', 'Unggah Excel'),
('FK03', 'OB04', 'B2707043', 471, '2027-07-20', 'Unggah Excel'),
('FK03', 'OB05', 'B2706053', 2290, '2027-06-27', 'Unggah Excel'),
('FK03', 'OB06', 'B2612063', 4117, '2026-12-09', 'Unggah Excel'),
('FK03', 'OB07', 'B2806073', 2672, '2028-06-19', 'Unggah Excel'),
('FK03', 'OB08', 'B2706083', 1146, '2027-06-27', 'Unggah Excel'),
('FK03', 'OB09', 'B2701093', 1188, '2027-01-24', 'Unggah Excel'),
('FK03', 'OB10', 'B2711103', 3168, '2027-11-14', 'Unggah Excel'),
('FK03', 'OB11', 'B2805113', 162, '2028-05-06', 'Unggah Excel'),
('FK03', 'OB12', 'B2710123', 37, '2027-10-23', 'Unggah Excel'),
('FK04', 'OB01', 'B2801014', 1481, '2028-01-23', 'Unggah Excel'),
('FK04', 'OB02', 'B2612024', 4679, '2026-12-22', 'Unggah Excel'),
('FK04', 'OB03', 'B2803034', 181, '2028-03-16', 'Unggah Excel'),
('FK04', 'OB04', 'B2703044', 1445, '2027-03-21', 'Unggah Excel'),
('FK04', 'OB05', 'B2802054', 2529, '2028-02-28', 'Unggah Excel'),
('FK04', 'OB06', 'B2707064', 1065, '2027-07-15', 'Unggah Excel'),
('FK04', 'OB07', 'B2612074', 2710, '2026-12-31', 'Unggah Excel'),
('FK04', 'OB08', 'B2712084', 583, '2027-12-04', 'Unggah Excel'),
('FK04', 'OB09', 'B2703094', 1973, '2027-03-14', 'Unggah Excel'),
('FK04', 'OB10', 'B2807104', 4210, '2028-07-13', 'Unggah Excel'),
('FK04', 'OB11', 'B2806114', 599, '2028-06-07', 'Unggah Excel'),
('FK04', 'OB12', 'B2804124', 25, '2028-04-04', 'Unggah Excel'),
('FK05', 'OB01', NULL, 0, NULL, 'Unggah Excel'),
('FK05', 'OB02', 'B2707025', 2634, '2027-07-13', 'Unggah Excel'),
('FK05', 'OB03', 'B2804035', 272, '2028-04-13', 'Unggah Excel'),
('FK05', 'OB04', 'B2712045', 126, '2027-12-19', 'Unggah Excel'),
('FK05', 'OB05', 'B2707055', 2652, '2027-07-09', 'Unggah Excel'),
('FK05', 'OB06', 'B2706065', 1812, '2027-06-20', 'Unggah Excel'),
('FK05', 'OB07', 'B2703075', 3115, '2027-03-05', 'Unggah Excel'),
('FK05', 'OB08', NULL, 0, NULL, 'Unggah Excel'),
('FK05', 'OB09', 'B2708095', 548, '2027-08-24', 'Unggah Excel'),
('FK05', 'OB10', 'B2708105', 4243, '2027-08-06', 'Unggah Excel'),
('FK05', 'OB11', 'B2805115', 498, '2028-05-19', 'Unggah Excel'),
('FK05', 'OB12', 'B2708125', 4, '2027-08-29', 'Unggah Excel'),
('FK06', 'OB01', 'B2712016', 1123, '2027-12-07', 'Unggah Excel'),
('FK06', 'OB02', 'B2804026', 3563, '2028-04-21', 'Unggah Excel'),
('FK06', 'OB03', 'B2712036', 78, '2027-12-16', 'Unggah Excel'),
('FK06', 'OB04', 'B2705046', 284, '2027-05-21', 'Unggah Excel'),
('FK06', 'OB05', 'B2803056', 466, '2028-03-04', 'Unggah Excel'),
('FK06', 'OB06', 'B2801066', 1276, '2028-01-07', 'Unggah Excel'),
('FK06', 'OB07', 'B2708076', 1296, '2027-08-30', 'Unggah Excel'),
('FK06', 'OB08', 'B2804086', 629, '2028-04-11', 'Unggah Excel'),
('FK06', 'OB09', 'B2710096', 386, '2027-10-30', 'Unggah Excel'),
('FK06', 'OB10', 'B2705106', 3717, '2027-05-27', 'Unggah Excel'),
('FK06', 'OB11', 'B2709116', 428, '2027-09-25', 'Unggah Excel'),
('FK06', 'OB12', 'B2801126', 7, '2028-01-19', 'Unggah Excel'),
('FK07', 'OB01', 'B2803017', 1500, '2028-03-23', 'Unggah Excel'),
('FK07', 'OB02', 'B2703027', 8875, '2027-03-18', 'Unggah Excel'),
('FK07', 'OB03', 'B2803037', 201, '2028-03-05', 'Unggah Excel'),
('FK07', 'OB04', 'B2705047', 189, '2027-05-29', 'Unggah Excel'),
('FK07', 'OB05', 'B2804057', 2811, '2028-04-16', 'Unggah Excel'),
('FK07', 'OB06', 'B2707067', 171, '2027-07-26', 'Unggah Excel'),
('FK07', 'OB07', 'B2708077', 1504, '2027-08-30', 'Unggah Excel'),
('FK07', 'OB08', NULL, 0, NULL, 'Unggah Excel'),
('FK07', 'OB09', 'B2802097', 546, '2028-02-04', 'Unggah Excel'),
('FK07', 'OB10', 'B2804107', 1347, '2028-04-09', 'Unggah Excel'),
('FK07', 'OB11', 'B2706117', 400, '2027-06-15', 'Unggah Excel'),
('FK07', 'OB12', 'B2803127', 18, '2028-03-28', 'Unggah Excel');

-- ---------------------------------------------------------------------
-- 4. DATA KONSUMSI (pemakaian bulanan, pola LPLPO; tanpa data pasien)
-- ---------------------------------------------------------------------
CREATE TABLE konsumsi (
  id_fasilitas VARCHAR(5) NOT NULL,
  id_obat      VARCHAR(5) NOT NULL,
  bulan        DATE NOT NULL,
  jumlah_pakai INT NOT NULL CHECK (jumlah_pakai >= 0),
  PRIMARY KEY (id_fasilitas, id_obat, bulan),
  FOREIGN KEY (id_fasilitas) REFERENCES fasilitas(id_fasilitas),
  FOREIGN KEY (id_obat)      REFERENCES obat(id_obat)
) ENGINE=InnoDB;

INSERT INTO konsumsi VALUES
('FK01', 'OB01', '2026-08-01', 2087),
('FK01', 'OB01', '2026-09-01', 2689),
('FK01', 'OB01', '2026-10-01', 2120),
('FK01', 'OB02', '2026-08-01', 4875),
('FK01', 'OB02', '2026-09-01', 5461),
('FK01', 'OB02', '2026-10-01', 4289),
('FK01', 'OB03', '2026-08-01', 254),
('FK01', 'OB03', '2026-09-01', 365),
('FK01', 'OB03', '2026-10-01', 342),
('FK01', 'OB04', '2026-08-01', 391),
('FK01', 'OB04', '2026-09-01', 443),
('FK01', 'OB04', '2026-10-01', 369),
('FK01', 'OB05', '2026-08-01', 3694),
('FK01', 'OB05', '2026-09-01', 3177),
('FK01', 'OB05', '2026-10-01', 3461),
('FK01', 'OB06', '2026-08-01', 3032),
('FK01', 'OB06', '2026-09-01', 2717),
('FK01', 'OB06', '2026-10-01', 2337),
('FK01', 'OB07', '2026-08-01', 1703),
('FK01', 'OB07', '2026-09-01', 1647),
('FK01', 'OB07', '2026-10-01', 1531),
('FK01', 'OB08', '2026-08-01', 1218),
('FK01', 'OB08', '2026-09-01', 920),
('FK01', 'OB08', '2026-10-01', 1035),
('FK01', 'OB09', '2026-08-01', 619),
('FK01', 'OB09', '2026-09-01', 724),
('FK01', 'OB09', '2026-10-01', 587),
('FK01', 'OB10', '2026-08-01', 3783),
('FK01', 'OB10', '2026-09-01', 3321),
('FK01', 'OB10', '2026-10-01', 3467),
('FK01', 'OB11', '2026-08-01', 670),
('FK01', 'OB11', '2026-09-01', 832),
('FK01', 'OB11', '2026-10-01', 693),
('FK01', 'OB12', '2026-08-01', 44),
('FK01', 'OB12', '2026-09-01', 47),
('FK01', 'OB12', '2026-10-01', 40),
('FK02', 'OB01', '2026-08-01', 1299),
('FK02', 'OB01', '2026-09-01', 1244),
('FK02', 'OB01', '2026-10-01', 1491),
('FK02', 'OB02', '2026-08-01', 2887),
('FK02', 'OB02', '2026-09-01', 2078),
('FK02', 'OB02', '2026-10-01', 2702),
('FK02', 'OB03', '2026-08-01', 190),
('FK02', 'OB03', '2026-09-01', 196),
('FK02', 'OB03', '2026-10-01', 139),
('FK02', 'OB04', '2026-08-01', 241),
('FK02', 'OB04', '2026-09-01', 238),
('FK02', 'OB04', '2026-10-01', 246),
('FK02', 'OB05', '2026-08-01', 1799),
('FK02', 'OB05', '2026-09-01', 1374),
('FK02', 'OB05', '2026-10-01', 2005),
('FK02', 'OB06', '2026-08-01', 1204),
('FK02', 'OB06', '2026-09-01', 1615),
('FK02', 'OB06', '2026-10-01', 1382),
('FK02', 'OB07', '2026-08-01', 792),
('FK02', 'OB07', '2026-09-01', 816),
('FK02', 'OB07', '2026-10-01', 890),
('FK02', 'OB08', '2026-08-01', 593),
('FK02', 'OB08', '2026-09-01', 448),
('FK02', 'OB08', '2026-10-01', 671),
('FK02', 'OB09', '2026-08-01', 281),
('FK02', 'OB09', '2026-09-01', 330),
('FK02', 'OB09', '2026-10-01', 296),
('FK02', 'OB10', '2026-08-01', 2001),
('FK02', 'OB10', '2026-09-01', 1926),
('FK02', 'OB10', '2026-10-01', 2289),
('FK02', 'OB11', '2026-08-01', 378),
('FK02', 'OB11', '2026-09-01', 383),
('FK02', 'OB11', '2026-10-01', 431),
('FK02', 'OB12', '2026-08-01', 25),
('FK02', 'OB12', '2026-09-01', 21),
('FK02', 'OB12', '2026-10-01', 24),
('FK03', 'OB01', '2026-08-01', 1044),
('FK03', 'OB01', '2026-09-01', 745),
('FK03', 'OB01', '2026-10-01', 878),
('FK03', 'OB02', '2026-08-01', 2012),
('FK03', 'OB02', '2026-09-01', 1744),
('FK03', 'OB02', '2026-10-01', 1930),
('FK03', 'OB03', '2026-08-01', 142),
('FK03', 'OB03', '2026-09-01', 116),
('FK03', 'OB03', '2026-10-01', 106),
('FK03', 'OB04', '2026-08-01', 163),
('FK03', 'OB04', '2026-09-01', 135),
('FK03', 'OB04', '2026-10-01', 169),
('FK03', 'OB05', '2026-08-01', 1357),
('FK03', 'OB05', '2026-09-01', 1054),
('FK03', 'OB05', '2026-10-01', 1368),
('FK03', 'OB06', '2026-08-01', 836),
('FK03', 'OB06', '2026-09-01', 1147),
('FK03', 'OB06', '2026-10-01', 1023),
('FK03', 'OB07', '2026-08-01', 749),
('FK03', 'OB07', '2026-09-01', 752),
('FK03', 'OB07', '2026-10-01', 742),
('FK03', 'OB08', '2026-08-01', 394),
('FK03', 'OB08', '2026-09-01', 464),
('FK03', 'OB08', '2026-10-01', 331),
('FK03', 'OB09', '2026-08-01', 218),
('FK03', 'OB09', '2026-09-01', 237),
('FK03', 'OB09', '2026-10-01', 269),
('FK03', 'OB10', '2026-08-01', 1561),
('FK03', 'OB10', '2026-09-01', 1484),
('FK03', 'OB10', '2026-10-01', 1653),
('FK03', 'OB11', '2026-08-01', 304),
('FK03', 'OB11', '2026-09-01', 358),
('FK03', 'OB11', '2026-10-01', 246),
('FK03', 'OB12', '2026-08-01', 13),
('FK03', 'OB12', '2026-09-01', 17),
('FK03', 'OB12', '2026-10-01', 14),
('FK04', 'OB01', '2026-08-01', 620),
('FK04', 'OB01', '2026-09-01', 726),
('FK04', 'OB01', '2026-10-01', 773),
('FK04', 'OB02', '2026-08-01', 1322),
('FK04', 'OB02', '2026-09-01', 1538),
('FK04', 'OB02', '2026-10-01', 1578),
('FK04', 'OB03', '2026-08-01', 85),
('FK04', 'OB03', '2026-09-01', 106),
('FK04', 'OB03', '2026-10-01', 115),
('FK04', 'OB04', '2026-08-01', 137),
('FK04', 'OB04', '2026-09-01', 137),
('FK04', 'OB04', '2026-10-01', 124),
('FK04', 'OB05', '2026-08-01', 1080),
('FK04', 'OB05', '2026-09-01', 836),
('FK04', 'OB05', '2026-10-01', 863),
('FK04', 'OB06', '2026-08-01', 747),
('FK04', 'OB06', '2026-09-01', 807),
('FK04', 'OB06', '2026-10-01', 953),
('FK04', 'OB07', '2026-08-01', 516),
('FK04', 'OB07', '2026-09-01', 649),
('FK04', 'OB07', '2026-10-01', 486),
('FK04', 'OB08', '2026-08-01', 271),
('FK04', 'OB08', '2026-09-01', 365),
('FK04', 'OB08', '2026-10-01', 285),
('FK04', 'OB09', '2026-08-01', 195),
('FK04', 'OB09', '2026-09-01', 191),
('FK04', 'OB09', '2026-10-01', 169),
('FK04', 'OB10', '2026-08-01', 1327),
('FK04', 'OB10', '2026-09-01', 997),
('FK04', 'OB10', '2026-10-01', 1355),
('FK04', 'OB11', '2026-08-01', 198),
('FK04', 'OB11', '2026-09-01', 244),
('FK04', 'OB11', '2026-10-01', 244),
('FK04', 'OB12', '2026-08-01', 11),
('FK04', 'OB12', '2026-09-01', 10),
('FK04', 'OB12', '2026-10-01', 11),
('FK05', 'OB01', '2026-08-01', 534),
('FK05', 'OB01', '2026-09-01', 698),
('FK05', 'OB01', '2026-10-01', 744),
('FK05', 'OB02', '2026-08-01', 1447),
('FK05', 'OB02', '2026-09-01', 1301),
('FK05', 'OB02', '2026-10-01', 1122),
('FK05', 'OB03', '2026-08-01', 86),
('FK05', 'OB03', '2026-09-01', 78),
('FK05', 'OB03', '2026-10-01', 84),
('FK05', 'OB04', '2026-08-01', 125),
('FK05', 'OB04', '2026-09-01', 99),
('FK05', 'OB04', '2026-10-01', 122),
('FK05', 'OB05', '2026-08-01', 728),
('FK05', 'OB05', '2026-09-01', 835),
('FK05', 'OB05', '2026-10-01', 913),
('FK05', 'OB06', '2026-08-01', 571),
('FK05', 'OB06', '2026-09-01', 686),
('FK05', 'OB06', '2026-10-01', 564),
('FK05', 'OB07', '2026-08-01', 432),
('FK05', 'OB07', '2026-09-01', 498),
('FK05', 'OB07', '2026-10-01', 461),
('FK05', 'OB08', '2026-08-01', 327),
('FK05', 'OB08', '2026-09-01', 272),
('FK05', 'OB08', '2026-10-01', 244),
('FK05', 'OB09', '2026-08-01', 207),
('FK05', 'OB09', '2026-09-01', 170),
('FK05', 'OB09', '2026-10-01', 164),
('FK05', 'OB10', '2026-08-01', 1240),
('FK05', 'OB10', '2026-09-01', 1134),
('FK05', 'OB10', '2026-10-01', 1237),
('FK05', 'OB11', '2026-08-01', 215),
('FK05', 'OB11', '2026-09-01', 231),
('FK05', 'OB11', '2026-10-01', 203),
('FK05', 'OB12', '2026-08-01', 10),
('FK05', 'OB12', '2026-09-01', 9),
('FK05', 'OB12', '2026-10-01', 12),
('FK06', 'OB01', '2026-08-01', 543),
('FK06', 'OB01', '2026-09-01', 445),
('FK06', 'OB01', '2026-10-01', 463),
('FK06', 'OB02', '2026-08-01', 965),
('FK06', 'OB02', '2026-09-01', 868),
('FK06', 'OB02', '2026-10-01', 1184),
('FK06', 'OB03', '2026-08-01', 59),
('FK06', 'OB03', '2026-09-01', 66),
('FK06', 'OB03', '2026-10-01', 65),
('FK06', 'OB04', '2026-08-01', 80),
('FK06', 'OB04', '2026-09-01', 101),
('FK06', 'OB04', '2026-10-01', 101),
('FK06', 'OB05', '2026-08-01', 812),
('FK06', 'OB05', '2026-09-01', 759),
('FK06', 'OB05', '2026-10-01', 655),
('FK06', 'OB06', '2026-08-01', 538),
('FK06', 'OB06', '2026-09-01', 492),
('FK06', 'OB06', '2026-10-01', 693),
('FK06', 'OB07', '2026-08-01', 459),
('FK06', 'OB07', '2026-09-01', 380),
('FK06', 'OB07', '2026-10-01', 496),
('FK06', 'OB08', '2026-08-01', 279),
('FK06', 'OB08', '2026-09-01', 221),
('FK06', 'OB08', '2026-10-01', 204),
('FK06', 'OB09', '2026-08-01', 149),
('FK06', 'OB09', '2026-09-01', 152),
('FK06', 'OB09', '2026-10-01', 179),
('FK06', 'OB10', '2026-08-01', 836),
('FK06', 'OB10', '2026-09-01', 913),
('FK06', 'OB10', '2026-10-01', 1008),
('FK06', 'OB11', '2026-08-01', 149),
('FK06', 'OB11', '2026-09-01', 156),
('FK06', 'OB11', '2026-10-01', 158),
('FK06', 'OB12', '2026-08-01', 11),
('FK06', 'OB12', '2026-09-01', 9),
('FK06', 'OB12', '2026-10-01', 9),
('FK07', 'OB01', '2026-08-01', 513),
('FK07', 'OB01', '2026-09-01', 374),
('FK07', 'OB01', '2026-10-01', 377),
('FK07', 'OB02', '2026-08-01', 996),
('FK07', 'OB02', '2026-09-01', 986),
('FK07', 'OB02', '2026-10-01', 893),
('FK07', 'OB03', '2026-08-01', 65),
('FK07', 'OB03', '2026-09-01', 59),
('FK07', 'OB03', '2026-10-01', 57),
('FK07', 'OB04', '2026-08-01', 82),
('FK07', 'OB04', '2026-09-01', 72),
('FK07', 'OB04', '2026-10-01', 71),
('FK07', 'OB05', '2026-08-01', 716),
('FK07', 'OB05', '2026-09-01', 509),
('FK07', 'OB05', '2026-10-01', 676),
('FK07', 'OB06', '2026-08-01', 533),
('FK07', 'OB06', '2026-09-01', 447),
('FK07', 'OB06', '2026-10-01', 586),
('FK07', 'OB07', '2026-08-01', 370),
('FK07', 'OB07', '2026-09-01', 386),
('FK07', 'OB07', '2026-10-01', 304),
('FK07', 'OB08', '2026-08-01', 174),
('FK07', 'OB08', '2026-09-01', 163),
('FK07', 'OB08', '2026-10-01', 184),
('FK07', 'OB09', '2026-08-01', 147),
('FK07', 'OB09', '2026-09-01', 102),
('FK07', 'OB09', '2026-10-01', 116),
('FK07', 'OB10', '2026-08-01', 877),
('FK07', 'OB10', '2026-09-01', 606),
('FK07', 'OB10', '2026-10-01', 818),
('FK07', 'OB11', '2026-08-01', 121),
('FK07', 'OB11', '2026-09-01', 133),
('FK07', 'OB11', '2026-10-01', 145),
('FK07', 'OB12', '2026-08-01', 8),
('FK07', 'OB12', '2026-09-01', 8),
('FK07', 'OB12', '2026-10-01', 8);

-- ---------------------------------------------------------------------
-- 5. DATA TRANSAKSI REDISTRIBUSI (diisi saat sistem berjalan)
--    Satu baris = satu rekomendasi pemindahan obat, dilacak dari
--    Direkomendasikan -> Disetujui -> Dikirim -> Diterima (atau Ditolak).
-- ---------------------------------------------------------------------
CREATE TABLE redistribusi (
  id_redistribusi      INT AUTO_INCREMENT PRIMARY KEY,
  id_pengirim          VARCHAR(5) NOT NULL,
  id_penerima          VARCHAR(5) NOT NULL,
  id_obat              VARCHAR(5) NOT NULL,
  no_batch             VARCHAR(15) NOT NULL,      -- batch yang dikirim (FEFO), untuk ketertelusuran CDOB
  tanggal_kedaluwarsa  DATE NOT NULL,
  jumlah               INT NOT NULL CHECK (jumlah > 0),
  estimasi_jarak_km    DECIMAL(6,1),              -- disalin dari v_jarak saat rekomendasi dibuat
  estimasi_waktu_menit INT,
  skor_matching        DECIMAL(5,1),
  -- verifikasi tahap 2: persetujuan PJ farmasi pengirim, penerima, dan dinas kesehatan
  persetujuan_pengirim ENUM('Menunggu','Setuju','Tolak') NOT NULL DEFAULT 'Menunggu',
  persetujuan_penerima ENUM('Menunggu','Setuju','Tolak') NOT NULL DEFAULT 'Menunggu',
  persetujuan_dinkes   ENUM('Menunggu','Setuju','Tolak') NOT NULL DEFAULT 'Menunggu',
  status               ENUM('Direkomendasikan','Disetujui','Ditolak','Dikirim','Diterima') NOT NULL DEFAULT 'Direkomendasikan',
  -- verifikasi tahap 3: pemeriksaan saat serah terima
  hasil_pemeriksaan    ENUM('Sesuai','Tidak sesuai') NULL,
  catatan              VARCHAR(200) NULL,
  tanggal_dibuat       DATETIME DEFAULT CURRENT_TIMESTAMP,
  tanggal_disetujui    DATETIME NULL,
  tanggal_dikirim      DATETIME NULL,
  tanggal_diterima     DATETIME NULL,
  CHECK (id_pengirim <> id_penerima),
  FOREIGN KEY (id_pengirim) REFERENCES fasilitas(id_fasilitas),
  FOREIGN KEY (id_penerima) REFERENCES fasilitas(id_fasilitas),
  FOREIGN KEY (id_obat)     REFERENCES obat(id_obat)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. LOG AUDIT (jejak audit, diisi otomatis oleh trigger)
-- ---------------------------------------------------------------------
CREATE TABLE log_audit (
  id_log       INT AUTO_INCREMENT PRIMARY KEY,
  waktu        DATETIME DEFAULT CURRENT_TIMESTAMP,
  nama_tabel   VARCHAR(20)  NOT NULL,
  id_referensi VARCHAR(30)  NOT NULL,
  aksi         VARCHAR(40)  NOT NULL,
  detail       VARCHAR(255),
  oleh         VARCHAR(80)
) ENGINE=InnoDB;

-- =====================================================================
-- VIEW PERHITUNGAN (sesuai dokumen Indikator MedShare)
-- =====================================================================

-- V0. Jarak antarfasilitas dari koordinat (pengganti tabel jarak)
--     Haversine: jarak garis lurus di permukaan bumi (R = 6371 km)
--     estimasi_jarak_km    = jarak garis lurus x faktor_jalan
--     estimasi_waktu_menit = estimasi_jarak_km / kecepatan_rata_kmj x 60
CREATE VIEW v_jarak AS
SELECT
  h.id_asal,
  h.id_tujuan,
  ROUND(h.jarak_lurus_km, 2)                                        AS jarak_lurus_km,
  ROUND(h.jarak_lurus_km * p.faktor_jalan, 1)                       AS estimasi_jarak_km,
  ROUND(h.jarak_lurus_km * p.faktor_jalan / p.kecepatan_rata_kmj * 60) AS estimasi_waktu_menit
FROM (
  SELECT a.id_fasilitas AS id_asal,
         b.id_fasilitas AS id_tujuan,
         2 * 6371 * ASIN(SQRT(
             POWER(SIN(RADIANS(b.latitude  - a.latitude)  / 2), 2)
           + COS(RADIANS(a.latitude)) * COS(RADIANS(b.latitude))
           * POWER(SIN(RADIANS(b.longitude - a.longitude) / 2), 2)
         )) AS jarak_lurus_km
  FROM fasilitas a
  JOIN fasilitas b ON b.id_fasilitas <> a.id_fasilitas
) h
CROSS JOIN parameter p;

-- V1a. Stok per fasilitas per obat (gabungan semua batch)
--      Sisa umur memakai batch yang paling cepat kedaluwarsa (FEFO).
CREATE VIEW v_stok_fasilitas AS
SELECT
  id_fasilitas,
  id_obat,
  SUM(stok)                                              AS stok,
  MIN(CASE WHEN stok > 0 THEN tanggal_kedaluwarsa END)   AS kedaluwarsa_terdekat
FROM inventaris
GROUP BY id_fasilitas, id_obat;

-- V1b. Batch yang dikirim lebih dulu (First Expired First Out)
CREATE VIEW v_batch_fefo AS
SELECT i.id_fasilitas, i.id_obat, i.no_batch, i.stok AS stok_batch, i.tanggal_kedaluwarsa
FROM inventaris i
WHERE i.stok > 0
  AND i.no_batch = (SELECT i2.no_batch FROM inventaris i2
                    WHERE i2.id_fasilitas = i.id_fasilitas
                      AND i2.id_obat = i.id_obat
                      AND i2.stok > 0
                    ORDER BY i2.tanggal_kedaluwarsa, i2.no_batch
                    LIMIT 1);

-- V1. Perhitungan dasar + klasifikasi status per fasilitas per obat
CREATE VIEW v_analisis_stok AS
SELECT
  s.id_fasilitas,
  s.id_obat,
  f.kategori_wilayah,
  s.stok,
  ROUND(k.total_pakai / p.hari_konsumsi, 2)                         AS rkh,
  ROUND(s.stok / (k.total_pakai / p.hari_konsumsi), 1)              AS hari_persediaan,
  DATEDIFF(s.kedaluwarsa_terdekat, p.tanggal_acuan)                 AS sisa_umur_hari,
  f.hari_menuju_pengadaan,
  CASE
    WHEN s.stok = 0 THEN 'Stock out'
    WHEN s.stok / (k.total_pakai / p.hari_konsumsi)
         > DATEDIFF(s.kedaluwarsa_terdekat, p.tanggal_acuan) THEN 'Surplus'
    WHEN s.stok / (k.total_pakai / p.hari_konsumsi)
         < f.hari_menuju_pengadaan THEN 'Defisit'
    ELSE 'Aman'
  END AS status
FROM v_stok_fasilitas s
JOIN fasilitas f ON f.id_fasilitas = s.id_fasilitas
JOIN (SELECT c.id_fasilitas, c.id_obat, SUM(c.jumlah_pakai) AS total_pakai
      FROM konsumsi c CROSS JOIN parameter pp
      -- hanya pemakaian dalam jendela hari_konsumsi terakhir sebelum tanggal acuan
      WHERE c.bulan >= DATE_SUB(pp.tanggal_acuan, INTERVAL pp.hari_konsumsi DAY)
        AND c.bulan <  pp.tanggal_acuan
      GROUP BY c.id_fasilitas, c.id_obat) k
     ON k.id_fasilitas = s.id_fasilitas AND k.id_obat = s.id_obat
CROSS JOIN parameter p;

-- V2. Jumlah surplus yang dapat dibagikan / jumlah kebutuhan
CREATE VIEW v_surplus_defisit AS
SELECT
  a.*,
  CASE WHEN a.status = 'Surplus'
       THEN FLOOR(a.stok - a.rkh * a.sisa_umur_hari) ELSE 0 END      AS jumlah_surplus,
  CASE WHEN a.status IN ('Defisit','Stock out')
       THEN CEIL(a.rkh * a.hari_menuju_pengadaan - a.stok) ELSE 0 END AS jumlah_kebutuhan
FROM v_analisis_stok a;

-- V3. Kandidat matching + skor (filter kelayakan dan bobot 35/25/20/20)
--     Jarak kini diambil dari v_jarak (hasil hitung koordinat).
CREATE VIEW v_kandidat_matching AS
SELECT
  s.id_fasilitas AS pengirim,
  d.id_fasilitas AS penerima,
  s.id_obat,
  b.no_batch,
  b.tanggal_kedaluwarsa,
  (s.jumlah_surplus - COALESCE(c.terikat, 0)) AS jumlah_surplus,
  d.jumlah_kebutuhan,
  LEAST((s.jumlah_surplus - COALESCE(c.terikat, 0)), d.jumlah_kebutuhan, b.stok_batch) AS jumlah_rekomendasi,
  j.estimasi_jarak_km,
  j.estimasi_waktu_menit,
  ROUND(
    0.35 * CASE WHEN d.status = 'Stock out' THEN 100
                WHEN d.hari_persediaan < 7  THEN 80
                WHEN d.hari_persediaan <= 14 THEN 60
                ELSE 40 END
  + 0.25 * CASE WHEN s.sisa_umur_hari <= 60  THEN 100
                WHEN s.sisa_umur_hari <= 90  THEN 75
                WHEN s.sisa_umur_hari <= 180 THEN 50
                ELSE 25 END
  + 0.20 * CASE WHEN j.estimasi_jarak_km < 10  THEN 100
                WHEN j.estimasi_jarak_km <= 25 THEN 75
                WHEN j.estimasi_jarak_km <= 50 THEN 50
                ELSE 25 END
  + 0.20 * 100 * LEAST((s.jumlah_surplus - COALESCE(c.terikat, 0)), d.jumlah_kebutuhan)
               / GREATEST((s.jumlah_surplus - COALESCE(c.terikat, 0)), d.jumlah_kebutuhan)
  , 1) AS skor
FROM v_surplus_defisit s
JOIN v_surplus_defisit d
  ON d.id_obat = s.id_obat
 AND d.id_fasilitas <> s.id_fasilitas
 AND d.status IN ('Defisit','Stock out')
-- surplus yang sudah "dipesan" oleh redistribusi aktif tidak dihitung lagi
LEFT JOIN (SELECT id_pengirim, id_obat, SUM(jumlah) AS terikat FROM redistribusi
           WHERE status IN ('Direkomendasikan','Disetujui','Dikirim')
           GROUP BY id_pengirim, id_obat) c
       ON c.id_pengirim = s.id_fasilitas AND c.id_obat = s.id_obat
JOIN v_batch_fefo b ON b.id_fasilitas = s.id_fasilitas AND b.id_obat = s.id_obat
JOIN v_jarak j      ON j.id_asal = s.id_fasilitas AND j.id_tujuan = d.id_fasilitas
JOIN obat o         ON o.id_obat = s.id_obat
JOIN fasilitas fp   ON fp.id_fasilitas = s.id_fasilitas
JOIN fasilitas fd   ON fd.id_fasilitas = d.id_fasilitas
CROSS JOIN parameter p
WHERE s.status = 'Surplus'
  AND (s.jumlah_surplus - COALESCE(c.terikat, 0)) > 0
  AND d.jumlah_kebutuhan > 0
  AND s.sisa_umur_hari >= p.min_sisa_umur_hari
  AND fp.status_verifikasi = 'Terverifikasi' AND fd.status_verifikasi = 'Terverifikasi'
  AND fp.kepemilikan = fd.kepemilikan                                -- kepemilikan sama
  AND (o.rantai_dingin = 'Tidak' OR fd.punya_lemari_pendingin = 'Ya') -- syarat suhu penerima
  AND o.golongan NOT IN ('Narkotika','Psikotropika','Prekursor Farmasi');

-- V4. Rekomendasi terbaik per penerima per obat
--     Pasangan yang pernah Ditolak dilewati, sehingga otomatis muncul
--     pasangan dengan skor tertinggi berikutnya ("tidak, cari pasangan lain").
--     Penerima yang sudah punya redistribusi aktif untuk obat itu tidak muncul lagi.
CREATE VIEW v_rekomendasi AS
SELECT *
FROM (
  SELECT k.*,
         ROW_NUMBER() OVER (PARTITION BY k.penerima, k.id_obat
                            ORDER BY k.skor DESC, k.estimasi_jarak_km ASC) AS peringkat
  FROM v_kandidat_matching k
  WHERE NOT EXISTS (SELECT 1 FROM redistribusi r
                    WHERE r.id_pengirim = k.pengirim AND r.id_penerima = k.penerima
                      AND r.id_obat = k.id_obat AND r.status = 'Ditolak')
    AND NOT EXISTS (SELECT 1 FROM redistribusi r
                    WHERE r.id_penerima = k.penerima AND r.id_obat = k.id_obat
                      AND r.status IN ('Direkomendasikan','Disetujui','Dikirim'))
) x
WHERE x.peringkat = 1;

-- V5. Notifikasi (proposal 2.2.3): kedaluwarsa 90/60/30 hari, stok di bawah
--     batas minimum, rekomendasi menunggu persetujuan, dan obat dalam pengiriman.
CREATE VIEW v_notifikasi AS
SELECT i.id_fasilitas, 'Mendekati kedaluwarsa' AS jenis, i.id_obat,
       CONCAT('Batch ', i.no_batch, ' kedaluwarsa dalam ',
              DATEDIFF(i.tanggal_kedaluwarsa, p.tanggal_acuan), ' hari (tahap ',
              CASE WHEN DATEDIFF(i.tanggal_kedaluwarsa, p.tanggal_acuan) <= p.peringatan_3_hari THEN p.peringatan_3_hari
                   WHEN DATEDIFF(i.tanggal_kedaluwarsa, p.tanggal_acuan) <= p.peringatan_2_hari THEN p.peringatan_2_hari
                   ELSE p.peringatan_1_hari END, ' hari)') AS pesan
FROM inventaris i CROSS JOIN parameter p
WHERE i.stok > 0 AND DATEDIFF(i.tanggal_kedaluwarsa, p.tanggal_acuan) <= p.peringatan_1_hari
UNION ALL
SELECT a.id_fasilitas, 'Stok di bawah batas minimum', a.id_obat,
       CASE WHEN a.status = 'Stock out'
            THEN CONCAT('Stok kosong, pengadaan berikutnya ', a.hari_menuju_pengadaan, ' hari lagi')
            ELSE CONCAT('Defisit: stok cukup untuk ', REPLACE(a.hari_persediaan, '.', ','),
                        ' hari, pengadaan berikutnya ', a.hari_menuju_pengadaan, ' hari lagi') END
FROM v_analisis_stok a
WHERE a.status IN ('Defisit','Stock out')
UNION ALL
SELECT r.id_pengirim, 'Menunggu persetujuan', r.id_obat,
       CONCAT('Rekomendasi #', r.id_redistribusi, ': kirim ', r.jumlah, ' ke ', r.id_penerima)
FROM redistribusi r
WHERE r.status = 'Direkomendasikan' AND r.persetujuan_pengirim = 'Menunggu'
UNION ALL
SELECT r.id_penerima, 'Menunggu persetujuan', r.id_obat,
       CONCAT('Rekomendasi #', r.id_redistribusi, ': terima ', r.jumlah, ' dari ', r.id_pengirim)
FROM redistribusi r
WHERE r.status = 'Direkomendasikan' AND r.persetujuan_penerima = 'Menunggu'
UNION ALL
SELECT r.id_penerima, 'Obat dalam pengiriman', r.id_obat,
       CONCAT('Redistribusi #', r.id_redistribusi, ' dikirim, lakukan pemeriksaan dan serah terima')
FROM redistribusi r
WHERE r.status = 'Dikirim';

-- =====================================================================
-- TRIGGER (aturan alur kerja + jejak audit)
-- =====================================================================
DELIMITER $$

-- T1. Rekomendasi baru tercatat di log audit
CREATE TRIGGER trg_redistribusi_ai AFTER INSERT ON redistribusi
FOR EACH ROW
BEGIN
  INSERT INTO log_audit (nama_tabel, id_referensi, aksi, detail, oleh)
  VALUES ('redistribusi', NEW.id_redistribusi, 'Direkomendasikan',
          CONCAT(NEW.id_pengirim, ' -> ', NEW.id_penerima, ', ', NEW.id_obat,
                 ' batch ', NEW.no_batch, ', jumlah ', NEW.jumlah), COALESCE(@app_user, CURRENT_USER()));
END$$

-- T2. Aturan perpindahan status (verifikasi + urutan alur kerja)
CREATE TRIGGER trg_redistribusi_bu BEFORE UPDATE ON redistribusi
FOR EACH ROW
BEGIN
  -- Satu pihak menolak -> Ditolak (sistem lalu mencari pasangan lain lewat v_rekomendasi)
  IF OLD.status = 'Direkomendasikan'
     AND (NEW.persetujuan_pengirim = 'Tolak' OR NEW.persetujuan_penerima = 'Tolak'
          OR NEW.persetujuan_dinkes = 'Tolak') THEN
    SET NEW.status = 'Ditolak';
  -- Ketiga pihak setuju -> Disetujui
  ELSEIF OLD.status = 'Direkomendasikan'
     AND NEW.persetujuan_pengirim = 'Setuju' AND NEW.persetujuan_penerima = 'Setuju'
     AND NEW.persetujuan_dinkes = 'Setuju' THEN
    SET NEW.status = 'Disetujui', NEW.tanggal_disetujui = NOW();
  END IF;

  IF NEW.status = 'Disetujui' AND OLD.status <> 'Disetujui'
     AND NOT (NEW.persetujuan_pengirim = 'Setuju' AND NEW.persetujuan_penerima = 'Setuju'
              AND NEW.persetujuan_dinkes = 'Setuju') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Belum disetujui pengirim, penerima, dan dinas kesehatan';
  END IF;

  IF NEW.status = 'Dikirim' AND OLD.status <> 'Dikirim' THEN
    IF OLD.status <> 'Disetujui' THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Obat hanya boleh dikirim setelah status Disetujui';
    END IF;
    SET NEW.tanggal_dikirim = NOW();
  END IF;

  IF NEW.status = 'Diterima' AND OLD.status <> 'Diterima' THEN
    IF OLD.status <> 'Dikirim' THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Serah terima hanya untuk obat yang sudah Dikirim';
    END IF;
    IF NEW.hasil_pemeriksaan IS NULL OR NEW.hasil_pemeriksaan <> 'Sesuai' THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Isi hasil_pemeriksaan = Sesuai sebelum konfirmasi serah terima';
    END IF;
    SET NEW.tanggal_diterima = NOW();
  END IF;
END$$

-- T3. Setelah status berubah: catat audit; saat Diterima perbarui stok kedua fasilitas
CREATE TRIGGER trg_redistribusi_au AFTER UPDATE ON redistribusi
FOR EACH ROW
BEGIN
  IF NEW.status <> OLD.status THEN
    INSERT INTO log_audit (nama_tabel, id_referensi, aksi, detail, oleh)
    VALUES ('redistribusi', NEW.id_redistribusi, NEW.status,
            CONCAT('Status ', OLD.status, ' -> ', NEW.status,
                   COALESCE(CONCAT(', catatan: ', NEW.catatan), '')), COALESCE(@app_user, CURRENT_USER()));
  END IF;

  IF NEW.status = 'Diterima' AND OLD.status = 'Dikirim' THEN
    -- stok pengirim berkurang (CHECK stok >= 0 menolak bila stok tidak cukup)
    UPDATE inventaris
       SET stok = stok - NEW.jumlah
     WHERE id_fasilitas = NEW.id_pengirim AND id_obat = NEW.id_obat AND no_batch = NEW.no_batch;
    -- stok penerima bertambah (batch baru dibuat bila belum ada)
    INSERT INTO inventaris (id_fasilitas, id_obat, no_batch, stok, tanggal_kedaluwarsa, sumber_input)
    VALUES (NEW.id_penerima, NEW.id_obat, NEW.no_batch, NEW.jumlah, NEW.tanggal_kedaluwarsa, 'Manual')
    ON DUPLICATE KEY UPDATE stok = stok + NEW.jumlah;
  END IF;
END$$

-- T4 & T5. Setiap perubahan stok tercatat di log audit
CREATE TRIGGER trg_inventaris_ai AFTER INSERT ON inventaris
FOR EACH ROW
BEGIN
  INSERT INTO log_audit (nama_tabel, id_referensi, aksi, detail, oleh)
  VALUES ('inventaris', CONCAT(NEW.id_fasilitas, '/', NEW.id_obat, '/', COALESCE(NEW.no_batch, '-')),
          'Batch baru', CONCAT('Stok awal ', NEW.stok), COALESCE(@app_user, CURRENT_USER()));
END$$

CREATE TRIGGER trg_inventaris_au AFTER UPDATE ON inventaris
FOR EACH ROW
BEGIN
  IF NEW.stok <> OLD.stok THEN
    INSERT INTO log_audit (nama_tabel, id_referensi, aksi, detail, oleh)
    VALUES ('inventaris', CONCAT(NEW.id_fasilitas, '/', NEW.id_obat, '/', COALESCE(NEW.no_batch, '-')),
            'Perubahan stok', CONCAT(OLD.stok, ' -> ', NEW.stok), COALESCE(@app_user, CURRENT_USER()));
  END IF;
END$$

DELIMITER ;

-- =====================================================================
-- CONTOH QUERY (jalankan satu per satu untuk melihat hasilnya)
-- =====================================================================

-- a. Rekap status per fasilitas (ringkasan untuk dinas kesehatan)
SELECT id_fasilitas, kategori_wilayah,
       SUM(status = 'Aman')      AS aman,
       SUM(status = 'Surplus')   AS surplus,
       SUM(status = 'Defisit')   AS defisit,
       SUM(status = 'Stock out') AS stock_out
FROM v_analisis_stok
GROUP BY id_fasilitas, kategori_wilayah;

-- b. Persentase status keseluruhan (bandingkan dengan acuan Enrekang)
SELECT status, COUNT(*) AS jumlah,
       ROUND(100 * COUNT(*) / (SELECT COUNT(*) FROM v_analisis_stok), 1) AS persen
FROM v_analisis_stok
GROUP BY status;

-- c. Obat yang akan kedaluwarsa dalam 90 hari
SELECT a.id_fasilitas, o.nama_generik, o.kekuatan, a.stok, a.sisa_umur_hari
FROM v_analisis_stok a
JOIN obat o ON o.id_obat = a.id_obat
WHERE a.sisa_umur_hari <= 90
ORDER BY a.sisa_umur_hari;

-- d. Rekomendasi terbaik untuk setiap fasilitas yang kekurangan obat
SELECT r.penerima, o.nama_generik, r.pengirim, r.no_batch, r.jumlah_rekomendasi,
       r.estimasi_jarak_km, r.estimasi_waktu_menit, r.skor
FROM v_rekomendasi r
JOIN obat o ON o.id_obat = r.id_obat
ORDER BY r.skor DESC;

-- e. Estimasi jarak dan waktu tempuh dari satu fasilitas (contoh: Puskesmas Pulau)
SELECT j.id_tujuan, f.nama_fasilitas, j.jarak_lurus_km, j.estimasi_jarak_km, j.estimasi_waktu_menit
FROM v_jarak j
JOIN fasilitas f ON f.id_fasilitas = j.id_tujuan
WHERE j.id_asal = 'FK07'
ORDER BY j.estimasi_jarak_km;

-- f. Daftar notifikasi per fasilitas
SELECT * FROM v_notifikasi ORDER BY id_fasilitas, jenis;

-- g. Waktu sinkronisasi terakhir (data lebih dari 2 hari ditandai)
SELECT f.id_fasilitas, f.nama_fasilitas, f.terakhir_sinkron,
       DATEDIFF(p.tanggal_acuan, f.terakhir_sinkron) AS umur_data_hari,
       IF(DATEDIFF(p.tanggal_acuan, f.terakhir_sinkron) > 2, 'Perlu sinkron', 'Mutakhir') AS keterangan
FROM fasilitas f CROSS JOIN parameter p
ORDER BY f.terakhir_sinkron;

-- =====================================================================
-- SIMULASI SATU SIKLUS ALUR KERJA (opsional)
-- Hapus tanda komentar /* dan */ lalu jalankan baris per baris.
-- =====================================================================
/*
-- 1) Matching -> simpan rekomendasi terbaik sebagai transaksi
INSERT INTO redistribusi (id_pengirim, id_penerima, id_obat, no_batch, tanggal_kedaluwarsa,
                          jumlah, estimasi_jarak_km, estimasi_waktu_menit, skor_matching)
SELECT pengirim, penerima, id_obat, no_batch, tanggal_kedaluwarsa,
       jumlah_rekomendasi, estimasi_jarak_km, estimasi_waktu_menit, skor
FROM v_rekomendasi;

-- 2) Notifikasi terkirim -> lihat v_notifikasi
SELECT * FROM v_notifikasi WHERE jenis = 'Menunggu persetujuan';

-- 3) Persetujuan (contoh transaksi nomor 1)
UPDATE redistribusi SET persetujuan_pengirim = 'Setuju' WHERE id_redistribusi = 1;
UPDATE redistribusi SET persetujuan_penerima = 'Setuju' WHERE id_redistribusi = 1;
UPDATE redistribusi SET persetujuan_dinkes   = 'Setuju' WHERE id_redistribusi = 1;  -- status otomatis Disetujui

-- 4) Pengiriman sesuai CDOB
UPDATE redistribusi SET status = 'Dikirim' WHERE id_redistribusi = 1;

-- 5) Serah terima: penerima memeriksa jenis, jumlah, batch, kedaluwarsa, kondisi
UPDATE redistribusi SET hasil_pemeriksaan = 'Sesuai', status = 'Diterima' WHERE id_redistribusi = 1;

-- 6) Stok kedua fasilitas sudah diperbarui + jejak audit
SELECT * FROM log_audit ORDER BY id_log;

-- Contoh penolakan: transaksi nomor 2 ditolak -> v_rekomendasi menampilkan pasangan lain
UPDATE redistribusi SET persetujuan_penerima = 'Tolak', catatan = 'Lemari penyimpanan penuh'
WHERE id_redistribusi = 2;
*/

# MedShare

**Platform web untuk redistribusi obat antarfasilitas kesehatan**

Di satu puskesmas, obat bisa menumpuk sampai kedaluwarsa. Di puskesmas lain, obat yang sama justru habis, terutama di daerah terpencil. MedShare menghubungkan data stok semua fasilitas dalam satu kabupaten, mencari fasilitas yang kelebihan dan kekurangan obat yang sama, lalu merekomendasikan pasangan pengiriman terbaik. Setiap pengiriman tercatat sampai obat diterima.

> Semua data fasilitas, stok, dan konsumsi di dalamnya adalah **data simulasi**.

![Halaman rekomendasi MedShare](docs/screenshots/rekomendasi.png)

---

## Daftar isi

- [Fitur](#fitur)
- [Cara kerja](#cara-kerja)
- [Teknologi](#teknologi)
- [Menjalankan di komputer sendiri](#menjalankan-di-komputer-sendiri)
- [Akun contoh](#akun-contoh)
- [Alur yang bisa dicoba](#alur-yang-bisa-dicoba)
- [Struktur database](#struktur-database)
- [Struktur folder](#struktur-folder)
- [Membagikan lewat link online](#membagikan-lewat-link-online-opsional)
- [Keterbatasan](#keterbatasan)

---

## Fitur

**Untuk petugas farmasi fasilitas**
- Mencatat stok per nomor batch, manual atau dengan mengunggah file CSV dari Excel. Baris yang tidak wajar (stok negatif, kode obat tidak dikenal, tanggal kosong) ditolak otomatis.
- Mencatat pemakaian obat bulanan (pola LPLPO).
- Melihat status setiap obat: aman, surplus, defisit, atau stock out.
- Mengajukan permintaan obat ke fasilitas yang punya surplus, dengan pilihan pengirim yang sudah diurutkan berdasarkan skor.
- Menyetujui, mengirim, dan menerima obat, lengkap dengan daftar periksa CDOB saat serah terima.

**Untuk Dinas Kesehatan**
- Memvalidasi pendaftaran fasilitas dan izin praktik penanggung jawab farmasi.
- Memantau sebaran status stok di seluruh kabupaten.
- Menerbitkan rekomendasi redistribusi dan menyetujui pengiriman obat milik pemerintah.
- Mengelola daftar baku obat (mengacu Formularium Nasional) dan parameter perhitungan.

**Untuk semua pengguna**
- Peta fasilitas dengan estimasi jarak dan waktu tempuh antarfasilitas.
- Notifikasi obat mendekati kedaluwarsa (90, 60, dan 30 hari), stok di bawah batas minimum, dan permintaan yang menunggu persetujuan.
- Log audit yang mencatat setiap perubahan stok dan status pengiriman.

| Beranda Dinas Kesehatan | Detail redistribusi |
|---|---|
| ![Beranda](docs/screenshots/beranda.png) | ![Detail redistribusi](docs/screenshots/detail-redistribusi.png) |

---

## Cara kerja

```mermaid
flowchart LR
    A[Input stok] --> B[Klasifikasi status]
    B --> C[Matching<br>surplus ↔ defisit]
    C --> D[Notifikasi]
    D --> E{Disetujui<br>3 pihak?}
    E -- Tidak --> C
    E -- Ya --> F[Pengiriman<br>sesuai CDOB]
    F --> G[Serah terima<br>+ log audit]
    G --> H[Stok diperbarui]
    H --> A
```

### 1. Klasifikasi stok

Untuk setiap pasangan fasilitas dan obat, sistem menghitung:

| Ukuran | Rumus |
|---|---|
| Rata-rata konsumsi harian | total pemakaian 92 hari terakhir ÷ 92 |
| Hari persediaan | stok ÷ rata-rata konsumsi harian |
| Sisa umur | hari sampai batch tercepat kedaluwarsa (FEFO) |

Lalu status ditentukan:

| Status | Kondisi |
|---|---|
| **Stock out** | stok = 0 |
| **Surplus** | hari persediaan > sisa umur (obat akan kedaluwarsa sebelum habis) |
| **Defisit** | hari persediaan < hari menuju pengadaan berikutnya |
| **Aman** | selain kondisi di atas |

Jumlah yang bisa dibagikan = stok − (rata-rata harian × sisa umur).
Jumlah yang dibutuhkan = rata-rata harian × hari menuju pengadaan − stok.

### 2. Matching dan skor

Fasilitas yang surplus hanya dipasangkan dengan fasilitas yang defisit jika:
- sisa umur obat minimal 30 hari,
- kepemilikan kedua fasilitas sama (pemerintah dengan pemerintah),
- penerima punya lemari pendingin untuk obat rantai dingin,
- obat bukan golongan narkotika, psikotropika, atau prekursor.

Setiap pasangan yang lolos diberi skor 0–100:

| Komponen | Bobot | Nilai lebih tinggi jika |
|---|---|---|
| Urgensi penerima | 35% | stok penerima kosong atau hampir habis |
| Sisa umur obat | 25% | obat pengirim makin dekat kedaluwarsa |
| Jarak | 20% | fasilitas makin dekat |
| Kecocokan jumlah | 20% | jumlah surplus makin mendekati kebutuhan |

Jarak dihitung dari koordinat dengan rumus Haversine, dikali faktor jalan 1,3, lalu dibagi kecepatan rata-rata 30 km/jam untuk mendapat estimasi waktu tempuh. Jika satu pasangan ditolak, sistem otomatis menampilkan pasangan dengan skor tertinggi berikutnya.

### 3. Persetujuan dan serah terima

Obat baru boleh dikirim setelah **pengirim, penerima, dan Dinas Kesehatan** menyetujui. Aturan ini dijaga oleh trigger di database, sehingga urutan status tidak bisa dilompati. Saat penerima mengonfirmasi serah terima, stok pengirim berkurang dan stok penerima bertambah secara otomatis.

---

## Teknologi

| Bagian | Teknologi |
|---|---|
| Backend | PHP 8 (PDO) |
| Database | MySQL 8 / MariaDB 10.2+ dengan view, trigger, dan CHECK constraint |
| Frontend | HTML, CSS, JavaScript |
| Peta | Leaflet + OpenStreetMap, geocoding Nominatim |
| Server lokal | XAMPP |

Keamanan dasar yang sudah diterapkan: password di-hash (`password_hash`), token CSRF di setiap formulir, prepared statement untuk semua query, dan pembatasan halaman berdasarkan peran.

---

## Menjalankan di komputer sendiri

### Yang dibutuhkan
- [XAMPP](https://www.apachefriends.org/) versi 8.x (sudah berisi PHP dan MariaDB)
- Koneksi internet untuk memuat peta dan font (aplikasi tetap berjalan tanpa internet, hanya peta yang tidak tampil)

### Langkah

1. **Unduh projek ini.** Klik tombol hijau **Code → Download ZIP** di halaman GitHub, lalu ekstrak. Ganti nama folder hasil ekstrak (misalnya `medshare-main`) menjadi `medshare`.
   Atau dengan Git:
   ```bash
   git clone https://github.com/<username>/medshare.git
   ```

2. **Pindahkan folder** `medshare` ke `C:\xampp\htdocs\` (Mac: `/Applications/XAMPP/htdocs/`).

3. **Nyalakan server.** Buka XAMPP Control Panel, lalu klik **Start** pada **Apache** dan **MySQL**.

4. **Pasang database.** Buka [http://localhost/medshare/setup.php](http://localhost/medshare/setup.php), lalu klik **Pasang database**. Halaman ini membuat database `medshare` lengkap dengan tabel, view, trigger, dan data simulasi.

   <details>
   <summary>Cara lain: impor manual lewat phpMyAdmin</summary>

   1. Buka [http://localhost/phpmyadmin](http://localhost/phpmyadmin).
   2. Pilih tab **Import**, pilih file `database/medshare.sql`, lalu klik **Go**.

   File ini menghapus dan membuat ulang database `medshare`, jadi aman diimpor ulang.
   </details>

5. **Buka aplikasi** di [http://localhost/medshare](http://localhost/medshare) dan masuk dengan salah satu akun contoh di bawah.

Jika MySQL Anda memakai password untuk user `root`, ubah nilai `db_pass` di `config.php`. Untuk mengembalikan data ke kondisi awal kapan saja, buka lagi `setup.php` dan pilih **Pasang ulang database**.

---

## Akun contoh

| Peran | Username | Password |
|---|---|---|
| Dinas Kesehatan | `dinkes` | `dinkes123` |
| Petugas farmasi FK01–FK07 | `fk01` … `fk07` | `medshare123` |

| Kode | Fasilitas (simulasi) | Wilayah |
|---|---|---|
| FK01 | RSUD Kabupaten | Perkotaan |
| FK02 | Puskesmas Kota | Perkotaan |
| FK03 | Puskesmas Pesisir | Perdesaan |
| FK04 | Puskesmas Lembah | Perdesaan |
| FK05 | Puskesmas Perbukitan | Terpencil |
| FK06 | Puskesmas Hulu Sungai | Terpencil |
| FK07 | Puskesmas Pulau | Sangat terpencil |

---

## Alur yang bisa dicoba

1. **Daftar fasilitas baru.** Di halaman masuk, pilih **Daftarkan fasilitas**, isi data, lalu tentukan lokasi di peta. Akun berstatus *Menunggu*.
2. **Validasi.** Masuk sebagai `dinkes` → **Verifikasi Akun** → **Validasi & aktifkan**.
3. **Input stok.** Masuk sebagai petugas → **Stok Obat**. Coba unggah `contoh_data/stok_kiriman_baru.csv` (data benar) dan `contoh_data/stok_contoh_kesalahan.csv` (berisi baris yang akan ditolak).
4. **Ajukan permintaan.** Masuk sebagai fasilitas yang kekurangan (misalnya `fk05`) → **Permintaan Obat** → **Ajukan permintaan**. Dinas Kesehatan juga bisa menerbitkan semua rekomendasi sekaligus dari menu **Rekomendasi**.
5. **Setujui.** Fasilitas pengirim dan `dinkes` menekan **Setujui** di menu **Redistribusi**.
6. **Kirim.** Pengirim memilih **Kirim obat** dan mencentang konfirmasi CDOB.
7. **Serah terima.** Penerima memeriksa obat dan memilih **Serah terima**. Stok kedua fasilitas langsung berubah dan tercatat di **Log Audit**.

---

## Struktur database

```mermaid
erDiagram
    fasilitas ||--o{ akun : "punya"
    fasilitas ||--o{ inventaris : "menyimpan"
    fasilitas ||--o{ konsumsi : "mencatat"
    obat ||--o{ inventaris : ""
    obat ||--o{ konsumsi : ""
    obat ||--o{ redistribusi : ""
    fasilitas ||--o{ redistribusi : "mengirim / menerima"

    fasilitas {
        varchar id_fasilitas PK
        varchar nama_fasilitas
        decimal latitude
        decimal longitude
        enum kategori_wilayah
        varchar kepemilikan
        int hari_menuju_pengadaan
        enum punya_lemari_pendingin
        enum status_verifikasi
    }
    akun {
        int id_akun PK
        varchar id_fasilitas FK
        varchar username
        varchar password_hash
        enum peran
        enum status
    }
    obat {
        varchar id_obat PK
        varchar nama_generik
        varchar kekuatan
        varchar golongan
        enum rantai_dingin
    }
    inventaris {
        int id_inventaris PK
        varchar id_fasilitas FK
        varchar id_obat FK
        varchar no_batch
        int stok
        date tanggal_kedaluwarsa
    }
    konsumsi {
        varchar id_fasilitas PK
        varchar id_obat PK
        date bulan PK
        int jumlah_pakai
    }
    redistribusi {
        int id_redistribusi PK
        varchar id_pengirim FK
        varchar id_penerima FK
        varchar id_obat FK
        int jumlah
        decimal skor_matching
        enum status
    }
```

Tabel pendukung: `parameter` (tanggal acuan, ambang peringatan, faktor jalan, kecepatan rata-rata) dan `log_audit`.

| View | Isi |
|---|---|
| `v_jarak` | Jarak dan waktu tempuh antarfasilitas dari koordinat (Haversine) |
| `v_stok_fasilitas`, `v_batch_fefo` | Total stok per obat dan batch yang dikirim lebih dulu |
| `v_analisis_stok` | Rata-rata konsumsi, hari persediaan, sisa umur, dan status |
| `v_surplus_defisit` | Jumlah yang bisa dibagikan dan jumlah yang dibutuhkan |
| `v_kandidat_matching` | Semua pasangan yang lolos syarat, beserta skornya |
| `v_rekomendasi` | Pasangan terbaik untuk setiap fasilitas dan obat |
| `v_notifikasi` | Daftar notifikasi per fasilitas |

| Trigger | Fungsi |
|---|---|
| `trg_redistribusi_bu` | Menjaga urutan status dan syarat persetujuan tiga pihak |
| `trg_redistribusi_au` | Memperbarui stok kedua fasilitas saat serah terima, mencatat log |
| `trg_redistribusi_ai`, `trg_inventaris_ai`, `trg_inventaris_au` | Mencatat setiap rekomendasi dan perubahan stok ke `log_audit` |

---

## Struktur folder

```
medshare/
├── index.php            # Arahkan ke login atau beranda
├── setup.php            # Pemasang database otomatis (hanya dari localhost)
├── config.php           # Koneksi database
├── login.php, register.php, logout.php
├── dashboard.php        # Beranda (petugas & Dinas Kesehatan)
├── stok.php             # Input stok per batch, unggah CSV
├── konsumsi.php         # Pemakaian bulanan
├── analisis.php         # Klasifikasi status stok
├── rekomendasi.php      # Matching & permintaan obat
├── redistribusi.php     # Persetujuan, pengiriman, serah terima
├── notifikasi.php, fasilitas.php, audit.php
├── verifikasi.php, obat.php, pengaturan.php   # Khusus Dinas Kesehatan
├── inc/app.php          # Koneksi, sesi, keamanan, helper, tata letak
├── assets/              # CSS dan JavaScript
├── database/medshare.sql
├── contoh_data/         # Contoh file CSV untuk diunggah
├── link_online/         # Skrip membagikan aplikasi lewat Cloudflare Tunnel
└── docs/screenshots/
```

---

## Membagikan lewat link online (opsional)

Folder `link_online` berisi skrip untuk membuat link publik sementara, misalnya untuk demo ke dosen atau teman.

1. Pasang cloudflared sekali saja: `winget install --id Cloudflare.cloudflared`
2. Pastikan MySQL di XAMPP sudah **Start**.
3. Jalankan `link_online/jalankan_link_online.bat`, lalu bagikan link `https://....trycloudflare.com` yang muncul.

Selama link aktif, folder `database`, `inc`, file konfigurasi, dan `setup.php` tidak bisa dibuka dari luar.

---

## Keterbatasan

- Semua data adalah simulasi. Struktur tabel obat mengacu Formularium Nasional, tetapi nama fasilitas, koordinat, stok, dan konsumsi dibuat untuk pengujian.
- Sebaran status stok disetel mendekati hasil penelitian di Kabupaten Enrekang (aman 56%, berlebih 29,1%, kurang 10,5%, kosong 4,4%).
- Jarak adalah perkiraan dari garis lurus, bukan rute jalan yang sebenarnya.
- Notifikasi baru tampil di dalam aplikasi. Pengiriman lewat email atau WhatsApp belum dibuat.
- Tanggal acuan perhitungan diatur tetap (1 November 2026) agar hasil analisis konsisten. Nilainya bisa diubah di menu **Pengaturan**.

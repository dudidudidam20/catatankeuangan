# Catatan Keuangan — Aplikasi Manajemen Finansial & Akuntansi Pribadi

**Catatan Keuangan** adalah aplikasi web manajemen keuangan pribadi berbasis **PHP Native** dan **MySQL** yang dirancang dengan prinsip akuntansi dasar, pengendalian internal saldo, dan pelaporan keuangan yang komprehensif. Aplikasi ini memudahkan pengguna mencatat pemasukan, pengeluaran, mutasi pindah buku antar-dompet, perencanaan anggaran bulanan, analisis kesehatan finansial, hingga pemulihan data transaksi (*audit trail*).

---

## Fitur Utama

### 1. Autentikasi & Keamanan Akun
* **Registrasi & Login Aman:** Menggunakan *password hashing* (`password_hash` / `password_verify`) dan proteksi sesi berbasis PHP Session.
* **Lupa Kata Sandi (*Self-Service Password Reset*):** Pemulihan kata sandi mandiri melalui verifikasi email terdaftar dan **Kode Pemulihan Keamanan (PIN)** yang dapat diatur secara fleksibel pada halaman profil.
* **Perlindungan CSRF & SQL Injection:** Seluruh formulir dilindungi dengan *CSRF Token* dan seluruh kueri database menggunakan *PDO Prepared Statements*.
* **Manajemen Profil & Avatar:** Pengguna dapat memperbarui nama, mengatur target tabungan bulanan, mengubah PIN pemulihan, serta mengunggah foto profil (JPG/PNG/WEBP maksimal 2 MB) atau mengembalikannya ke avatar inisial default.

### 2. Pencatatan Transaksi & Pengendalian Internal
* **Tiga Jenis Mutasi Keuangan:** Mendukung pencatatan **Pemasukan (*Income*)**, **Pengeluaran (*Expense*)**, dan **Pindah Buku / Transfer Antar-Dompet (*Transfer*)**.
* **Validasi Anti Saldo Minus:** Sistem otomatis menolak transaksi pengeluaran atau transfer apabila nominal melebihi saldo yang tersedia pada dompet asal.
* **Transaksi Atomik Database:** Menggunakan `beginTransaction()`, `commit()`, dan `rollBack()` sehingga pencatatan mutasi dan pembaruan saldo dompet selalu sinkron.
* **Pencarian & Filter Lanjutan:** Filter riwayat transaksi berdasarkan rentang tanggal, jenis transaksi, kategori, akun dompet, maupun kata kunci judul/catatan.

### 3. Manajemen Dompet & Akun Kas (`accounts.php`)
* **Multi-Dompet:** Kelola berbagai sumber dana (Tunai/Cash, Rekening Bank, E-Wallet, dan lainnya) beserta pemantauan total saldo bersih secara *real-time*.
* **Proteksi Integritas Referensial:** Dompet yang belum memiliki riwayat transaksi dapat dihapus permanen, sedangkan dompet yang sudah terikat transaksi dapat **Dinonaktifkan** agar tidak muncul di formulir transaksi baru tanpa merusak histori laporan keuangan lama.

### 4. Pemulihan Data / *Recycle Bin* (`trash.php`)
* **Jejak Audit (*Soft Delete*):** Transaksi yang dihapus tidak langsung hilang dari database, melainkan diarsipkan dengan penanda waktu `deleted_at` sambil otomatis mengembalikan saldo dompet terkait.
* **Pemulihan Satu Klik (*Restore*):** Pengguna dapat memulihkan transaksi yang terhapus beserta penyesuaian ulang saldo dompet (dengan validasi kecukupan saldo), atau menghapusnya secara permanen.

### 5. Perencanaan Anggaran & Analisis Finansial
* **Kelola Anggaran Bulanan (`budgets.php`):** Tetapkan batas anggaran keseluruhan maupun per kategori pengeluaran setiap bulan lengkap dengan indikator progres visual.
* **Dashboard & Grafik Interaktif (`dashboard.php`):** Ringkasan total saldo bersih, arus kas bulan berjalan, grafik tren 6 bulan terakhir, dan diagram distribusi pengeluaran menggunakan Chart.js.
* **Analisis & Saran Otomatis (`analysis.php`):** Evaluasi rasio tabungan (*savings rate*), perbandingan pengeluaran antar-bulan, dan rekomendasi pengelolaan keuangan.

### 6. Laporan, Impor CSV & Ekspor PDF
* **Laporan Keuangan (`reports.php`):** Rekapitulasi laporan arus kas dan rincian per kategori berdasarkan periode tertentu.
* **Impor Massal CSV (`import.php`):** Mendukung unggah riwayat transaksi secara massal menggunakan template file `.csv`.
* **Ekspor & Cetak PDF (`export.php`):** Ekspor data transaksi ke format CSV/Excel atau cetak laporan siap simpan ke PDF.

### 7. Antarmuka Responsif & *Collapsible Sidebar*
* Dibangun dengan **Bootstrap 5.3** dan **Bootstrap Icons**.
* Dilengkapi fitur **Sidebar Ramping (*Mini Sidebar*)** yang dapat dibuka-tutup pada layar desktop dengan penyimpanan status dan posisi guliran otomatis menggunakan `localStorage`.

---

## Teknologi yang Digunakan

* **Backend:** PHP 7.4 / 8.x (PDO Extension)
* **Database:** MySQL 8.0 / MariaDB
* **Frontend:** HTML5, CSS3, JavaScript (Vanilla ES6), Bootstrap 5.3.3, Bootstrap Icons 1.11.3
* **Visualisasi Data:** Chart.js

---

## Struktur Direktori Proyek

```text
catatankeuangan/
├── assets/
│   ├── css/
│   │   └── style.css               # Kustomisasi gaya antarmuka & mode mini sidebar
│   ├── images/
│   │   └── favicon.jpeg            # Aset gambar cadangan
│   └── js/
│       └── main.js                 # Format Rupiah, toggle sidebar & memori scroll
├── config/
│   └── database.php                # Konfigurasi koneksi PDO MySQL
├── database/
│   └── catatankeuangan_db.sql      # Skema database & data awal
├── includes/
│   ├── auth.php                    # Middleware autentikasi & manajemen sesi
│   ├── csrf.php                    # Generator & validator token keamanan CSRF
│   ├── footer.php                  # Template footer & pemuatan skrip JS
│   ├── functions.php               # Fungsi pembantu (format Rupiah, tanggal, sanitasi)
│   ├── header.php                  # Template header, ikon tab SVG & top navbar
│   ├── seed_defaults.php           # Inisialisasi kategori & dompet bawaan user baru
│   └── sidebar.php                 # Navigasi menu samping responsif
├── uploads/
│   └── avatars/                    # Direktori penyimpanan foto profil pengguna
├── accounts.php                    # Halaman Manajemen Dompet & Akun Kas
├── analysis.php                    # Halaman Analisis & Saran Finansial
├── budgets.php                     # Halaman Kelola Anggaran Bulanan
├── dashboard.php                   # Halaman Utama & Ringkasan Grafik
├── export.php                      # Halaman Ekspor CSV & Cetak Laporan PDF
├── forgot_password.php             # Halaman Pemulihan Kata Sandi (PIN)
├── import.php                      # Halaman Impor Transaksi dari CSV
├── index.php                       # Pengarah halaman utama (Entry Point)
├── login.php                       # Halaman Masuk Akun
├── logout.php                      # Proses Keluar Akun
├── profile.php                     # Halaman Pengaturan Profil, Avatar & PIN Pemulihan
├── README.md                       # Dokumentasi proyek
├── register.php                    # Halaman Pendaftaran Akun Baru
├── reports.php                     # Halaman Laporan Keuangan Periodik
├── transaction_add.php             # Formulir Tambah Transaksi Baru
├── transaction_delete.php          # Handler Soft Delete Transaksi & Penyesuaian Saldo
├── transaction_edit.php            # Formulir Ubah Transaksi
├── transactions.php                # Halaman Daftar & Filter Riwayat Transaksi
└── trash.php                       # Halaman Pemulihan Transaksi (Recycle Bin)
```

---

## Panduan Instalasi Lokal

1. **Siapkan Lingkungan Server Lokal:**
   Pastikan **XAMPP**, **Laragon**, atau **PHP Built-in Server** beserta layanan **MySQL** sudah berjalan.
2. **Salin Folder Proyek:**
   Letakkan folder `catatankeuangan` ke dalam direktori web server Anda (misalnya `C:\xampp\htdocs\catatankeuangan`).
3. **Impor Database:**
   * Buka **phpMyAdmin** (`http://localhost/phpmyadmin`).
   * Buat database baru bernama `catatankeuangan_db`.
   * Pilih database tersebut, buka tab **Import**, pilih file `database/catatankeuangan_db.sql`, lalu klik **Go / Import**.
4. **Sesuaikan Konfigurasi Koneksi (Jika Perlu):**
   Buka file `config/database.php` dan pastikan `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASS` sesuai dengan pengaturan MySQL lokal Anda.
5. **Jalankan Aplikasi:**
   Buka browser dan akses `http://localhost/catatankeuangan` (atau `http://localhost:8000` jika menggunakan PHP built-in server).

---

## Kredensial Akun Demo

Untuk pengujian cepat tanpa perlu mendaftar akun baru, gunakan kredensial bawaan berikut:

* **Email:** `democatatankeuangan@gmail.com`
* **Kata Sandi:** `demo12345`
* **Kode Pemulihan (PIN):** `DEMO2026`
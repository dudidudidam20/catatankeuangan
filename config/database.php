<?php
/**
 * Konfigurasi Koneksi Database MySQL menggunakan PDO
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

// Konfigurasi Database (Default Laragon: host=localhost, user=root, pass='')
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'catatankeuangan_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// Konfigurasi Aplikasi
define('APP_NAME', 'Catatan Keuangan');
define('APP_TAGLINE', 'Kelola & Pantau Keuangan Pribadi Lebih Cerdas');

/**
 * Mendapatkan koneksi PDO singleton
 * @return PDO
 */
function get_db_connection() {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => true,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Tampilkan pesan kesalahan yang informatif namun aman
            http_response_code(500);
            echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Koneksi Database Gagal</title>';
            echo '<style>body{font-family:sans-serif;padding:40px;background:#f8fafc;color:#1e293b;} .box{max-width:600px;margin:auto;background:#fff;padding:25px;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,0.05);border-left:5px solid #ef4444;}</style></head><body>';
            echo '<div class="box"><h2>Gagal Terhubung ke Database</h2>';
            echo '<p>Tidak dapat terhubung ke MySQL pada <code>' . htmlspecialchars(DB_HOST) . '</code> dengan database <code>' . htmlspecialchars(DB_NAME) . '</code>.</p>';
            echo '<p><strong>Solusi:</strong> Pastikan Laragon / MySQL service telah berjalan (Start All di Laragon) dan database <code>' . htmlspecialchars(DB_NAME) . '</code> telah diimpor.</p>';
            echo '<small style="color:#64748b;">Error: ' . htmlspecialchars($e->getMessage()) . '</small>';
            echo '</div></body></html>';
            exit;
        }
    }

    return $pdo;
}

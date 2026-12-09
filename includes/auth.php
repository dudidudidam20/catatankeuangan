<?php
/**
 * Modul Autentikasi dan Manajemen Sesi Pengguna
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/csrf.php';

// Inisialisasi sesi dengan parameter keamanan
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

/**
 * Memeriksa apakah pengguna sedang login
 * @return bool
 */
function is_logged_in() {
    return !empty($_SESSION['user_id']);
}

/**
 * Mendapatkan ID pengguna yang sedang login
 * @return int|null
 */
function get_logged_in_user_id() {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/**
 * Mendapatkan data lengkap pengguna yang sedang aktif
 * @return array|null
 */
function get_logged_in_user() {
    $userId = get_logged_in_user_id();
    if (!$userId) {
        return null;
    }

    $pdo = get_db_connection();
    $stmt = $pdo->prepare('SELECT id, name, email, savings_target, created_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();

    if (!$user) {
        // Jika data user terhapus di database, hapus sesi
        logout_user();
        return null;
    }

    return $user;
}

/**
 * Memastikan pengguna telah login, jika belum maka redirect ke halaman login
 */
function require_login() {
    if (!is_logged_in()) {
        if (function_exists('set_flash')) {
            set_flash('danger', 'Silakan login terlebih dahulu untuk mengakses halaman ini.');
        } else {
            $_SESSION['flash_message'] = ['type' => 'danger', 'message' => 'Silakan login terlebih dahulu untuk mengakses halaman ini.'];
        }
        header('Location: login.php');
        exit;
    }
}

/**
 * Memastikan pengguna belum login (untuk halaman login/registrasi)
 */
function require_guest() {
    if (is_logged_in()) {
        header('Location: dashboard.php');
        exit;
    }
}

/**
 * Mendaftarkan sesi login pengguna
 * @param array $user
 */
function login_user($user) {
    if (!headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email'] = $user['email'];
}

/**
 * Mengakhiri sesi login pengguna
 */
function logout_user() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

<?php
/**
 * Halaman Registrasi Pengguna Baru
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seed_defaults.php';

require_guest();

$error = '';
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $error = 'Validasi keamanan CSRF token tidak valid. Silakan muat ulang halaman.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';

        if (empty($name) || empty($email) || empty($password) || empty($passwordConfirm)) {
            $error = 'Semua kolom formulir pendaftaran wajib diisi.';
        } elseif (strlen($name) < 3) {
            $error = 'Nama lengkap minimal terdiri dari 3 karakter.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format alamat email tidak valid.';
        } elseif (strlen($password) < 6) {
            $error = 'Kata sandi minimal harus 6 karakter demi keamanan akun Anda.';
        } elseif ($password !== $passwordConfirm) {
            $error = 'Konfirmasi kata sandi tidak cocok dengan kata sandi.';
        } else {
            $pdo = get_db_connection();

            // Cek apakah email sudah terdaftar
            $stmtCheck = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $stmtCheck->execute([':email' => $email]);
            if ($stmtCheck->fetch()) {
                $error = 'Alamat email ini sudah terdaftar. Silakan gunakan email lain atau langsung masuk.';
            } else {
                // Simpan user baru
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmtInsert = $pdo->prepare('INSERT INTO users (name, email, password, savings_target) VALUES (:name, :email, :password, 1000000.00)');
                $stmtInsert->execute([
                    ':name'     => $name,
                    ':email'    => $email,
                    ':password' => $hashedPassword
                ]);

                $newUserId = (int)$pdo->lastInsertId();

                // Buat kategori dan sumber dana awal secara otomatis
                seed_default_user_data($newUserId);

                // Auto login pengguna baru
                login_user([
                    'id'    => $newUserId,
                    'name'  => $name,
                    'email' => $email
                ]);

                set_flash('success', 'Selamat, akun Anda berhasil dibuat! Kategori dan akun awal telah disiapkan.');
                header('Location: dashboard.php');
                exit;
            }
        }
    }
}

$pageTitle = 'Pendaftaran Akun Baru';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle); ?> &mdash; Catatan Keuangan</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%231d4ed8'/%3E%3Cpath d='M16 24h28a4 4 0 0 1 4 4v14a4 4 0 0 1-4 4H20a4 4 0 0 1-4-4V22a4 4 0 0 1 3-3.9l21-5.2a2 2 0 0 1 2.5 1.9V24' fill='none' stroke='%23ffffff' stroke-width='4' stroke-linecap='round' stroke-linejoin='round'/%3E%3Ccircle cx='40' cy='35' r='2.5' fill='%23ffffff'/%3E%3C/svg%3E">
    <link rel="icon" type="image/jpeg" href="assets/images/favicon.jpeg?v=2">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card" style="max-width: 490px;">
        <!-- Logo & Header -->
        <div class="text-center mb-4">
            <div class="brand-icon mx-auto mb-3" style="width: 52px; height: 52px; font-size: 1.6rem;">
                <i class="bi bi-wallet2"></i>
            </div>
            <h3 class="fw-bold mb-1" style="color: var(--primary-deep); letter-spacing: -0.02em;">Buat Akun Baru</h3>
            <p class="text-muted small">Mulai kelola keuangan pribadi Anda secara teratur dan cerdas</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm d-flex align-items-center mb-3 py-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <div class="small"><?= e($error); ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Form Registrasi -->
        <form method="POST" action="register.php">
            <?= csrf_field(); ?>
            <div class="mb-3">
                <label for="name" class="form-label">Nama Lengkap</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-person"></i></span>
                    <input type="text" class="form-control border-start-0" id="name" name="name" value="<?= e($name); ?>" placeholder="Nama lengkap Anda" required autofocus>
                </div>
            </div>

            <div class="mb-3">
                <label for="email" class="form-label">Alamat Email</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-envelope"></i></span>
                    <input type="email" class="form-control border-start-0" id="email" name="email" value="<?= e($email); ?>" placeholder="nama@email.com" required>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-sm-6">
                    <label for="password" class="form-label">Kata Sandi</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control border-start-0" id="password" name="password" placeholder="Min. 6 karakter" required>
                    </div>
                </div>
                <div class="col-sm-6">
                    <label for="password_confirm" class="form-label">Konfirmasi Sandi</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-shield-check"></i></span>
                        <input type="password" class="form-control border-start-0" id="password_confirm" name="password_confirm" placeholder="Ulangi sandi" required>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 mt-2 mb-3">
                <i class="bi bi-person-check me-1"></i> Daftar Sekarang
            </button>
        </form>

        <!-- Link Login -->
        <div class="text-center text-muted small">
            Sudah memiliki akun? <a href="login.php" class="text-primary fw-bold text-decoration-none">Masuk di Sini</a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

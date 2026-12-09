<?php
/**
 * Halaman Pemulihan Kata Sandi (Forgot Password)
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';

require_guest();

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $error = 'Validasi keamanan CSRF token tidak valid. Silakan muat ulang halaman.';
    } else {
        $email           = trim($_POST['email'] ?? '');
        $recoveryCode    = trim($_POST['recovery_code'] ?? '');
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($email) || empty($recoveryCode) || empty($newPassword) || empty($confirmPassword)) {
            $error = 'Seluruh kolom wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format alamat email tidak valid.';
        } elseif (strlen($newPassword) < 6) {
            $error = 'Kata sandi baru minimal harus 6 karakter.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Konfirmasi kata sandi baru tidak cocok.';
        } else {
            $pdo = get_db_connection();
            $stmt = $pdo->prepare('SELECT id, email, recovery_code FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            // Kode pemulihan default untuk akun demo jika belum diatur manual
            $savedCode = !empty($user['recovery_code']) ? $user['recovery_code'] : ($email === 'democatatankeuangan@gmail.com' ? 'DEMO2026' : '');

            if (!$user || empty($savedCode) || !hash_equals($savedCode, $recoveryCode)) {
                $error = 'Email tidak terdaftar atau Kode Pemulihan Keamanan tidak cocok.';
            } else {
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmtUpd = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                $stmtUpd->execute([
                    ':password' => $hashedPassword,
                    ':id'       => $user['id']
                ]);

                set_flash('success', 'Kata sandi berhasil diatur ulang! Silakan masuk menggunakan kata sandi baru Anda.');
                header('Location: login.php');
                exit;
            }
        }
    }
}

$pageTitle = 'Lupa Kata Sandi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle); ?> &mdash; Catatan Keuangan</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%231d4ed8'/%3E%3Cpath d='M16 24h28a4 4 0 0 1 4 4v14a4 4 0 0 1-4 4H20a4 4 0 0 1-4-4V22a4 4 0 0 1 3-3.9l21-5.2a2 2 0 0 1 2.5 1.9V24' fill='none' stroke='%23ffffff' stroke-width='4' stroke-linecap='round' stroke-linejoin='round'/%3E%3Ccircle cx='40' cy='35' r='2.5' fill='%23ffffff'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card">
        <div class="text-center mb-4">
            <div class="brand-icon mx-auto mb-3" style="width: 52px; height: 52px; font-size: 1.6rem;">
                <i class="bi bi-shield-lock"></i>
            </div>
            <h3 class="fw-bold mb-1" style="color: var(--primary-deep); letter-spacing: -0.02em;">Atur Ulang Kata Sandi</h3>
            <p class="text-muted small">Masukkan email terdaftar beserta Kode Pemulihan Keamanan Anda</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm d-flex align-items-center mb-3 py-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <div class="small"><?= e($error); ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot_password.php">
            <?= csrf_field(); ?>
            <div class="mb-3">
                <label for="email" class="form-label">Alamat Email Terdaftar</label>
                <input type="email" class="form-control" id="email" name="email" value="<?= e($email); ?>" placeholder="nama@email.com" required autofocus>
            </div>

            <div class="mb-3">
                <label for="recovery_code" class="form-label">Kode Pemulihan Keamanan (PIN)</label>
                <input type="text" class="form-control" id="recovery_code" name="recovery_code" placeholder="Masukkan PIN pemulihan akun" required>
                <small class="text-muted" style="font-size: 0.76rem;">Kode pemulihan akun demo: <code>DEMO2026</code></small>
            </div>

            <div class="mb-3">
                <label for="new_password" class="form-label">Kata Sandi Baru</label>
                <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Min. 6 karakter" required>
            </div>

            <div class="mb-4">
                <label for="confirm_password" class="form-label">Konfirmasi Kata Sandi Baru</label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Ketik ulang kata sandi baru" required>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 mb-3 fw-semibold">
                <i class="bi bi-key me-1"></i> Simpan Kata Sandi Baru
            </button>
        </form>

        <div class="text-center text-muted small">
            Ingat kata sandi Anda? <a href="login.php" class="text-primary fw-bold text-decoration-none">Kembali ke Halaman Masuk</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
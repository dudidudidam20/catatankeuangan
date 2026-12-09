<?php
/**
 * Halaman Login Pengguna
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
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Email dan kata sandi wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format alamat email tidak valid.';
        } else {
            $pdo = get_db_connection();
            $stmt = $pdo->prepare('SELECT id, name, email, password FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                login_user($user);
                set_flash('success', 'Selamat datang kembali, ' . $user['name'] . '!');
                header('Location: dashboard.php');
                exit;
            } else {
                $error = 'Kombinasi email atau kata sandi yang Anda masukkan salah.';
            }
        }
    }
}

$pageTitle = 'Masuk ke Akun';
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
    <div class="auth-card">
        <!-- Logo & Header -->
        <div class="text-center mb-4">
            <div class="brand-icon mx-auto mb-3" style="width: 52px; height: 52px; font-size: 1.6rem;">
                <i class="bi bi-wallet2"></i>
            </div>
            <h3 class="fw-bold mb-1" style="color: var(--primary-deep); letter-spacing: -0.02em;">Masuk ke Catatan Keuangan</h3>
            <p class="text-muted small">Kelola pemasukan, pengeluaran & anggaran Anda dengan mudah</p>
        </div>

        <?php display_flash(); ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm d-flex align-items-center mb-3 py-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <div class="small"><?= e($error); ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Form Login -->
        <form method="POST" action="login.php" class="needs-validation">
            <?= csrf_field(); ?>
            <div class="mb-3">
                <label for="email" class="form-label">Alamat Email</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-envelope"></i></span>
                    <input type="email" class="form-control border-start-0" id="email" name="email" value="<?= e($email); ?>" placeholder="nama@email.com" required autofocus>
                </div>
            </div>

            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="password" class="form-label mb-0">Kata Sandi</label>
                    <a href="forgot_password.php" class="small text-primary text-decoration-none fw-medium">Lupa kata sandi?</a>
                </div>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-lock"></i></span>
                    <input type="password" class="form-control border-start-0" id="password" name="password" placeholder="Masukkan kata sandi" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 mt-2 mb-3">
                <i class="bi bi-box-arrow-in-right me-1"></i> Masuk Sekarang
            </button>
        </form>

        <!-- Akun Demo Box -->
        <div class="p-3 rounded-3 bg-light border mb-4">
            <div class="d-flex align-items-center justify-content-between mb-1">
                <span class="badge bg-primary-subtle text-primary fw-semibold"><i class="bi bi-info-circle me-1"></i> Akun Demo Tersedia</span>
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="fillDemoCredentials()">Gunakan Demo</button>
            </div>
            <div class="small text-muted" style="font-size: 0.8rem;">
                <div>Email: <code>democatatankeuangan@gmail.com</code></div>
                <div>Password: <code>demo12345</code></div>
            </div>
        </div>

        <!-- Link Registrasi -->
        <div class="text-center text-muted small">
            Belum memiliki akun? <a href="register.php" class="text-primary fw-bold text-decoration-none">Daftar Akun Baru</a>
        </div>
    </div>
</div>

<script>
function fillDemoCredentials() {
    document.getElementById('email').value = 'democatatankeuangan@gmail.com';
    document.getElementById('password').value = 'demo12345';
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

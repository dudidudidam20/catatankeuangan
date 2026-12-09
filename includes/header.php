<?php
/**
 * Header Template
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$currentUser = get_logged_in_user();

// Sinkronkan data user & avatar terbaru dari database jika sedang login
if (is_logged_in() && !empty($currentUser['id'])) {
    try {
        $pdoHeader = get_db_connection();
        $stmtHeaderUser = $pdoHeader->prepare('SELECT name, email, avatar FROM users WHERE id = :id LIMIT 1');
        $stmtHeaderUser->execute([':id' => $currentUser['id']]);
        $freshUser = $stmtHeaderUser->fetch();
        if ($freshUser) {
            $currentUser['name']   = $freshUser['name'];
            $currentUser['email']  = $freshUser['email'];
            $currentUser['avatar'] = $freshUser['avatar'];
            $_SESSION['user_name'] = $freshUser['name'];
        }
    } catch (Exception $e) {
        // Fallback ke data session jika terjadi gangguan koneksi
    }
}

$headerHasAvatar = !empty($currentUser['avatar']) && file_exists(__DIR__ . '/../uploads/avatars/' . $currentUser['avatar']);
$headerAvatarUrl = $headerHasAvatar ? 'uploads/avatars/' . e($currentUser['avatar']) : '';

$pageTitle = isset($pageTitle) ? $pageTitle : 'Manajemen Keuangan';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Aplikasi pencatatan dan manajemen keuangan pribadi modern, mudah, dan aman untuk melacak pemasukan, pengeluaran, anggaran, dan saran penghematan.">
    <title><?= e($pageTitle); ?> &mdash; Catatan Keuangan</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%231d4ed8'/%3E%3Cpath d='M16 24h28a4 4 0 0 1 4 4v14a4 4 0 0 1-4 4H20a4 4 0 0 1-4-4V22a4 4 0 0 1 3-3.9l21-5.2a2 2 0 0 1 2.5 1.9V24' fill='none' stroke='%23ffffff' stroke-width='4' stroke-linecap='round' stroke-linejoin='round'/%3E%3Ccircle cx='40' cy='35' r='2.5' fill='%23ffffff'/%3E%3C/svg%3E">
    <link rel="icon" type="image/jpeg" href="assets/images/favicon.jpeg?v=2">
    
    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5.3.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
    <script>
if (localStorage.getItem('catatankeuangan_sidebar_collapsed') === '1') {
    document.documentElement.classList.add('sidebar-collapsed');
}
</script>
</head>
<body>
<?php if (is_logged_in()): ?>
<div class="app-wrapper">
    <!-- Overlay for mobile sidebar -->
    <div id="sidebarOverlay" class="d-none position-fixed top-0 start-0 w-100 h-100 bg-dark opacity-50" style="z-index: 1030;"></div>
    
    <!-- Sidebar Navigation -->
    <?php require_once __DIR__ . '/sidebar.php'; ?>
    
    <!-- Main Content Area -->
    <div class="main-content">
        <!-- Top Navbar -->
        <header class="top-navbar no-print">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-light d-lg-none p-2 border" id="sidebarToggle" type="button" aria-label="Toggle Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="d-none d-sm-block">
                    <h5 class="mb-0 fw-bold text-dark"><?= e($pageTitle); ?></h5>
                    <small class="text-muted"><?= format_tanggal(date('Y-m-d'), true); ?></small>
                </div>
            </div>
            
            <div class="d-flex align-items-center gap-3">
                <a href="transaction_add.php" class="btn btn-sm btn-primary d-flex align-items-center gap-1 shadow-sm">
                    <i class="bi bi-plus-circle"></i>
                    <span class="d-none d-md-inline">Catat Transaksi</span>
                </a>
                
                <div class="dropdown">
                    <button class="btn btn-light border-0 d-flex align-items-center gap-2 p-1 pe-2 rounded-pill" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php if ($headerHasAvatar): ?>
                            <img src="<?= $headerAvatarUrl; ?>" alt="Avatar" class="rounded-circle border" style="width: 34px; height: 34px; object-fit: cover;">
                        <?php else: ?>
                            <div class="user-avatar" style="width: 34px; height: 34px; font-size: 0.85rem;">
                                <?= strtoupper(substr($currentUser['name'] ?? 'U', 0, 1)); ?>
                            </div>
                        <?php endif; ?>
                        <span class="d-none d-md-inline fw-semibold small text-dark"><?= e($currentUser['name'] ?? 'User'); ?></span>
                        <i class="bi bi-chevron-down text-muted small"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 mt-2">
                        <li class="px-3 py-2 border-bottom">
                            <span class="d-block fw-bold text-dark"><?= e($currentUser['name'] ?? 'User'); ?></span>
                            <small class="text-muted text-truncate d-block" style="max-width: 180px;"><?= e($currentUser['email'] ?? ''); ?></small>
                        </li>
                        <li><a class="dropdown-item py-2" href="profile.php"><i class="bi bi-person me-2 text-primary"></i> Profil Saya</a></li>
                        <li><a class="dropdown-item py-2" href="budgets.php"><i class="bi bi-pie-chart me-2 text-warning"></i> Atur Anggaran</a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item py-2 text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Keluar</a></li>
                    </ul>
                </div>
            </div>
        </header>
        
        <!-- Page Body Content -->
        <main class="page-body">
            <?php display_flash(); ?>
<?php endif; ?>
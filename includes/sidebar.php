<?php
/**
 * Sidebar Navigation Template
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

$currentPage = basename($_SERVER['PHP_SELF']);
$sidebarUser = isset($currentUser) ? $currentUser : get_logged_in_user();
$sidebarHasAvatar = !empty($sidebarUser['avatar']) && file_exists(__DIR__ . '/../uploads/avatars/' . $sidebarUser['avatar']);
$sidebarAvatarUrl = $sidebarHasAvatar ? 'uploads/avatars/' . e($sidebarUser['avatar']) : '';
?>
<aside class="sidebar no-print">
   <!-- Brand -->
 <div class="sidebar-brand d-flex align-items-center justify-content-between">
     <div class="d-flex align-items-center gap-2 brand-wrap">
         <div class="brand-icon">
             <i class="bi bi-wallet2"></i>
         </div>
         <div class="brand-text">
             <h5 class="mb-0 fw-bold" style="color: var(--primary-deep); letter-spacing: -0.02em; font-size: 1.15rem;">Catatan Keuangan</h5>
             <small class="text-muted" style="font-size: 0.72rem; font-weight: 500;">Manajemen Finansial</small>
         </div>
     </div>
     <button class="btn btn-sm btn-light d-none d-lg-inline-flex p-1 border" id="desktopSidebarToggle" type="button" title="Buka / Tutup Sidebar">
         <i class="bi bi-layout-sidebar-inset"></i>
     </button>
 </div>

    <!-- Navigation Menus -->
    <div class="sidebar-nav">
        <div class="nav-section-title">Menu Utama</div>
        <a href="dashboard.php" class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : ''; ?>">
            <i class="bi bi-grid-1x2-fill"></i>
            <span>Dashboard</span>
        </a>
        <a href="transactions.php" class="nav-link <?= in_array($currentPage, ['transactions.php', 'transaction_edit.php']) ? 'active' : ''; ?>">
            <i class="bi bi-arrow-left-right"></i>
            <span>Daftar Transaksi</span>
        </a>
        <a href="transaction_add.php" class="nav-link <?= $currentPage === 'transaction_add.php' ? 'active' : ''; ?>">
            <i class="bi bi-plus-circle-fill"></i>
            <span>Tambah Transaksi</span>
        </a>
        <a href="accounts.php" class="nav-link <?= $currentPage === 'accounts.php' ? 'active' : ''; ?>">
            <i class="bi bi-wallet2"></i>
            <span>Kelola Dompet</span>
        </a>
        <a href="budgets.php" class="nav-link <?= $currentPage === 'budgets.php' ? 'active' : ''; ?>">
            <i class="bi bi-pie-chart-fill"></i>
            <span>Kelola Anggaran</span>
        </a>

        <div class="nav-section-title mt-3">Laporan & Analisis</div>
        <a href="analysis.php" class="nav-link <?= $currentPage === 'analysis.php' ? 'active' : ''; ?>">
            <i class="bi bi-graph-up-arrow"></i>
            <span>Analisis & Saran</span>
        </a>
        <a href="reports.php" class="nav-link <?= $currentPage === 'reports.php' ? 'active' : ''; ?>">
            <i class="bi bi-file-earmark-bar-graph"></i>
            <span>Laporan Keuangan</span>
        </a>

        <div class="nav-section-title mt-3">Data & Pengaturan</div>
        <a href="import.php" class="nav-link <?= $currentPage === 'import.php' ? 'active' : ''; ?>">
            <i class="bi bi-file-earmark-arrow-up"></i>
            <span>Impor Data (CSV)</span>
        </a>
        <a href="export.php" class="nav-link <?= $currentPage === 'export.php' ? 'active' : ''; ?>">
            <i class="bi bi-file-earmark-arrow-down"></i>
            <span>Ekspor & Cetak PDF</span>
        </a>
        <a href="trash.php" class="nav-link <?= $currentPage === 'trash.php' ? 'active' : ''; ?>">
            <i class="bi bi-trash3"></i>
            <span>Pemulihan Data</span>
        </a>
        <a href="profile.php" class="nav-link <?= $currentPage === 'profile.php' ? 'active' : ''; ?>">
            <i class="bi bi-person-circle"></i>
            <span>Profil Pengguna</span>
        </a>
    </div>

    <!-- User Profile Badge & Quick Logout -->
    <div class="sidebar-user">
        <div class="d-flex align-items-center justify-content-between">
            <a href="profile.php" class="user-badge overflow-hidden text-decoration-none">
                <?php if ($sidebarHasAvatar): ?>
                    <img src="<?= $sidebarAvatarUrl; ?>" alt="Avatar" class="rounded-circle border flex-shrink-0" style="width: 38px; height: 38px; object-fit: cover;">
                <?php else: ?>
                    <div class="user-avatar flex-shrink-0">
                        <?= strtoupper(substr($sidebarUser['name'] ?? 'U', 0, 1)); ?>
                    </div>
                <?php endif; ?>
                <div class="text-truncate">
                    <div class="fw-bold small text-dark text-truncate"><?= e($sidebarUser['name'] ?? 'User'); ?></div>
                    <div class="text-muted" style="font-size: 0.72rem;"><?= e($sidebarUser['email'] ?? ''); ?></div>
                </div>
            </a>
            <a href="logout.php" class="btn btn-sm btn-outline-danger border-0 p-1 rounded-circle" data-bs-toggle="tooltip" title="Keluar">
                <i class="bi bi-box-arrow-right fs-5"></i>
            </a>
        </div>
    </div>
</aside>
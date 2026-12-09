<?php
/**
 * Halaman Manajemen Dompet & Akun Kas
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        set_flash('danger', 'Validasi keamanan CSRF token tidak valid.');
        header('Location: accounts.php');
        exit;
    }

    $action = trim($_POST['action'] ?? '');

    // 1. Tambah Dompet Baru
    if ($action === 'add_account') {
        $name = trim($_POST['name'] ?? '');
        $type = trim($_POST['type'] ?? 'general');
        $rawBalance = str_replace(['.', ',', ' '], '', trim($_POST['balance'] ?? '0'));
        $balance = (float)$rawBalance;

        if (empty($name) || strlen($name) < 2) {
            $error = 'Nama dompet/akun minimal terdiri dari 2 karakter.';
        } elseif (!in_array($type, ['cash', 'bank', 'ewallet', 'general'])) {
            $error = 'Jenis dompet tidak valid.';
        } elseif ($balance < 0) {
            $error = 'Saldo awal tidak boleh bernilai negatif.';
        } else {
            $stmtAdd = $pdo->prepare('INSERT INTO accounts (user_id, name, type, balance, is_active) VALUES (:user_id, :name, :type, :balance, 1)');
            $stmtAdd->execute([
                ':user_id' => $userId,
                ':name'    => $name,
                ':type'    => $type,
                ':balance' => $balance
            ]);
            set_flash('success', 'Dompet "' . $name . '" berhasil ditambahkan!');
            header('Location: accounts.php');
            exit;
        }
    }

    // 2. Edit Nama & Jenis Dompet
    if ($action === 'edit_account') {
        $accId = (int)($_POST['account_id'] ?? 0);
        $name  = trim($_POST['name'] ?? '');
        $type  = trim($_POST['type'] ?? 'general');

        if ($accId <= 0 || empty($name) || strlen($name) < 2) {
            $error = 'Data dompet tidak valid atau nama terlalu pendek.';
        } elseif (!in_array($type, ['cash', 'bank', 'ewallet', 'general'])) {
            $error = 'Jenis dompet tidak valid.';
        } else {
            $stmtUpd = $pdo->prepare('UPDATE accounts SET name = :name, type = :type WHERE id = :id AND user_id = :user_id');
            $stmtUpd->execute([
                ':name'    => $name,
                ':type'    => $type,
                ':id'      => $accId,
                ':user_id' => $userId
            ]);
            set_flash('success', 'Informasi dompet berhasil diperbarui!');
            header('Location: accounts.php');
            exit;
        }
    }

    // 3. Aktifkan / Nonaktifkan Dompet
    if ($action === 'toggle_status') {
        $accId = (int)($_POST['account_id'] ?? 0);
        $stmtCheck = $pdo->prepare('SELECT id, name, is_active FROM accounts WHERE id = :id AND user_id = :user_id LIMIT 1');
        $stmtCheck->execute([':id' => $accId, ':user_id' => $userId]);
        $acc = $stmtCheck->fetch();

        if ($acc) {
            $newStatus = (int)$acc['is_active'] === 1 ? 0 : 1;
            $stmtToggle = $pdo->prepare('UPDATE accounts SET is_active = :status WHERE id = :id AND user_id = :user_id');
            $stmtToggle->execute([':status' => $newStatus, ':id' => $accId, ':user_id' => $userId]);
            $labelStatus = $newStatus === 1 ? 'diaktifkan kembali' : 'dinonaktifkan (disembunyikan dari form transaksi baru)';
            set_flash('success', 'Dompet "' . $acc['name'] . '" berhasil ' . $labelStatus . '.');
        }
        header('Location: accounts.php');
        exit;
    }

    // 4. Hapus Dompet (Hanya jika belum punya riwayat transaksi)
    if ($action === 'delete_account') {
        $accId = (int)($_POST['account_id'] ?? 0);
        $stmtTxCount = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE (account_id = :id1 OR to_account_id = :id2) AND user_id = :user_id');
        $stmtTxCount->execute([':id1' => $accId, ':id2' => $accId, ':user_id' => $userId]);
        $usedCount = (int)$stmtTxCount->fetchColumn();

        if ($usedCount > 0) {
            set_flash('danger', 'Dompet tidak dapat dihapus karena masih memiliki ' . $usedCount . ' riwayat transaksi. Gunakan tombol Nonaktifkan untuk menjaga integritas laporan.');
        } else {
            $stmtDel = $pdo->prepare('DELETE FROM accounts WHERE id = :id AND user_id = :user_id');
            $stmtDel->execute([':id' => $accId, ':user_id' => $userId]);
            set_flash('success', 'Dompet berhasil dihapus permanen.');
        }
        header('Location: accounts.php');
        exit;
    }
}

// Ambil seluruh daftar dompet beserta jumlah transaksi masing-masing
$stmtAccounts = $pdo->prepare('
    SELECT a.*,
           (SELECT COUNT(*) FROM transactions t WHERE (t.account_id = a.id OR t.to_account_id = a.id) AND t.deleted_at IS NULL) AS active_tx_count
    FROM accounts a
    WHERE a.user_id = :user_id
    ORDER BY a.is_active DESC, a.created_at ASC
');
$stmtAccounts->execute([':user_id' => $userId]);
$accounts = $stmtAccounts->fetchAll();

$totalBalance = 0;
$activeCount = 0;
foreach ($accounts as $a) {
    $totalBalance += (float)$a['balance'];
    if ((int)$a['is_active'] === 1) {
        $activeCount++;
    }
}

$typeLabels = [
    'cash'    => ['label' => 'Tunai (Cash)', 'icon' => 'bi-cash-coin', 'badge' => 'bg-success-subtle text-success'],
    'bank'    => ['label' => 'Rekening Bank', 'icon' => 'bi-bank', 'badge' => 'bg-primary-subtle text-primary'],
    'ewallet' => ['label' => 'E-Wallet', 'icon' => 'bi-phone', 'badge' => 'bg-info-subtle text-info'],
    'general' => ['label' => 'Lainnya', 'icon' => 'bi-wallet2', 'badge' => 'bg-secondary-subtle text-secondary'],
];

$pageTitle = 'Kelola Dompet & Akun';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
    <!-- Ringkasan Saldo -->
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <span class="text-muted small d-block mb-1">Total Seluruh Saldo Kas & Rekening</span>
                    <h3 class="fw-bold text-primary mb-0"><?= format_rupiah($totalBalance); ?></h3>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="text-end">
                        <span class="badge bg-primary-subtle text-primary px-3 py-2">
                            <i class="bi bi-wallet2 me-1"></i> <?= $activeCount; ?> Dompet Aktif dari <?= count($accounts); ?> Total
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Form Tambah Dompet Baru -->
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-plus-circle text-primary me-2"></i> Tambah Dompet Baru</h6>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger py-2 small mb-3 border-0 shadow-sm"><?= e($error); ?></div>
                <?php endif; ?>

                <form method="POST" action="accounts.php">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="add_account">

                    <div class="mb-3">
                        <label for="name" class="form-label">Nama Dompet / Rekening *</label>
                        <input type="text" class="form-control" id="name" name="name" placeholder="Contoh: Bank BRI, DANA, Dompet Saku" required>
                    </div>

                    <div class="mb-3">
                        <label for="type" class="form-label">Jenis Penyimpanan *</label>
                        <select class="form-select" id="type" name="type" required>
                            <option value="bank">Rekening Bank</option>
                            <option value="ewallet">Dompet Digital (E-Wallet)</option>
                            <option value="cash">Tunai (Cash)</option>
                            <option value="general">Lainnya</option>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="balance" class="form-label">Saldo Awal (Rupiah)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light fw-bold text-muted">Rp</span>
                            <input type="text" class="form-control input-rupiah" id="balance" name="balance" value="0" placeholder="0">
                        </div>
                        <small class="text-muted">Saldo awal saat dompet mulai dicatat di aplikasi.</small>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 fw-semibold">
                        <i class="bi bi-plus-lg me-1"></i> Simpan Dompet Baru
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Daftar Dompet Terdaftar -->
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
                <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-wallet2 text-primary me-2"></i> Daftar Dompet & Akun Kas</h6>
                <span class="text-muted small">Klik ikon pensil untuk mengubah nama</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light text-muted small">
                        <tr>
                            <th class="ps-4">NAMA DOMPET</th>
                            <th>JENIS</th>
                            <th class="text-end">SALDO SAAT INI</th>
                            <th class="text-center">STATUS</th>
                            <th class="text-end pe-4">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($accounts)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">Belum ada dompet yang terdaftar.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($accounts as $acc): ?>
                                <?php
                                $meta = $typeLabels[$acc['type']] ?? $typeLabels['general'];
                                $isActive = (int)$acc['is_active'] === 1;
                                ?>
                                <tr class="<?= $isActive ? '' : 'table-light opacity-75'; ?>">
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="rounded-circle bg-light border d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                                <i class="bi <?= $meta['icon']; ?> text-primary"></i>
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark"><?= e($acc['name']); ?></div>
                                                <small class="text-muted"><?= (int)$acc['active_tx_count']; ?> transaksi aktif</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= $meta['badge']; ?> fw-medium"><?= $meta['label']; ?></span>
                                    </td>
                                    <td class="text-end fw-bold text-dark">
                                        <?= format_rupiah($acc['balance']); ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($isActive): ?>
                                            <span class="badge bg-success-subtle text-success">Aktif</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-4">
                                        <div class="d-inline-flex gap-1">
                                            <!-- Tombol Edit Modal -->
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editAccModal<?= $acc['id']; ?>" title="Ubah Nama">
                                                <i class="bi bi-pencil"></i>
                                            </button>

                                            <!-- Tombol Aktif / Nonaktif -->
                                            <form method="POST" action="accounts.php" class="m-0">
                                                <?= csrf_field(); ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="account_id" value="<?= $acc['id']; ?>">
                                                <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-outline-warning' : 'btn-outline-success'; ?>" title="<?= $isActive ? 'Nonaktifkan Dompet' : 'Aktifkan Kembali'; ?>">
                                                    <i class="bi <?= $isActive ? 'bi-pause-circle' : 'bi-play-circle'; ?>"></i>
                                                </button>
                                            </form>

                                            <!-- Tombol Hapus jika 0 transaksi -->
                                            <?php if ((int)$acc['active_tx_count'] === 0): ?>
                                                <form method="POST" action="accounts.php" class="m-0" onsubmit="return confirm('Hapus permanen dompet <?= e($acc['name']); ?>?');">
                                                    <?= csrf_field(); ?>
                                                    <input type="hidden" name="action" value="delete_account">
                                                    <input type="hidden" name="account_id" value="<?= $acc['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Dompet">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Modal Edit Dompet -->
                                        <div class="modal fade text-start" id="editAccModal<?= $acc['id']; ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content border-0 shadow">
                                                    <form method="POST" action="accounts.php">
                                                        <?= csrf_field(); ?>
                                                        <input type="hidden" name="action" value="edit_account">
                                                        <input type="hidden" name="account_id" value="<?= $acc['id']; ?>">
                                                        <div class="modal-header">
                                                            <h6 class="modal-title fw-bold">Ubah Detail Dompet</h6>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="mb-3">
                                                                <label class="form-label">Nama Dompet *</label>
                                                                <input type="text" class="form-control" name="name" value="<?= e($acc['name']); ?>" required>
                                                            </div>
                                                            <div class="mb-2">
                                                                <label class="form-label">Jenis Penyimpanan *</label>
                                                                <select class="form-select" name="type" required>
                                                                    <option value="bank" <?= $acc['type'] === 'bank' ? 'selected' : ''; ?>>Rekening Bank</option>
                                                                    <option value="ewallet" <?= $acc['type'] === 'ewallet' ? 'selected' : ''; ?>>Dompet Digital (E-Wallet)</option>
                                                                    <option value="cash" <?= $acc['type'] === 'cash' ? 'selected' : ''; ?>>Tunai (Cash)</option>
                                                                    <option value="general" <?= $acc['type'] === 'general' ? 'selected' : ''; ?>>Lainnya</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                                                            <button type="submit" class="btn btn-primary fw-semibold">Simpan Perubahan</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
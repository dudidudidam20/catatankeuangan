<?php
/**
 * Halaman Daftar Transaksi Keuangan
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

// Ambil Kategori & Akun Pengguna untuk Filter Dropdown
$stmtCategories = $pdo->prepare('SELECT id, name, type FROM categories WHERE user_id = :user_id ORDER BY type ASC, name ASC');
$stmtCategories->execute([':user_id' => $userId]);
$userCategories = $stmtCategories->fetchAll();

$stmtAccounts = $pdo->prepare('SELECT id, name, is_active FROM accounts WHERE user_id = :user_id ORDER BY is_active DESC, name ASC');
$stmtAccounts->execute([':user_id' => $userId]);
$userAccounts = $stmtAccounts->fetchAll();

// Parameter Pencarian, Filter & Paginasi
$search        = trim($_GET['search'] ?? '');
$type          = trim($_GET['type'] ?? '');
$categoryId    = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$accountId     = !empty($_GET['account_id']) ? (int)$_GET['account_id'] : null;
$paymentMethod = trim($_GET['payment_method'] ?? '');
$startDate     = trim($_GET['start_date'] ?? '');
$endDate       = trim($_GET['end_date'] ?? '');
$sortBy        = trim($_GET['sort_by'] ?? 'date_desc');

$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 15;
$offset     = ($page - 1) * $perPage;

// Bangun Klausa WHERE Dinamis (Hanya transaksi aktif yang belum di-soft delete)
$where = ['t.user_id = :user_id', 't.deleted_at IS NULL'];
$params = [':user_id' => $userId];

if ($search !== '') {
    $where[] = '(t.title LIKE :search OR t.notes LIKE :search)';
    $params[':search'] = '%' . $search . '%';
}

if (in_array($type, ['income', 'expense', 'transfer'])) {
    $where[] = 't.type = :type';
    $params[':type'] = $type;
}

if ($categoryId) {
    $where[] = 't.category_id = :category_id';
    $params[':category_id'] = $categoryId;
}

if ($accountId) {
    $where[] = '(t.account_id = :account_id OR t.to_account_id = :to_account_id)';
    $params[':account_id'] = $accountId;
    $params[':to_account_id'] = $accountId;
}

if ($paymentMethod !== '') {
    $where[] = 't.payment_method = :payment_method';
    $params[':payment_method'] = $paymentMethod;
}

if (!empty($startDate)) {
    $where[] = 't.date >= :start_date';
    $params[':start_date'] = $startDate;
}

if (!empty($endDate)) {
    $where[] = 't.date <= :end_date';
    $params[':end_date'] = $endDate;
}

$whereClause = 'WHERE ' . implode(' AND ', $where);

// Pengurutan (Sorting)
$orderClause = 'ORDER BY t.date DESC, t.id DESC';
if ($sortBy === 'date_asc') {
    $orderClause = 'ORDER BY t.date ASC, t.id ASC';
} elseif ($sortBy === 'amount_desc') {
    $orderClause = 'ORDER BY t.amount DESC, t.date DESC';
} elseif ($sortBy === 'amount_asc') {
    $orderClause = 'ORDER BY t.amount ASC, t.date DESC';
}

// Hitung Total Data untuk Paginasi
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM transactions t $whereClause");
$stmtCount->execute($params);
$totalRows = (int)$stmtCount->fetchColumn();
$totalPages = ceil($totalRows / $perPage);

// Hitung Ringkasan Data Terfilter
$stmtSummary = $pdo->prepare("
    SELECT 
        COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END), 0) as total_income,
        COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0) as total_expense
    FROM transactions t
    $whereClause
");
$stmtSummary->execute($params);
$summary = $stmtSummary->fetch();
$filteredIncome = (float)($summary['total_income'] ?? 0);
$filteredExpense = (float)($summary['total_expense'] ?? 0);
$filteredNet = $filteredIncome - $filteredExpense;

// Ambil Data Transaksi (Gunakan LEFT JOIN agar transfer tanpa kategori tetap tampil)
$stmtTransactions = $pdo->prepare("
    SELECT 
        t.*, 
        c.name as category_name, 
        c.icon as category_icon, 
        c.color as category_color, 
        a.name as account_name,
        a2.name as to_account_name
    FROM transactions t
    LEFT JOIN categories c ON t.category_id = c.id
    JOIN accounts a ON t.account_id = a.id
    LEFT JOIN accounts a2 ON t.to_account_id = a2.id
    $whereClause
    $orderClause
    LIMIT :offset, :per_page
");

foreach ($params as $key => $val) {
    $stmtTransactions->bindValue($key, $val);
}
$stmtTransactions->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtTransactions->bindValue(':per_page', $perPage, PDO::PARAM_INT);
$stmtTransactions->execute();
$transactions = $stmtTransactions->fetchAll();

$paymentMethodsList = [
    'Tunai',
    'Transfer Bank',
    'E-Wallet',
    'Kartu Debit',
    'Kartu Kredit',
    'Lainnya'
];

$pageTitle = 'Daftar Transaksi';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Halaman & Aksi -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Riwayat & Daftar Transaksi</h4>
        <p class="text-muted small mb-0">Kelola dan pantau seluruh catatan pemasukan, pengeluaran, dan pindah buku Anda.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="export.php?<?= http_build_query($_GET); ?>" class="btn btn-outline-secondary d-flex align-items-center gap-2">
            <i class="bi bi-file-earmark-arrow-down"></i> Ekspor CSV
        </a>
        <a href="transaction_add.php" class="btn btn-primary d-flex align-items-center gap-2">
            <i class="bi bi-plus-circle"></i> Tambah Transaksi
        </a>
    </div>
</div>

<!-- Card Filter & Pencarian -->
<div class="card mb-4 border-0 shadow-sm">
    <div class="card-body p-3">
        <form method="GET" action="transactions.php" class="row g-2 align-items-end">
            <!-- Baris 1: Pencarian, Jenis, Kategori, Sumber Dana -->
            <div class="col-12 col-md-6 col-lg-3">
                <label for="search" class="form-label small text-muted">Pencarian</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control form-control-sm" id="search" name="search" value="<?= e($search); ?>" placeholder="Nama transaksi / catatan...">
                </div>
            </div>

            <div class="col-6 col-md-6 col-lg-3">
                <label for="type" class="form-label small text-muted">Jenis Transaksi</label>
                <select class="form-select form-select-sm" id="type" name="type">
                    <option value="">Semua Jenis</option>
                    <option value="income" <?= $type === 'income' ? 'selected' : ''; ?>>Pemasukan</option>
                    <option value="expense" <?= $type === 'expense' ? 'selected' : ''; ?>>Pengeluaran</option>
                    <option value="transfer" <?= $type === 'transfer' ? 'selected' : ''; ?>>Pindah Buku</option>
                </select>
            </div>

            <div class="col-6 col-md-6 col-lg-3">
                <label for="category_id" class="form-label small text-muted">Kategori</label>
                <select class="form-select form-select-sm" id="category_id" name="category_id">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($userCategories as $cat): ?>
                        <option value="<?= $cat['id']; ?>" <?= $categoryId == $cat['id'] ? 'selected' : ''; ?>>
                            [<?= $cat['type'] === 'income' ? 'Masuk' : 'Keluar'; ?>] <?= e($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-6 col-lg-3">
                <label for="account_id" class="form-label small text-muted">Sumber Dana / Dompet</label>
                <select class="form-select form-select-sm" id="account_id" name="account_id">
                    <option value="">Semua Dompet</option>
                    <?php foreach ($userAccounts as $acc): ?>
                        <option value="<?= $acc['id']; ?>" <?= $accountId == $acc['id'] ? 'selected' : ''; ?>>
                            <?= e($acc['name']); ?><?= (int)$acc['is_active'] === 0 ? ' (Nonaktif)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Baris 2: Metode Pembayaran, Rentang Tanggal, Tombol Filter -->
            <div class="col-12 col-md-4 col-lg-3">
                <label for="payment_method" class="form-label small text-muted">Metode Pembayaran</label>
                <select class="form-select form-select-sm" id="payment_method" name="payment_method">
                    <option value="">Semua Metode</option>
                    <?php foreach ($paymentMethodsList as $pm): ?>
                        <option value="<?= e($pm); ?>" <?= $paymentMethod === $pm ? 'selected' : ''; ?>>
                            <?= e($pm); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-3 col-lg-3">
                <label for="start_date" class="form-label small text-muted">Dari Tanggal</label>
                <input type="date" class="form-control form-control-sm" id="start_date" name="start_date" value="<?= e($startDate); ?>">
            </div>

            <div class="col-6 col-md-3 col-lg-3">
                <label for="end_date" class="form-label small text-muted">Sampai Tanggal</label>
                <input type="date" class="form-control form-control-sm" id="end_date" name="end_date" value="<?= e($endDate); ?>">
            </div>

            <div class="col-12 col-md-2 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <a href="transactions.php" class="btn btn-sm btn-outline-secondary w-100" title="Reset Filter">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Ringkasan Filter Terpilih -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="p-3 bg-white border rounded-3 shadow-sm d-flex justify-content-between align-items-center">
            <div>
                <small class="text-muted d-block">Pemasukan Terfilter</small>
                <span class="fs-5 fw-bold text-income">+ <?= format_rupiah($filteredIncome); ?></span>
            </div>
            <div class="bg-income-soft text-income rounded-circle p-2">
                <i class="bi bi-arrow-down-left fs-5"></i>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="p-3 bg-white border rounded-3 shadow-sm d-flex justify-content-between align-items-center">
            <div>
                <small class="text-muted d-block">Pengeluaran Terfilter</small>
                <span class="fs-5 fw-bold text-expense">- <?= format_rupiah($filteredExpense); ?></span>
            </div>
            <div class="bg-expense-soft text-expense rounded-circle p-2">
                <i class="bi bi-arrow-up-right fs-5"></i>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="p-3 bg-white border rounded-3 shadow-sm d-flex justify-content-between align-items-center">
            <div>
                <small class="text-muted d-block">Arus Kas Bersih Terfilter</small>
                <span class="fs-5 fw-bold <?= $filteredNet >= 0 ? 'text-primary' : 'text-danger'; ?>">
                    <?= $filteredNet >= 0 ? '+' : ''; ?><?= format_rupiah($filteredNet); ?>
                </span>
            </div>
            <div class="bg-primary-soft text-primary rounded-circle p-2">
                <i class="bi bi-cash-coin fs-5"></i>
            </div>
        </div>
    </div>
</div>

<!-- Tabel Transaksi -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <span class="fw-bold text-dark">Data Transaksi (<?= number_format($totalRows, 0, ',', '.'); ?> Catatan)</span>
        
        <div class="d-flex align-items-center gap-2">
            <span class="small text-muted d-none d-sm-inline">Urutkan:</span>
            <select class="form-select form-select-sm" style="width: auto;" onchange="location.href=this.value;">
                <?php
                $urlParams = $_GET;
                $urlParams['sort_by'] = 'date_desc';
                $optDateDesc = 'transactions.php?' . http_build_query($urlParams);
                $urlParams['sort_by'] = 'date_asc';
                $optDateAsc = 'transactions.php?' . http_build_query($urlParams);
                $urlParams['sort_by'] = 'amount_desc';
                $optAmtDesc = 'transactions.php?' . http_build_query($urlParams);
                $urlParams['sort_by'] = 'amount_asc';
                $optAmtAsc = 'transactions.php?' . http_build_query($urlParams);
                ?>
                <option value="<?= $optDateDesc; ?>" <?= $sortBy === 'date_desc' ? 'selected' : ''; ?>>Tanggal (Terbaru)</option>
                <option value="<?= $optDateAsc; ?>" <?= $sortBy === 'date_asc' ? 'selected' : ''; ?>>Tanggal (Terlama)</option>
                <option value="<?= $optAmtDesc; ?>" <?= $sortBy === 'amount_desc' ? 'selected' : ''; ?>>Nominal (Terbesar)</option>
                <option value="<?= $optAmtAsc; ?>" <?= $sortBy === 'amount_asc' ? 'selected' : ''; ?>>Nominal (Terkecil)</option>
            </select>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-custom align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 140px;">Tanggal</th>
                    <th>Nama Transaksi</th>
                    <th>Kategori</th>
                    <th>Sumber Dana</th>
                    <th>Metode</th>
                    <th class="text-end" style="width: 160px;">Nominal</th>
                    <th class="text-center" style="width: 110px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-search fs-1 d-block text-secondary opacity-50 mb-2"></i>
                            Tidak ada transaksi yang cocok dengan kriteria filter yang Anda pilih.
                            <div class="mt-2">
                                <a href="transactions.php" class="btn btn-sm btn-outline-primary">Reset Filter</a>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($transactions as $tx): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark"><?= format_tanggal($tx['date']); ?></div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?= e($tx['title']); ?></div>
                                <?php if (!empty($tx['notes'])): ?>
                                    <small class="text-muted d-block text-truncate" style="max-width: 250px;"><?= e($tx['notes']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($tx['type'] === 'transfer'): ?>
                                    <span class="badge rounded-pill bg-primary-soft text-primary border border-primary-subtle">
                                        <i class="bi bi-arrow-left-right me-1"></i> Pindah Buku
                                    </span>
                                <?php else: ?>
                                    <span class="badge rounded-pill" style="background-color: <?= e($tx['category_color'] ?? '#2563eb'); ?>1a; color: <?= e($tx['category_color'] ?? '#2563eb'); ?>; border: 1px solid <?= e($tx['category_color'] ?? '#2563eb'); ?>40;">
                                        <i class="bi <?= e($tx['category_icon'] ?? 'bi-tag'); ?> me-1"></i> <?= e($tx['category_name']); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($tx['type'] === 'transfer'): ?>
                                    <span class="text-primary small fw-semibold">
                                        <?= e($tx['account_name']); ?> <i class="bi bi-arrow-right mx-1"></i> <?= e($tx['to_account_name'] ?? '-'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small"><i class="bi bi-wallet2 me-1"></i><?= e($tx['account_name']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-light text-secondary border small"><?= e($tx['payment_method']); ?></span>
                            </td>
                            <td class="text-end fw-bold <?= $tx['type'] === 'income' ? 'text-income' : ($tx['type'] === 'transfer' ? 'text-primary' : 'text-expense'); ?>">
                                <?php if ($tx['type'] === 'income'): ?>
                                    + <?= format_rupiah($tx['amount']); ?>
                                <?php elseif ($tx['type'] === 'transfer'): ?>
                                    <?= format_rupiah($tx['amount']); ?>
                                <?php else: ?>
                                    - <?= format_rupiah($tx['amount']); ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <?php if ($tx['type'] !== 'transfer'): ?>
                                        <a href="transaction_edit.php?id=<?= $tx['id']; ?>" class="btn btn-sm btn-outline-primary p-1 px-2" title="Edit Transaksi">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                    <?php endif; ?>
                                    <form method="POST" action="transaction_delete.php" class="form-delete-confirm d-inline" data-confirm="Yakin ingin menghapus transaksi '<?= e($tx['title']); ?>'?">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?= $tx['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger p-1 px-2" title="Hapus Transaksi">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Paginasi -->
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center py-3 border-top">
            <small class="text-muted">
                Menampilkan <?= min($totalRows, $offset + 1); ?> - <?= min($totalRows, $offset + count($transactions)); ?> dari <?= $totalRows; ?> data
            </small>
            <nav aria-label="Navigasi Halaman">
                <ul class="pagination pagination-sm mb-0">
                    <?php $queryParams = $_GET; ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : ''; ?>">
                        <?php $queryParams['page'] = $page - 1; ?>
                        <a class="page-link" href="transactions.php?<?= http_build_query($queryParams); ?>">&laquo;</a>
                    </li>

                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <?php if ($p == 1 || $p == $totalPages || ($p >= $page - 2 && $p <= $page + 2)): ?>
                            <?php $queryParams['page'] = $p; ?>
                            <li class="page-item <?= $p === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="transactions.php?<?= http_build_query($queryParams); ?>"><?= $p; ?></a>
                            </li>
                        <?php elseif ($p == $page - 3 || $p == $page + 3): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : ''; ?>">
                        <?php $queryParams['page'] = $page + 1; ?>
                        <a class="page-link" href="transactions.php?<?= http_build_query($queryParams); ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
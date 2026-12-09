<?php
/**
 * Halaman Pengaturan & Pemantauan Anggaran Keuangan
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

// Periode Bulan yang Dipilih (Format: YYYY-MM)
$selectedMonth = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

$error = '';

// Proses Simpan / Update Anggaran
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $error = 'Validasi keamanan CSRF token tidak valid.';
    } else {
        $action = trim($_POST['action'] ?? '');
        $month = trim($_POST['month'] ?? $selectedMonth);
        $rawAmount = str_replace(['.', ',', ' '], '', trim($_POST['amount'] ?? ''));
        $amount = (float)$rawAmount;
        $categoryId = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;

        if ($action === 'save_budget') {
            if ($amount <= 0) {
                $error = 'Nominal anggaran harus berupa angka positif lebih dari nol.';
            } else {
                // Simpan atau perbarui anggaran
                $stmtSave = $pdo->prepare('
                    INSERT INTO budgets (user_id, category_id, month, amount)
                    VALUES (:user_id, :category_id, :month, :amount)
                    ON DUPLICATE KEY UPDATE amount = :update_amount, updated_at = NOW()
                ');
                $stmtSave->execute([
                    ':user_id'       => $userId,
                    ':category_id'   => $categoryId,
                    ':month'         => $month,
                    ':amount'        => $amount,
                    ':update_amount' => $amount
                ]);

                set_flash('success', 'Anggaran untuk periode ' . $month . ' berhasil diperbarui!');
                header('Location: budgets.php?month=' . urlencode($month));
                exit;
            }
        } elseif ($action === 'delete_budget') {
            $budgetId = (int)($_POST['budget_id'] ?? 0);
            if ($budgetId > 0) {
                $stmtDel = $pdo->prepare('DELETE FROM budgets WHERE id = :id AND user_id = :user_id');
                $stmtDel->execute([':id' => $budgetId, ':user_id' => $userId]);
                set_flash('success', 'Batas anggaran berhasil dihapus.');
                header('Location: budgets.php?month=' . urlencode($month));
                exit;
            }
        }
    }
}

// 1. Ambil Anggaran Total Bulanan
$stmtTotalBudget = $pdo->prepare('
    SELECT id, amount 
    FROM budgets 
    WHERE user_id = :user_id AND category_id IS NULL AND month = :month 
    LIMIT 1
');
$stmtTotalBudget->execute([':user_id' => $userId, ':month' => $selectedMonth]);
$totalBudgetRow = $stmtTotalBudget->fetch();
$totalBudgetAmount = $totalBudgetRow ? (float)$totalBudgetRow['amount'] : 0.0;
$totalBudgetId = $totalBudgetRow ? (int)$totalBudgetRow['id'] : null;

// 2. Hitung Realisasi Total Pengeluaran Bulan Terpilih (Hanya transaksi aktif)
$stmtTotalExpense = $pdo->prepare('
    SELECT COALESCE(SUM(amount), 0) 
    FROM transactions 
    WHERE user_id = :user_id AND deleted_at IS NULL AND type = "expense" AND DATE_FORMAT(date, "%Y-%m") = :month
');
$stmtTotalExpense->execute([':user_id' => $userId, ':month' => $selectedMonth]);
$totalExpenseRealized = (float)$stmtTotalExpense->fetchColumn();

$totalRemaining = $totalBudgetAmount > 0 ? ($totalBudgetAmount - $totalExpenseRealized) : 0;
$totalPercent = $totalBudgetAmount > 0 ? round(($totalExpenseRealized / $totalBudgetAmount) * 100, 1) : 0;

// 3. Ambil Kategori Pengeluaran beserta Anggaran dan Realisasinya (Hanya transaksi aktif)
$stmtCatBudgets = $pdo->prepare('
    SELECT 
        c.id as category_id,
        c.name as category_name,
        c.icon as category_icon,
        c.color as category_color,
        b.id as budget_id,
        COALESCE(b.amount, 0) as budget_amount,
        COALESCE(
            (SELECT SUM(t.amount) 
             FROM transactions t 
             WHERE t.category_id = c.id 
               AND t.user_id = c.user_id 
               AND t.deleted_at IS NULL
               AND t.type = "expense" 
               AND DATE_FORMAT(t.date, "%Y-%m") = :month_tx
            ), 0
        ) as expense_realized
    FROM categories c
    LEFT JOIN budgets b ON b.category_id = c.id 
                       AND b.user_id = c.user_id 
                       AND b.month = :month_budget
    WHERE c.user_id = :user_id 
      AND c.type = "expense"
    ORDER BY budget_amount DESC, expense_realized DESC, c.name ASC
');
$stmtCatBudgets->execute([
    ':user_id'      => $userId,
    ':month_budget' => $selectedMonth,
    ':month_tx'     => $selectedMonth
]);
$categoryBudgets = $stmtCatBudgets->fetchAll();

$monthTimestamp = strtotime($selectedMonth . '-01');
$monthLabel = get_nama_bulan((int)date('n', $monthTimestamp)) . ' ' . date('Y', $monthTimestamp);

$pageTitle = 'Kelola Anggaran Keuangan';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Header & Periode Selector -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Anggaran Keuangan</h4>
        <p class="text-muted small mb-0">Rencanakan batas pengeluaran untuk menjaga stabilitas finansial Anda.</p>
    </div>
    
    <!-- Filter Periode Bulan -->
    <div class="d-flex align-items-center gap-2">
        <label for="monthSelect" class="form-label small text-muted mb-0 fw-semibold">Periode:</label>
        <input type="month" id="monthSelect" class="form-control form-control-sm" style="width: 170px;" value="<?= e($selectedMonth); ?>" onchange="location.href='budgets.php?month=' + this.value">
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm d-flex align-items-center mb-4 py-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
        <div class="small"><?= e($error); ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Banner Ringkasan Anggaran Keseluruhan Bulan Ini -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <div class="row align-items-center g-4">
            <div class="col-12 col-lg-7">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-primary-subtle text-primary border px-2 py-1">Periode <?= e($monthLabel); ?></span>
                    <?php if ($totalBudgetAmount > 0): ?>
                        <?php if ($totalPercent >= 100): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-exclamation-octagon-fill me-1"></i> Anggaran Terlampaui</span>
                        <?php elseif ($totalPercent >= 80): ?>
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle"><i class="bi bi-exclamation-triangle-fill me-1"></i> Waspada (>=80%)</span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle-fill me-1"></i> Anggaran Terkendali</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <h3 class="fw-bold mb-3 text-dark">
                    <?= $totalBudgetAmount > 0 ? format_rupiah($totalBudgetAmount) : 'Belum Ada Batas Anggaran'; ?>
                </h3>

                <!-- Progress Bar -->
                <?php if ($totalBudgetAmount > 0): ?>
                    <div class="progress mb-2" style="height: 12px;">
                        <div class="progress-bar <?= $totalPercent >= 100 ? 'bg-danger' : ($totalPercent >= 80 ? 'bg-warning' : 'bg-primary'); ?>" 
                             role="progressbar" 
                             style="width: <?= min($totalPercent, 100); ?>%"></div>
                    </div>
                    <div class="d-flex justify-content-between small text-muted">
                        <span>Realisasi: <strong><?= format_rupiah($totalExpenseRealized); ?></strong> (<?= $totalPercent; ?>%)</span>
                        <span>Sisa: <strong class="<?= $totalRemaining < 0 ? 'text-danger' : 'text-dark'; ?>"><?= format_rupiah($totalRemaining); ?></strong></span>
                    </div>
                <?php else: ?>
                    <p class="text-muted small mb-0">Anda belum menetapkan total anggaran pengeluaran untuk bulan <?= e($monthLabel); ?>. Tentukan anggaran agar sistem dapat memperingatkan Anda saat pengeluaran mendekati batas.</p>
                <?php endif; ?>
            </div>

            <div class="col-12 col-lg-5 text-lg-end">
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-3 py-2" data-bs-toggle="modal" data-bs-target="#modalTotalBudget">
                    <i class="bi bi-pencil-square"></i> <?= $totalBudgetAmount > 0 ? 'Sesuaikan Total Anggaran' : 'Atur Total Anggaran'; ?>
                </button>
                <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2 px-3 py-2 ms-1" data-bs-toggle="modal" data-bs-target="#modalCategoryBudget">
                    <i class="bi bi-plus-circle"></i> Anggaran Kategori
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Daftar Batas Anggaran per Kategori -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <div>
            <h6 class="mb-0 fw-bold text-dark">Batas Anggaran per Kategori Pengeluaran</h6>
            <small class="text-muted">Kontrol pengeluaran spesifik seperti Makanan, Transportasi, Belanja, dan Tagihan</small>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-custom align-middle mb-0">
            <thead>
                <tr>
                    <th>Kategori</th>
                    <th>Anggaran Batas</th>
                    <th>Terpakai (Realisasi)</th>
                    <th>Sisa Anggaran</th>
                    <th style="min-width: 180px;">Penggunaan</th>
                    <th>Status</th>
                    <th class="text-center" style="width: 120px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categoryBudgets as $cb): 
                    $bAmount = (float)$cb['budget_amount'];
                    $eRealized = (float)$cb['expense_realized'];
                    $cRemaining = $bAmount > 0 ? ($bAmount - $eRealized) : 0;
                    $cPercent = $bAmount > 0 ? round(($eRealized / $bAmount) * 100, 1) : 0;
                ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge rounded-circle p-2 d-flex align-items-center justify-content-center" style="background-color: <?= e($cb['category_color']); ?>20; color: <?= e($cb['category_color']); ?>; width: 34px; height: 34px;">
                                    <i class="bi <?= e($cb['category_icon']); ?>"></i>
                                </span>
                                <span class="fw-bold text-dark"><?= e($cb['category_name']); ?></span>
                            </div>
                        </td>
                        <td>
                            <?php if ($bAmount > 0): ?>
                                <span class="fw-semibold text-dark"><?= format_rupiah($bAmount); ?></span>
                            <?php else: ?>
                                <span class="text-muted small fst-italic">Belum dibatasi</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="fw-semibold text-expense"><?= format_rupiah($eRealized); ?></span>
                        </td>
                        <td>
                            <?php if ($bAmount > 0): ?>
                                <span class="fw-semibold <?= $cRemaining < 0 ? 'text-danger' : 'text-dark'; ?>">
                                    <?= format_rupiah($cRemaining); ?>
                                </span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($bAmount > 0): ?>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 8px;">
                                        <div class="progress-bar <?= $cPercent >= 100 ? 'bg-danger' : ($cPercent >= 80 ? 'bg-warning' : 'bg-primary'); ?>" 
                                             role="progressbar" 
                                             style="width: <?= min($cPercent, 100); ?>%"></div>
                                    </div>
                                    <span class="small fw-semibold text-muted" style="min-width: 40px; text-align: right;"><?= $cPercent; ?>%</span>
                                </div>
                            <?php else: ?>
                                <small class="text-muted">Tidak ada batas</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($bAmount <= 0): ?>
                                <span class="badge bg-light text-muted border">Tanpa Limit</span>
                            <?php elseif ($cPercent >= 100): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-exclamation-octagon me-1"></i> Overbudget</span>
                            <?php elseif ($cPercent >= 80): ?>
                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle"><i class="bi bi-exclamation-triangle me-1"></i> Waspada</span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check2 me-1"></i> Aman</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <div class="d-flex justify-content-center gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary p-1 px-2" 
                                        onclick="openEditCategoryBudget('<?= $cb['category_id']; ?>', '<?= e($cb['category_name']); ?>', '<?= $bAmount; ?>')"
                                        title="Atur Batas Anggaran">
                                    <i class="bi bi-sliders"></i>
                                </button>
                                <?php if ($cb['budget_id']): ?>
                                    <form method="POST" action="budgets.php?month=<?= urlencode($selectedMonth); ?>" class="form-delete-confirm d-inline" data-confirm="Hapus batas anggaran untuk kategori <?= e($cb['category_name']); ?>?">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete_budget">
                                        <input type="hidden" name="budget_id" value="<?= $cb['budget_id']; ?>">
                                        <input type="hidden" name="month" value="<?= e($selectedMonth); ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger p-1 px-2" title="Hapus Batas Anggaran">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Atur Total Anggaran Bulanan -->
<div class="modal fade" id="modalTotalBudget" tabindex="-1" aria-labelledby="modalTotalBudgetLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="budgets.php?month=<?= urlencode($selectedMonth); ?>">
                <?= csrf_field(); ?>
                <input type="hidden" name="action" value="save_budget">
                <input type="hidden" name="month" value="<?= e($selectedMonth); ?>">
                <input type="hidden" name="category_id" value="">

                <div class="modal-header border-bottom py-3">
                    <h5 class="modal-title fw-bold text-dark" id="modalTotalBudgetLabel">
                        <i class="bi bi-wallet2 text-primary me-2"></i> Atur Total Anggaran Bulanan
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label text-muted small">Periode Bulan</label>
                        <input type="text" class="form-control bg-light" value="<?= e($monthLabel); ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="total_amount" class="form-label">Batas Total Pengeluaran (Rupiah) *</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light fw-bold text-muted">Rp</span>
                            <input type="text" class="form-control input-rupiah" id="total_amount" name="amount" value="<?= $totalBudgetAmount > 0 ? number_format($totalBudgetAmount, 0, ',', '.') : ''; ?>" placeholder="Contoh: 5.000.000" required>
                        </div>
                        <small class="text-muted">Total batas seluruh pengeluaran Anda dalam 1 bulan kalender.</small>
                    </div>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Simpan Anggaran</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Atur Anggaran Kategori -->
<div class="modal fade" id="modalCategoryBudget" tabindex="-1" aria-labelledby="modalCategoryBudgetLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="budgets.php?month=<?= urlencode($selectedMonth); ?>">
                <?= csrf_field(); ?>
                <input type="hidden" name="action" value="save_budget">
                <input type="hidden" name="month" value="<?= e($selectedMonth); ?>">

                <div class="modal-header border-bottom py-3">
                    <h5 class="modal-title fw-bold text-dark" id="modalCategoryBudgetLabel">
                        <i class="bi bi-tag text-primary me-2"></i> Atur Batas Anggaran Kategori
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="modal_cat_id" class="form-label">Kategori Pengeluaran *</label>
                        <select class="form-select" id="modal_cat_id" name="category_id" required>
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($categoryBudgets as $cb): ?>
                                <option value="<?= $cb['category_id']; ?>">
                                    <?= e($cb['category_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="modal_cat_amount" class="form-label">Batas Anggaran Kategori (Rupiah) *</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light fw-bold text-muted">Rp</span>
                            <input type="text" class="form-control input-rupiah" id="modal_cat_amount" name="amount" placeholder="Contoh: 1.500.000" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Simpan Batas</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditCategoryBudget(catId, catName, amount) {
    document.getElementById('modal_cat_id').value = catId;
    const amountInput = document.getElementById('modal_cat_amount');
    if (parseFloat(amount) > 0) {
        amountInput.value = new Intl.NumberFormat('id-ID').format(amount);
    } else {
        amountInput.value = '';
    }
    const modalEl = document.getElementById('modalCategoryBudget');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
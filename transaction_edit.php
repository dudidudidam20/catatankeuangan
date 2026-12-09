<?php
/**
 * Halaman Ubah / Edit Transaksi Keuangan
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

$txId = (int)($_GET['id'] ?? 0);
if ($txId <= 0) {
    set_flash('danger', 'Transaksi tidak ditemukan.');
    header('Location: transactions.php');
    exit;
}

// Ambil Transaksi aktif yang akan diedit
$stmtTx = $pdo->prepare('SELECT * FROM transactions WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL LIMIT 1');
$stmtTx->execute([
    ':id'      => $txId,
    ':user_id' => $userId
]);
$transaction = $stmtTx->fetch();

if (!$transaction || $transaction['type'] === 'transfer') {
    set_flash('danger', 'Transaksi tidak ditemukan atau transaksi pindah buku tidak dapat diedit langsung (hapus dan buat ulang).');
    header('Location: transactions.php');
    exit;
}

// Ambil Kategori & Akun Pengguna
$stmtCategories = $pdo->prepare('SELECT id, name, type FROM categories WHERE user_id = :user_id ORDER BY name ASC');
$stmtCategories->execute([':user_id' => $userId]);
$categories = $stmtCategories->fetchAll();

$stmtAccounts = $pdo->prepare('SELECT id, name, balance FROM accounts WHERE user_id = :user_id ORDER BY name ASC');
$stmtAccounts->execute([':user_id' => $userId]);
$accounts = $stmtAccounts->fetchAll();

$error = '';
$date           = $transaction['date'];
$type           = $transaction['type'];
$title          = $transaction['title'];
$categoryId     = $transaction['category_id'];
$amount         = (float)$transaction['amount'];
$paymentMethod  = $transaction['payment_method'];
$accountId      = $transaction['account_id'];
$notes          = $transaction['notes'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $error = 'Validasi keamanan CSRF token tidak valid. Silakan muat ulang halaman.';
    } else {
        $date          = trim($_POST['date'] ?? '');
        $type          = trim($_POST['type'] ?? '');
        $title         = trim($_POST['title'] ?? '');
        $categoryId    = (int)($_POST['category_id'] ?? 0);
        $rawAmount     = str_replace(['.', ',', ' '], '', trim($_POST['amount'] ?? ''));
        $paymentMethod = trim($_POST['payment_method'] ?? 'Tunai');
        $accountId     = (int)($_POST['account_id'] ?? 0);
        $notes         = trim($_POST['notes'] ?? '');

        $amount = (float)$rawAmount;

        if (empty($date) || empty($type) || empty($title) || empty($categoryId) || empty($accountId)) {
            $error = 'Mohon lengkapi seluruh kolom yang wajib diisi (*).';
        } elseif (!in_array($type, ['income', 'expense'])) {
            $error = 'Jenis transaksi tidak valid.';
        } elseif ($amount <= 0) {
            $error = 'Nominal transaksi harus berupa angka positif lebih dari nol (0).';
        } else {
            // Verifikasi kepemilikan kategori
            $stmtVerify = $pdo->prepare('SELECT id FROM categories WHERE id = :cat_id AND user_id = :user_id AND type = :type LIMIT 1');
            $stmtVerify->execute([
                ':cat_id'  => $categoryId,
                ':user_id' => $userId,
                ':type'    => $type
            ]);

            // Verifikasi akun tujuan baru
            $stmtVerifyAcc = $pdo->prepare('SELECT id, name, balance FROM accounts WHERE id = :acc_id AND user_id = :user_id LIMIT 1');
            $stmtVerifyAcc->execute([
                ':acc_id'  => $accountId,
                ':user_id' => $userId
            ]);
            $targetAcc = $stmtVerifyAcc->fetch();

            if (!$stmtVerify->fetch()) {
                $error = 'Kategori yang dipilih tidak valid untuk jenis transaksi ini.';
            } elseif (!$targetAcc) {
                $error = 'Sumber dana / akun yang dipilih tidak valid.';
            } else {
                // Hitung simulasi saldo setelah dampak transaksi lama dibatalkan
                $oldAmount = (float)$transaction['amount'];
                $oldType   = $transaction['type'];
                $oldAccId  = (int)$transaction['account_id'];

                $availableBalance = (float)$targetAcc['balance'];
                if ($oldAccId === $accountId) {
                    $availableBalance = ($oldType === 'income') ? ($availableBalance - $oldAmount) : ($availableBalance + $oldAmount);
                }

                if ($type === 'expense' && $availableBalance < $amount) {
                    $error = 'Saldo akun "' . $targetAcc['name'] . '" tidak mencukupi untuk perubahan ini (Sisa saldo tersedia: ' . format_rupiah($availableBalance) . ').';
                } else {
                    $pdo->beginTransaction();
                    try {
                        // 1. Batalkan efek transaksi lama ke saldo akun lama
                        if ($oldType === 'income') {
                            $stmtRevert = $pdo->prepare('UPDATE accounts SET balance = balance - :amt WHERE id = :id');
                            $stmtRevert->execute([':amt' => $oldAmount, ':id' => $oldAccId]);
                        } else {
                            $stmtRevert = $pdo->prepare('UPDATE accounts SET balance = balance + :amt WHERE id = :id');
                            $stmtRevert->execute([':amt' => $oldAmount, ':id' => $oldAccId]);
                        }

                        // 2. Update data transaksi
                        $stmtUpdate = $pdo->prepare('
                            UPDATE transactions 
                            SET category_id = :category_id,
                                account_id = :account_id,
                                type = :type,
                                title = :title,
                                amount = :amount,
                                payment_method = :payment_method,
                                date = :date,
                                notes = :notes
                            WHERE id = :id AND user_id = :user_id
                        ');
                        $stmtUpdate->execute([
                            ':category_id'    => $categoryId,
                            ':account_id'     => $accountId,
                            ':type'           => $type,
                            ':title'          => $title,
                            ':amount'         => $amount,
                            ':payment_method' => $paymentMethod,
                            ':date'           => $date,
                            ':notes'          => $notes,
                            ':id'             => $txId,
                            ':user_id'        => $userId
                        ]);

                        // 3. Terapkan efek transaksi baru ke saldo akun terpilih
                        if ($type === 'income') {
                            $stmtApply = $pdo->prepare('UPDATE accounts SET balance = balance + :amt WHERE id = :id');
                            $stmtApply->execute([':amt' => $amount, ':id' => $accountId]);
                        } else {
                            $stmtApply = $pdo->prepare('UPDATE accounts SET balance = balance - :amt WHERE id = :id');
                            $stmtApply->execute([':amt' => $amount, ':id' => $accountId]);
                        }

                        $pdo->commit();
                        set_flash('success', 'Transaksi "' . $title . '" berhasil diperbarui dan saldo akun disesuaikan!');
                        header('Location: transactions.php');
                        exit;
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $error = 'Gagal memperbarui transaksi: ' . $e->getMessage();
                    }
                }
            }
        }
    }
}

$pageTitle = 'Ubah Transaksi';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-8 col-xl-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <a href="transactions.php" class="btn btn-sm btn-light border text-muted">
                        <i class="bi bi-arrow-left"></i>
                    </a>
                    <h5 class="fw-bold mb-0 text-dark">Ubah Catatan Transaksi</h5>
                </div>
                <span class="badge bg-primary-subtle text-primary border">ID #<?= $txId; ?></span>
            </div>

            <div class="card-body p-4">
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm d-flex align-items-center mb-4 py-2" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                        <div class="small"><?= e($error); ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <form method="POST" action="transaction_edit.php?id=<?= $txId; ?>">
                    <?= csrf_field(); ?>

                    <div class="mb-4">
                        <label class="form-label d-block text-muted small">Jenis Transaksi *</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="type" id="type_expense" value="expense" <?= $type === 'expense' ? 'checked' : ''; ?> onchange="updateCategoryOptions()">
                                <label class="btn btn-outline-danger w-100 py-2 d-flex align-items-center justify-content-center gap-2 fw-semibold" for="type_expense">
                                    <i class="bi bi-dash-circle"></i> Pengeluaran
                                </label>
                            </div>
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="type" id="type_income" value="income" <?= $type === 'income' ? 'checked' : ''; ?> onchange="updateCategoryOptions()">
                                <label class="btn btn-outline-success w-100 py-2 d-flex align-items-center justify-content-center gap-2 fw-semibold" for="type_income">
                                    <i class="bi bi-plus-circle"></i> Pemasukan
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="date" class="form-label">Tanggal Transaksi *</label>
                            <input type="date" class="form-control" id="date" name="date" value="<?= e($date); ?>" required>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="amount" class="form-label">Nominal (Rupiah) *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">Rp</span>
                                <input type="text" class="form-control input-rupiah" id="amount" name="amount" value="<?= number_format($amount, 0, ',', '.'); ?>" required>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="title" class="form-label">Nama / Judul Transaksi *</label>
                        <input type="text" class="form-control" id="title" name="title" value="<?= e($title); ?>" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="category_id" class="form-label">Kategori *</label>
                            <select class="form-select" id="category_id" name="category_id" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id']; ?>" data-type="<?= $cat['type']; ?>" <?= $categoryId == $cat['id'] ? 'selected' : ''; ?>>
                                        <?= e($cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="account_id" class="form-label">Sumber Dana / Akun *</label>
                            <select class="form-select" id="account_id" name="account_id" required>
                                <?php foreach ($accounts as $acc): ?>
                                    <option value="<?= $acc['id']; ?>" <?= $accountId == $acc['id'] ? 'selected' : ''; ?>>
                                        <?= e($acc['name']); ?> (Saldo: <?= format_rupiah($acc['balance']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="payment_method" class="form-label">Metode Pembayaran</label>
                        <select class="form-select" id="payment_method" name="payment_method">
                            <option value="Tunai" <?= $paymentMethod === 'Tunai' ? 'selected' : ''; ?>>Tunai (Cash)</option>
                            <option value="Transfer Bank" <?= $paymentMethod === 'Transfer Bank' ? 'selected' : ''; ?>>Transfer Bank</option>
                            <option value="E-Wallet" <?= $paymentMethod === 'E-Wallet' ? 'selected' : ''; ?>>E-Wallet (GoPay, OVO, DANA, ShopeePay)</option>
                            <option value="Kartu Debit" <?= $paymentMethod === 'Kartu Debit' ? 'selected' : ''; ?>>Kartu Debit</option>
                            <option value="Kartu Kredit" <?= $paymentMethod === 'Kartu Kredit' ? 'selected' : ''; ?>>Kartu Kredit</option>
                            <option value="Lainnya" <?= $paymentMethod === 'Lainnya' ? 'selected' : ''; ?>>Lainnya</option>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="notes" class="form-label">Catatan Tambahan (Opsional)</label>
                        <textarea class="form-control" id="notes" name="notes" rows="3"><?= e($notes); ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="transactions.php" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-save me-1"></i> Perbarui Transaksi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function updateCategoryOptions() {
    const isIncome = document.getElementById('type_income').checked;
    const currentType = isIncome ? 'income' : 'expense';
    const categorySelect = document.getElementById('category_id');
    const options = categorySelect.querySelectorAll('option');

    options.forEach(opt => {
        const optType = opt.getAttribute('data-type');
        if (optType === currentType) {
            opt.style.display = '';
            opt.disabled = false;
        } else {
            opt.style.display = 'none';
            opt.disabled = true;
            if (opt.selected) {
                opt.selected = false;
            }
        }
    });
}
document.addEventListener('DOMContentLoaded', updateCategoryOptions);
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
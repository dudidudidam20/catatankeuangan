<?php
/**
 * Halaman Tambah Transaksi Keuangan (Pemasukan, Pengeluaran, & Transfer Antar Akun)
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
$defaultType = isset($_GET['type']) && in_array($_GET['type'], ['income', 'expense', 'transfer']) ? $_GET['type'] : 'expense';

// Ambil Kategori & Akun Pengguna (beserta saldonya)
$stmtCategories = $pdo->prepare('SELECT id, name, type, icon FROM categories WHERE user_id = :user_id ORDER BY name ASC');
$stmtCategories->execute([':user_id' => $userId]);
$categories = $stmtCategories->fetchAll();

$stmtAccounts = $pdo->prepare('SELECT id, name, type, balance FROM accounts WHERE user_id = :user_id AND is_active = 1 ORDER BY name ASC');
$stmtAccounts->execute([':user_id' => $userId]);
$accounts = $stmtAccounts->fetchAll();

// Default values formulir
$date           = date('Y-m-d');
$type           = $defaultType;
$title          = '';
$categoryId     = '';
$amount         = '';
$paymentMethod  = 'Transfer Bank';
$accountId      = !empty($accounts) ? $accounts[0]['id'] : '';
$toAccountId    = count($accounts) > 1 ? $accounts[1]['id'] : '';
$notes          = '';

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
        $toAccountId   = (int)($_POST['to_account_id'] ?? 0);
        $notes         = trim($_POST['notes'] ?? '');

        $amount = (float)$rawAmount;

        // Validasi Dasar
        if (empty($date) || empty($type) || empty($title) || empty($accountId)) {
            $error = 'Mohon lengkapi seluruh kolom yang wajib diisi (*).';
        } elseif (!in_array($type, ['income', 'expense', 'transfer'])) {
            $error = 'Jenis transaksi tidak valid.';
        } elseif ($amount <= 0) {
            $error = 'Nominal transaksi harus berupa angka positif lebih dari nol (0).';
        } elseif ($type !== 'transfer' && empty($categoryId)) {
            $error = 'Silakan pilih kategori transaksi.';
        } elseif ($type === 'transfer' && empty($toAccountId)) {
            $error = 'Silakan pilih akun/dompet tujuan transfer.';
        } elseif ($type === 'transfer' && $accountId === $toAccountId) {
            $error = 'Akun asal dan akun tujuan transfer tidak boleh sama.';
        } else {
            // Cek Akun Asal & Saldonya
            $stmtVerifyAcc = $pdo->prepare('SELECT id, name, balance FROM accounts WHERE id = :acc_id AND user_id = :user_id LIMIT 1');
            $stmtVerifyAcc->execute([':acc_id' => $accountId, ':user_id' => $userId]);
            $sourceAcc = $stmtVerifyAcc->fetch();

            if (!$sourceAcc) {
                $error = 'Sumber dana / akun asal tidak valid.';
            } elseif (($type === 'expense' || $type === 'transfer') && (float)$sourceAcc['balance'] < $amount) {
                // VALIDASI ANTI SALDO MINUS
                $error = 'Saldo akun "' . $sourceAcc['name'] . '" tidak mencukupi (Sisa saldo: ' . format_rupiah($sourceAcc['balance']) . ').';
            } else {
                $valid = true;

                // Validasi Kategori (jika bukan transfer)
                if ($type !== 'transfer') {
                    $stmtVerifyCat = $pdo->prepare('SELECT id FROM categories WHERE id = :cat_id AND user_id = :user_id AND type = :type LIMIT 1');
                    $stmtVerifyCat->execute([':cat_id' => $categoryId, ':user_id' => $userId, ':type' => $type]);
                    if (!$stmtVerifyCat->fetch()) {
                        $error = 'Kategori yang dipilih tidak valid.';
                        $valid = false;
                    }
                } else {
                    // Validasi Akun Tujuan (jika transfer)
                    $stmtVerifyToAcc = $pdo->prepare('SELECT id FROM accounts WHERE id = :acc_id AND user_id = :user_id LIMIT 1');
                    $stmtVerifyToAcc->execute([':acc_id' => $toAccountId, ':user_id' => $userId]);
                    if (!$stmtVerifyToAcc->fetch()) {
                        $error = 'Akun tujuan transfer tidak valid.';
                        $valid = false;
                    }
                }

                if ($valid) {
                    $pdo->beginTransaction();
                    try {
                        // 1. Simpan ke tabel transactions
                        $stmtInsert = $pdo->prepare('
                            INSERT INTO transactions (user_id, category_id, account_id, to_account_id, type, title, amount, payment_method, date, notes)
                            VALUES (:user_id, :category_id, :account_id, :to_account_id, :type, :title, :amount, :payment_method, :date, :notes)
                        ');
                        $stmtInsert->execute([
                            ':user_id'        => $userId,
                            ':category_id'    => $type === 'transfer' ? null : $categoryId,
                            ':account_id'     => $accountId,
                            ':to_account_id'  => $type === 'transfer' ? $toAccountId : null,
                            ':type'           => $type,
                            ':title'          => $title,
                            ':amount'         => $amount,
                            ':payment_method' => $paymentMethod,
                            ':date'           => $date,
                            ':notes'          => $notes
                        ]);

                        // 2. Perbarui Saldo Akun Otomatis
                        if ($type === 'income') {
                            $stmtUpd = $pdo->prepare('UPDATE accounts SET balance = balance + :amount WHERE id = :id');
                            $stmtUpd->execute([':amount' => $amount, ':id' => $accountId]);
                        } elseif ($type === 'expense') {
                            $stmtUpd = $pdo->prepare('UPDATE accounts SET balance = balance - :amount WHERE id = :id');
                            $stmtUpd->execute([':amount' => $amount, ':id' => $accountId]);
                        } elseif ($type === 'transfer') {
                            // Potong akun asal, tambah akun tujuan
                            $stmtOut = $pdo->prepare('UPDATE accounts SET balance = balance - :amount WHERE id = :id');
                            $stmtOut->execute([':amount' => $amount, ':id' => $accountId]);

                            $stmtIn = $pdo->prepare('UPDATE accounts SET balance = balance + :amount WHERE id = :id');
                            $stmtIn->execute([':amount' => $amount, ':id' => $toAccountId]);
                        }

                        $pdo->commit();
                        set_flash('success', 'Transaksi "' . $title . '" berhasil disimpan dan saldo akun diperbarui!');
                        header('Location: transactions.php');
                        exit;
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $error = 'Gagal menyimpan transaksi: ' . $e->getMessage();
                    }
                }
            }
        }
    }
}

$pageTitle = 'Tambah Transaksi Baru';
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
                    <h5 class="fw-bold mb-0 text-dark">Catat Transaksi Baru</h5>
                </div>
                <span class="badge bg-light text-muted border">Formulir Transaksi</span>
            </div>

            <div class="card-body p-4">
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm d-flex align-items-center mb-4 py-2" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                        <div class="small"><?= e($error); ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <form method="POST" action="transaction_add.php">
                    <?= csrf_field(); ?>

                    <!-- Pilihan Jenis Transaksi -->
                    <div class="mb-4">
                        <label class="form-label d-block text-muted small">Jenis Transaksi <span class="text-danger">*</span></label>
                        <div class="row g-2">
                            <div class="col-4">
                                <input type="radio" class="btn-check" name="type" id="type_expense" value="expense" <?= $type === 'expense' ? 'checked' : ''; ?> onchange="toggleTransactionType()">
                                <label class="btn btn-outline-danger w-100 py-2 d-flex align-items-center justify-content-center gap-2 fw-semibold" for="type_expense">
                                    <i class="bi bi-dash-circle"></i> Pengeluaran
                                </label>
                            </div>
                            <div class="col-4">
                                <input type="radio" class="btn-check" name="type" id="type_income" value="income" <?= $type === 'income' ? 'checked' : ''; ?> onchange="toggleTransactionType()">
                                <label class="btn btn-outline-success w-100 py-2 d-flex align-items-center justify-content-center gap-2 fw-semibold" for="type_income">
                                    <i class="bi bi-plus-circle"></i> Pemasukan
                                </label>
                            </div>
                            <div class="col-4">
                                <input type="radio" class="btn-check" name="type" id="type_transfer" value="transfer" <?= $type === 'transfer' ? 'checked' : ''; ?> onchange="toggleTransactionType()">
                                <label class="btn btn-outline-primary w-100 py-2 d-flex align-items-center justify-content-center gap-2 fw-semibold" for="type_transfer">
                                    <i class="bi bi-arrow-left-right"></i> Pindah Buku
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="date" class="form-label">Tanggal Transaksi <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="date" name="date" value="<?= e($date); ?>" required>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="amount" class="form-label">Nominal (Rupiah) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">Rp</span>
                                <input type="text" class="form-control input-rupiah" id="amount" name="amount" value="<?= $amount > 0 ? number_format($amount, 0, ',', '.') : ''; ?>" placeholder="0" required>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="title" class="form-label">Nama / Judul Transaksi <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="title" name="title" value="<?= e($title); ?>" placeholder="Contoh: Belanja Bulanan, Gaji Kantor, Tarik Tunai ATM" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <!-- Sumber Dana / Akun Asal -->
                        <div class="col-12 col-sm-6">
                            <label for="account_id" class="form-label" id="label_account_from">Sumber Dana / Akun <span class="text-danger">*</span></label>
                            <select class="form-select" id="account_id" name="account_id" required>
                                <option value="">-- Pilih Akun --</option>
                                <?php foreach ($accounts as $acc): ?>
                                    <option value="<?= $acc['id']; ?>" <?= $accountId == $acc['id'] ? 'selected' : ''; ?>>
                                        <?= e($acc['name']); ?> (Saldo: <?= format_rupiah($acc['balance']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Kategori (Tampil untuk Pemasukan & Pengeluaran) -->
                        <div class="col-12 col-sm-6" id="box_category">
                            <label for="category_id" class="form-label">Kategori <span class="text-danger">*</span></label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id']; ?>" data-type="<?= $cat['type']; ?>" <?= $categoryId == $cat['id'] ? 'selected' : ''; ?>>
                                        <?= e($cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Akun Tujuan (Tampil khusus untuk Pindah Buku / Transfer) -->
                        <div class="col-12 col-sm-6 d-none" id="box_to_account">
                            <label for="to_account_id" class="form-label">Akun Tujuan Transfer <span class="text-danger">*</span></label>
                            <select class="form-select" id="to_account_id" name="to_account_id">
                                <option value="">-- Pilih Akun Tujuan --</option>
                                <?php foreach ($accounts as $acc): ?>
                                    <option value="<?= $acc['id']; ?>" <?= $toAccountId == $acc['id'] ? 'selected' : ''; ?>>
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
                        <textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Tambahkan keterangan rincian jika ada..."><?= e($notes); ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="transactions.php" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check-lg me-1"></i> Simpan Transaksi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function toggleTransactionType() {
    const selectedType = document.querySelector('input[name="type"]:checked').value;
    const boxCategory = document.getElementById('box_category');
    const boxToAccount = document.getElementById('box_to_account');
    const labelAccountFrom = document.getElementById('label_account_from');
    const categorySelect = document.getElementById('category_id');
    const toAccountSelect = document.getElementById('to_account_id');

    if (selectedType === 'transfer') {
        boxCategory.classList.add('d-none');
        categorySelect.removeAttribute('required');
        boxToAccount.classList.remove('d-none');
        toAccountSelect.setAttribute('required', 'required');
        labelAccountFrom.innerHTML = 'Dari Akun Asal <span class="text-danger">*</span>';
    } else {
        boxCategory.classList.remove('d-none');
        categorySelect.setAttribute('required', 'required');
        boxToAccount.classList.add('d-none');
        toAccountSelect.removeAttribute('required');
        labelAccountFrom.innerHTML = 'Sumber Dana / Akun <span class="text-danger">*</span>';

        // Filter opsi kategori sesuai income / expense
        const options = categorySelect.querySelectorAll('option');
        let firstMatch = '';
        options.forEach(opt => {
            if (!opt.value) return;
            if (opt.getAttribute('data-type') === selectedType) {
                opt.style.display = '';
                opt.disabled = false;
                if (!firstMatch) firstMatch = opt.value;
            } else {
                opt.style.display = 'none';
                opt.disabled = true;
                if (opt.selected) opt.selected = false;
            }
        });

        const selected = categorySelect.querySelector('option:checked');
        if (!selected || selected.disabled) {
            categorySelect.value = firstMatch;
        }
    }
}

document.addEventListener('DOMContentLoaded', toggleTransactionType);
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
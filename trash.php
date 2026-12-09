<?php
/**
 * Halaman Pemulihan Transaksi Terhapus (Recycle Bin & Audit Log)
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        set_flash('danger', 'Validasi keamanan CSRF token tidak valid.');
        header('Location: trash.php');
        exit;
    }

    $action = trim($_POST['action'] ?? '');
    $txId   = (int)($_POST['id'] ?? 0);

    if ($txId > 0) {
        $stmtGet = $pdo->prepare('SELECT * FROM transactions WHERE id = :id AND user_id = :user_id AND deleted_at IS NOT NULL LIMIT 1');
        $stmtGet->execute([':id' => $txId, ':user_id' => $userId]);
        $tx = $stmtGet->fetch();

        if (!$tx) {
            set_flash('danger', 'Data transaksi terhapus tidak ditemukan.');
            header('Location: trash.php');
            exit;
        }

        // 1. Pulihkan Transaksi & Sesuaikan Saldo Akun Kembali
        if ($action === 'restore') {
            $amount = (float)$tx['amount'];

            // Cek kecukupan saldo jika transaksi berupa pengeluaran atau pindah buku
            if ($tx['type'] === 'expense' || $tx['type'] === 'transfer') {
                $stmtAcc = $pdo->prepare('SELECT name, balance FROM accounts WHERE id = :id AND user_id = :user_id LIMIT 1');
                $stmtAcc->execute([':id' => $tx['account_id'], ':user_id' => $userId]);
                $sourceAcc = $stmtAcc->fetch();

                if (!$sourceAcc || (float)$sourceAcc['balance'] < $amount) {
                    set_flash('danger', 'Gagal memulihkan: Saldo akun "' . ($sourceAcc['name'] ?? 'Asal') . '" saat ini tidak mencukupi untuk mengembalikan transaksi sebesar ' . format_rupiah($amount) . '.');
                    header('Location: trash.php');
                    exit;
                }
            }

            $pdo->beginTransaction();
            try {
                if ($tx['type'] === 'income') {
                    $stmtUpd = $pdo->prepare('UPDATE accounts SET balance = balance + :amount WHERE id = :id');
                    $stmtUpd->execute([':amount' => $amount, ':id' => $tx['account_id']]);
                } elseif ($tx['type'] === 'expense') {
                    $stmtUpd = $pdo->prepare('UPDATE accounts SET balance = balance - :amount WHERE id = :id');
                    $stmtUpd->execute([':amount' => $amount, ':id' => $tx['account_id']]);
                } elseif ($tx['type'] === 'transfer') {
                    $stmtOut = $pdo->prepare('UPDATE accounts SET balance = balance - :amount WHERE id = :id');
                    $stmtOut->execute([':amount' => $amount, ':id' => $tx['account_id']]);

                    if (!empty($tx['to_account_id'])) {
                        $stmtIn = $pdo->prepare('UPDATE accounts SET balance = balance + :amount WHERE id = :id');
                        $stmtIn->execute([':amount' => $amount, ':id' => $tx['to_account_id']]);
                    }
                }

                $stmtRestore = $pdo->prepare('UPDATE transactions SET deleted_at = NULL WHERE id = :id AND user_id = :user_id');
                $stmtRestore->execute([':id' => $txId, ':user_id' => $userId]);

                $pdo->commit();
                set_flash('success', 'Transaksi "' . $tx['title'] . '" berhasil dipulihkan dan saldo dompet telah disesuaikan kembali.');
            } catch (Exception $e) {
                $pdo->rollBack();
                set_flash('danger', 'Terjadi kesalahan saat memulihkan transaksi: ' . $e->getMessage());
            }
            header('Location: trash.php');
            exit;
        }

        // 2. Hapus Permanen dari Database
        if ($action === 'permanent_delete') {
            $stmtHardDel = $pdo->prepare('DELETE FROM transactions WHERE id = :id AND user_id = :user_id AND deleted_at IS NOT NULL');
            $stmtHardDel->execute([':id' => $txId, ':user_id' => $userId]);
            set_flash('success', 'Transaksi "' . $tx['title'] . '" telah dihapus permanen dari sistem.');
            header('Location: trash.php');
            exit;
        }
    }
}

// Ambil seluruh transaksi yang berstatus deleted_at IS NOT NULL
$stmtTrash = $pdo->prepare('
    SELECT t.*,
           c.name AS category_name,
           a1.name AS account_name,
           a2.name AS to_account_name
    FROM transactions t
    LEFT JOIN categories c ON t.category_id = c.id
    LEFT JOIN accounts a1 ON t.account_id = a1.id
    LEFT JOIN accounts a2 ON t.to_account_id = a2.id
    WHERE t.user_id = :user_id AND t.deleted_at IS NOT NULL
    ORDER BY t.deleted_at DESC
');
$stmtTrash->execute([':user_id' => $userId]);
$deletedTransactions = $stmtTrash->fetchAll();

$pageTitle = 'Pemulihan Transaksi (Sampah)';
require_once __DIR__ . '/includes/header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="bi bi-trash3 text-danger me-2"></i> Riwayat Transaksi Terhapus (Recycle Bin)</h5>
            <p class="text-muted small mb-0">Transaksi yang dihapus disimpan sementara sebagai jejak audit. Anda dapat memulihkannya beserta penyesuaian saldo otomatis.</p>
        </div>
        <a href="transactions.php" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Transaksi
        </a>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light text-muted small">
                <tr>
                    <th class="ps-4">TANGGAL TRANSAKSI</th>
                    <th>NAMA TRANSAKSI</th>
                    <th>JENIS / KATEGORI</th>
                    <th>SUMBER DANA</th>
                    <th class="text-end">NOMINAL</th>
                    <th>WAKTU DIHAPUS</th>
                    <th class="text-end pe-4">AKSI PEMULIHAN</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($deletedTransactions)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-check-circle fs-2 d-block mb-2 text-success"></i>
                            Tidak ada transaksi di tempat sampah. Semua catatan aktif dalam kondisi bersih.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($deletedTransactions as $tx): ?>
                        <tr>
                            <td class="ps-4 small"><?= format_tanggal($tx['date']); ?></td>
                            <td>
                                <div class="fw-bold text-dark"><?= e($tx['title']); ?></div>
                                <?php if (!empty($tx['notes'])): ?>
                                    <small class="text-muted"><?= e($tx['notes']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($tx['type'] === 'income'): ?>
                                    <span class="badge bg-success-subtle text-success">Pemasukan &bull; <?= e($tx['category_name'] ?? '-'); ?></span>
                                <?php elseif ($tx['type'] === 'expense'): ?>
                                    <span class="badge bg-danger-subtle text-danger">Pengeluaran &bull; <?= e($tx['category_name'] ?? '-'); ?></span>
                                <?php else: ?>
                                    <span class="badge bg-primary-subtle text-primary">Pindah Buku</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($tx['type'] === 'transfer'): ?>
                                    <?= e($tx['account_name'] ?? '-'); ?> <i class="bi bi-arrow-right mx-1 text-primary"></i> <?= e($tx['to_account_name'] ?? '-'); ?>
                                <?php else: ?>
                                    <?= e($tx['account_name'] ?? '-'); ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold">
                                <?= format_rupiah($tx['amount']); ?>
                            </td>
                            <td class="small text-muted">
                                <?= date('d/m/Y H:i', strtotime($tx['deleted_at'])); ?>
                            </td>
                            <td class="text-end pe-4">
                                <div class="d-inline-flex gap-1">
                                    <form method="POST" action="trash.php" class="m-0" onsubmit="return confirm('Pulihkan transaksi ini? Saldo dompet terkait akan otomatis dihitung ulang.');">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="action" value="restore">
                                        <input type="hidden" name="id" value="<?= $tx['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-success fw-semibold">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i> Pulihkan
                                        </button>
                                    </form>

                                    <form method="POST" action="trash.php" class="m-0" onsubmit="return confirm('Hapus permanen dari database? Data yang dihapus permanen tidak bisa dikembalikan lagi.');">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="action" value="permanent_delete">
                                        <input type="hidden" name="id" value="<?= $tx['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Permanen">
                                            <i class="bi bi-x-lg"></i>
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
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
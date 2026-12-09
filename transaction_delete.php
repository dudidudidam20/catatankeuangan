<?php
/**
 * Handler Hapus Transaksi Aman (Soft Delete & Pemulihan Saldo Akun)
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Metode request tidak diizinkan.');
}

if (!verify_csrf_token()) {
    set_flash('danger', 'Validasi keamanan CSRF token tidak valid.');
    header('Location: transactions.php');
    exit;
}

$userId = get_logged_in_user_id();
$txId = (int)($_POST['id'] ?? 0);

if ($txId <= 0) {
    set_flash('danger', 'ID transaksi tidak valid.');
    header('Location: transactions.php');
    exit;
}

$pdo = get_db_connection();

// 1. Ambil detail transaksi aktif sebelum dihapus
$stmtGet = $pdo->prepare('SELECT * FROM transactions WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL LIMIT 1');
$stmtGet->execute([
    ':id'      => $txId,
    ':user_id' => $userId
]);
$tx = $stmtGet->fetch();

if (!$tx) {
    set_flash('danger', 'Transaksi tidak ditemukan atau sudah dihapus sebelumnya.');
    header('Location: transactions.php');
    exit;
}

$pdo->beginTransaction();

try {
    $amount = (float)$tx['amount'];

    // 2. Kembalikan saldo akun sesuai jenis transaksi
    if ($tx['type'] === 'income') {
        $stmtUpd = $pdo->prepare('UPDATE accounts SET balance = balance - :amount WHERE id = :id');
        $stmtUpd->execute([':amount' => $amount, ':id' => $tx['account_id']]);
    } elseif ($tx['type'] === 'expense') {
        $stmtUpd = $pdo->prepare('UPDATE accounts SET balance = balance + :amount WHERE id = :id');
        $stmtUpd->execute([':amount' => $amount, ':id' => $tx['account_id']]);
    } elseif ($tx['type'] === 'transfer') {
        // Kembalikan ke akun asal, tarik kembali dari akun tujuan
        $stmtBack = $pdo->prepare('UPDATE accounts SET balance = balance + :amount WHERE id = :id');
        $stmtBack->execute([':amount' => $amount, ':id' => $tx['account_id']]);

        if (!empty($tx['to_account_id'])) {
            $stmtDeduct = $pdo->prepare('UPDATE accounts SET balance = balance - :amount WHERE id = :id');
            $stmtDeduct->execute([':amount' => $amount, ':id' => $tx['to_account_id']]);
        }
    }

    // 3. Tandai transaksi sebagai terhapus (Soft Delete untuk Audit Trail)
    $stmtDel = $pdo->prepare('UPDATE transactions SET deleted_at = NOW() WHERE id = :id AND user_id = :user_id');
    $stmtDel->execute([
        ':id'      => $txId,
        ':user_id' => $userId
    ]);

    $pdo->commit();
    set_flash('success', 'Transaksi "' . $tx['title'] . '" berhasil dihapus (diarsipkan ke log audit) dan saldo akun telah disesuaikan.');
} catch (Exception $e) {
    $pdo->rollBack();
    set_flash('danger', 'Gagal menghapus transaksi: ' . $e->getMessage());
}

header('Location: transactions.php');
exit;
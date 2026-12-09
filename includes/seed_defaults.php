<?php
/**
 * Inisialisasi Kategori dan Akun Default untuk Pengguna Baru
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/../config/database.php';

/**
 * Menambahkan kategori dan akun bawaan untuk pengguna baru
 * @param int $userId
 * @return bool
 */
function seed_default_user_data($userId) {
    $pdo = get_db_connection();

    try {
        $pdo->beginTransaction();

        // 1. Kategori Pemasukan & Pengeluaran Default
        $categories = [
            // Pemasukan
            ['name' => 'Gaji', 'type' => 'income', 'icon' => 'bi-cash-stack', 'color' => '#10b981'],
            ['name' => 'Usaha', 'type' => 'income', 'icon' => 'bi-shop', 'color' => '#059669'],
            ['name' => 'Bonus', 'type' => 'income', 'icon' => 'bi-gift', 'color' => '#14b8a6'],
            ['name' => 'Hadiah', 'type' => 'income', 'icon' => 'bi-award', 'color' => '#06b6d4'],
            ['name' => 'Pemasukan Lainnya', 'type' => 'income', 'icon' => 'bi-wallet2', 'color' => '#3b82f6'],
            // Pengeluaran
            ['name' => 'Makanan & Minuman', 'type' => 'expense', 'icon' => 'bi-cup-hot', 'color' => '#ef4444'],
            ['name' => 'Transportasi', 'type' => 'expense', 'icon' => 'bi-car-front', 'color' => '#f97316'],
            ['name' => 'Belanja', 'type' => 'expense', 'icon' => 'bi-bag', 'color' => '#e11d48'],
            ['name' => 'Tagihan & Utilitas', 'type' => 'expense', 'icon' => 'bi-receipt', 'color' => '#8b5cf6'],
            ['name' => 'Pendidikan', 'type' => 'expense', 'icon' => 'bi-book', 'color' => '#6366f1'],
            ['name' => 'Kesehatan', 'type' => 'expense', 'icon' => 'bi-heart-pulse', 'color' => '#ec4899'],
            ['name' => 'Hiburan', 'type' => 'expense', 'icon' => 'bi-controller', 'color' => '#a855f7'],
            ['name' => 'Tabungan & Investasi', 'type' => 'expense', 'icon' => 'bi-piggy-bank', 'color' => '#10b981'],
            ['name' => 'Pengeluaran Lainnya', 'type' => 'expense', 'icon' => 'bi-box', 'color' => '#64748b'],
        ];

        $stmtCat = $pdo->prepare('INSERT INTO categories (user_id, name, type, icon, color) VALUES (:user_id, :name, :type, :icon, :color)');
        foreach ($categories as $cat) {
            $stmtCat->execute([
                ':user_id' => $userId,
                ':name'    => $cat['name'],
                ':type'    => $cat['type'],
                ':icon'    => $cat['icon'],
                ':color'   => $cat['color']
            ]);
        }

        // 2. Akun / Sumber Dana Default
        $accounts = [
            ['name' => 'Tunai (Cash)', 'type' => 'cash'],
            ['name' => 'Rekening Bank', 'type' => 'bank'],
            ['name' => 'Dompet Digital (E-Wallet)', 'type' => 'ewallet']
        ];

        $stmtAcc = $pdo->prepare('INSERT INTO accounts (user_id, name, type) VALUES (:user_id, :name, :type)');
        foreach ($accounts as $acc) {
            $stmtAcc->execute([
                ':user_id' => $userId,
                ':name'    => $acc['name'],
                ':type'    => $acc['type']
            ]);
        }

        // 3. Anggaran Bulanan Default untuk Bulan Berjalan
        $currentMonth = date('Y-m');
        $stmtBudget = $pdo->prepare('INSERT INTO budgets (user_id, category_id, month, amount) VALUES (:user_id, NULL, :month, :amount)');
        $stmtBudget->execute([
            ':user_id' => $userId,
            ':month'   => $currentMonth,
            ':amount'  => 3000000.00
        ]);

        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Failed seeding default user data: ' . $e->getMessage());
        return false;
    }
}

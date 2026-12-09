<?php
/**
 * Halaman Analisis Keuangan dan Saran Penghematan Cerdas
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

$selectedMonth = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

$monthTimestamp = strtotime($selectedMonth . '-01');
$monthLabel = get_nama_bulan((int)date('n', $monthTimestamp)) . ' ' . date('Y', $monthTimestamp);

// 1. Data Pemasukan dan Pengeluaran Bulan Terpilih
$stmtFlow = $pdo->prepare('
    SELECT 
        COALESCE(SUM(CASE WHEN type = "income" THEN amount ELSE 0 END), 0) as total_income,
        COALESCE(SUM(CASE WHEN type = "expense" THEN amount ELSE 0 END), 0) as total_expense,
        COUNT(id) as total_transactions
    FROM transactions
    WHERE user_id = :user_id AND deleted_at IS NULL AND DATE_FORMAT(date, "%Y-%m") = :month
');
$stmtFlow->execute([':user_id' => $userId, ':month' => $selectedMonth]);
$flow = $stmtFlow->fetch();

$income = (float)($flow['total_income'] ?? 0);
$expense = (float)($flow['total_expense'] ?? 0);
$totalTx = (int)($flow['total_transactions'] ?? 0);
$netCashflow = $income - $expense;
$savingsRate = $income > 0 ? round(($netCashflow / $income) * 100, 1) : 0;

// 2. Data Bulan Sebelumnya untuk Perbandingan
$prevMonth = date('Y-m', strtotime($selectedMonth . '-01 -1 month'));
$stmtPrev = $pdo->prepare('
    SELECT 
        COALESCE(SUM(CASE WHEN type = "income" THEN amount ELSE 0 END), 0) as prev_income,
        COALESCE(SUM(CASE WHEN type = "expense" THEN amount ELSE 0 END), 0) as prev_expense
    FROM transactions
    WHERE user_id = :user_id AND deleted_at IS NULL AND DATE_FORMAT(date, "%Y-%m") = :prev_month
');
$stmtPrev->execute([':user_id' => $userId, ':prev_month' => $prevMonth]);
$prevFlow = $stmtPrev->fetch();
$prevIncome = (float)($prevFlow['prev_income'] ?? 0);
$prevExpense = (float)($prevFlow['prev_expense'] ?? 0);

$expenseDiff = $expense - $prevExpense;
$expenseDiffPercent = $prevExpense > 0 ? round(($expenseDiff / $prevExpense) * 100, 1) : 0;

// 3. Peringkat Kategori Pengeluaran Terbesar
$stmtTopExpense = $pdo->prepare('
    SELECT 
        c.name as category_name, 
        c.icon as category_icon, 
        c.color as category_color, 
        SUM(t.amount) as category_amount,
        COUNT(t.id) as tx_count
    FROM transactions t
    JOIN categories c ON t.category_id = c.id
    WHERE t.user_id = :user_id AND t.deleted_at IS NULL AND t.type = "expense" AND DATE_FORMAT(t.date, "%Y-%m") = :month
    GROUP BY c.id, c.name, c.icon, c.color
    ORDER BY category_amount DESC
');
$stmtTopExpense->execute([':user_id' => $userId, ':month' => $selectedMonth]);
$expenseCategories = $stmtTopExpense->fetchAll();

// 4. Hitung Rata-rata Pengeluaran Harian
$daysInMonth = (int)date('t', $monthTimestamp);
$currentDayNumber = ($selectedMonth === date('Y-m')) ? (int)date('j') : $daysInMonth;
$dailyExpenseAvg = $currentDayNumber > 0 ? ($expense / $currentDayNumber) : 0;

// 5. Mesin Aturan Rekomendasi Penghematan (PHP Rule-Based Engine)
$suggestions = [];

if ($totalTx === 0) {
    $hasData = false;
} else {
    $hasData = true;

    if ($netCashflow < 0) {
        $suggestions[] = [
            'type'        => 'danger',
            'icon'        => 'bi-exclamation-triangle-fill',
            'title'       => 'Peringatan Defisit Keuangan',
            'description' => 'Pengeluaran Anda bulan ini melampaui pendapatan sebesar ' . format_rupiah(abs($netCashflow)) . '. Hindari transaksi kredit atau pinjaman baru, serta lakukan penghentian belanja non-pokok hingga bulan berikutnya.'
        ];
    } elseif ($savingsRate < 10) {
        $suggestions[] = [
            'type'        => 'warning',
            'icon'        => 'bi-shield-exclamation',
            'title'       => 'Rasio Tabungan Terlalu Tipis (' . $savingsRate . '%)',
            'description' => 'Margin tabungan Anda saat ini berada di bawah 10%. Mengalokasikan minimal 10-20% dari gaji ke tabungan darurat sangat penting untuk mengantisipasi pengeluaran mendadak.'
        ];
    } else {
        $suggestions[] = [
            'type'        => 'success',
            'icon'        => 'bi-check-circle-fill',
            'title'       => 'Rasio Tabungan Prima (' . $savingsRate . '%)',
            'description' => 'Luar biasa! Anda berhasil menyisihkan ' . $savingsRate . '% dari pemasukan bulan ini. Pertahankan kebiasaan ini dan pertimbangkan menyalurkannya ke instrumen investasi aman seperti reksa dana pasar uang atau deposito.'
        ];
    }

    if (!empty($expenseCategories)) {
        $topCat = $expenseCategories[0];
        $topAmount = (float)$topCat['category_amount'];
        $topPercent = $expense > 0 ? round(($topAmount / $expense) * 100, 1) : 0;
        $potentialSaving10 = $topAmount * 0.10;
        $potentialSaving15 = $topAmount * 0.15;

        $suggestions[] = [
            'type'        => 'info',
            'icon'        => 'bi-lightning-charge-fill',
            'title'       => 'Fokus Penghematan: Pos ' . $topCat['category_name'],
            'description' => 'Kategori <strong>' . e($topCat['category_name']) . '</strong> menjadi pengeluaran terbesar Anda bulan ini (' . format_rupiah($topAmount) . ' atau ' . $topPercent . '% dari seluruh pengeluaran). Jika Anda memangkas pengeluaran ini sebesar <strong>10%</strong>, Anda dapat menghemat <strong>' . format_rupiah($potentialSaving10) . '</strong> per bulan, atau <strong>' . format_rupiah($potentialSaving15) . '</strong> jika dipangkas 15%.'
        ];

        foreach ($expenseCategories as $cat) {
            $catName = strtolower($cat['category_name']);
            $catAmt = (float)$cat['category_amount'];
            $catPct = $expense > 0 ? ($catAmt / $expense) * 100 : 0;

            if ((strpos($catName, 'belanja') !== false || strpos($catName, 'hiburan') !== false) && $catPct >= 15) {
                $suggestions[] = [
                    'type'        => 'warning',
                    'icon'        => 'bi-tag-fill',
                    'title'       => 'Evaluasi Pos Keinginan: ' . $cat['category_name'],
                    'description' => 'Pengeluaran untuk <strong>' . e($cat['category_name']) . '</strong> menyerap ' . round($catPct, 1) . '% total anggaran (' . format_rupiah($catAmt) . '). Terapkan aturan 48 jam sebelum membeli barang non-esensial untuk mencegah pembelian impulsif.'
                ];
                break;
            }
        }
    }

    if ($prevExpense > 0) {
        if ($expenseDiff > 0) {
            $suggestions[] = [
                'type'        => 'warning',
                'icon'        => 'bi-graph-up',
                'title'       => 'Pengeluaran Meningkat Dibanding Bulan Lalu',
                'description' => 'Pengeluaran bulan ini naik sebesar ' . abs($expenseDiffPercent) . '% (+' . format_rupiah($expenseDiff) . ') dibanding bulan ' . get_nama_bulan((int)date('n', strtotime($prevMonth . '-01'))) . '. Periksa kembali pos pengeluaran yang melonjak.'
            ];
        } else {
            $suggestions[] = [
                'type'        => 'success',
                'icon'        => 'bi-graph-down',
                'title'       => 'Tren Pengeluaran Berhasil Ditekan',
                'description' => 'Bagus! Pengeluaran Anda berkurang sebesar ' . abs($expenseDiffPercent) . '% (-' . format_rupiah(abs($expenseDiff)) . ') dibandingkan bulan lalu. Disiplin finansial Anda mulai membuahkan hasil.'
            ];
        }
    }
}

$pageTitle = 'Analisis Keuangan & Saran Penghematan';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Header & Filter Periode -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Analisis Keuangan & Rekomendasi Cerdas</h4>
        <p class="text-muted small mb-0">Wawasan otomatis berbasis data transaksi aktual untuk memaksimalkan tabungan Anda.</p>
    </div>
    
    <div class="d-flex align-items-center gap-2">
        <label for="monthSelect" class="form-label small text-muted mb-0 fw-semibold">Periode:</label>
        <input type="month" id="monthSelect" class="form-control form-control-sm" style="width: 170px;" value="<?= e($selectedMonth); ?>" onchange="location.href='analysis.php?month=' + this.value">
    </div>
</div>

<?php if (!$hasData): ?>
    <div class="card border-0 shadow-sm text-center py-5">
        <div class="card-body">
            <div class="brand-icon mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.8rem; background: #e2e8f0; color: #64748b;">
                <i class="bi bi-graph-up"></i>
            </div>
            <h5 class="fw-bold text-dark mb-2">Belum Ada Transaksi di Bulan <?= e($monthLabel); ?></h5>
            <p class="text-muted small mx-auto mb-4" style="max-width: 480px;">
                Sistem membutuhkan catatan pemasukan dan pengeluaran aktual untuk menganalisis kebiasaan finansial dan memberikan saran penghematan yang akurat.
            </p>
            <div class="d-flex justify-content-center gap-2">
                <a href="transaction_add.php?type=income" class="btn btn-success btn-sm px-3">
                    <i class="bi bi-plus-circle me-1"></i> Catat Pemasukan
                </a>
                <a href="transaction_add.php?type=expense" class="btn btn-danger btn-sm px-3">
                    <i class="bi bi-dash-circle me-1"></i> Catat Pengeluaran
                </a>
            </div>
        </div>
    </div>
<?php else: ?>

    <!-- 4 Indikator Analisis Utama -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card <?= $netCashflow >= 0 ? 'income' : 'expense'; ?> h-100">
                <span class="stat-label">Arus Kas Bersih (Net)</span>
                <div class="stat-value <?= $netCashflow >= 0 ? 'text-income' : 'text-expense'; ?>">
                    <?= $netCashflow >= 0 ? '+' : ''; ?><?= format_rupiah($netCashflow); ?>
                </div>
                <small class="text-muted mt-1">Pemasukan dikurangi pengeluaran</small>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card primary h-100">
                <span class="stat-label">Tingkat Tabungan (Savings Rate)</span>
                <div class="stat-value text-primary"><?= $savingsRate; ?>%</div>
                <small class="text-muted mt-1"><?= $savingsRate >= 20 ? 'Kategori Sehat (≥20%)' : 'Di Bawah Standar (<20%)'; ?></small>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card budget h-100">
                <span class="stat-label">Rata-Rata Pengeluaran Harian</span>
                <div class="stat-value text-dark"><?= format_rupiah($dailyExpenseAvg); ?></div>
                <small class="text-muted mt-1">Berdasarkan <?= $currentDayNumber; ?> hari berjalan</small>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card <?= $expenseDiff <= 0 ? 'income' : 'expense'; ?> h-100">
                <span class="stat-label">Banding Bulan Lalu</span>
                <div class="stat-value <?= $expenseDiff <= 0 ? 'text-income' : 'text-expense'; ?>">
                    <?= $expenseDiff > 0 ? '+' : ''; ?><?= $expenseDiffPercent; ?>%
                </div>
                <small class="text-muted mt-1"><?= $expenseDiff > 0 ? 'Membengkak ' . format_rupiah($expenseDiff) : 'Hemat ' . format_rupiah(abs($expenseDiff)); ?></small>
            </div>
        </div>
    </div>

    <!-- Kotak Saran Penghematan Berdasarkan Data Aktual -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 d-flex align-items-center gap-2">
            <i class="bi bi-lightbulb-fill text-warning fs-5"></i>
            <div>
                <h6 class="mb-0 fw-bold text-dark">Rekomendasi & Saran Penghematan Bulan Ini</h6>
                <small class="text-muted">Dihasilkan secara otomatis berdasarkan pola transaksi aktual Anda</small>
            </div>
        </div>
        <div class="card-body p-4">
            <div class="row g-3">
                <?php foreach ($suggestions as $s): ?>
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded-3 border h-100 d-flex gap-3" style="background-color: #fafbfc;">
                            <div class="flex-shrink-0">
                                <div class="rounded-circle p-2 d-flex align-items-center justify-content-center text-white" 
                                     style="width: 38px; height: 38px; background-color: <?= $s['type'] === 'danger' ? '#ef4444' : ($s['type'] === 'warning' ? '#f59e0b' : ($s['type'] === 'success' ? '#10b981' : '#2563eb')); ?>;">
                                    <i class="bi <?= e($s['icon']); ?> fs-6"></i>
                                </div>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-1 text-dark"><?= e($s['title']); ?></h6>
                                <p class="small text-muted mb-0" style="line-height: 1.5;"><?= $s['description']; ?></p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Analisis Pos Pengeluaran Terbesar -->
    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold text-dark">Rincian Pos Pengeluaran Terbesar</h6>
                    <small class="text-muted">Kategori yang paling banyak menyerap anggaran Anda</small>
                </div>
                <div class="table-responsive">
                    <table class="table table-custom align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Kategori</th>
                                <th>Transaksi</th>
                                <th>Total Nominal</th>
                                <th>Porsi</th>
                                <th style="min-width: 120px;">Visual</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expenseCategories as $cat): 
                                $catAmt = (float)$cat['category_amount'];
                                $catPct = $expense > 0 ? round(($catAmt / $expense) * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge rounded-circle p-2" style="background-color: <?= e($cat['category_color']); ?>20; color: <?= e($cat['category_color']); ?>;">
                                                <i class="bi <?= e($cat['category_icon']); ?>"></i>
                                            </span>
                                            <span class="fw-bold text-dark"><?= e($cat['category_name']); ?></span>
                                        </div>
                                    </td>
                                    <td><?= $cat['tx_count']; ?>x</td>
                                    <td class="fw-bold text-expense"><?= format_rupiah($catAmt); ?></td>
                                    <td class="fw-semibold text-muted"><?= $catPct; ?>%</td>
                                    <td>
                                        <div class="progress" style="height: 7px;">
                                            <div class="progress-bar" style="width: <?= $catPct; ?>%; background-color: <?= e($cat['category_color']); ?>;"></div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Formula 50/30/20 Ideal Financial Rule -->
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold text-dark">Panduan Alokasi Finansial Ideal (Aturan 50-30-20)</h6>
                    <small class="text-muted">Standar manajemen kekayaan pribadi yang sehat</small>
                </div>
                <div class="card-body p-4">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-bold text-primary">50% Kebutuhan Pokok (Needs)</span>
                            <span class="text-muted">Target: <?= format_rupiah($income * 0.5); ?></span>
                        </div>
                        <small class="text-muted d-block">Makanan harian, transportasi, utilitas listrik, sewa/cicilan, dan tagihan wajib.</small>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-bold text-warning">30% Keinginan (Wants)</span>
                            <span class="text-muted">Target: <?= format_rupiah($income * 0.3); ?></span>
                        </div>
                        <small class="text-muted d-block">Hiburan, makan di luar, langganan streaming, belanja gaya hidup, dan liburan.</small>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-bold text-success">20% Tabungan & Investasi (Savings)</span>
                            <span class="text-muted">Target: <?= format_rupiah($income * 0.2); ?></span>
                        </div>
                        <small class="text-muted d-block">Dana darurat, instrumen investasi, dana pensiun, dan pelunasan utang.</small>
                    </div>

                    <div class="p-3 rounded-3 bg-light border mt-4 text-center">
                        <div class="small text-muted mb-1">Pencapaian Tabungan Bulan Ini:</div>
                        <h4 class="fw-bold mb-0 <?= $savingsRate >= 20 ? 'text-success' : ($savingsRate > 0 ? 'text-primary' : 'text-danger'); ?>">
                            <?= $savingsRate; ?>% dari Target 20%
                        </h4>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
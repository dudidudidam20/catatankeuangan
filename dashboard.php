<?php
/**
 * Dashboard Utama Keuangan
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();
$currentMonth = date('Y-m');

// 1. Total Saldo Kumulatif (Hanya transaksi aktif / belum dihapus)
$stmtSaldo = $pdo->prepare("
    SELECT 
        (COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) - 
         COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0)) as total_balance
    FROM transactions 
    WHERE user_id = :user_id AND deleted_at IS NULL
");
$stmtSaldo->execute([':user_id' => $userId]);
$totalBalance = (float)$stmtSaldo->fetchColumn();

// 2. Total Pemasukan & Pengeluaran Bulan Ini
$stmtMonthly = $pdo->prepare("
    SELECT 
        COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as month_income,
        COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as month_expense
    FROM transactions 
    WHERE user_id = :user_id AND deleted_at IS NULL AND DATE_FORMAT(date, '%Y-%m') = :current_month
");
$stmtMonthly->execute([
    ':user_id'       => $userId,
    ':current_month' => $currentMonth
]);
$monthlyData = $stmtMonthly->fetch();
$monthIncome = (float)($monthlyData['month_income'] ?? 0);
$monthExpense = (float)($monthlyData['month_expense'] ?? 0);

// 3. Anggaran Bulan Ini
$stmtBudget = $pdo->prepare("
    SELECT amount 
    FROM budgets 
    WHERE user_id = :user_id AND category_id IS NULL AND month = :current_month 
    LIMIT 1
");
$stmtBudget->execute([
    ':user_id'       => $userId,
    ':current_month' => $currentMonth
]);
$budgetRow = $stmtBudget->fetch();
$budgetAmount = $budgetRow ? (float)$budgetRow['amount'] : 0.0;
$remainingBudget = $budgetAmount > 0 ? ($budgetAmount - $monthExpense) : 0;
$budgetPercent = $budgetAmount > 0 ? round(($monthExpense / $budgetAmount) * 100, 1) : 0;

// 4. Data Tren Arus Kas 6 Bulan Terakhir untuk Chart.js
$stmtTrend = $pdo->prepare("
    SELECT 
        DATE_FORMAT(date, '%Y-%m') as period,
        SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as total_income,
        SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as total_expense
    FROM transactions
    WHERE user_id = :user_id AND deleted_at IS NULL AND date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
    GROUP BY DATE_FORMAT(date, '%Y-%m')
    ORDER BY period ASC
");
$stmtTrend->execute([':user_id' => $userId]);
$trendRows = $stmtTrend->fetchAll();

// Siapkan array label 6 bulan berurutan
$chartLabels = [];
$chartIncome = [];
$chartExpense = [];

for ($i = 5; $i >= 0; $i--) {
    $m = date('Y-m', strtotime("-$i months"));
    $timestamp = strtotime($m . '-01');
    $chartLabels[$m] = get_nama_bulan((int)date('n', $timestamp)) . ' ' . date('y', $timestamp);
    $chartIncome[$m] = 0;
    $chartExpense[$m] = 0;
}

foreach ($trendRows as $row) {
    if (isset($chartLabels[$row['period']])) {
        $chartIncome[$row['period']] = (float)$row['total_income'];
        $chartExpense[$row['period']] = (float)$row['total_expense'];
    }
}

// 5. Data Proporsi Pengeluaran per Kategori Bulan Ini untuk Chart.js
$stmtCatExpense = $pdo->prepare("
    SELECT 
        c.name as category_name, 
        c.color, 
        SUM(t.amount) as total_amount
    FROM transactions t
    JOIN categories c ON t.category_id = c.id
    WHERE t.user_id = :user_id AND t.deleted_at IS NULL AND t.type = 'expense' AND DATE_FORMAT(t.date, '%Y-%m') = :current_month
    GROUP BY c.id, c.name, c.color
    ORDER BY total_amount DESC
");
$stmtCatExpense->execute([
    ':user_id'       => $userId,
    ':current_month' => $currentMonth
]);
$catExpenseRows = $stmtCatExpense->fetchAll();

$pieLabels = [];
$pieData = [];
$pieColors = [];
foreach ($catExpenseRows as $cat) {
    $pieLabels[] = $cat['category_name'];
    $pieData[] = (float)$cat['total_amount'];
    $pieColors[] = !empty($cat['color']) ? $cat['color'] : '#3b82f6';
}

// 6. Transaksi Terbaru (5 transaksi terakhir aktif, termasuk Pindah Buku)
$stmtRecent = $pdo->prepare("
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
    WHERE t.user_id = :user_id AND t.deleted_at IS NULL
    ORDER BY t.date DESC, t.id DESC
    LIMIT 5
");
$stmtRecent->execute([':user_id' => $userId]);
$recentTransactions = $stmtRecent->fetchAll();

$pageTitle = 'Dashboard Keuangan';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Peringatan Anggaran Dinamis -->
<?php if ($budgetAmount > 0): ?>
    <?php if ($budgetPercent >= 100): ?>
        <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center mb-4 rounded-3 p-3">
            <i class="bi bi-exclamation-octagon-fill fs-3 text-danger me-3"></i>
            <div class="flex-grow-1">
                <div class="fw-bold">Peringatan: Anggaran Bulan Ini Terlampaui!</div>
                <div class="small">Pengeluaran Anda mencapai <strong><?= $budgetPercent; ?>%</strong> dari total anggaran (<?= format_rupiah($monthExpense); ?> dari <?= format_rupiah($budgetAmount); ?>). Disarankan untuk menunda pengeluaran non-primer.</div>
            </div>
            <a href="budgets.php" class="btn btn-sm btn-outline-danger ms-2 text-nowrap">Sesuaikan Anggaran</a>
        </div>
    <?php elseif ($budgetPercent >= 80): ?>
        <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center mb-4 rounded-3 p-3" style="background-color: #fffbeb; border-left: 4px solid #f59e0b !important;">
            <i class="bi bi-exclamation-triangle-fill fs-3 text-warning me-3"></i>
            <div class="flex-grow-1">
                <div class="fw-bold text-dark">Perhatian: Pengeluaran Mendekati Batas Anggaran!</div>
                <div class="small text-muted">Pengeluaran bulan ini sudah mencapai <strong><?= $budgetPercent; ?>%</strong> dari target anggaran Anda. Tersisa <?= format_rupiah($remainingBudget); ?>.</div>
            </div>
            <a href="budgets.php" class="btn btn-sm btn-warning text-dark fw-semibold ms-2 text-nowrap">Lihat Rincian</a>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- 4 Kartu Statistik Utama -->
<div class="row g-3 mb-4">
    <!-- Total Saldo -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card primary h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <span class="stat-label">Total Saldo Bersih</span>
                <div class="stat-icon-wrapper">
                    <i class="bi bi-wallet2"></i>
                </div>
            </div>
            <div>
                <div class="stat-value text-primary"><?= format_rupiah($totalBalance); ?></div>
                <small class="text-muted d-block mt-1">Akumulasi seluruh transaksi</small>
            </div>
        </div>
    </div>

    <!-- Pemasukan Bulan Ini -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card income h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <span class="stat-label">Pemasukan Bulan Ini</span>
                <div class="stat-icon-wrapper">
                    <i class="bi bi-arrow-down-left-circle"></i>
                </div>
            </div>
            <div>
                <div class="stat-value text-income"><?= format_rupiah($monthIncome); ?></div>
                <small class="text-muted d-block mt-1"><?= get_nama_bulan(date('n')) . ' ' . date('Y'); ?></small>
            </div>
        </div>
    </div>

    <!-- Pengeluaran Bulan Ini -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card expense h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <span class="stat-label">Pengeluaran Bulan Ini</span>
                <div class="stat-icon-wrapper">
                    <i class="bi bi-arrow-up-right-circle"></i>
                </div>
            </div>
            <div>
                <div class="stat-value text-expense"><?= format_rupiah($monthExpense); ?></div>
                <small class="text-muted d-block mt-1"><?= get_nama_bulan(date('n')) . ' ' . date('Y'); ?></small>
            </div>
        </div>
    </div>

    <!-- Sisa Anggaran -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card budget h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <span class="stat-label">Sisa Anggaran</span>
                <div class="stat-icon-wrapper">
                    <i class="bi bi-pie-chart"></i>
                </div>
            </div>
            <div>
                <div class="stat-value text-dark"><?= $budgetAmount > 0 ? format_rupiah($remainingBudget) : 'Belum Diatur'; ?></div>
                <?php if ($budgetAmount > 0): ?>
                    <div class="progress mt-2" style="height: 6px;">
                        <div class="progress-bar <?= $budgetPercent >= 100 ? 'bg-danger' : ($budgetPercent >= 80 ? 'bg-warning' : 'bg-primary'); ?>" 
                             role="progressbar" 
                             style="width: <?= min($budgetPercent, 100); ?>%"></div>
                    </div>
                    <small class="text-muted d-block mt-1">Terpakai <?= $budgetPercent; ?>% dari <?= format_rupiah($budgetAmount); ?></small>
                <?php else: ?>
                    <a href="budgets.php" class="small text-primary text-decoration-none mt-1 d-inline-block fw-semibold">+ Atur Anggaran Bulan Ini</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Tombol Cepat Tambah Pemasukan / Pengeluaran / Pindah Buku -->
<div class="card mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #eff6ff 0%, #ffffff 100%);">
    <div class="card-body p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-primary text-white rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                <i class="bi bi-lightning-charge-fill fs-5"></i>
            </div>
            <div>
                <h6 class="mb-0 fw-bold text-dark">Aksi Cepat Transaksi</h6>
                <small class="text-muted">Catat arus kas yang baru saja terjadi hanya dengan satu klik</small>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="transaction_add.php?type=income" class="btn btn-success d-flex align-items-center gap-2">
                <i class="bi bi-plus-circle"></i> Tambah Pemasukan
            </a>
            <a href="transaction_add.php?type=expense" class="btn btn-danger d-flex align-items-center gap-2">
                <i class="bi bi-dash-circle"></i> Tambah Pengeluaran
            </a>
            <a href="transaction_add.php?type=transfer" class="btn btn-primary d-flex align-items-center gap-2">
                <i class="bi bi-arrow-left-right"></i> Pindah Buku
            </a>
        </div>
    </div>
</div>

<!-- Grafik Keuangan -->
<div class="row g-4 mb-4">
    <!-- Grafik Arus Kas 6 Bulan -->
    <div class="col-12 col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-bar-chart-fill text-primary"></i>
                    <span class="fw-bold">Tren Arus Kas (6 Bulan Terakhir)</span>
                </div>
                <small class="text-muted">Pemasukan vs Pengeluaran</small>
            </div>
            <div class="card-body">
                <div style="position: relative; height: 310px;">
                    <canvas id="cashflowChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Grafik Proporsi Pengeluaran Kategori -->
    <div class="col-12 col-xl-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-pie-chart-fill text-danger"></i>
                    <span class="fw-bold">Distribusi Pengeluaran</span>
                </div>
                <small class="text-muted">Bulan Ini</small>
            </div>
            <div class="card-body d-flex flex-column align-items-center justify-content-center">
                <?php if (count($pieData) > 0): ?>
                    <div style="position: relative; height: 220px; width: 100%;">
                        <canvas id="categoryChart"></canvas>
                    </div>
                    <div class="mt-3 text-center small text-muted">
                        Total pengeluaran kategori: <strong><?= format_rupiah(array_sum($pieData)); ?></strong>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-cart-x fs-1 text-secondary opacity-50 mb-2 d-block"></i>
                        <p class="mb-0 small">Belum ada pengeluaran yang dicatat untuk bulan ini.</p>
                        <a href="transaction_add.php?type=expense" class="btn btn-sm btn-outline-primary mt-2">Catat Pengeluaran Pertama</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Transaksi Terbaru & Ringkasan Kondisi Keuangan -->
<div class="row g-4">
    <!-- Tabel Transaksi Terbaru -->
    <div class="col-12 col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history text-primary"></i>
                    <span class="fw-bold">Transaksi Terbaru</span>
                </div>
                <a href="transactions.php" class="btn btn-sm btn-link text-decoration-none fw-semibold">Lihat Semua <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table table-custom align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Transaksi</th>
                            <th>Kategori</th>
                            <th>Sumber Dana</th>
                            <th>Tanggal</th>
                            <th class="text-end">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentTransactions)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block text-secondary opacity-50 mb-2"></i>
                                    Belum ada transaksi tersimpan. Mulai catat keuangan Anda sekarang!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentTransactions as $tx): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="rounded-circle p-2 d-flex align-items-center justify-content-center <?= $tx['type'] === 'income' ? 'bg-income-soft text-income' : ($tx['type'] === 'transfer' ? 'bg-primary-soft text-primary' : 'bg-expense-soft text-expense'); ?>" style="width: 34px; height: 34px;">
                                                <i class="bi <?= $tx['type'] === 'income' ? 'bi-arrow-down-left' : ($tx['type'] === 'transfer' ? 'bi-arrow-left-right' : 'bi-arrow-up-right'); ?>"></i>
                                            </div>
                                            <div>
                                                <div class="fw-semibold text-dark"><?= e($tx['title']); ?></div>
                                                <small class="text-muted"><?= e($tx['payment_method']); ?></small>
                                            </div>
                                        </div>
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
                                        <span class="text-muted small"><?= format_tanggal($tx['date']); ?></span>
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
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Ringkasan Kondisi Keuangan & Tips -->
    <div class="col-12 col-xl-4">
        <div class="card h-100">
            <div class="card-header py-3">
                <i class="bi bi-shield-check text-success me-2"></i>
                <span class="fw-bold">Kondisi Keuangan Bulan Ini</span>
            </div>
            <div class="card-body">
                <?php
                $netCashflow = $monthIncome - $monthExpense;
                $savingsRate = $monthIncome > 0 ? round(($netCashflow / $monthIncome) * 100, 1) : 0;
                ?>
                <div class="p-3 rounded-3 mb-3 <?= $netCashflow >= 0 ? 'bg-income-soft' : 'bg-expense-soft'; ?>">
                    <div class="small fw-semibold <?= $netCashflow >= 0 ? 'text-income' : 'text-expense'; ?>">
                        <?= $netCashflow >= 0 ? 'Surplus Keuangan Sehat' : 'Defisit Pengeluaran'; ?>
                    </div>
                    <div class="fs-4 fw-bold text-dark mt-1">
                        <?= $netCashflow >= 0 ? '+' : ''; ?><?= format_rupiah($netCashflow); ?>
                    </div>
                    <small class="text-muted">
                        Selisih pemasukan dan pengeluaran bulan ini.
                    </small>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="text-muted">Rasio Tabungan (Savings Rate)</span>
                        <span class="fw-bold <?= $savingsRate >= 20 ? 'text-success' : ($savingsRate > 0 ? 'text-primary' : 'text-danger'); ?>"><?= $savingsRate; ?>%</span>
                    </div>
                    <div class="progress" style="height: 8px;">
                        <div class="progress-bar <?= $savingsRate >= 20 ? 'bg-success' : ($savingsRate > 0 ? 'bg-primary' : 'bg-danger'); ?>" 
                             style="width: <?= max(0, min($savingsRate, 100)); ?>%"></div>
                    </div>
                    <small class="text-muted" style="font-size: 0.75rem;">Standar ideal: minimal 20% dari pemasukan.</small>
                </div>

                <div class="border-top pt-3">
                    <h6 class="fw-bold small text-dark mb-2"><i class="bi bi-lightbulb-fill text-warning me-1"></i> Saran Cepat</h6>
                    <p class="small text-muted mb-3">
                        <?php if ($monthIncome == 0 && $monthExpense == 0): ?>
                            Belum ada transaksi bulan ini. Catat pemasukan gaji atau pengeluaran harian untuk mendapatkan analisis keuangan pintar.
                        <?php elseif ($netCashflow < 0): ?>
                            Pengeluaran Anda bulan ini melebihi pemasukan. Pertimbangkan untuk membatasi belanja non-primer pada minggu mendatang.
                        <?php elseif ($savingsRate >= 20): ?>
                            Kondisi keuangan sangat prima! Rasio tabungan Anda memenuhi standar keuangan sehat. Alokasikan surplus ke dana darurat atau tabungan investasi.
                        <?php else: ?>
                            Pemasukan Anda mencukupi, namun rasio tabungan masih di bawah 20%. Coba tinjau kategori pengeluaran terbesar di menu analisis.
                        <?php endif; ?>
                    </p>
                    <a href="analysis.php" class="btn btn-outline-primary btn-sm w-100">Buka Analisis Keuangan Lengkap</a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Inisialisasi Chart.js -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const cashflowCtx = document.getElementById('cashflowChart');
    if (cashflowCtx) {
        new Chart(cashflowCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode(array_values($chartLabels)); ?>,
                datasets: [
                    {
                        label: 'Pemasukan (Rp)',
                        data: <?= json_encode(array_values($chartIncome)); ?>,
                        backgroundColor: '#10b981',
                        borderRadius: 6,
                        barPercentage: 0.6,
                        categoryPercentage: 0.7
                    },
                    {
                        label: 'Pengeluaran (Rp)',
                        data: <?= json_encode(array_values($chartExpense)); ?>,
                        backgroundColor: '#ef4444',
                        borderRadius: 6,
                        barPercentage: 0.6,
                        categoryPercentage: 0.7
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            font: { family: "'Plus Jakarta Sans', sans-serif", size: 12, weight: '600' }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return ctx.dataset.label + ': Rp ' + new Intl.NumberFormat('id-ID').format(ctx.raw);
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (val) {
                                if (val >= 1000000) return (val / 1000000).toFixed(1) + ' Jt';
                                if (val >= 1000) return (val / 1000).toFixed(0) + ' Rb';
                                return val;
                            }
                        }
                    }
                }
            }
        });
    }

    <?php if (count($pieData) > 0): ?>
    const categoryCtx = document.getElementById('categoryChart');
    if (categoryCtx) {
        new Chart(categoryCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($pieLabels); ?>,
                datasets: [{
                    data: <?= json_encode($pieData); ?>,
                    backgroundColor: <?= json_encode($pieColors); ?>,
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            padding: 12,
                            font: { family: "'Plus Jakarta Sans', sans-serif", size: 11 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const val = ctx.raw;
                                const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                const percent = ((val / total) * 100).toFixed(1);
                                return ' ' + ctx.label + ': Rp ' + new Intl.NumberFormat('id-ID').format(val) + ' (' + percent + '%)';
                            }
                        }
                    }
                },
                cutout: '68%'
            }
        });
    }
    <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
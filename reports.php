<?php
/**
 * Halaman Laporan Keuangan Komprehensif
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

// Filter Periode
$year = (int)($_GET['year'] ?? date('Y'));
$month = !empty($_GET['month']) ? (int)$_GET['month'] : 0;
$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');

$where = ['t.user_id = :user_id', 't.deleted_at IS NULL'];
$params = [':user_id' => $userId];

if (!empty($startDate) && !empty($endDate)) {
    $where[] = 't.date BETWEEN :start_date AND :end_date';
    $params[':start_date'] = $startDate;
    $params[':end_date'] = $endDate;
    $periodTitle = 'Periode ' . format_tanggal($startDate) . ' s.d. ' . format_tanggal($endDate);
} elseif ($month > 0) {
    $where[] = 'YEAR(t.date) = :year AND MONTH(t.date) = :month';
    $params[':year'] = $year;
    $params[':month'] = $month;
    $periodTitle = get_nama_bulan($month) . ' ' . $year;
} else {
    $where[] = 'YEAR(t.date) = :year';
    $params[':year'] = $year;
    $periodTitle = 'Tahun ' . $year;
}

$whereClause = 'WHERE ' . implode(' AND ', $where);

// 1. Ringkasan Pemasukan & Pengeluaran Periode Ini
$stmtSummary = $pdo->prepare("
    SELECT 
        COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END), 0) as total_income,
        COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0) as total_expense,
        COUNT(t.id) as total_tx
    FROM transactions t
    $whereClause
");
$stmtSummary->execute($params);
$summary = $stmtSummary->fetch();

$totalIncome = (float)($summary['total_income'] ?? 0);
$totalExpense = (float)($summary['total_expense'] ?? 0);
$totalTx = (int)($summary['total_tx'] ?? 0);
$netBalance = $totalIncome - $totalExpense;
$savingsRate = $totalIncome > 0 ? round(($netBalance / $totalIncome) * 100, 1) : 0;

// 2. Data Rekapitulasi 12 Bulan dalam Tahun Ini
$stmtMonthly = $pdo->prepare('
    SELECT 
        MONTH(date) as m,
        SUM(CASE WHEN type = "income" THEN amount ELSE 0 END) as monthly_income,
        SUM(CASE WHEN type = "expense" THEN amount ELSE 0 END) as monthly_expense
    FROM transactions
    WHERE user_id = :user_id AND deleted_at IS NULL AND YEAR(date) = :year
    GROUP BY MONTH(date)
    ORDER BY m ASC
');
$stmtMonthly->execute([':user_id' => $userId, ':year' => $year]);
$monthlyData = $stmtMonthly->fetchAll();

$monthLabels = [];
$monthlyIncomeArr = array_fill(1, 12, 0);
$monthlyExpenseArr = array_fill(1, 12, 0);

for ($m = 1; $m <= 12; $m++) {
    $monthLabels[] = get_nama_bulan($m);
}

foreach ($monthlyData as $row) {
    $monthlyIncomeArr[(int)$row['m']] = (float)$row['monthly_income'];
    $monthlyExpenseArr[(int)$row['m']] = (float)$row['monthly_expense'];
}

// 3. Rincian Berdasarkan Kategori
$stmtCatReport = $pdo->prepare("
    SELECT 
        c.name as category_name,
        c.type as category_type,
        c.icon as category_icon,
        c.color as category_color,
        COUNT(t.id) as tx_count,
        SUM(t.amount) as total_amount
    FROM transactions t
    JOIN categories c ON t.category_id = c.id
    $whereClause
    GROUP BY c.id, c.name, c.type, c.icon, c.color
    ORDER BY total_amount DESC
");
$stmtCatReport->execute($params);
$categoryRows = $stmtCatReport->fetchAll();

$incomeCats = [];
$expenseCats = [];
foreach ($categoryRows as $r) {
    if ($r['category_type'] === 'income') {
        $incomeCats[] = $r;
    } else {
        $expenseCats[] = $r;
    }
}

$pageTitle = 'Laporan Keuangan';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Header & Filter -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Laporan Keuangan Komparatif</h4>
        <p class="text-muted small mb-0">Tinjau rangkuman arus kas, performa per kategori, dan tren bulanan.</p>
    </div>
    
    <div class="d-flex gap-2">
        <a href="export.php?<?= http_build_query($_GET); ?>" class="btn btn-outline-secondary d-flex align-items-center gap-2">
            <i class="bi bi-file-earmark-arrow-down"></i> Ekspor CSV
        </a>
        <a href="export.php?action=print_pdf&<?= http_build_query($_GET); ?>" target="_blank" class="btn btn-primary d-flex align-items-center gap-2">
            <i class="bi bi-printer"></i> Cetak / PDF
        </a>
    </div>
</div>

<!-- Card Filter Periode Laporan -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <form method="GET" action="reports.php" class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label for="year" class="form-label small text-muted">Tahun</label>
                <select class="form-select form-select-sm" id="year" name="year">
                    <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                        <option value="<?= $y; ?>" <?= $year == $y ? 'selected' : ''; ?>><?= $y; ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-6 col-md-3">
                <label for="month" class="form-label small text-muted">Bulan (Opsional)</label>
                <select class="form-select form-select-sm" id="month" name="month">
                    <option value="0">Sepanjang Tahun</option>
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m; ?>" <?= $month == $m ? 'selected' : ''; ?>><?= get_nama_bulan($m); ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="start_date" class="form-label small text-muted">Dari Tgl</label>
                <input type="date" class="form-control form-control-sm" id="start_date" name="start_date" value="<?= e($startDate); ?>">
            </div>

            <div class="col-6 col-md-2">
                <label for="end_date" class="form-label small text-muted">Sampai Tgl</label>
                <input type="date" class="form-control form-control-sm" id="end_date" name="end_date" value="<?= e($endDate); ?>">
            </div>

            <div class="col-12 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-funnel me-1"></i> Terapkan</button>
                <a href="reports.php" class="btn btn-sm btn-light border"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- 4 Kartu Metrik Periode Terpilih -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card income h-100">
            <span class="stat-label">Total Pemasukan</span>
            <div class="stat-value text-income">+ <?= format_rupiah($totalIncome); ?></div>
            <small class="text-muted mt-1"><?= e($periodTitle); ?></small>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card expense h-100">
            <span class="stat-label">Total Pengeluaran</span>
            <div class="stat-value text-expense">- <?= format_rupiah($totalExpense); ?></div>
            <small class="text-muted mt-1"><?= e($periodTitle); ?></small>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card <?= $netBalance >= 0 ? 'primary' : 'expense'; ?> h-100">
            <span class="stat-label">Saldo Bersih (Net)</span>
            <div class="stat-value <?= $netBalance >= 0 ? 'text-primary' : 'text-danger'; ?>">
                <?= $netBalance >= 0 ? '+' : ''; ?><?= format_rupiah($netBalance); ?>
            </div>
            <small class="text-muted mt-1"><?= $netBalance >= 0 ? 'Surplus Keuangan' : 'Defisit Pengeluaran'; ?></small>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card budget h-100">
            <span class="stat-label">Tingkat Tabungan (Savings Rate)</span>
            <div class="stat-value text-dark"><?= $savingsRate; ?>%</div>
            <small class="text-muted mt-1"><?= $totalTx; ?> Transaksi Terdata</small>
        </div>
    </div>
</div>

<!-- Grafik Komparasi Arus Kas 12 Bulan -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <div>
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-bar-chart-line text-primary me-2"></i> Grafik Arus Kas Tahun <?= $year; ?></h6>
            <small class="text-muted">Perbandingan pemasukan dan pengeluaran setiap bulan</small>
        </div>
    </div>
    <div class="card-body p-4">
        <div style="position: relative; height: 320px;">
            <canvas id="yearlyReportChart"></canvas>
        </div>
    </div>
</div>

<!-- Rincian Berdasarkan Kategori -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-tag-fill text-danger me-2"></i> Rincian Pengeluaran per Kategori</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-custom align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kategori</th>
                            <th>Jumlah</th>
                            <th>Total Nominal</th>
                            <th>Porsi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenseCats)): ?>
                            <tr><td colspan="4" class="text-center py-3 text-muted">Belum ada data pengeluaran.</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenseCats as $c): 
                                $amt = (float)$c['total_amount'];
                                $pct = $totalExpense > 0 ? round(($amt / $totalExpense) * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td>
                                        <span class="badge rounded-pill me-1" style="background-color: <?= e($c['category_color']); ?>20; color: <?= e($c['category_color']); ?>;">
                                            <i class="bi <?= e($c['category_icon']); ?> me-1"></i> <?= e($c['category_name']); ?>
                                        </span>
                                    </td>
                                    <td><?= $c['tx_count']; ?>x</td>
                                    <td class="fw-bold text-expense"><?= format_rupiah($amt); ?></td>
                                    <td class="fw-semibold text-muted"><?= $pct; ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-wallet-fill text-success me-2"></i> Rincian Pemasukan per Kategori</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-custom align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kategori</th>
                            <th>Jumlah</th>
                            <th>Total Nominal</th>
                            <th>Porsi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($incomeCats)): ?>
                            <tr><td colspan="4" class="text-center py-3 text-muted">Belum ada data pemasukan.</td></tr>
                        <?php else: ?>
                            <?php foreach ($incomeCats as $c): 
                                $amt = (float)$c['total_amount'];
                                $pct = $totalIncome > 0 ? round(($amt / $totalIncome) * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td>
                                        <span class="badge rounded-pill me-1" style="background-color: <?= e($c['category_color']); ?>20; color: <?= e($c['category_color']); ?>;">
                                            <i class="bi <?= e($c['category_icon']); ?> me-1"></i> <?= e($c['category_name']); ?>
                                        </span>
                                    </td>
                                    <td><?= $c['tx_count']; ?>x</td>
                                    <td class="fw-bold text-income">+ <?= format_rupiah($amt); ?></td>
                                    <td class="fw-semibold text-muted"><?= $pct; ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Tabel Rekapitulasi Per Bulan (12 Bulan) -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-calendar3 text-primary me-2"></i> Tabel Rekapitulasi Arus Kas Bulanan (Tahun <?= $year; ?>)</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-custom table-bordered align-middle mb-0">
            <thead>
                <tr>
                    <th>Bulan</th>
                    <th class="text-end">Pemasukan</th>
                    <th class="text-end">Pengeluaran</th>
                    <th class="text-end">Selisih Bersih (Net)</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($m = 1; $m <= 12; $m++): 
                    $inc = $monthlyIncomeArr[$m];
                    $exp = $monthlyExpenseArr[$m];
                    $diff = $inc - $exp;
                ?>
                    <tr>
                        <td class="fw-semibold"><?= get_nama_bulan($m); ?></td>
                        <td class="text-end text-income fw-bold"><?= $inc > 0 ? format_rupiah($inc) : '-'; ?></td>
                        <td class="text-end text-expense fw-bold"><?= $exp > 0 ? format_rupiah($exp) : '-'; ?></td>
                        <td class="text-end fw-bold <?= $diff > 0 ? 'text-primary' : ($diff < 0 ? 'text-danger' : 'text-muted'); ?>">
                            <?= $diff != 0 ? ($diff > 0 ? '+' : '') . format_rupiah($diff) : '-'; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($inc == 0 && $exp == 0): ?>
                                <span class="badge bg-light text-muted border">Kosong</span>
                            <?php elseif ($diff >= 0): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">Surplus</span>
                            <?php else: ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Defisit</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const reportCtx = document.getElementById('yearlyReportChart');
    if (reportCtx) {
        new Chart(reportCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($monthLabels); ?>,
                datasets: [
                    {
                        label: 'Pemasukan (Rp)',
                        data: <?= json_encode(array_values($monthlyIncomeArr)); ?>,
                        backgroundColor: '#10b981',
                        borderRadius: 6
                    },
                    {
                        label: 'Pengeluaran (Rp)',
                        data: <?= json_encode(array_values($monthlyExpenseArr)); ?>,
                        backgroundColor: '#ef4444',
                        borderRadius: 6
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
                    x: { grid: { display: false } },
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
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
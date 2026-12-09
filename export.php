<?php
/**
 * Halaman Ekspor Data Keuangan (CSV Excel & Print-to-PDF)
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$userId = get_logged_in_user_id();
$currentUser = get_logged_in_user();
$pdo = get_db_connection();

// Parameter Filter Ekspor
$type       = trim($_GET['type'] ?? '');
$startDate  = trim($_GET['start_date'] ?? '');
$endDate    = trim($_GET['end_date'] ?? '');
$month      = trim($_GET['month'] ?? '');
$action     = trim($_GET['action'] ?? '');

$where = ['t.user_id = :user_id', 't.deleted_at IS NULL'];
$params = [':user_id' => $userId];

if (in_array($type, ['income', 'expense', 'transfer'])) {
    $where[] = 't.type = :type';
    $params[':type'] = $type;
}

if (!empty($month)) {
    $where[] = 'DATE_FORMAT(t.date, "%Y-%m") = :month';
    $params[':month'] = $month;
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

// Ambil Data Transaksi (Gunakan LEFT JOIN agar Pindah Buku tetap ikut terekspor)
$stmt = $pdo->prepare("
    SELECT 
        t.*, 
        c.name as category_name, 
        a.name as account_name,
        a2.name as to_account_name
    FROM transactions t
    LEFT JOIN categories c ON t.category_id = c.id
    JOIN accounts a ON t.account_id = a.id
    LEFT JOIN accounts a2 ON t.to_account_id = a2.id
    $whereClause
    ORDER BY t.date DESC, t.id DESC
");
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Hitung Ringkasan (Pindah buku tidak dihitung sebagai pemasukan maupun pengeluaran)
$totalIncome = 0;
$totalExpense = 0;
foreach ($transactions as $tx) {
    if ($tx['type'] === 'income') {
        $totalIncome += (float)$tx['amount'];
    } elseif ($tx['type'] === 'expense') {
        $totalExpense += (float)$tx['amount'];
    }
}
$netBalance = $totalIncome - $totalExpense;

// ----------------------------------------------------
// A. EKSPOR KE CSV (Excel Compatible UTF-8 BOM)
// ----------------------------------------------------
if ($action === 'download_csv') {
    $filename = 'Catatan_Keuangan_Transaksi_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";

    $output = fopen('php://output', 'w');

    fputcsv($output, ['LAPORAN KEUANGAN PRIBADI - CATATAN KEUANGAN']);
    fputcsv($output, ['Nama Pengguna', $currentUser['name']]);
    fputcsv($output, ['Email', $currentUser['email']]);
    fputcsv($output, ['Tanggal Ekspor', date('d/m/Y H:i:s')]);
    fputcsv($output, ['Filter', (!empty($month) ? "Bulan: $month " : "") . (!empty($type) ? "Jenis: $type " : "Semua Transaksi")]);
    fputcsv($output, []);

    fputcsv($output, [
        'No',
        'Tanggal',
        'Jenis',
        'Nama Transaksi',
        'Kategori',
        'Sumber Dana',
        'Metode Pembayaran',
        'Nominal (Rp)',
        'Catatan'
    ]);

    $no = 1;
    foreach ($transactions as $t) {
        $jenisLabel = $t['type'] === 'income' ? 'Pemasukan' : ($t['type'] === 'transfer' ? 'Pindah Buku' : 'Pengeluaran');
        $kategoriLabel = $t['type'] === 'transfer' ? 'Pindah Buku' : ($t['category_name'] ?? '-');
        $akunLabel = $t['type'] === 'transfer' ? ($t['account_name'] . ' -> ' . ($t['to_account_name'] ?? '-')) : $t['account_name'];

        fputcsv($output, [
            $no++,
            $t['date'],
            $jenisLabel,
            $t['title'],
            $kategoriLabel,
            $akunLabel,
            $t['payment_method'],
            $t['amount'],
            $t['notes'] ?? ''
        ]);
    }

    fputcsv($output, []);
    fputcsv($output, ['', '', '', '', '', '', 'TOTAL PEMASUKAN', $totalIncome]);
    fputcsv($output, ['', '', '', '', '', '', 'TOTAL PENGELUARAN', $totalExpense]);
    fputcsv($output, ['', '', '', '', '', '', 'SALDO BERSIH (NET)', $netBalance]);

    fclose($output);
    exit;
}

// ----------------------------------------------------
// B. TAMPILAN LAPORAN SIAP CETAK (PRINT-TO-PDF)
// ----------------------------------------------------
if ($action === 'print_pdf') {
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>Laporan Keuangan &mdash; <?= e($currentUser['name']); ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
        <style>
            body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #ffffff; color: #1e293b; padding: 25px; }
            @media print {
                .no-print { display: none !important; }
                body { padding: 0; }
            }
        </style>
    </head>
    <body>
        <div class="no-print d-flex justify-content-between align-items-center mb-4 p-3 bg-light rounded border">
            <div>
                <a href="export.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a>
            </div>
            <div class="d-flex gap-2">
                <button onclick="window.print()" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i> Cetak / Simpan ke PDF</button>
            </div>
        </div>

        <div class="border-bottom pb-3 mb-4 d-flex justify-content-between align-items-end">
            <div>
                <h3 class="fw-bold mb-1 text-primary">Catatan Keuangan &mdash; Laporan Keuangan</h3>
                <p class="text-muted small mb-0">Laporan Resmi Arus Kas Keuangan Pribadi</p>
            </div>
            <div class="text-end small text-muted">
                <div>Nama: <strong><?= e($currentUser['name']); ?></strong></div>
                <div>Email: <?= e($currentUser['email']); ?></div>
                <div>Dicetak: <?= date('d/m/Y H:i'); ?> WIB</div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-4">
                <div class="p-3 border rounded">
                    <small class="text-muted d-block">Total Pemasukan</small>
                    <span class="fs-5 fw-bold text-success">+ <?= format_rupiah($totalIncome); ?></span>
                </div>
            </div>
            <div class="col-4">
                <div class="p-3 border rounded">
                    <small class="text-muted d-block">Total Pengeluaran</small>
                    <span class="fs-5 fw-bold text-danger">- <?= format_rupiah($totalExpense); ?></span>
                </div>
            </div>
            <div class="col-4">
                <div class="p-3 border rounded">
                    <small class="text-muted d-block">Saldo Bersih (Net)</small>
                    <span class="fs-5 fw-bold <?= $netBalance >= 0 ? 'text-primary' : 'text-danger'; ?>">
                        <?= $netBalance >= 0 ? '+' : ''; ?><?= format_rupiah($netBalance); ?>
                    </span>
                </div>
            </div>
        </div>

        <table class="table table-bordered table-sm align-middle mb-4" style="font-size: 0.85rem;">
            <thead class="table-light">
                <tr>
                    <th style="width: 40px;" class="text-center">No</th>
                    <th style="width: 100px;">Tanggal</th>
                    <th>Nama Transaksi</th>
                    <th>Kategori</th>
                    <th>Sumber Dana</th>
                    <th>Metode</th>
                    <th class="text-end" style="width: 130px;">Nominal</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr><td colspan="7" class="text-center py-3 text-muted">Tidak ada transaksi pada periode ini.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($transactions as $t): ?>
                        <tr>
                            <td class="text-center"><?= $no++; ?></td>
                            <td><?= $t['date']; ?></td>
                            <td>
                                <strong><?= e($t['title']); ?></strong>
                                <?php if (!empty($t['notes'])): ?><div class="small text-muted"><?= e($t['notes']); ?></div><?php endif; ?>
                            </td>
                            <td><?= $t['type'] === 'transfer' ? 'Pindah Buku' : e($t['category_name']); ?></td>
                            <td>
                                <?= $t['type'] === 'transfer' ? e($t['account_name'] . ' -> ' . ($t['to_account_name'] ?? '-')) : e($t['account_name']); ?>
                            </td>
                            <td><?= e($t['payment_method']); ?></td>
                            <td class="text-end fw-bold <?= $t['type'] === 'income' ? 'text-success' : ($t['type'] === 'transfer' ? 'text-primary' : 'text-danger'); ?>">
                                <?= $t['type'] === 'income' ? '+' : ($t['type'] === 'transfer' ? '' : '-'); ?> <?= format_rupiah($t['amount']); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="text-muted small text-center mt-5 pt-3 border-top">
            Dokumen ini dihasilkan secara otomatis oleh sistem pencatatan keuangan pribadi Catatan Keuangan.
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ----------------------------------------------------
// C. HALAMAN KONTROL EKSPOR DATA
// ----------------------------------------------------
$pageTitle = 'Ekspor Data Keuangan';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-10 col-xl-9">
        
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h4 class="fw-bold mb-1">Ekspor & Unduh Laporan Keuangan</h4>
                <p class="text-muted small mb-0">Unduh data transaksi ke berkas CSV yang kompatibel dengan Microsoft Excel atau cetak langsung ke format PDF.</p>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-funnel text-primary me-2"></i> Pengaturan Periode & Kriteria Ekspor</h6>
            </div>
            <div class="card-body p-4">
                <form method="GET" action="export.php" class="row g-3">
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="type" class="form-label small text-muted">Jenis Transaksi</label>
                        <select class="form-select" id="type" name="type">
                            <option value="">Semua Transaksi</option>
                            <option value="income" <?= $type === 'income' ? 'selected' : ''; ?>>Pemasukan Saja</option>
                            <option value="expense" <?= $type === 'expense' ? 'selected' : ''; ?>>Pengeluaran Saja</option>
                            <option value="transfer" <?= $type === 'transfer' ? 'selected' : ''; ?>>Pindah Buku Saja</option>
                        </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="month" class="form-label small text-muted">Bulan Tertentu</label>
                        <input type="month" class="form-control" id="month" name="month" value="<?= e($month); ?>">
                    </div>

                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="start_date" class="form-label small text-muted">Dari Tanggal</label>
                        <input type="date" class="form-control" id="start_date" name="start_date" value="<?= e($startDate); ?>">
                    </div>

                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="end_date" class="form-label small text-muted">Sampai Tanggal</label>
                        <input type="date" class="form-control" id="end_date" name="end_date" value="<?= e($endDate); ?>">
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2 pt-2">
                        <a href="export.php" class="btn btn-light border px-3">Reset Kriteria</a>
                        <button type="submit" class="btn btn-outline-primary px-3 fw-semibold">
                            <i class="bi bi-search me-1"></i> Tinjau Data
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0 text-dark">Pratinjau Data Terpilih (<?= count($transactions); ?> Transaksi)</h6>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-4 text-center">
                    <div class="col-12 col-md-4">
                        <div class="p-3 bg-income-soft rounded-3">
                            <small class="text-muted d-block">Total Pemasukan</small>
                            <h4 class="fw-bold text-income mb-0">+ <?= format_rupiah($totalIncome); ?></h4>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="p-3 bg-expense-soft rounded-3">
                            <small class="text-muted d-block">Total Pengeluaran</small>
                            <h4 class="fw-bold text-expense mb-0">- <?= format_rupiah($totalExpense); ?></h4>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="p-3 bg-primary-soft rounded-3">
                            <small class="text-muted d-block">Saldo Bersih (Net)</small>
                            <h4 class="fw-bold <?= $netBalance >= 0 ? 'text-primary' : 'text-danger'; ?> mb-0">
                                <?= $netBalance >= 0 ? '+' : ''; ?><?= format_rupiah($netBalance); ?>
                            </h4>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-center gap-3 pt-2">
                    <?php
                    $csvParams = $_GET;
                    $csvParams['action'] = 'download_csv';
                    $pdfParams = $_GET;
                    $pdfParams['action'] = 'print_pdf';
                    ?>
                    <a href="export.php?<?= http_build_query($csvParams); ?>" class="btn btn-success px-4 py-2 d-flex align-items-center gap-2 fw-semibold">
                        <i class="bi bi-file-earmark-excel fs-5"></i> Unduh Berkas CSV (Excel)
                    </a>
                    <a href="export.php?<?= http_build_query($pdfParams); ?>" target="_blank" class="btn btn-primary px-4 py-2 d-flex align-items-center gap-2 fw-semibold">
                        <i class="bi bi-printer fs-5"></i> Buka Tampilan Cetak (Print to PDF)
                    </a>
                </div>
            </div>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
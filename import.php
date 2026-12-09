<?php
/**
 * Halaman Impor Data Transaksi Keuangan (CSV)
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

// 1. Download Template CSV jika diminta
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="template_impor_transaksi_catatin.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Tanggal', 'Jenis', 'Nama_Transaksi', 'Kategori', 'Nominal', 'Metode_Pembayaran', 'Sumber_Dana', 'Catatan']);
    fputcsv($output, [date('Y-m-d'), 'pemasukan', 'Gaji Bulanan', 'Gaji', '5000000', 'Transfer Bank', 'Rekening Bank BCA', 'Gaji awal bulan']);
    fputcsv($output, [date('Y-m-d'), 'pengeluaran', 'Belanja Bahan Makanan', 'Makanan & Minuman', '150000', 'Tunai', 'Tunai (Cash)', 'Beli sayur dan buah']);
    fputcsv($output, [date('Y-m-d'), 'pengeluaran', 'Bensin Motor', 'Transportasi', '50000', 'E-Wallet', 'GoPay / OVO', 'Isi pertalite']);
    
    fclose($output);
    exit;
}

$importReport = null;
$error = '';

// 2. Proses Unggah dan Impor File CSV
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $error = 'Validasi keamanan CSRF token tidak valid. Silakan coba lagi.';
    } elseif (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Silakan pilih file CSV yang valid untuk diunggah.';
    } else {
        $file = $_FILES['csv_file'];
        $maxSize = 2 * 1024 * 1024; // Batas maksimal 2 MB
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($file['size'] > $maxSize) {
            $error = 'Ukuran file terlalu besar. Maksimal ukuran file CSV adalah 2 MB.';
        } elseif ($ext !== 'csv') {
            $error = 'Format file tidak didukung. Harap unggah file berformat .csv.';
        } else {
            $handle = fopen($file['tmp_name'], 'r');
            if ($handle === false) {
                $error = 'Gagal membaca isi file CSV.';
            } else {
                $bom = fread($handle, 3);
                if ($bom !== "\xEF\xBB\xBF") {
                    rewind($handle);
                }

                // Ambil Kategori & Akun aktif pengguna
                $stmtCats = $pdo->prepare('SELECT id, LOWER(name) as name_lower, type FROM categories WHERE user_id = :user_id');
                $stmtCats->execute([':user_id' => $userId]);
                $userCats = $stmtCats->fetchAll();

                $catMap = [];
                foreach ($userCats as $c) {
                    $catMap[$c['type'] . '_' . $c['name_lower']] = (int)$c['id'];
                }

                $stmtAccs = $pdo->prepare('SELECT id, LOWER(name) as name_lower FROM accounts WHERE user_id = :user_id');
                $stmtAccs->execute([':user_id' => $userId]);
                $userAccs = $stmtAccs->fetchAll();

                $accMap = [];
                $firstAccId = !empty($userAccs) ? (int)$userAccs[0]['id'] : null;
                foreach ($userAccs as $a) {
                    $accMap[$a['name_lower']] = (int)$a['id'];
                }

                // Validasi Header
                $header = fgetcsv($handle, 1000, ',');
                if (!$header || count($header) < 5) {
                    rewind($handle);
                    if ($bom === "\xEF\xBB\xBF") fread($handle, 3);
                    $header = fgetcsv($handle, 1000, ';');
                    $separator = ';';
                } else {
                    $separator = ',';
                }

                $normalizedHeader = array_map(function($h) {
                    return strtolower(trim(str_replace([' ', '_'], '', $h)));
                }, (array)$header);

                $headerValid = true;
                foreach (['tanggal', 'jenis', 'namatransaksi', 'kategori', 'nominal'] as $col) {
                    if (!in_array($col, $normalizedHeader)) {
                        $headerValid = false;
                        break;
                    }
                }

                if (!$headerValid) {
                    $error = 'Format kolom header CSV tidak sesuai template. Pastikan menyertakan kolom: Tanggal, Jenis, Nama_Transaksi, Kategori, Nominal.';
                    fclose($handle);
                } else {
                    $mapCol = [
                        'tanggal'        => array_search('tanggal', $normalizedHeader),
                        'jenis'          => array_search('jenis', $normalizedHeader),
                        'nama_transaksi' => array_search('namatransaksi', $normalizedHeader),
                        'kategori'       => array_search('kategori', $normalizedHeader),
                        'nominal'        => array_search('nominal', $normalizedHeader),
                        'metode'         => array_search('metodepembayaran', $normalizedHeader),
                        'sumber_dana'    => array_search('sumberdana', $normalizedHeader),
                        'catatan'        => array_search('catatan', $normalizedHeader)
                    ];

                    $successCount = 0;
                    $failedRows = [];
                    $rowNumber = 1;

                    $stmtInsertTx = $pdo->prepare('
                        INSERT INTO transactions (user_id, category_id, account_id, type, title, amount, payment_method, date, notes)
                        VALUES (:user_id, :category_id, :account_id, :type, :title, :amount, :payment_method, :date, :notes)
                    ');

                    $stmtUpdateBalInc = $pdo->prepare('UPDATE accounts SET balance = balance + :amt WHERE id = :id');
                    $stmtUpdateBalExp = $pdo->prepare('UPDATE accounts SET balance = balance - :amt WHERE id = :id');
                    $stmtInsertCat = $pdo->prepare('INSERT INTO categories (user_id, name, type, icon, color) VALUES (:user_id, :name, :type, "bi-tag", "#2563eb")');
                    $stmtInsertAcc = $pdo->prepare('INSERT INTO accounts (user_id, name, type, balance) VALUES (:user_id, :name, "general", 0.00)');

                    $pdo->beginTransaction();

                    try {
                        while (($data = fgetcsv($handle, 1000, $separator)) !== false) {
                            $rowNumber++;
                            if (empty(array_filter($data))) {
                                continue;
                            }

                            $tgl       = trim($data[$mapCol['tanggal']] ?? '');
                            $rawJenis  = strtolower(trim($data[$mapCol['jenis']] ?? ''));
                            $judul     = trim($data[$mapCol['nama_transaksi']] ?? '');
                            $kat       = trim($data[$mapCol['kategori']] ?? '');
                            $rawNom    = trim($data[$mapCol['nominal']] ?? '');
                            $metode    = $mapCol['metode'] !== false ? trim($data[$mapCol['metode']] ?? 'Tunai') : 'Tunai';
                            $sumber    = $mapCol['sumber_dana'] !== false ? trim($data[$mapCol['sumber_dana']] ?? '') : '';
                            $catatan   = $mapCol['catatan'] !== false ? trim($data[$mapCol['catatan']] ?? '') : '';

                            $dateObj = DateTime::createFromFormat('Y-m-d', $tgl);
                            if (!$dateObj || $dateObj->format('Y-m-d') !== $tgl) {
                                $dateObj = DateTime::createFromFormat('d/m/Y', $tgl);
                                if (!$dateObj) {
                                    $failedRows[] = ['row' => $rowNumber, 'reason' => 'Format tanggal "' . $tgl . '" tidak valid (Gunakan format YYYY-MM-DD).'];
                                    continue;
                                }
                            }
                            $validDate = $dateObj->format('Y-m-d');

                            $type = '';
                            if (in_array($rawJenis, ['income', 'pemasukan', 'masuk'])) {
                                $type = 'income';
                            } elseif (in_array($rawJenis, ['expense', 'pengeluaran', 'keluar'])) {
                                $type = 'expense';
                            } else {
                                $failedRows[] = ['row' => $rowNumber, 'reason' => 'Jenis "' . $rawJenis . '" tidak valid (Harus "pemasukan" atau "pengeluaran").'];
                                continue;
                            }

                            if (empty($judul)) {
                                $failedRows[] = ['row' => $rowNumber, 'reason' => 'Nama transaksi kosong.'];
                                continue;
                            }

                            $cleanNom = str_replace(['Rp', 'rp', '.', ',', ' '], '', $rawNom);
                            $amount = (float)$cleanNom;
                            if ($amount <= 0) {
                                $failedRows[] = ['row' => $rowNumber, 'reason' => 'Nominal "' . $rawNom . '" bukan angka positif yang valid.'];
                                continue;
                            }

                            if (empty($kat)) {
                                $kat = $type === 'income' ? 'Pemasukan Lainnya' : 'Pengeluaran Lainnya';
                            }
                            $catKey = $type . '_' . strtolower($kat);
                            if (!isset($catMap[$catKey])) {
                                $stmtInsertCat->execute([
                                    ':user_id' => $userId,
                                    ':name'    => $kat,
                                    ':type'    => $type
                                ]);
                                $newCatId = (int)$pdo->lastInsertId();
                                $catMap[$catKey] = $newCatId;
                                $targetCatId = $newCatId;
                            } else {
                                $targetCatId = $catMap[$catKey];
                            }

                            if (empty($sumber)) {
                                $targetAccId = $firstAccId;
                            } else {
                                $accKey = strtolower($sumber);
                                if (!isset($accMap[$accKey])) {
                                    $stmtInsertAcc->execute([
                                        ':user_id' => $userId,
                                        ':name'    => $sumber
                                    ]);
                                    $newAccId = (int)$pdo->lastInsertId();
                                    $accMap[$accKey] = $newAccId;
                                    $targetAccId = $newAccId;
                                } else {
                                    $targetAccId = $accMap[$accKey];
                                }
                            }

                            // Simpan Transaksi
                            $stmtInsertTx->execute([
                                ':user_id'        => $userId,
                                ':category_id'    => $targetCatId,
                                ':account_id'     => $targetAccId,
                                ':type'           => $type,
                                ':title'          => $judul,
                                ':amount'         => $amount,
                                ':payment_method' => !empty($metode) ? $metode : 'Tunai',
                                ':date'           => $validDate,
                                ':notes'          => $catatan
                            ]);

                            // Sinkronkan Saldo Akun
                            if ($targetAccId) {
                                if ($type === 'income') {
                                    $stmtUpdateBalInc->execute([':amt' => $amount, ':id' => $targetAccId]);
                                } else {
                                    $stmtUpdateBalExp->execute([':amt' => $amount, ':id' => $targetAccId]);
                                }
                            }

                            $successCount++;
                        }

                        $pdo->commit();
                        fclose($handle);

                        $importReport = [
                            'success_count' => $successCount,
                            'failed_count'  => count($failedRows),
                            'failed_rows'   => $failedRows
                        ];

                        if ($successCount > 0) {
                            set_flash('success', "Berhasil mengimpor $successCount transaksi dan memperbarui saldo akun!");
                        }
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        fclose($handle);
                        $error = 'Terjadi kesalahan sistem saat menyimpan data: ' . $e->getMessage();
                    }
                }
            }
        }
    }
}

$pageTitle = 'Impor Data Transaksi (CSV)';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-9 col-xl-8">
        
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h4 class="fw-bold mb-1">Impor Data Transaksi Massal</h4>
                <p class="text-muted small mb-0">Masukkan banyak transaksi sekaligus menggunakan file CSV.</p>
            </div>
            <a href="import.php?action=download_template" class="btn btn-outline-primary btn-sm d-flex align-items-center gap-2">
                <i class="bi bi-download"></i> Unduh Template CSV
            </a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm d-flex align-items-center mb-4 py-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <div class="small"><?= e($error); ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if ($importReport !== null): ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-clipboard-check text-success me-2"></i> Laporan Hasil Impor</h6>
                </div>
                <div class="card-body p-4">
                    <div class="row g-3 text-center mb-3">
                        <div class="col-6">
                            <div class="p-3 bg-income-soft rounded-3">
                                <span class="d-block small text-muted">Berhasil Diimpor</span>
                                <h3 class="fw-bold text-income mb-0"><?= $importReport['success_count']; ?></h3>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 bg-expense-soft rounded-3">
                                <span class="d-block small text-muted">Gagal / Ditolak</span>
                                <h3 class="fw-bold text-expense mb-0"><?= $importReport['failed_count']; ?></h3>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($importReport['failed_rows'])): ?>
                        <div class="border rounded-3 p-3 bg-light mt-3">
                            <h6 class="fw-bold text-danger small mb-2"><i class="bi bi-exclamation-triangle me-1"></i> Rincian Baris yang Gagal:</h6>
                            <ul class="mb-0 small text-muted ps-3">
                                <?php foreach ($importReport['failed_rows'] as $f): ?>
                                    <li><strong>Baris <?= $f['row']; ?>:</strong> <?= e($f['reason']); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="mt-4 text-end">
                        <a href="transactions.php" class="btn btn-primary btn-sm">Lihat Daftar Transaksi</a>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold mb-0 text-dark">Unggah File CSV</h6>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="import.php" enctype="multipart/form-data">
                    <?= csrf_field(); ?>

                    <div class="mb-4">
                        <label for="csv_file" class="form-label">Pilih Berkas CSV *</label>
                        <input type="file" class="form-control" id="csv_file" name="csv_file" accept=".csv" required>
                        <small class="text-muted d-block mt-1">Pastikan berkas bertipe .csv (maksimal 2 MB) dan menggunakan pemisah koma (,) atau titik-koma (;).</small>
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        <a href="import.php?action=download_template" class="text-decoration-none small fw-semibold text-primary">
                            <i class="bi bi-file-earmark-arrow-down me-1"></i> Download Template CSV Contoh
                        </a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-cloud-arrow-up me-1"></i> Unggah & Impor Sekarang
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-info-circle text-primary me-2"></i> Panduan Format Kolom CSV</h6>
            </div>
            <div class="card-body p-4">
                <p class="small text-muted mb-3">Berkas CSV wajib memiliki baris header dengan nama kolom berikut:</p>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm small align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Nama Kolom</th>
                                <th>Sifat</th>
                                <th>Format / Contoh</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><code>Tanggal</code></td>
                                <td><span class="badge bg-danger">Wajib</span></td>
                                <td><code>2026-10-24</code></td>
                                <td>Format tahun-bulan-tanggal (YYYY-MM-DD).</td>
                            </tr>
                            <tr>
                                <td><code>Jenis</code></td>
                                <td><span class="badge bg-danger">Wajib</span></td>
                                <td><code>pemasukan</code> atau <code>pengeluaran</code></td>
                                <td>Tipe arus kas keuangan.</td>
                            </tr>
                            <tr>
                                <td><code>Nama_Transaksi</code></td>
                                <td><span class="badge bg-danger">Wajib</span></td>
                                <td><code>Gaji Pokok</code> / <code>Makan Siang</code></td>
                                <td>Keterangan singkat transaksi.</td>
                            </tr>
                            <tr>
                                <td><code>Kategori</code></td>
                                <td><span class="badge bg-secondary">Opsional</span></td>
                                <td><code>Makanan & Minuman</code>, <code>Gaji</code></td>
                                <td>Jika belum ada, sistem akan membuatkannya otomatis.</td>
                            </tr>
                            <tr>
                                <td><code>Nominal</code></td>
                                <td><span class="badge bg-danger">Wajib</span></td>
                                <td><code>500000</code> atau <code>1500000</code></td>
                                <td>Nominal angka positif tanpa simbol mata uang.</td>
                            </tr>
                            <tr>
                                <td><code>Metode_Pembayaran</code></td>
                                <td><span class="badge bg-secondary">Opsional</span></td>
                                <td><code>Transfer Bank</code>, <code>Tunai</code>, <code>E-Wallet</code></td>
                                <td>Metode yang digunakan. Default: Tunai.</td>
                            </tr>
                            <tr>
                                <td><code>Sumber_Dana</code></td>
                                <td><span class="badge bg-secondary">Opsional</span></td>
                                <td><code>Rekening Bank BCA</code>, <code>Tunai (Cash)</code></td>
                                <td>Sumber akun/dompet.</td>
                            </tr>
                            <tr>
                                <td><code>Catatan</code></td>
                                <td><span class="badge bg-secondary">Opsional</span></td>
                                <td><code>Catatan rincian tambahan</code></td>
                                <td>Catatan detail transaksi.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
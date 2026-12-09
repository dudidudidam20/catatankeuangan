<?php
/**
 * Halaman Profil dan Pengaturan Akun Pengguna
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();

$userId = get_logged_in_user_id();
$pdo = get_db_connection();

$errorProfile = '';
$errorPassword = '';
$errorAvatar = '';

// Ambil data user terkini (termasuk recovery_code)
$stmt = $pdo->prepare('SELECT id, name, email, avatar, recovery_code, savings_target, created_at FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $userId]);
$user = $stmt->fetch();

// Pastikan folder uploads/avatars tersedia
$uploadDir = __DIR__ . '/uploads/avatars/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        set_flash('danger', 'Validasi keamanan CSRF token tidak valid. Silakan coba lagi.');
        header('Location: profile.php');
        exit;
    }

    $action = trim($_POST['action'] ?? '');

    // 1. Unggah / Ubah / Edit Foto Profil
    if ($action === 'update_avatar') {
        $croppedData = trim($_POST['cropped_avatar'] ?? '');

        if ($croppedData !== '') {
            if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,/', $croppedData, $matches)) {
                $errorAvatar = 'Format gambar hasil edit tidak valid.';
            } else {
                $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
                $rawBase64 = substr($croppedData, strpos($croppedData, ',') + 1);
                $binaryData = base64_decode($rawBase64, true);
                $maxSize = 2 * 1024 * 1024; // Maksimal 2 MB

                if ($binaryData === false) {
                    $errorAvatar = 'Gagal memproses data gambar.';
                } elseif (strlen($binaryData) > $maxSize) {
                    $errorAvatar = 'Ukuran foto hasil edit terlalu besar. Maksimal 2 MB.';
                } else {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = finfo_buffer($finfo, $binaryData);
                    finfo_close($finfo);
                    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

                    if (!in_array($mime, $allowedMimes)) {
                        $errorAvatar = 'Tipe file gambar tidak diizinkan.';
                    } else {
                        $newFileName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                        $destination = $uploadDir . $newFileName;

                        if (file_put_contents($destination, $binaryData) !== false) {
                            if (!empty($user['avatar']) && file_exists($uploadDir . $user['avatar'])) {
                                unlink($uploadDir . $user['avatar']);
                            }

                            $stmtAvatar = $pdo->prepare('UPDATE users SET avatar = :avatar WHERE id = :id');
                            $stmtAvatar->execute([
                                ':avatar' => $newFileName,
                                ':id'     => $userId
                            ]);

                            set_flash('success', 'Foto profil berhasil diperbarui!');
                            header('Location: profile.php');
                            exit;
                        } else {
                            $errorAvatar = 'Gagal menyimpan foto ke server.';
                        }
                    }
                }
            }
        } elseif (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['avatar'];
            $maxSize = 2 * 1024 * 1024;
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

            if ($file['size'] > $maxSize) {
                $errorAvatar = 'Ukuran foto terlalu besar. Maksimal 2 MB.';
            } elseif (!in_array($ext, $allowedExts) || !in_array($mime, $allowedMimes)) {
                $errorAvatar = 'Format foto harus JPG, JPEG, PNG, atau WEBP.';
            } else {
                $newFileName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                $destination = $uploadDir . $newFileName;

                if (move_uploaded_file($file['tmp_name'], $destination)) {
                    if (!empty($user['avatar']) && file_exists($uploadDir . $user['avatar'])) {
                        unlink($uploadDir . $user['avatar']);
                    }

                    $stmtAvatar = $pdo->prepare('UPDATE users SET avatar = :avatar WHERE id = :id');
                    $stmtAvatar->execute([
                        ':avatar' => $newFileName,
                        ':id'     => $userId
                    ]);

                    set_flash('success', 'Foto profil berhasil diperbarui!');
                    header('Location: profile.php');
                    exit;
                } else {
                    $errorAvatar = 'Gagal menyimpan foto ke server.';
                }
            }
        } else {
            $errorAvatar = 'Silakan pilih file foto terlebih dahulu.';
        }
    }

    // 2. Kembalikan ke Foto Default (Inisial)
    if ($action === 'reset_avatar') {
        if (!empty($user['avatar']) && file_exists($uploadDir . $user['avatar'])) {
            unlink($uploadDir . $user['avatar']);
        }

        $stmtReset = $pdo->prepare('UPDATE users SET avatar = NULL WHERE id = :id');
        $stmtReset->execute([':id' => $userId]);

        set_flash('success', 'Foto profil dikembalikan ke avatar default.');
        header('Location: profile.php');
        exit;
    }

    // 3. Update Profil Dasar, Target Tabungan & Kode Pemulihan (PIN)
    if ($action === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $rawTarget = str_replace(['.', ',', ' '], '', trim($_POST['savings_target'] ?? '0'));
        $savingsTarget = (float)$rawTarget;
        $recoveryCode = trim($_POST['recovery_code'] ?? '');

        if (empty($name) || strlen($name) < 3) {
            $errorProfile = 'Nama lengkap minimal harus terdiri dari 3 karakter.';
        } elseif ($savingsTarget < 0) {
            $errorProfile = 'Target tabungan tidak boleh bernilai negatif.';
        } elseif (!empty($recoveryCode) && (strlen($recoveryCode) < 4 || strlen($recoveryCode) > 30)) {
            $errorProfile = 'Kode Pemulihan (PIN) harus terdiri dari 4 sampai 30 karakter.';
        } else {
            $stmtUpdate = $pdo->prepare('UPDATE users SET name = :name, savings_target = :target, recovery_code = :recovery_code WHERE id = :id');
            $stmtUpdate->execute([
                ':name'          => $name,
                ':target'        => $savingsTarget,
                ':recovery_code' => $recoveryCode !== '' ? $recoveryCode : null,
                ':id'            => $userId
            ]);

            $_SESSION['user_name'] = $name;
            set_flash('success', 'Profil, target tabungan, dan kode pemulihan berhasil diperbarui!');
            header('Location: profile.php');
            exit;
        }
    }

    // 4. Ubah Kata Sandi (Password)
    if ($action === 'update_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        $stmtPass = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $stmtPass->execute([':id' => $userId]);
        $currentHash = $stmtPass->fetchColumn();

        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            $errorPassword = 'Seluruh kolom kata sandi wajib diisi.';
        } elseif (!password_verify($currentPassword, $currentHash)) {
            $errorPassword = 'Kata sandi saat ini yang Anda masukkan salah.';
        } elseif (strlen($newPassword) < 6) {
            $errorPassword = 'Kata sandi baru minimal harus 6 karakter.';
        } elseif ($newPassword !== $confirmPassword) {
            $errorPassword = 'Konfirmasi kata sandi baru tidak cocok.';
        } else {
            $newHashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmtUpdatePass = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
            $stmtUpdatePass->execute([
                ':password' => $newHashedPassword,
                ':id'       => $userId
            ]);

            set_flash('success', 'Kata sandi Anda berhasil diubah! Gunakan sandi baru pada login berikutnya.');
            header('Location: profile.php');
            exit;
        }
    }
}

// Hitung Statistik Aktivitas User (Hanya transaksi aktif / belum dihapus)
$stmtCount = $pdo->prepare('SELECT COUNT(*) as total_tx, MIN(date) as first_tx FROM transactions WHERE user_id = :user_id AND deleted_at IS NULL');
$stmtCount->execute([':user_id' => $userId]);
$stats = $stmtCount->fetch();

$hasCustomAvatar = !empty($user['avatar']) && file_exists($uploadDir . $user['avatar']);
$avatarUrl = $hasCustomAvatar ? 'uploads/avatars/' . e($user['avatar']) : '';

// Nilai tampilan recovery code (tampilkan DEMO2026 untuk akun demo jika belum diubah)
$displayRecoveryCode = !empty($user['recovery_code'])
    ? $user['recovery_code']
    : ($user['email'] === 'democatatankeuangan@gmail.com' ? 'DEMO2026' : '');

$pageTitle = 'Profil & Pengaturan';
require_once __DIR__ . '/includes/header.php';
?>

<!-- CSS Cropper.js -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
<style>
    .avatar-preview-trigger {
        cursor: pointer;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .avatar-preview-trigger:hover {
        transform: scale(1.04);
        box-shadow: 0 0.5rem 1rem rgba(37, 99, 235, 0.18) !important;
    }
    .avatar-modal-circle {
        width: 260px;
        height: 260px;
        aspect-ratio: 1 / 1;
        border-radius: 50% !important;
        object-fit: cover;
        display: block;
        margin: 0 auto;
    }
    .cropper-container-box {
        max-height: 360px;
        width: 100%;
        background-color: #f8fafc;
        overflow: hidden;
        border-radius: 0.5rem;
    }
    .cropper-container-box img {
        display: block;
        max-width: 100%;
    }
    .cropper-view-box,
    .cropper-face {
        border-radius: 50%;
    }
</style>

<div class="row justify-content-center">
    <div class="col-12 col-lg-10 col-xl-9">
        
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h4 class="fw-bold mb-1">Pengaturan Akun & Profil</h4>
                <p class="text-muted small mb-0">Kelola identitas, foto profil, keamanan kata sandi, dan target finansial Anda.</p>
            </div>
            <a href="logout.php" class="btn btn-outline-danger btn-sm d-flex align-items-center gap-2">
                <i class="bi bi-box-arrow-right"></i> Keluar dari Akun
            </a>
        </div>

        <!-- Kartu Identitas Profil -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <?php if (!empty($errorAvatar)): ?>
                    <div class="alert alert-danger py-2 small mb-3 border-0 shadow-sm">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($errorAvatar); ?>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-4">
                    <div class="d-flex flex-wrap align-items-center gap-4">
                        <?php if ($hasCustomAvatar): ?>
                            <div class="position-relative" data-bs-toggle="modal" data-bs-target="#modalViewAvatar" title="Klik untuk melihat atau mengedit foto profil">
                                <img src="<?= $avatarUrl; ?>" alt="Foto Profil" class="rounded-circle border shadow-sm avatar-preview-trigger" style="width: 76px; height: 76px; object-fit: cover;">
                                <span class="position-absolute bottom-0 end-0 bg-primary text-white rounded-circle d-flex align-items-center justify-content-center shadow-sm" style="width: 24px; height: 24px; font-size: 0.7rem;">
                                    <i class="bi bi-zoom-in"></i>
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="user-avatar" style="width: 76px; height: 76px; font-size: 2rem; background: var(--primary-light); color: var(--primary-blue);">
                                <?= strtoupper(substr($user['name'], 0, 1)); ?>
                            </div>
                        <?php endif; ?>

                        <div>
                            <h4 class="fw-bold mb-1 text-dark"><?= e($user['name']); ?></h4>
                            <div class="text-muted small d-flex flex-wrap align-items-center gap-3 mb-2">
                                <span><i class="bi bi-envelope me-1"></i> <?= e($user['email']); ?></span>
                                <span><i class="bi bi-calendar-check me-1"></i> Terdaftar sejak <?= format_tanggal($user['created_at']); ?></span>
                                <span><i class="bi bi-receipt me-1"></i> <?= (int)$stats['total_tx']; ?> Transaksi Tersimpan</span>
                            </div>
                            <span class="badge bg-light text-muted border fw-normal">Format foto: JPG, PNG, WEBP (Maks. 2 MB) &bull; Klik foto untuk melihat atau mengedit</span>
                        </div>
                    </div>

                    <!-- Tombol Ubah Foto -->
                    <div class="d-flex align-items-center">
                        <form method="POST" action="profile.php" enctype="multipart/form-data" id="formAvatarUpload" class="m-0">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="action" value="update_avatar">
                            <input type="hidden" name="cropped_avatar" id="inputCroppedAvatar">
                            <input type="file" name="avatar" id="inputAvatarFile" accept=".jpg,.jpeg,.png,.webp" class="d-none">
                            <button type="button" class="btn btn-primary btn-sm fw-semibold d-flex align-items-center gap-1" onclick="document.getElementById('inputAvatarFile').click();">
                                <i class="bi bi-camera"></i> Ubah Foto
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Update Profil, Target Tabungan & PIN Pemulihan -->
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-3">
                        <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-person-gear text-primary me-2"></i> Perbarui Data Profil</h6>
                    </div>
                    <div class="card-body p-4">
                        <?php if (!empty($errorProfile)): ?>
                            <div class="alert alert-danger py-2 small mb-3 border-0 shadow-sm">
                                <?= e($errorProfile); ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="profile.php">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="action" value="update_profile">

                            <div class="mb-3">
                                <label for="name" class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="name" name="name" value="<?= e($user['name']); ?>" required>
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label">Alamat Email</label>
                                <input type="email" class="form-control bg-light" id="email" value="<?= e($user['email']); ?>" readonly disabled>
                                <small class="text-muted">Alamat email digunakan sebagai pengenal akun unik dan tidak dapat diubah.</small>
                            </div>

                            <div class="mb-3">
                                <label for="savings_target" class="form-label">Target Tabungan Bulanan (Rupiah)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light fw-bold text-muted">Rp</span>
                                    <input type="text" class="form-control input-rupiah" id="savings_target" name="savings_target" value="<?= number_format($user['savings_target'], 0, ',', '.'); ?>">
                                </div>
                                <small class="text-muted">Target nominal yang ingin Anda sisihkan ke tabungan setiap bulan.</small>
                            </div>

                            <div class="mb-4">
                                <label for="recovery_code" class="form-label">Kode Pemulihan Keamanan (PIN)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-muted"><i class="bi bi-shield-check"></i></span>
                                    <input type="text" class="form-control" id="recovery_code" name="recovery_code" value="<?= e($displayRecoveryCode); ?>" placeholder="Contoh: PIN2026 atau kode rahasia Anda" minlength="4" maxlength="30">
                                </div>
                                <small class="text-muted">Digunakan untuk memverifikasi identitas saat Anda memakai fitur <strong>Lupa Kata Sandi</strong> di halaman login.</small>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 fw-semibold">
                                <i class="bi bi-check-lg me-1"></i> Simpan Perubahan Profil
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Form Ubah Kata Sandi -->
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-3">
                        <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-shield-lock text-warning me-2"></i> Ubah Kata Sandi</h6>
                    </div>
                    <div class="card-body p-4">
                        <?php if (!empty($errorPassword)): ?>
                            <div class="alert alert-danger py-2 small mb-3 border-0 shadow-sm">
                                <?= e($errorPassword); ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="profile.php">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="action" value="update_password">

                            <div class="mb-3">
                                <label for="current_password" class="form-label">Kata Sandi Saat Ini <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" id="current_password" name="current_password" placeholder="Masukkan kata sandi lama" required>
                            </div>

                            <div class="mb-3">
                                <label for="new_password" class="form-label">Kata Sandi Baru <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Min. 6 karakter" required>
                            </div>

                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Konfirmasi Kata Sandi Baru <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Ketik ulang kata sandi baru" required>
                            </div>

                            <button type="submit" class="btn btn-outline-primary w-100 fw-semibold">
                                <i class="bi bi-key me-1"></i> Perbarui Kata Sandi
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Modal Lihat Foto Profil Ukuran Penuh (Bulat Presisi + Edit Foto + Ganti Foto + Kembali ke Default) -->
<?php if ($hasCustomAvatar): ?>
<div class="modal fade" id="modalViewAvatar" tabindex="-1" aria-labelledby="modalViewAvatarLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold" id="modalViewAvatarLabel">Foto Profil &mdash; <?= e($user['name']); ?></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center p-4 bg-light">
                <img src="<?= $avatarUrl; ?>" id="currentAvatarPreviewImg" alt="Foto Profil Penuh" class="avatar-modal-circle border shadow">
            </div>
            <div class="modal-footer border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary fw-semibold d-inline-flex align-items-center gap-1" style="padding: 0.45rem 0.9rem; border-radius: 0.5rem;" data-bs-dismiss="modal" onclick="document.getElementById('inputAvatarFile').click();">
                        <i class="bi bi-camera"></i> Ganti Foto
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary fw-semibold d-inline-flex align-items-center gap-1" style="padding: 0.45rem 0.9rem; border-radius: 0.5rem;" id="btnEditExistingAvatar">
                        <i class="bi bi-crop"></i> Edit Foto
                    </button>
                    <form method="POST" action="profile.php" class="m-0 d-inline-flex">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="action" value="reset_avatar">
                        <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold d-inline-flex align-items-center gap-1" style="padding: 0.45rem 0.9rem; border-radius: 0.5rem;" onclick="return confirm('Kembalikan foto profil ke avatar inisial default?');">
                            <i class="bi bi-arrow-counterclockwise"></i> Default
                        </button>
                    </form>
                </div>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal Crop & Zoom Foto Profil -->
<div class="modal fade" id="modalCropAvatar" tabindex="-1" data-bs-backdrop="static" aria-labelledby="modalCropAvatarLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold" id="modalCropAvatarLabel"><i class="bi bi-crop text-primary me-2"></i> Sesuaikan & Potong Foto Profil</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Batal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="cropper-container-box mb-3">
                    <img id="imageToCrop" src="" alt="Pratinjau Crop">
                </div>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnZoomOut" title="Perkecil">
                        <i class="bi bi-zoom-out"></i> Perkecil
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnZoomIn" title="Perbesar">
                        <i class="bi bi-zoom-in"></i> Perbesar
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnRotateRight" title="Putar 90 Derajat">
                        <i class="bi bi-arrow-clockwise"></i> Putar
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnResetCrop" title="Reset Posisi">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset
                    </button>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-sm btn-primary fw-semibold" id="btnSaveCroppedAvatar">
                    <i class="bi bi-check-lg me-1"></i> Simpan Foto
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Script Cropper.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputFile = document.getElementById('inputAvatarFile');
    const modalViewEl = document.getElementById('modalViewAvatar');
    const modalCropEl = document.getElementById('modalCropAvatar');
    const imageToCrop = document.getElementById('imageToCrop');
    const inputCropped = document.getElementById('inputCroppedAvatar');
    const formUpload = document.getElementById('formAvatarUpload');
    const btnEditExisting = document.getElementById('btnEditExistingAvatar');
    const currentAvatarImg = document.getElementById('currentAvatarPreviewImg');
    let cropper = null;
    let cropModal = null;
    let viewModal = null;

    if (modalViewEl && typeof bootstrap !== 'undefined') {
        viewModal = bootstrap.Modal.getOrCreateInstance(modalViewEl);
    }

    if (modalCropEl && typeof bootstrap !== 'undefined') {
        cropModal = bootstrap.Modal.getOrCreateInstance(modalCropEl);

        modalCropEl.addEventListener('shown.bs.modal', function () {
            if (cropper) {
                cropper.destroy();
            }
            cropper = new Cropper(imageToCrop, {
                aspectRatio: 1,
                viewMode: 1,
                dragMode: 'move',
                autoCropArea: 0.9,
                restore: false,
                guides: true,
                center: true,
                highlight: false,
                cropBoxMovable: true,
                cropBoxResizable: true,
                toggleDragModeOnDblclick: false
            });
        });

        modalCropEl.addEventListener('hidden.bs.modal', function () {
            if (cropper) {
                cropper.destroy();
                cropper = null;
            }
            inputFile.value = '';
        });
    }

    // Fitur Edit Foto Profil yang Sudah Terpasang
    if (btnEditExisting && currentAvatarImg) {
        btnEditExisting.addEventListener('click', function () {
            const existingSrc = currentAvatarImg.getAttribute('src');
            if (!existingSrc) return;

            if (viewModal) {
                viewModal.hide();
            }

            // Tambahkan parameter waktu agar tidak terkena cache browser lama
            imageToCrop.src = existingSrc + (existingSrc.includes('?') ? '&' : '?') + 't=' + Date.now();
            setTimeout(function () {
                if (cropModal) {
                    cropModal.show();
                }
            }, 250);
        });
    }

    if (inputFile) {
        inputFile.addEventListener('change', function (e) {
            const files = e.target.files;
            if (!files || files.length === 0) return;

            const file = files[0];
            const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                alert('Format foto harus JPG, JPEG, PNG, atau WEBP.');
                inputFile.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = function (event) {
                imageToCrop.src = event.target.result;
                if (cropModal) {
                    cropModal.show();
                } else {
                    formUpload.submit();
                }
            };
            reader.readAsDataURL(file);
        });
    }

    document.getElementById('btnZoomIn')?.addEventListener('click', function () {
        if (cropper) cropper.zoom(0.1);
    });
    document.getElementById('btnZoomOut')?.addEventListener('click', function () {
        if (cropper) cropper.zoom(-0.1);
    });
    document.getElementById('btnRotateRight')?.addEventListener('click', function () {
        if (cropper) cropper.rotate(90);
    });
    document.getElementById('btnResetCrop')?.addEventListener('click', function () {
        if (cropper) cropper.reset();
    });

    document.getElementById('btnSaveCroppedAvatar')?.addEventListener('click', function () {
        if (!cropper) return;

        const canvas = cropper.getCroppedCanvas({
            width: 400,
            height: 400,
            imageSmoothingEnabled: true,
            imageSmoothingQuality: 'high'
        });

        inputCropped.value = canvas.toDataURL('image/jpeg', 0.9);
        inputFile.value = '';
        formUpload.submit();
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
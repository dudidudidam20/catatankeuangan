<?php
/**
 * Fungsi Pembantu Umum (Helper Functions)
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Sanitasi string untuk mencegah serangan XSS
 * @param mixed $str
 * @return string
 */
function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka ke format mata uang Rupiah Indonesia
 * @param float|int|string $amount
 * @param bool $withPrefix
 * @return string
 */
function format_rupiah($amount, $withPrefix = true) {
    $num = is_numeric($amount) ? (float)$amount : 0;
    $formatted = number_format($num, 0, ',', '.');
    return $withPrefix ? 'Rp ' . $formatted : $formatted;
}

/**
 * Format tanggal ke format teks bahasa Indonesia (contoh: 24 Oktober 2026)
 * @param string $dateStr
 * @param bool $withDayName
 * @param bool $withTime
 * @return string
 */
function format_tanggal($dateStr, $withDayName = false, $withTime = false) {
    if (empty($dateStr) || $dateStr === '0000-00-00') {
        return '-';
    }

    $timestamp = strtotime($dateStr);
    if ($timestamp === false) {
        return e($dateStr);
    }

    $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $months = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];

    $d = date('j', $timestamp);
    $m = (int)date('n', $timestamp);
    $y = date('Y', $timestamp);

    $result = $d . ' ' . $months[$m] . ' ' . $y;

    if ($withDayName) {
        $dayIndex = (int)date('w', $timestamp);
        $result = $days[$dayIndex] . ', ' . $result;
    }

    if ($withTime) {
        $result .= ' ' . date('H:i', $timestamp) . ' WIB';
    }

    return $result;
}

/**
 * Mendapatkan nama bulan Indonesia dari angka bulan (1-12)
 * @param int $m
 * @return string
 */
function get_nama_bulan($m) {
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    return isset($months[(int)$m]) ? $months[(int)$m] : '';
}

/**
 * Menyimpan pesan flash (notifikasi sekali tampil)
 * @param string $type success|danger|warning|info
 * @param string $message
 */
function set_flash($type, $message) {
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Mengambil dan menghapus pesan flash dari sesi
 * @return array|null
 */
function get_flash() {
    if (isset($_SESSION['flash_message'])) {
        $flash = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $flash;
    }
    return null;
}

/**
 * Menampilkan pesan flash alert Bootstrap secara otomatis
 */
function display_flash() {
    $flash = get_flash();
    if ($flash) {
        $type = e($flash['type']);
        $icon = 'bi-info-circle-fill';
        if ($type === 'success') $icon = 'bi-check-circle-fill';
        if ($type === 'danger') $icon = 'bi-exclamation-triangle-fill';
        if ($type === 'warning') $icon = 'bi-exclamation-circle-fill';

        echo '<div class="alert alert-' . $type . ' alert-dismissible fade show shadow-sm border-0 d-flex align-items-center mb-4" role="alert">';
        echo '<i class="bi ' . $icon . ' me-2 fs-5"></i>';
        echo '<div>' . e($flash['message']) . '</div>';
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
    }
}

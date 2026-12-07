<?php
/**
 * Fungsi bantu umum portal.
 */

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** URL relatif terhadap folder portal (aman di subfolder htdocs). */
function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $base = '';
        $doc = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $root = realpath(UIS_ROOT);
        if ($doc !== false && $root !== false) {
            $doc = rtrim(str_replace('\\', '/', $doc), '/');
            $root = rtrim(str_replace('\\', '/', $root), '/');
            if ($doc !== '' && stripos($root, $doc) === 0) {
                $base = substr($root, strlen($doc));
            }
        }
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

function url(string $h = 'beranda', array $param = []): string
{
    $param = array_filter(['h' => $h === 'beranda' ? null : $h] + $param, static fn ($v) => $v !== null && $v !== '');
    return base_url('index.php' . ($param ? '?' . http_build_query($param) : ''));
}

function aset(string $path): string
{
    $file = UIS_ROOT . '/assets/' . $path;
    return base_url('assets/' . $path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function redirect(string $url): void
{
    header('Location: ' . $url, true, 302);
    exit;
}

function post(string $kunci, string $bawaan = ''): string
{
    $v = $_POST[$kunci] ?? $bawaan;
    return is_string($v) ? trim($v) : $bawaan;
}

function get(string $kunci, string $bawaan = ''): string
{
    $v = $_GET[$kunci] ?? $bawaan;
    return is_string($v) ? trim($v) : $bawaan;
}

function flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'][] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function ambil_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function adalah_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function ip_pengunjung(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (in_array($ip, ['127.0.0.1', '::1'], true) && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $ip = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function pakai_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true));
}

const NAMA_BULAN = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const NAMA_HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function tgl_indo(?string $tgl, bool $denganJam = false): string
{
    if (!$tgl || strpos($tgl, '0000') === 0) {
        return '-';
    }
    $t = strtotime($tgl);
    $s = date('j', $t) . ' ' . NAMA_BULAN[(int) date('n', $t)] . ' ' . date('Y', $t);
    return $denganJam ? $s . ', ' . date('H:i', $t) : $s;
}

function hari_ini_indo(): string
{
    return NAMA_HARI[(int) date('w')] . ', ' . tgl_indo(date('Y-m-d'));
}

function rupiah($n): string
{
    return 'Rp ' . number_format((float) $n, 0, ',', '.');
}

function angka($n): string
{
    return number_format((float) $n, 0, ',', '.');
}

function inisial(string $nama): string
{
    $nama = preg_replace('/^(dr|drs|ir|prof|h)\.?\s+/i', '', trim($nama));
    $kata = preg_split('/\s+/', preg_replace('/,.*$/', '', $nama));
    $s = mb_substr($kata[0] ?? '', 0, 1) . mb_substr($kata[1] ?? '', 0, 1);
    return mb_strtoupper($s ?: '?');
}

function sapaan(): string
{
    $j = (int) date('G');
    return $j < 11 ? 'Selamat pagi' : ($j < 15 ? 'Selamat siang' : ($j < 18 ? 'Selamat sore' : 'Selamat malam'));
}

/** Kirim header keamanan standar. */
function kirim_header_aman(): void
{
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; font-src 'self'; style-src 'self' 'unsafe-inline'; "
         . "script-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    header('Cache-Control: no-store, max-age=0');
    if (pakai_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

/** Paginasi sederhana: [offset, limit, total halaman]. */
function paginasi(int $total, int $perHalaman = 25): array
{
    $hal = max(1, (int) get('hal', '1'));
    $jumlahHal = max(1, (int) ceil($total / $perHalaman));
    $hal = min($hal, $jumlahHal);
    return [($hal - 1) * $perHalaman, $perHalaman, $hal, $jumlahHal];
}

function tautan_halaman(int $hal, int $jumlahHal, string $h, array $param = []): string
{
    if ($jumlahHal <= 1) {
        return '';
    }
    $s = '<nav class="paginasi">';
    for ($i = 1; $i <= $jumlahHal; $i++) {
        if ($i > 2 && $i < $jumlahHal - 1 && abs($i - $hal) > 2) {
            if (!str_ends_with($s, '…</span>')) {
                $s .= '<span class="elipsis">…</span>';
            }
            continue;
        }
        $s .= $i === $hal ? '<span class="aktif">' . $i . '</span>'
                          : '<a href="' . e(url($h, $param + ['hal' => $i])) . '">' . $i . '</a>';
    }
    return $s . '</nav>';
}

/** Rupiah ringkas untuk kartu angka: Rp 425,6 jt / Rp 3,11 M. */
function rupiah_ringkas($n): string
{
    $n = (float) $n;
    if ($n >= 1e12) {
        return 'Rp ' . number_format($n / 1e12, 2, ',', '.') . ' T';
    }
    if ($n >= 1e9) {
        return 'Rp ' . number_format($n / 1e9, 2, ',', '.') . ' M';
    }
    if ($n >= 1e6) {
        return 'Rp ' . number_format($n / 1e6, 1, ',', '.') . ' jt';
    }
    return rupiah($n);
}

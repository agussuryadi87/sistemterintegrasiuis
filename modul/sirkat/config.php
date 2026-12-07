<?php

// Sistem Terintegrasi UIS: koneksi diambil dari konfigurasi bersama (satu database, tabel berawalan modul).
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../core/jembatan-modul.php';
define('DB_HOST', UIS_DB_HOST);
define('DB_PORT', UIS_DB_PORT);
define('DB_NAME', UIS_DB_NAME);
define('DB_USER', UIS_DB_USER);
define('DB_PASS', UIS_DB_PASS);
define('DB_CHARSET', UIS_DB_CHARSET);
define('UIS_MODUL', 'sirkat');

define('APP_NAME',  'SIRKAT UIS');
define('APP_LONG',  'Sistem Informasi Rencana Kerja Anggaran Tahunan');
define('APP_INST',  'Universitas Ibnu Sina');
define('APP_INST_PENDEK', 'UIS');
define('APP_UNIT',  'Lembaga Penjaminan Mutu Internal');
define('APP_VER',   '1.0.0');

define('DEFAULT_TAHUN', 2027);

define('DEFAULT_AMBANG_NONRENOP', 0.10);

define('MAX_PROGRAM_PER_UNIT', 100);
define('MAX_RAB_PER_UNIT', 600);

define('DEFAULT_PASSWORD', 'password123$');

define('PORT_INTERNET', 8081);

define('TOLAK_SANDI_BAWAAN_DARI_INTERNET', true);

define('MAKS_GAGAL_MASUK', 8);
define('JEDA_MASUK_MENIT', 15);

date_default_timezone_set('Asia/Jakarta');
mb_internal_encoding('UTF-8');

define('APP_DEBUG', false);

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', '0');

    $berkasLog = __DIR__ . '/logs/galat.log';
    if (!is_dir(__DIR__ . '/logs')) {
        @mkdir(__DIR__ . '/logs', 0775, true);
    }
    ini_set('log_errors', '1');
    ini_set('error_log', $berkasLog);
    unset($berkasLog);
}

define('APP_ROOT', __DIR__);

function kirim_header_aman(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; font-src 'self' data:; "
         . "style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; "
         . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    header('Cache-Control: no-store, max-age=0');
    if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
        header('Strict-Transport-Security: max-age=15552000');
    }
}

kirim_header_aman();

function base_url(string $path = ''): string
{
    static $base = null;

    if ($base === null) {
        $base    = null;
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $appDir  = realpath(APP_ROOT);

        if ($docRoot !== false && $appDir !== false) {
            $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
            $appDir  = rtrim(str_replace('\\', '/', $appDir), '/');
            if ($docRoot !== '' && stripos($appDir, $docRoot) === 0) {
                $base = rtrim(substr($appDir, strlen($docRoot)), '/');
            }
        }

        if ($base === null) {
            $script = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
            $script = ($script === '/' || $script === '.') ? '' : rtrim($script, '/');
            foreach (['/export', '/pages', '/lib', '/views'] as $sub) {
                if (substr($script, -strlen($sub)) === $sub) {
                    $script = substr($script, 0, -strlen($sub));
                    break;
                }
            }
            $base = $script;
        }
    }

    return $base . '/' . ltrim($path, '/');
}

const PRIORITAS = [
    'P1'        => ['label' => 'P1 (Kritis)',              'warna' => 'p1',   'urut' => 1],
    'P2'        => ['label' => 'P2 (Wajib Lapor)',         'warna' => 'p2',   'urut' => 2],
    'P3'        => ['label' => 'P3 (Reguler)',             'warna' => 'p3',   'urut' => 3],
    'Rutin'     => ['label' => 'Rutin (Layanan Berkelanjutan)', 'warna' => 'rutin', 'urut' => 4],
    'Non-Renop' => ['label' => 'Non-Renop (Usulan di Luar Renop)', 'warna' => 'nr', 'urut' => 5],
];

const TRIWULAN = [
    'TW1' => 'TW1 (Sep–Nov)',
    'TW2' => 'TW2 (Des–Feb)',
    'TW3' => 'TW3 (Mar–Mei)',
    'TW4' => 'TW4 (Jun–Agu)',
];

const SATUAN_TARGET = [
    'kegiatan', 'orang', 'dokumen', 'persen (%)', 'artikel', 'judul HKI',
    'unit', 'prodi', 'mitra', 'laporan', 'sistem/aplikasi', 'angkatan', 'lokasi',
];

const CARA_AKUMULASI = [
    'Jumlah (akumulasi TW)'   => 'jumlah',
    'Kumulatif (posisi akhir)' => 'kumulatif',
];

const STATUS_PROGRAM = ['Program Baru', 'Lanjutan'];

const SUMBER_DANA = [
    'RKAT Unit', 'Hibah/Dana Eksternal', 'Kerja Sama/Mitra', 'Yayasan', 'Lainnya',
];

const STATUS_DOK = [
    'draft'        => ['label' => 'Draft',           'warna' => 'abu'],
    'diajukan'     => ['label' => 'Diajukan',        'warna' => 'biru'],
    'diperiksa'    => ['label' => 'Diperiksa Komite','warna' => 'ungu'],
    'dikembalikan' => ['label' => 'Dikembalikan',    'warna' => 'merah'],
    'disetujui'    => ['label' => 'Disetujui',       'warna' => 'hijau'],
];

const STATUS_KOMITE = [
    'menunggu' => ['label' => 'Menunggu keputusan', 'warna' => 'abu',   'ikon' => 'kalender'],
    'terima'   => ['label' => 'Terima',             'warna' => 'hijau', 'ikon' => 'centang'],
    'revisi'   => ['label' => 'Revisi',             'warna' => 'kuning','ikon' => 'seru'],
    'tolak'    => ['label' => 'Tolak',              'warna' => 'merah', 'ikon' => 'silang'],
];

const MAKS_SARAN = 4000;

const MAKS_NARASI = [
    'program'     => 1000,
    'baseline'    => 1000,
    'mekanisme'   => 2000,
    'kpi'         => 1000,
    'pic_program' => 190,
    'uraian'      => 1000,
];

const MAKS_AKAR_MASALAH = 3000;

const ROLES = [
    'admin'   => 'Administrator',
    'unit'    => 'Operator Unit Perencana',
    'pejabat' => 'Pejabat Penanggung Jawab',
    'pimpinan'=> 'Pimpinan Universitas',
];

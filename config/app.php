<?php
/**
 * Pengaturan aplikasi portal Sistem Informasi Terintegrasi UIS.
 */

define('APP_NAMA', 'Sistem Informasi Terintegrasi');
define('APP_SINGKAT', 'SITI UIS');
define('APP_INSTITUSI', 'Universitas Ibnu Sina');
define('APP_KOTA', 'Batam');
define('APP_VERSI', '1.0.0');

define('APP_DEBUG', false);

// Keamanan login portal
define('MAKS_GAGAL_MASUK', 8);       // per username dalam jendela waktu
define('MAKS_GAGAL_MASUK_IP', 40);   // per alamat IP dalam jendela waktu
define('JEDA_MASUK_MENIT', 15);
define('BATAS_DIAM_DETIK', 7200);    // sesi portal berakhir setelah 2 jam tanpa aktivitas (selaras jembatan modul)
define('SANDI_MIN', 8);
define('SANDI_BAWAAN', 'password123$');

date_default_timezone_set('Asia/Jakarta');
mb_internal_encoding('UTF-8');

define('UIS_ROOT', dirname(__DIR__));

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', UIS_ROOT . '/logs/portal.log');
}

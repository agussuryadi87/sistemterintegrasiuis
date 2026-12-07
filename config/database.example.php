<?php
/**
 * Contoh konfigurasi. Salin menjadi config/database.php lalu isi sesuai server.
 */

if (!defined('UIS_DB_HOST')) {
    define('UIS_DB_HOST', getenv('UIS_DB_HOST') ?: '127.0.0.1');
    define('UIS_DB_PORT', getenv('UIS_DB_PORT') ?: '3306');
    define('UIS_DB_NAME', getenv('UIS_DB_NAME') ?: 'uis_terintegrasi');
    define('UIS_DB_USER', getenv('UIS_DB_USER') ?: 'uis_app');
    define('UIS_DB_PASS', getenv('UIS_DB_PASS') ?: 'ganti-dengan-sandi-kuat');
    define('UIS_DB_CHARSET', 'utf8mb4');
}

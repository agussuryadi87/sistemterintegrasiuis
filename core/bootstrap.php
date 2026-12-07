<?php
/**
 * Pemuat inti portal.
 */

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/app.php';
require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/modul.php';
require __DIR__ . '/ikon.php';
require __DIR__ . '/integrasi.php';
require __DIR__ . '/sinkron.php';
require __DIR__ . '/induk.php';

kirim_header_aman();
mulai_sesi();
$_GET = array_filter($_GET, 'is_string');

<?php

require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/ikon.php';
require __DIR__ . '/lib/grafik.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/model.php';
require __DIR__ . '/lib/rekap.php';
require __DIR__ . '/lib/integrasi.php';

mulai_sesi();
$_GET = array_filter($_GET, 'is_string'); // parameter berbentuk larik diabaikan

$daftarHalaman = [
    'dashboard'  => ['Beranda',                 null],
    'rkat'       => ['Program Kerja (RKAT)',    'lihat_rkat'],
    'ringkasan'  => ['Ringkasan',               'lihat_rkat'],
    'rab'        => ['Rincian Anggaran Biaya',  'lihat_rkat'],
    'monev'      => ['Monitoring & Evaluasi',   'lihat_rkat'],
    'telusur'    => ['Kinerja vs Anggaran',     'lihat_rkat'],
    'periksa'    => ['Periksa & Ajukan',        'lihat_rkat'],
    'komite'     => ['Pemeriksaan Komite',      'periksa_komite'],
    'verifikasi' => ['Verifikasi Usulan Unit',  'verifikasi'],
    'fakultas'   => ['Rekap Universitas',       'lihat_semua_unit'],
    'laporan'    => ['Rekapitulasi Universitas','lihat_semua_unit'],
    'berita-acara' => ['Berita Acara Penetapan RKAT', 'lihat_semua_unit'],
    'referensi'  => ['Basis Data Referensi',    null],
    'pengguna'   => ['Pengguna & Periode',      'kelola_pengguna'],
    'profil'     => ['Profil Saya',             null],
];

$h = $_GET['h'] ?? 'dashboard';

if (!is_string($h)) {
    $h = 'dashboard';
}

if ($h === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        logout();
        uis_portal_keluar();
    }
    redirect(base_url('index.php'));
}

if ($h === 'login') {
    // Halaman login lama dinonaktifkan: semua login melalui portal Sistem Terintegrasi.
    if (sudah_masuk()) {
        redirect(base_url('index.php'));
    }
    uis_portal_masuk();
}

wajib_masuk();

if (!isset($daftarHalaman[$h])) {
    $h = 'dashboard';
}
[$judul, $izin] = $daftarHalaman[$h];
if ($izin !== null) {
    wajib_bisa($izin);
}

$subjudul = '';
ob_start();
require __DIR__ . '/pages/' . $h . '.php';
$konten = ob_get_clean();

require __DIR__ . '/views/layout.php';

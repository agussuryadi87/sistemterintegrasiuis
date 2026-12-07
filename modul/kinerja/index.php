<?php

require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/ikon.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/model.php';
require __DIR__ . '/lib/rapat.php';
require __DIR__ . '/lib/pengumuman.php';
require __DIR__ . '/lib/dokumen.php';
require __DIR__ . '/lib/xlsx_sederhana.php';
require __DIR__ . '/lib/integrasi.php';
require __DIR__ . '/lib/program.php';

mulai_sesi();
$_GET = array_filter($_GET, 'is_string');

$daftarHalaman = [
    'dashboard'    => ['Beranda',                        null],
    'program'      => ['Program RKAT',                   null],
    'capaian'      => ['Capaian & Anggaran',             null],
    'kegiatan'     => ['Catatan Harian',                 'kegiatan_isi'],
    'pantau'       => ['Pemantauan Tim',                 'pantau'],
    'umpan'        => ['Umpan Balik',                    'menu_umpan'],
    'evaluasi'     => ['Evaluasi Kinerja',               'menu_evaluasi'],
    'pengembangan' => ['Penghargaan & Pengembangan',     'menu_pengembangan'],
    'laporan'      => ['Laporan Kinerja',                'menu_laporan'],
    'absensi'      => ['Laporan Absensi',                'menu_absensi'],
    'rapat'        => ['Administrasi Surat',        'menu_rapat'],
    'rapat_dokumen' => ['Dokumen Administrasi Surat', 'menu_rapat'],
    'pengguna'     => ['Pengguna',                      'pengguna_kelola'],
    'peran'        => ['Peran & Hak Akses',              'peran_kelola'],
    'unit'         => ['Unit Kerja',                     'unit_kelola'],
    'periode'      => ['Periode & Siklus Kinerja',       'periode_kelola'],
    'profil'       => ['Profil Saya',                    null],
    'pengumuman'   => ['Pengumuman',                     null],
];

$h = $_GET['h'] ?? 'dashboard';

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

if (!is_string($h)) {
    $h = 'dashboard';
}

if ($h === 'berkas') {
    kirim_berkas_unggahan((string) ($_GET['j'] ?? ''), (string) ($_GET['n'] ?? ''));
}

if ($h === 'notifikasi') {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        rapat_tandai_dilihat(uid());
        pengumuman_tandai_dilihat(uid());
        program_tandai_dilihat(uid());
    }
    echo json_encode(notifikasi_lonceng(uid()), JSON_UNESCAPED_UNICODE);
    exit;
}

if ((int) user()['sandi_bawaan'] === 1 && $h !== 'profil') {
    redirect(base_url('index.php?h=profil'));
}

if (!isset($daftarHalaman[$h])) {
    $h = 'dashboard';
}
[$judul, $izin] = $daftarHalaman[$h];
if ($izin !== null) {
    wajib_bisa($izin);
}

$subjudul = '';
$aksiJudul = '';
$berkasHalaman = $h;
if (isset(DOKUMEN_MODUL[$h])) {
    $berkasHalaman = 'dokumen';
}
ob_start();
require __DIR__ . '/pages/' . $berkasHalaman . '.php';
$konten = ob_get_clean();

require __DIR__ . '/views/layout.php';

<?php
/**
 * SISTEM INFORMASI TERINTEGRASI — UNIVERSITAS IBNU SINA
 * Pengendali utama portal: login tunggal, Daftar Modul, dan administrasi sistem.
 */

require __DIR__ . '/core/bootstrap.php';

/**
 * Peta halaman portal.
 *   kunci => [berkas di portal/halaman, judul, akses]
 *   akses: 'publik' | 'masuk' | 'admin'
 */
const HALAMAN = [
    'beranda'    => ['beranda.php',    'Daftar Modul',               'masuk'],
    'masuk'      => ['masuk.php',      'Masuk',                      'publik'],
    'keluar'     => ['keluar.php',     'Keluar',                     'publik'],
    'buka'       => ['buka.php',       'Membuka Modul',              'masuk'],
    'profil'     => ['profil.php',     'Halaman Profil',             'masuk'],
    'dasbor'     => ['dasbor.php',     'Dasbor Pimpinan',            'integrasi'],
    'integrasi'  => ['integrasi.php',  'Integrasi Kinerja & RKAT',   'integrasi'],
    'pengguna'   => ['pengguna.php',   'Pengguna & Akses Modul',     'admin'],
    'unit'       => ['unit.php',       'Struktur Unit Kerja',        'admin'],
    'periode'    => ['periode.php',    'Tahun Anggaran & Periode',   'admin'],
    'modul'      => ['modul.php',      'Registri Modul',             'admin'],
    'pengumuman' => ['pengumuman.php', 'Pengumuman',                 'admin'],
    'log'        => ['log.php',        'Log Aktivitas',              'admin'],
];

$h = get('h', 'beranda');
if (!isset(HALAMAN[$h])) {
    $h = 'beranda';
}
[$berkas, $judul, $akses] = HALAMAN[$h];

if ($akses !== 'publik') {
    wajib_masuk();
    // Kata sandi bawaan wajib diganti sebelum memakai sistem (selaras dengan SIM Kinerja dan BAUK).
    if ($h !== 'profil' && (int) (pengguna()['sandi_bawaan'] ?? 0) === 1) {
        flash('info', 'Demi keamanan, ganti kata sandi bawaan Anda terlebih dahulu.');
        redirect(url('profil') . '#sandi');
    }
}
if ($akses === 'admin') {
    wajib_admin();
} elseif ($akses === 'integrasi' && !boleh_integrasi()) {
    tolak_akses('Menu ini untuk administrator dan pejabat (kepala biro/bidang).');
}

ob_start();
require __DIR__ . '/portal/halaman/' . $berkas;
$isi = ob_get_clean();

if (!empty($tanpaLayout)) {
    echo $isi;
    exit;
}
require __DIR__ . '/portal/tampilan/layout.php';

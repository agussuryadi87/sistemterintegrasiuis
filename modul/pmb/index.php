<?php
/** SIM PMB — pintu masuk & perute. */

require __DIR__ . '/config.php';
require __DIR__ . '/lib/bantu.php';
require __DIR__ . '/lib/ikon.php';
require __DIR__ . '/lib/akses.php';
require __DIR__ . '/views/layout.php';

kirim_header_aman();
$_GET = array_filter($_GET, 'is_string');
$h = get('h', 'beranda');
pmb_mulai_sesi();

// Formulir biodata siswa / calon mahasiswa: terbuka tanpa masuk, hanya lewat link berkode.
if ($h === 'biodata') {
    require __DIR__ . '/pages/biodata.php';
    exit;
}

if ($h === 'keluar') {
    if (adalah_post()) {
        csrf_cek();
        keluar();
        uis_portal_keluar();
    }
    ke();
}
if (!pengguna()) {
    uis_portal_masuk();
}
if (!pmb_peran()) {
    http_response_code(403);
    pmb_halaman_publik('Akses ditolak', '<section class="publik-kartu"><h1>Akses ditolak</h1><p>Akun Anda belum diberi akses ke SIM PMB. Hubungi administrator PMB.</p>'
        . '<a class="btn btn-utama" href="' . e(uis_portal_url('index.php')) . '">Kembali ke Daftar Modul</a></section>');
    exit;
}

if (isset($_GET['pilih_periode'])) {
    $_SESSION['pmb_periode'] = (int) $_GET['pilih_periode'];
    $sisa = $_GET;
    unset($sisa['pilih_periode'], $sisa['h']);
    ke($h, $sisa);
}

const HALAMAN_PMB = [
    'beranda'   => ['Beranda', 'umum'],
    'mitra'     => ['Sekolah & Instansi', 'promosi'],
    'surat'     => ['Surat Sosialisasi', 'promosi'],
    'tautan'    => ['Link Biodata Siswa', 'promosi'],
    'pendaftar' => ['Data Pendaftar', 'pendaftar'],
    'peminat'   => ['Data Peminat', 'followup'],
    'followup'  => ['Tindak Lanjut', 'followup'],
    'siaran'    => ['Siaran WhatsApp', 'siaran'],
    'jadwal'    => ['Jadwal Tes', 'tes'],
    'nilai'     => ['Tes Tulis', 'tes'],
    'wawancara' => ['Wawancara', 'tes'],
    'kesehatan' => ['Tes Kesehatan', 'tes'],
    'kelulusan' => ['Hasil & Kelulusan', 'tes'],
    'laporan'   => ['Laporan PMB', 'laporan'],
    'impor'     => ['Impor & Ekspor', 'laporan'],
    'referensi' => ['Referensi PMB', 'atur'],
    'templat'   => ['Surat & Penomoran', 'atur'],
    'wa'        => ['Gateway WhatsApp', 'atur'],
    'petugas'   => ['Petugas & Seksi', 'atur'],
];

if (!isset(HALAMAN_PMB[$h])) {
    $h = 'beranda';
}
[$judul, $seksi] = HALAMAN_PMB[$h];

require __DIR__ . '/lib/xlsx.php';
require __DIR__ . '/lib/pdf.php';
require __DIR__ . '/lib/surat.php';
require __DIR__ . '/lib/impor.php';
require __DIR__ . '/lib/wa.php';
require __DIR__ . '/lib/tes.php';
require __DIR__ . '/lib/laporan.php';
require __DIR__ . '/lib/qr.php';

// halaman Impor & Ekspor dipakai semua seksi; tiap aksinya memeriksa hak sendiri
if ($h !== 'impor') {
    wajib_lihat($seksi);
} elseif (!boleh_lihat('laporan')) {
    pmb_tolak();
}
if ($h === 'kesehatan' && !boleh_kesehatan()) {
    pmb_tolak('Data kesehatan hanya untuk Seksi Tes dan administrator.');
}

$subjudul = '';
$aksiKepala = '';
ob_start();
require __DIR__ . '/pages/' . $h . '.php';
$konten = (string) ob_get_clean();
pmb_layout($judul, $h, $konten, $subjudul, $aksiKepala);

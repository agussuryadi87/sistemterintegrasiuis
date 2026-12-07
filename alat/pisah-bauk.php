<?php
/**
 * Memisahkan modul BAUK dari SIM Kinerja di database terpadu (satu kali, aman diulang).
 *   php alat/pisah-bauk.php
 * - Menjalankan database/pisah-bauk.sql (pindah tabel domain + salin tabel akun/peran/unit).
 * - Mendaftarkan modul `bauk` di core_modul dan memberi akses kepada akun yang berhak
 *   (peran/izin modul_keu, modul_jad, modul_aset, aset_kontrol, menu_hibah, atau bendera akses_*).
 * Pemindahan tabel dilewati bila bauk_pengguna sudah ada.
 */
if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/app.php';
require __DIR__ . '/../core/db.php';

$ada = static fn (string $t): bool => (int) val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$t], 0) > 0;

if (!$ada('kinerja_pengguna')) {
    exit("Tabel SIM Kinerja belum ada; jalankan alat/bangun-database.php dahulu.\n");
}

if ($ada('bauk_pengguna')) {
    echo "Tabel BAUK sudah ada (bauk_pengguna). Pemindahan tabel dilewati.\n";
} else {
    // Beberapa perintah SQL sekaligus: jalankan lewat klien mysql
    $cli = getenv('UIS_MYSQL_CLI') ?: (PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysql.exe' : 'mysql');
    $cmd = escapeshellarg($cli) . ' --default-character-set=utf8mb4 -h ' . escapeshellarg(UIS_DB_HOST) . ' -P ' . escapeshellarg(UIS_DB_PORT)
         . ' -u ' . escapeshellarg(UIS_DB_USER) . ' ' . escapeshellarg(UIS_DB_NAME);
    $proc = proc_open(
        $cmd,
        [0 => ['file', __DIR__ . '/../database/pisah-bauk.sql', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipa,
        null,
        array_merge(getenv(), ['MYSQL_PWD' => UIS_DB_PASS])
    );
    $err = stream_get_contents($pipa[2]);
    stream_get_contents($pipa[1]);
    if (proc_close($proc) !== 0) {
        exit("Pemisahan GAGAL:\n" . $err . "\n");
    }
    echo "Tabel dipindah & disalin.\n";
}

// Registri modul
if (!(int) val("SELECT COUNT(*) FROM core_modul WHERE kode = 'bauk'", [], 0)) {
    insert('core_modul', [
        'kode' => 'bauk', 'nama' => 'BAUK', 'singkatan' => 'BAUK',
        'deskripsi' => 'Layanan Biro Administrasi Umum dan Keuangan: Bidang Keuangan, Kepegawaian & BKD, Sarana dan Prasarana, Perencanaan dan Hibah',
        'kategori' => 'umum', 'ikon' => 'modul', 'warna' => '#102544', 'path' => 'bauk', 'status' => 'aktif', 'urut' => 3,
    ]);
    echo "Modul BAUK didaftarkan.\n";
}
$modulId = (int) val("SELECT id FROM core_modul WHERE kode = 'bauk'");
$kinerjaId = (int) val("SELECT id FROM core_modul WHERE kode = 'kinerja'");
$unit = (int) val("SELECT unit_pengelola_id FROM core_modul WHERE kode = 'kinerja'", [], 0);
if ($unit) {
    q("UPDATE core_modul SET unit_pengelola_id = ? WHERE kode = 'bauk'", [$unit]);
}

// Akses: akun SIM Kinerja yang berhak atas salah satu bidang BAUK
// Akses: akun SIM Kinerja yang berhak atas salah satu bidang BAUK.
// Hak efektif = izin peran ∪ bendera akses_* (+ aset_kontrol untuk CS), lalu dikoreksi pengecualian per pegawai
// (boleh = 1 menambah, boleh = 0 mencabut) — sama dengan aturan izin_pengguna() di SIM Kinerja.
$kodeBauk = ['modul_keu', 'modul_jad', 'modul_aset', 'aset_kontrol', 'menu_hibah'];
$bendera = ['akses_aset' => 'modul_aset', 'akses_jad' => 'modul_jad', 'akses_keu' => 'modul_keu'];
$jml = 0;
foreach (rows('SELECT bp.id AS akun, bp.peran_id, bp.akses_aset, bp.akses_jad, bp.akses_keu, pr.kode AS peran_kode, pr.nama AS peran_nama, ca.pengguna_id
                 FROM bauk_pengguna bp JOIN bauk_peran pr ON pr.id = bp.peran_id
                 JOIN core_akses_modul ca ON ca.akun_modul_id = bp.id AND ca.modul_id = ?
                WHERE bp.aktif = 1', [$kinerjaId]) as $a) {
    $ef = array_column(rows('SELECT izin FROM bauk_peran_izin WHERE peran_id = ?', [$a['peran_id']]), 'izin');
    foreach ($bendera as $kolom => $kode) {
        if ((int) $a[$kolom] === 1) {
            $ef[] = $kode;
        }
    }
    if ($a['peran_kode'] === 'cs') {
        $ef = array_diff($ef, ['modul_aset']);
        $ef[] = 'aset_kontrol';
    }
    foreach (rows('SELECT izin, boleh FROM bauk_pengguna_izin WHERE pengguna_id = ?', [$a['akun']]) as $o) {
        $ef = (int) $o['boleh'] === 1 ? array_merge($ef, [$o['izin']]) : array_diff($ef, [$o['izin']]);
    }
    if (!array_intersect($kodeBauk, $ef)) {
        continue;
    }
    $jml += q('INSERT IGNORE INTO core_akses_modul (pengguna_id, modul_id, akun_modul_id, peran_label, aktif) VALUES (?, ?, ?, ?, 1)',
              [$a['pengguna_id'], $modulId, $a['akun'], $a['peran_nama']])->rowCount();
}
echo "Akses BAUK diberikan kepada $jml akun.\n";

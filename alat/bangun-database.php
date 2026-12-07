<?php
/**
 * PEMBANGUN DATABASE TERPADU — Sistem Informasi Terintegrasi UIS
 *
 * Menyatukan database SIM Kinerja dan SIRKAT ke SATU database (`uis_terintegrasi`):
 *   1. Mengimpor dump SQL masing-masing sistem ke database sementara (uis_stg_*).
 *      Database sistem lama yang sedang berjalan TIDAK disentuh sama sekali.
 *   2. Memindahkan tabel ke database terpadu dengan awalan modul (kinerja_*, sirkat_*).
 *      RENAME TABLE lintas database mempertahankan data, indeks, dan foreign key.
 *   3. Membuat skema inti (core_*, int_*, view) dari database/skema-inti.sql.
 *   4. Mengisi master unit, identitas tunggal (SSO), registri modul, dan peta akses.
 *
 * Pemakaian (CLI):
 *   php alat/bangun-database.php --kinerja=<dump.sql> --sirkat=<dump.sql> [--ganti]
 *
 *   --ganti  hapus lalu bangun ulang database terpadu bila sudah ada (HATI-HATI: data hilang).
 */

if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}

require __DIR__ . '/../config/database.php';

$opsi = getopt('', ['kinerja:', 'sirkat:', 'ganti']);
$dumpKinerja = $opsi['kinerja'] ?? '';
$dumpSirkat  = $opsi['sirkat'] ?? '';
$ganti       = isset($opsi['ganti']);

foreach (['kinerja' => $dumpKinerja, 'sirkat' => $dumpSirkat] as $k => $f) {
    if (!is_file($f)) {
        exit("Berkas dump --$k tidak ditemukan: $f\n");
    }
}

$target = UIS_DB_NAME;
$stg = ['kinerja' => 'uis_stg_kinerja', 'sirkat' => 'uis_stg_sirkat'];

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8mb4', UIS_DB_HOST, UIS_DB_PORT),
    UIS_DB_USER,
    UIS_DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
     PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
);

function langkah(string $teks): void
{
    echo "\n» $teks\n";
}

function jalankan_berkas(PDO $pdo, string $berkas): void
{
    $st = $pdo->query(file_get_contents($berkas));
    do {
        // habiskan semua hasil multi-statement agar galat di tengah tetap terlempar
    } while ($st->nextRowset());
    $st->closeCursor();
}

/** Dump besar diimpor lewat klien mysql (aman untuk paket besar & sintaks phpMyAdmin). */
function impor_dump(string $db, string $berkas, string $cli): void
{
    $cmd = escapeshellarg($cli) . ' --default-character-set=utf8mb4 -h ' . escapeshellarg(UIS_DB_HOST)
         . ' -P ' . escapeshellarg(UIS_DB_PORT) . ' -u ' . escapeshellarg(UIS_DB_USER) . ' ' . escapeshellarg($db);
    $env = array_merge(getenv(), ['MYSQL_PWD' => UIS_DB_PASS]);
    $proc = proc_open($cmd, [0 => ['file', $berkas, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipa, null, $env);
    $err = stream_get_contents($pipa[2]);
    stream_get_contents($pipa[1]);
    if (proc_close($proc) !== 0) {
        exit("Gagal mengimpor $berkas:\n$err\n");
    }
}

$mysqlCli = getenv('UIS_MYSQL_CLI') ?: (PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysql.exe' : 'mysql');

// ---------------------------------------------------------------------
langkah('Memeriksa database tujuan `' . $target . '`');
$ada = (bool) $pdo->query("SHOW DATABASES LIKE " . $pdo->quote($target))->fetch();
if ($ada && !$ganti) {
    exit("Database `$target` sudah ada. Pakai --ganti untuk membangun ulang (data di dalamnya akan hilang).\n");
}
if ($ada) {
    $pdo->exec("DROP DATABASE `$target`");
    echo "  database lama dihapus (--ganti)\n";
}
$pdo->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

// ---------------------------------------------------------------------
foreach (['kinerja' => $dumpKinerja, 'sirkat' => $dumpSirkat] as $modul => $dump) {
    langkah("Mengimpor dump $modul ke database sementara {$stg[$modul]}");
    $pdo->exec("DROP DATABASE IF EXISTS `{$stg[$modul]}`");
    $pdo->exec("CREATE DATABASE `{$stg[$modul]}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    impor_dump($stg[$modul], $dump, $mysqlCli);

    $tabel = $pdo->query("SELECT table_name AS t FROM information_schema.tables
                           WHERE table_schema = " . $pdo->quote($stg[$modul]) . " AND table_type = 'BASE TABLE'")
                 ->fetchAll(PDO::FETCH_COLUMN);
    // Nama constraint FK berlaku per database; beri awalan modul agar tidak bentrok
    // (mis. fk_pengguna_unit ada di kedua sistem).
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $fk = $pdo->query("SELECT rc.CONSTRAINT_NAME AS nama, rc.TABLE_NAME AS tabel, rc.REFERENCED_TABLE_NAME AS rujukan,
                              rc.UPDATE_RULE AS upd, rc.DELETE_RULE AS del,
                              GROUP_CONCAT(CONCAT('`', k.COLUMN_NAME, '`') ORDER BY k.ORDINAL_POSITION) AS kolom,
                              GROUP_CONCAT(CONCAT('`', k.REFERENCED_COLUMN_NAME, '`') ORDER BY k.ORDINAL_POSITION) AS kolom_rujukan
                         FROM information_schema.REFERENTIAL_CONSTRAINTS rc
                         JOIN information_schema.KEY_COLUMN_USAGE k
                           ON k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
                          AND k.TABLE_NAME = rc.TABLE_NAME
                        WHERE rc.CONSTRAINT_SCHEMA = " . $pdo->quote($stg[$modul]) . "
                        GROUP BY rc.CONSTRAINT_NAME, rc.TABLE_NAME, rc.REFERENCED_TABLE_NAME, rc.UPDATE_RULE, rc.DELETE_RULE")->fetchAll();
    foreach ($fk as $f) {
        $t = "`{$stg[$modul]}`.`{$f['tabel']}`";
        $pdo->exec("ALTER TABLE $t DROP FOREIGN KEY `{$f['nama']}`");
        $pdo->exec("ALTER TABLE $t ADD CONSTRAINT `{$modul}_{$f['nama']}` FOREIGN KEY ({$f['kolom']})
                    REFERENCES `{$stg[$modul]}`.`{$f['rujukan']}` ({$f['kolom_rujukan']})
                    ON DELETE {$f['del']} ON UPDATE {$f['upd']}");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $pasangan = array_map(static fn ($t) => "`{$stg[$modul]}`.`$t` TO `$target`.`{$modul}_$t`", $tabel);
    $pdo->exec('RENAME TABLE ' . implode(', ', $pasangan));
    $pdo->exec("DROP DATABASE `{$stg[$modul]}`");
    echo '  ' . count($tabel) . " tabel dipindah dengan awalan {$modul}_\n";
}

$pdo->exec("USE `$target`");

// ---------------------------------------------------------------------
langkah('Membuat skema inti & integrasi');
jalankan_berkas($pdo, __DIR__ . '/../database/skema-inti.sql');

$q = static function (string $sql, array $p = []) use ($pdo): PDOStatement {
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st;
};
$tambah = static function (string $tabel, array $d) use ($pdo): int {
    $kol = array_keys($d);
    $pdo->prepare("INSERT INTO `$tabel` (`" . implode('`,`', $kol) . "`) VALUES (" . rtrim(str_repeat('?,', count($kol)), ',') . ')')
        ->execute(array_values($d));
    return (int) $pdo->lastInsertId();
};

// ---------------------------------------------------------------------
langkah('Membangun master unit (core_unit)');

$kodeTerpakai = [];
$kodeUnik = static function (string $kode) use (&$kodeTerpakai): string {
    $kode = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', $kode)) ?: 'UNIT';
    $dasar = $kode;
    $i = 2;
    while (isset($kodeTerpakai[$kode])) {
        $kode = $dasar . $i++;
    }
    $kodeTerpakai[$kode] = true;
    return $kode;
};
$singkat = static function (string $nama): string {
    $kata = array_values(array_filter(preg_split('/[\s,&()\/.-]+/u', $nama), static function ($w) {
        return $w !== '' && !in_array(mb_strtolower($w), ['bidang', 'dan', 'program', 'studi', 'kepada', 'di', 'operator', 'pusat'], true);
    }));
    if (count($kata) === 1) {
        return mb_strtoupper(mb_substr($kata[0], 0, 3));
    }
    $s = '';
    foreach (array_slice($kata, 0, 4) as $w) {
        $s .= preg_match('/^[A-Z0-9]{2,}$/', $w) ? $w : mb_strtoupper(mb_substr($w, 0, 1));
    }
    return $s;
};

$uisId = $tambah('core_unit', ['kode' => $kodeUnik('UIS'), 'nama' => 'Universitas Ibnu Sina', 'singkatan' => 'UIS', 'jenis' => 'universitas']);

// Tingkat 1: biro / lembaga / fakultas / rektorat — dari kolom `induk` SIRKAT
$indukKe = [];
$urut = 0;
foreach ($q("SELECT DISTINCT induk FROM sirkat_unit WHERE induk IS NOT NULL AND induk <> '' ORDER BY induk")->fetchAll(PDO::FETCH_COLUMN) as $induk) {
    if (stripos($induk, 'Rektorat') === 0) {
        $nama = 'Rektorat';
        $abbr = 'REKTORAT';
        $jenis = 'pimpinan';
    } else {
        preg_match('/\(([^)]+)\)\s*$/', $induk, $m);
        $abbr = $m[1] ?? $singkat($induk);
        $nama = trim(preg_replace('/\s*\([^)]+\)\s*$/', '', $induk));
        $jenis = stripos($nama, 'Fakultas') === 0 ? 'fakultas' : (stripos($nama, 'Lembaga') === 0 ? 'lembaga' : 'biro');
    }
    $indukKe[$induk] = [
        'id'   => $tambah('core_unit', ['induk_id' => $uisId, 'kode' => $kodeUnik($abbr), 'nama' => $nama,
                                        'singkatan' => $abbr === 'REKTORAT' ? '' : $abbr, 'jenis' => $jenis, 'urut' => ++$urut]),
        'abbr' => $abbr,
    ];
}

// Tingkat 2: unit SIRKAT -> unit inti (unit "Ka. X", "Dekan X", "Rektor" = unit induknya sendiri)
$petaSirkat = [];
foreach ($q('SELECT id, nama, jenis, induk FROM sirkat_unit ORDER BY id')->fetchAll() as $u) {
    $induk = $indukKe[$u['induk']] ?? null;
    $nama = trim($u['nama']);
    if ($induk && (preg_match('/^(Ka\.|Dekan)\s/i', $nama) || $nama === 'Rektor')) {
        $petaSirkat[(int) $u['id']] = $induk['id'];
        continue;
    }
    $jenis = 'unit';
    if (preg_match('/^Kabid\s+(.+)$/i', $nama, $m)) {
        $nama = 'Bidang ' . $m[1];
        $jenis = 'bidang';
    } elseif (preg_match('/^Ketua Program Studi\s+(.+)$/i', $nama, $m)) {
        $nama = 'Program Studi ' . $m[1];
        $jenis = 'prodi';
    } elseif (preg_match('/^Kepala\s+(.+)$/i', $nama, $m)) {
        $nama = $m[1];
        $jenis = preg_match('/Laboratorium|Perpustakaan/i', $nama) ? 'upt' : 'unit';
    } elseif (preg_match('/^Wakil (Rektor|Dekan)/i', $nama)) {
        $jenis = 'pimpinan';
    }
    if ($induk) {
        $nama = trim(preg_replace('/\s*\(' . preg_quote($induk['abbr'], '/') . '\)\s*$/', '', $nama));
    }
    $kode = ($induk ? $induk['abbr'] . '-' : '') . $singkat(preg_replace('/^(Bidang|Program Studi)\s+/i', '', $nama));
    $petaSirkat[(int) $u['id']] = $tambah('core_unit', [
        'induk_id' => $induk['id'] ?? $uisId, 'kode' => $kodeUnik($kode), 'nama' => $nama,
        'jenis' => $jenis, 'aktif' => 1, 'urut' => (int) $u['id'],
    ]);
}
foreach ($petaSirkat as $idModul => $idInti) {
    $tambah('int_peta_unit', ['modul_kode' => 'sirkat', 'unit_modul_id' => $idModul, 'core_unit_id' => $idInti]);
}

// Unit SIM Kinerja (struktur BAUK) -> unit inti, dicocokkan ke unit SIRKAT yang setara
$cocokKinerja = [
    'BAUK'     => 'Ka. BAUK',
    'BAUK-KPG' => 'Kabid Kepegawaian & Operator BKD (BAUK)',
    'BAUK-KEU' => 'Kabid Keuangan (BAUK)',
    'BAUK-REN' => 'Kabid Perencanaan dan Pengembangan (BAUK)',
    'BAUK-SAR' => 'Kabid Sarana dan Prasarana (BAUK)',
    'BAUK-TU'  => 'Kepala Tata Usaha Universitas',
];
$petaKinerja = [];
foreach ($q('SELECT id, kode, nama FROM kinerja_unit')->fetchAll() as $u) {
    $namaSirkat = $cocokKinerja[$u['kode']] ?? null;
    $idSirkat = $namaSirkat ? (int) $q('SELECT id FROM sirkat_unit WHERE nama = ?', [$namaSirkat])->fetchColumn() : 0;
    $idInti = $petaSirkat[$idSirkat] ?? null;
    if (!$idInti) {
        $idInti = $tambah('core_unit', ['induk_id' => $uisId, 'kode' => $kodeUnik($u['kode']), 'nama' => $u['nama'], 'jenis' => 'unit']);
    }
    $petaKinerja[(int) $u['id']] = $idInti;
    $tambah('int_peta_unit', ['modul_kode' => 'kinerja', 'unit_modul_id' => (int) $u['id'], 'core_unit_id' => $idInti]);
}
echo '  ' . $q('SELECT COUNT(*) FROM core_unit')->fetchColumn() . ' unit inti, '
   . count($petaSirkat) . ' unit SIRKAT & ' . count($petaKinerja) . " unit SIM Kinerja terpetakan\n";

// ---------------------------------------------------------------------
langkah('Mendaftarkan modul (core_modul)');
$modul = [
    ['kinerja', 'SIM Kinerja', 'SIMKIN', 'Catatan harian, evaluasi kinerja pegawai, keuangan, kepegawaian, sarana-prasarana, dan administrasi surat BAUK', 'sdm', 'kinerja', '#0b8a5f', 'kinerja', 'aktif', 1],
    ['sirkat', 'SIRKAT', 'SIRKAT', 'Sistem Informasi Rencana Kerja Anggaran Tahunan: RKAT, RAB, komite anggaran, dan monev', 'perencanaan', 'anggaran', '#0b4ea2', 'sirkat', 'aktif', 2],
];
$idModul = [];
foreach ($modul as [$kode, $nama, $sing, $desk, $kat, $ikon, $warna, $path, $status, $urutM]) {
    $idModul[$kode] = $tambah('core_modul', ['kode' => $kode, 'nama' => $nama, 'singkatan' => $sing, 'deskripsi' => $desk,
        'kategori' => $kat, 'ikon' => $ikon, 'warna' => $warna, 'path' => $path, 'status' => $status, 'urut' => $urutM]);
}
$q("UPDATE core_modul SET unit_pengelola_id = ? WHERE kode = 'kinerja'", [$petaKinerja[1] ?? null]);
$q("UPDATE core_modul SET unit_pengelola_id = (SELECT id FROM core_unit WHERE kode = 'LPMI') WHERE kode = 'sirkat'");

// ---------------------------------------------------------------------
langkah('Menyatukan akun pengguna (core_pengguna) & peta akses modul');

$usernameTerpakai = [];
$bersihNama = static function (string $nama): string {
    $nama = preg_replace('/^(dr|drs|dra|ir|prof|h|hj)\.?\s+/i', '', trim($nama));
    $nama = preg_replace('/,.*$/', '', $nama);
    $kata = array_slice(preg_split('/\s+/', strtolower(preg_replace('/[^a-z\s]/i', '', $nama))), 0, 2);
    return implode('.', array_filter($kata)) ?: 'pengguna';
};
$usernameUnik = static function (string $u) use (&$usernameTerpakai): string {
    $dasar = $u;
    $i = 2;
    while (isset($usernameTerpakai[mb_strtolower($u)])) {
        $u = $dasar . $i++;
    }
    $usernameTerpakai[mb_strtolower($u)] = true;
    return $u;
};

$kinerja = $q('SELECT p.*, pr.nama AS peran_nama, pr.kode AS peran_kode FROM kinerja_pengguna p
                 JOIN kinerja_peran pr ON pr.id = p.peran_id ORDER BY p.id')->fetchAll();
$jumlahNama = array_count_values(array_map(static fn ($r) => mb_strtolower($r['username']), $kinerja));

$coreDari = [];          // 'kinerja:ID' | 'sirkat:ID' => core id
$coreDariUsername = [];  // username kecil => core id (untuk penggabungan lintas modul)
$laporanUsername = [];

foreach ($kinerja as $r) {
    $username = $r['username'];
    if ($jumlahNama[mb_strtolower($username)] > 1) {
        $baru = $usernameUnik($bersihNama($r['nama']));
        $laporanUsername[] = [$r['nama'], $username, $baru];
        $username = $baru;
    } else {
        $username = $usernameUnik($username);
    }
    $idCore = $tambah('core_pengguna', [
        'username' => $username, 'password_hash' => $r['password_hash'], 'nama' => $r['nama'], 'nip' => $r['nip'],
        'jabatan' => $r['jabatan'], 'email' => $r['email'], 'foto' => $r['foto'], 'unit_id' => $petaKinerja[(int) $r['unit_id']] ?? null,
        'jenis' => 'tendik', 'superadmin' => $r['username'] === 'admin' ? 1 : 0, 'aktif' => $r['aktif'],
        'sandi_bawaan' => $r['sandi_bawaan'], 'login_terakhir' => $r['login_terakhir'], 'asal_data' => 'kinerja:' . $r['id'],
    ]);
    $coreDari['kinerja:' . $r['id']] = $idCore;
    $coreDariUsername[mb_strtolower($r['username'])] = $coreDariUsername[mb_strtolower($r['username'])] ?? $idCore;
    $tambah('core_akses_modul', ['pengguna_id' => $idCore, 'modul_id' => $idModul['kinerja'], 'akun_modul_id' => $r['id'],
        'peran_label' => $r['peran_nama'], 'aktif' => $r['aktif']]);
}

$labelSirkat = ['admin' => 'Administrator', 'unit' => 'Operator Unit Perencana', 'pejabat' => 'Pejabat Penanggung Jawab', 'pimpinan' => 'Pimpinan Universitas'];
$digabung = 0;
foreach ($q('SELECT * FROM sirkat_pengguna ORDER BY id')->fetchAll() as $r) {
    $kunci = mb_strtolower($r['username']);
    if (isset($coreDariUsername[$kunci]) && $jumlahNama[$kunci] === 1) {
        // Username sama persis di kedua sistem -> satu orang, satu akun SSO
        $idCore = $coreDariUsername[$kunci];
        $q("UPDATE core_pengguna SET asal_data = CONCAT(asal_data, ',sirkat:', ?) WHERE id = ?", [$r['id'], $idCore]);
        $digabung++;
    } else {
        $idCore = $tambah('core_pengguna', [
            'username' => $usernameUnik($r['username']), 'password_hash' => $r['password_hash'], 'nama' => $r['nama'],
            'jabatan' => (string) $r['jabatan'], 'email' => (string) $r['email'], 'unit_id' => $petaSirkat[(int) $r['unit_id']] ?? null,
            'jenis' => $r['role'] === 'admin' && $r['username'] === 'admin' ? 'tendik' : 'akun_unit',
            'superadmin' => 0, 'aktif' => $r['aktif'], 'sandi_bawaan' => $r['sandi_bawaan'],
            'login_terakhir' => $r['login_terakhir'], 'asal_data' => 'sirkat:' . $r['id'],
        ]);
    }
    $coreDari['sirkat:' . $r['id']] = $idCore;
    $tambah('core_akses_modul', ['pengguna_id' => $idCore, 'modul_id' => $idModul['sirkat'], 'akun_modul_id' => $r['id'],
        'peran_label' => $labelSirkat[$r['role']] ?? $r['role'], 'aktif' => $r['aktif']]);
}
echo '  ' . $q('SELECT COUNT(*) FROM core_pengguna')->fetchColumn() . " akun SSO ($digabung akun digabung lintas modul)\n";
if ($laporanUsername) {
    echo "  Username ganda di SIM Kinerja diberi username SSO baru (sandi tetap sama):\n";
    foreach ($laporanUsername as [$nama, $lama, $baru]) {
        echo "    - $nama : \"$lama\" -> \"$baru\"\n";
    }
}

// ---------------------------------------------------------------------
langkah('Data awal portal');
$tambah('core_pengumuman', [
    'judul' => 'Selamat datang di Sistem Informasi Terintegrasi UIS',
    'isi' => 'Satu akun untuk semua layanan. Pilih modul pada Daftar Modul untuk mulai bekerja. '
           . 'Modul bertanda "Dalam Pengembangan" akan dibuka bertahap.',
    'tingkat' => 'info', 'mulai' => date('Y-m-d'),
]);
foreach (['nama_sistem' => 'Sistem Informasi Terintegrasi', 'institusi' => 'Universitas Ibnu Sina', 'versi_skema' => '1'] as $k => $v) {
    $tambah('core_pengaturan', ['kunci' => $k, 'nilai' => $v]);
}

langkah('Memisahkan modul BAUK dari SIM Kinerja');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/pisah-bauk.php'));

langkah('Memasang tabel modul PMB');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/pasang-pmb.php'));
langkah('Menerapkan perbaikan hasil audit & data induk periode');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/perbaikan-audit-202612.php'));

langkah('Selesai. Database `' . $target . '` siap dipakai.');

<?php
/**
 * CADANGAN DATABASE TERPADU (uis_terintegrasi) — satu berkas .sql per hari, rotasi otomatis.
 *
 *   php alat/cadangan-db.php              buat cadangan + hapus yang lebih lama dari 14 hari (bawaan)
 *   php alat/cadangan-db.php --simpan=30  simpan 30 hari
 *   php alat/cadangan-db.php --pulihkan=cadangan/uis_terintegrasi-20261114-020000.sql   (memulihkan; MENIMPA data!)
 *
 * Jadwalkan harian (Windows Task Scheduler, contoh pukul 02.00):
 *   schtasks /Create /SC DAILY /ST 02:00 /TN "Cadangan SITI UIS" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\SistemTerintegrasiUIS\alat\cadangan-db.php"
 *
 * Berkas disimpan di folder cadangan/ (ditolak dari akses web). Salin juga ke penyimpanan lain secara berkala.
 */

if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}
require __DIR__ . '/../config/database.php';

$opsi = getopt('', ['simpan::', 'pulihkan:']);
$folder = __DIR__ . '/../cadangan';
if (!is_dir($folder) && !mkdir($folder, 0775, true)) {
    exit("Tidak dapat membuat folder cadangan.\n");
}
if (!is_file($folder . '/.htaccess')) {
    file_put_contents($folder . '/.htaccess', "Require all denied\n");
}

$biner = static function (string $nama): string {
    $xampp = 'C:/xampp/mysql/bin/' . $nama . '.exe';
    return PHP_OS_FAMILY === 'Windows' && is_file($xampp) ? $xampp : $nama;
};
$env = array_merge(getenv(), ['MYSQL_PWD' => UIS_DB_PASS]);
$auth = ' -h ' . escapeshellarg(UIS_DB_HOST) . ' -P ' . escapeshellarg(UIS_DB_PORT) . ' -u ' . escapeshellarg(UIS_DB_USER);

if (isset($opsi['pulihkan'])) {
    $berkas = $opsi['pulihkan'];
    if (!is_file($berkas)) {
        exit("Berkas tidak ditemukan: $berkas\n");
    }
    $proc = proc_open(escapeshellarg($biner('mysql')) . $auth . ' ' . escapeshellarg(UIS_DB_NAME), [0 => ['file', $berkas, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $p, null, $env);
    $err = stream_get_contents($p[2]);
    exit(proc_close($proc) === 0 ? "Pemulihan selesai dari $berkas\n" : "Pemulihan GAGAL:\n$err\n");
}

$tujuan = $folder . '/' . UIS_DB_NAME . '-' . date('Ymd-His') . '.sql';
$cmd = escapeshellarg($biner('mysqldump')) . $auth . ' --single-transaction --routines --default-character-set=utf8mb4 ' . escapeshellarg(UIS_DB_NAME);
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $tujuan, 'w'], 2 => ['pipe', 'w']], $p, null, $env);
fclose($p[0]);
$err = stream_get_contents($p[2]);
if (proc_close($proc) !== 0 || !is_file($tujuan) || filesize($tujuan) < 1024) {
    @unlink($tujuan);
    exit("Cadangan GAGAL:\n$err\n");
}
echo 'Cadangan dibuat: ' . basename($tujuan) . ' (' . number_format(filesize($tujuan) / 1048576, 2, ',', '.') . " MB)\n";

$hari = isset($opsi['simpan']) && (int) $opsi['simpan'] > 0 ? (int) $opsi['simpan'] : 14;
$hapus = 0;
foreach (glob($folder . '/' . UIS_DB_NAME . '-*.sql') ?: [] as $f) {
    if (filemtime($f) < time() - $hari * 86400 && $f !== $tujuan) {
        unlink($f);
        $hapus++;
    }
}
echo "Cadangan lebih dari $hari hari dihapus: $hapus\n";

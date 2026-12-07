<?php
/**
 * Membuat / memperbarui akun UJI (khusus lingkungan pengembangan).
 * Akun: uji.admin — superadmin portal + admin di SIM Kinerja & SIRKAT.
 * Sandi acak ditulis ke database/.akun-uji.txt (tidak dapat diakses dari web).
 *
 *   php alat/akun-uji.php          buat / setel ulang
 *   php alat/akun-uji.php --hapus  hapus akun uji dari semua tabel
 */

if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/app.php';
require __DIR__ . '/../core/db.php';

const USERNAME_UJI = 'uji.admin';
$berkas = __DIR__ . '/../database/.akun-uji.txt';

if (in_array('--hapus', $argv, true)) {
    q('DELETE FROM core_pengguna WHERE username = ?', [USERNAME_UJI]);
    q('DELETE FROM kinerja_pengguna WHERE username = ?', [USERNAME_UJI]);
    q('DELETE FROM sirkat_pengguna WHERE username = ?', [USERNAME_UJI]);
    q('DELETE FROM bauk_pengguna WHERE username = ?', [USERNAME_UJI]);
    @unlink($berkas);
    exit("Akun uji dihapus.\n");
}

$sandi = 'Uji-' . bin2hex(random_bytes(6)) . '9';
$hash = password_hash($sandi, PASSWORD_DEFAULT);

$idKin = (int) val('SELECT id FROM kinerja_pengguna WHERE username = ?', [USERNAME_UJI], 0)
    ?: insert('kinerja_pengguna', ['username' => USERNAME_UJI, 'password_hash' => $hash, 'nama' => 'Akun Uji Sistem',
        'jabatan' => 'Pengujian', 'peran_id' => (int) val("SELECT id FROM kinerja_peran WHERE kode = 'admin'"), 'sandi_bawaan' => 0,
        'unit_id' => (int) val("SELECT id FROM kinerja_unit WHERE kode = 'BAUK-KEU'") ?: null]);
$idBauk = (int) val('SELECT id FROM bauk_pengguna WHERE username = ?', [USERNAME_UJI], 0)
    ?: insert('bauk_pengguna', ['username' => USERNAME_UJI, 'password_hash' => $hash, 'nama' => 'Akun Uji Sistem', 'jabatan' => 'Pengujian', 'sandi_bawaan' => 0,
        'peran_id' => (int) val("SELECT id FROM bauk_peran WHERE kode = 'admin'"), 'unit_id' => (int) val("SELECT id FROM bauk_unit WHERE kode = 'BAUK-KEU'") ?: null]);
$idRkat = (int) val('SELECT id FROM sirkat_pengguna WHERE username = ?', [USERNAME_UJI], 0)
    ?: insert('sirkat_pengguna', ['username' => USERNAME_UJI, 'password_hash' => $hash, 'nama' => 'Akun Uji Sistem', 'role' => 'admin']);

$idCore = (int) val('SELECT id FROM core_pengguna WHERE username = ?', [USERNAME_UJI], 0);
if ($idCore) {
    update('core_pengguna', ['password_hash' => $hash, 'aktif' => 1], 'id = ?', [$idCore]);
} else {
    $idCore = insert('core_pengguna', ['username' => USERNAME_UJI, 'password_hash' => $hash, 'nama' => 'Akun Uji Sistem',
        'jabatan' => 'Pengujian', 'jenis' => 'lainnya', 'superadmin' => 1, 'asal_data' => 'uji']);
}
foreach (['kinerja' => $idKin, 'sirkat' => $idRkat, 'bauk' => $idBauk] as $kode => $akun) {
    q('INSERT INTO core_akses_modul (pengguna_id, modul_id, akun_modul_id, peran_label)
       SELECT ?, id, ?, ? FROM core_modul WHERE kode = ?
       ON DUPLICATE KEY UPDATE akun_modul_id = VALUES(akun_modul_id), aktif = 1', [$idCore, $akun, 'Administrator (uji)', $kode]);
}

file_put_contents($berkas, "username=" . USERNAME_UJI . "\nsandi=$sandi\n");
echo "Akun uji siap. Kredensial ditulis ke database/.akun-uji.txt\n";

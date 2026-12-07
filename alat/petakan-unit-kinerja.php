<?php
/**
 * Sambungkan unit SIM Kinerja ke unit inti (int_peta_unit) berdasarkan KODE unit, agar program RKAT
 * (SIRKAT) tiap unit terbaca di SIM Kinerja. Hanya menambah baris yang belum ada; aman diulang.
 * Jalankan: php alat/petakan-unit-kinerja.php
 */
if (PHP_SAPI !== 'cli') {
    exit('Hanya dari baris perintah.');
}
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../core/db.php';

$tambah = 0;
$tanpa = [];
foreach (rows("SELECT u.id, u.kode, u.nama FROM kinerja_unit u
                WHERE NOT EXISTS (SELECT 1 FROM int_peta_unit p WHERE p.modul_kode = 'kinerja' AND p.unit_modul_id = u.id)
                ORDER BY u.id") as $u) {
    $inti = (int) val('SELECT id FROM core_unit WHERE kode = ?', [$u['kode']]);
    if (!$inti) {
        $tanpa[] = $u['kode'] . ' ' . $u['nama'];
        continue;
    }
    insert('int_peta_unit', ['modul_kode' => 'kinerja', 'unit_modul_id' => (int) $u['id'], 'core_unit_id' => $inti]);
    $tambah++;
}
echo "Unit disambungkan: $tambah\n";
if ($tanpa) {
    echo "Belum punya padanan: " . implode('; ', $tanpa) . "\n";
}

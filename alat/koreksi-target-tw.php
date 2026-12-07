<?php
/**
 * KOREKSI TARGET TRIWULAN PROGRAM RKAT
 *
 * Sebagian program menyimpan angka 1/0 pada kolom TW1–TW4, padahal indikator keluarannya menulis jumlah
 * sebenarnya ("Target TW1–TW4: 10 / 10 / 10 / 10; tahunan 40"). Capaian monev dihitung dari kolom TW,
 * sehingga angka 1 membuat capaian jauh lebih tinggi daripada seharusnya.
 *
 * Angka TW tidak boleh disalin tanpa melihat cara akumulasinya: "25 / 50 / 75 / 100; tahunan 100" adalah posisi akhir
 * (Kumulatif), bukan dijumlahkan (jumlahnya 250). Cara akumulasi ditentukan dari angka "tahunan" pada indikator;
 * program yang angka tahunannya tidak cocok dengan keduanya tidak disentuh.
 *
 * Target adalah data resmi dokumen RKAT, karena itu TIDAK diubah otomatis. Jalankan setelah disetujui LPMI/unit:
 *   php alat/koreksi-target-tw.php                      hanya menampilkan daftar (tidak mengubah apa pun)
 *   php alat/koreksi-target-tw.php --terapkan           menerapkan daftar tersebut (nilai lama dicadangkan)
 *   php alat/koreksi-target-tw.php --batalkan=BERKAS    mengembalikan nilai lama dari berkas cadangan
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$akar = dirname(__DIR__);
require $akar . '/config/database.php';
require $akar . '/core/db.php';
require $akar . '/core/telusur.php';

const CARA_TULIS = ['jumlah' => 'Jumlah (akumulasi TW)', 'kumulatif' => 'Kumulatif (posisi akhir)'];

$opsi = getopt('', ['terapkan', 'batalkan:']);

if (isset($opsi['batalkan'])) {
    $isi = is_file($opsi['batalkan']) ? json_decode((string) file_get_contents($opsi['batalkan']), true) : null;
    if (!is_array($isi) || !$isi) {
        fwrite(STDERR, "Berkas cadangan tidak terbaca: {$opsi['batalkan']}\n");
        exit(1);
    }
    db()->beginTransaction();
    foreach ($isi as $r) {
        q('UPDATE sirkat_rkat_program SET tw1 = ?, tw2 = ?, tw3 = ?, tw4 = ?, cara_akumulasi = COALESCE(?, cara_akumulasi) WHERE id = ?',
            [$r['tw1'], $r['tw2'], $r['tw3'], $r['tw4'], $r['cara_akumulasi'] ?? null, $r['id']]);
    }
    db()->commit();
    echo count($isi), " program dikembalikan ke nilai sebelumnya.\n";
    exit;
}

$ubah = ['salin' => [], 'salin_cara' => [], 'cara' => []];
$manual = [];
foreach (rows('SELECT rp.id, rp.urut, rp.kode_renop, rp.indikator_keluaran, rp.cara_akumulasi, rp.tw1, rp.tw2, rp.tw3, rp.tw4, su.nama AS unit
                 FROM sirkat_rkat_program rp JOIN sirkat_rkat r ON r.id = rp.rkat_id JOIN sirkat_unit su ON su.id = r.unit_id
                ORDER BY su.nama, rp.urut') as $p) {
    $beda = tls_target_beda($p);
    if (!$beda && !tls_cara_keliru($p)) {
        continue;
    }
    $teks = tls_target_teks($p['indikator_keluaran']);
    $cara = tls_cara_menurut_teks($teks, tls_target_tahunan_teks($p['indikator_keluaran']));
    if ($cara === null) {
        $manual[] = $p;
        continue;
    }
    $p['baru'] = $beda ? $teks : [$p['tw1'], $p['tw2'], $p['tw3'], $p['tw4']];
    $p['cara_baru'] = $cara === 'bebas' ? $p['cara_akumulasi'] : CARA_TULIS[$cara];
    $gantiCara = tls_cara_keliru($p);
    $ubah[!$gantiCara ? 'salin' : ($beda ? 'salin_cara' : 'cara')][] = $p;
}

$angka = static fn(array $nilai): string => implode('/', array_map(static fn($v) => tls_angka((float) $v), $nilai));
$baris = static function (array $p) use ($angka): void {
    $lama = [$p['tw1'], $p['tw2'], $p['tw3'], $p['tw4']];
    printf("%-44s #%-3d %-18s %s -> %s%s\n", mb_strimwidth($p['unit'], 0, 44, '…'), $p['urut'], $p['kode_renop'], $angka($lama), $angka($p['baru']),
        $p['cara_baru'] === $p['cara_akumulasi'] ? '' : '   [akumulasi: ' . strtok($p['cara_akumulasi'], ' ') . ' -> ' . strtok($p['cara_baru'], ' ') . ']');
};
foreach (['salin' => 'A. Angka TW disalin dari indikator, cara akumulasi tetap',
          'salin_cara' => 'B. Angka TW disalin DAN cara akumulasi diganti',
          'cara' => 'C. Angka TW sudah sama, hanya cara akumulasi yang diganti'] as $k => $judul) {
    echo "\n== $judul (", count($ubah[$k]), " program) ==\n";
    array_map($baris, $ubah[$k]);
}
if ($manual) {
    echo "\n== Diperiksa manual, tidak disentuh alat ini (", count($manual), " program) ==\n";
    foreach ($manual as $p) {
        echo $p['unit'], ' #', $p['urut'], ' ', $p['kode_renop'], "\n";
    }
}
$semua = array_merge(...array_values($ubah));
echo "\n", count($semua), ' program pada ', count(array_unique(array_column($semua, 'unit'))), " unit perlu dikoreksi.\n";

if (!isset($opsi['terapkan'])) {
    echo "Belum ada yang diubah. Tambahkan --terapkan setelah daftar di atas dikonfirmasi unit/LPMI.\n";
    exit;
}
if (!$semua) {
    exit;
}
$folder = $akar . '/cadangan';
if (!is_dir($folder)) {
    mkdir($folder, 0700, true);
}
$berkas = $folder . '/target-tw-sebelum-' . date('Ymd-His') . '.json';
$lama = array_map(static fn($p) => ['id' => (int) $p['id'], 'tw1' => $p['tw1'], 'tw2' => $p['tw2'], 'tw3' => $p['tw3'], 'tw4' => $p['tw4'],
    'cara_akumulasi' => $p['cara_akumulasi']], $semua);
if (file_put_contents($berkas, json_encode($lama, JSON_PRETTY_PRINT)) === false) {
    fwrite(STDERR, "Cadangan gagal ditulis; tidak ada yang diubah.\n");
    exit(1);
}
db()->beginTransaction();
foreach ($semua as $p) {
    q('UPDATE sirkat_rkat_program SET tw1 = ?, tw2 = ?, tw3 = ?, tw4 = ?, cara_akumulasi = ? WHERE id = ?', [...$p['baru'], $p['cara_baru'], (int) $p['id']]);
}
db()->commit();
echo count($semua), " program diperbarui. Cadangan nilai lama: $berkas\n";
echo "Batalkan dengan: php alat/koreksi-target-tw.php --batalkan=\"$berkas\"\n";

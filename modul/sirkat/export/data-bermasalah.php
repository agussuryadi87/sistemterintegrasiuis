<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/xlsx.php';

mulai_sesi();
wajib_masuk();
wajib_bisa('lihat_rkat');

$periode = periode_aktif();
if (!$periode) {
    exit('Belum ada periode anggaran aktif.');
}

$semua = can('lihat_semua_unit');
$batas = $semua ? '' : ' AND r.unit_id = ' . (int) unit_id();
$dasar = 'FROM sirkat_rkat r
          JOIN sirkat_unit u ON u.id = r.unit_id
          JOIN sirkat_rkat_program p ON p.rkat_id = r.id
          WHERE r.periode_id = ?' . $batas;
$par = [(int) $periode['id']];
$kodeProgram = "CONCAT(p.kode_renop, '-', p.urut)";

$jenis = [
    'harga' => 'Harga satuan Rp 0',
    'tanpa_item' => 'Program tanpa item biaya',
    'tanpa_tanggal' => 'Program tanpa tanggal pelaksanaan',
    'tanpa_target' => 'Program tanpa target triwulan',
    'tanpa_tw' => 'Item tanpa triwulan penarikan',
    'kembar' => 'Uraian item kembar dalam satu program',
    'renop' => 'Kode Renop tidak ada di daftar indikator',
    'keluaran' => 'Program tanpa indikator keluaran',
];

$rincian = [];
$tambah = static function (string $kunci, array $baris) use (&$rincian): void {
    foreach ($baris as $b) {
        $rincian[] = [
            'unit' => (string) $b['unit'], 'jenis' => $kunci,
            'kode' => (string) $b['kode'], 'program' => nama_program((string) $b['program']),
            'uraian' => (string) ($b['uraian'] ?? ''), 'ket' => (string) ($b['ket'] ?? ''),
        ];
    }
};

$tambah('harga', rows("SELECT u.nama unit, $kodeProgram kode, p.program, ri.uraian,
        CONCAT('Volume ', ri.volume, ' ', COALESCE(ri.satuan, '')) ket
    FROM sirkat_rkat r JOIN sirkat_unit u ON u.id = r.unit_id JOIN sirkat_rkat_program p ON p.rkat_id = r.id
    JOIN sirkat_rab_item ri ON ri.program_id = p.id
    WHERE r.periode_id = ?$batas AND ri.harga_satuan = 0 ORDER BY u.nama, p.urut, ri.urut", $par));

$tambah('tanpa_item', rows("SELECT u.nama unit, $kodeProgram kode, p.program $dasar
    AND NOT EXISTS (SELECT 1 FROM sirkat_rab_item ri WHERE ri.program_id = p.id) ORDER BY u.nama, p.urut", $par));

$tambah('tanpa_tanggal', rows("SELECT u.nama unit, $kodeProgram kode, p.program $dasar
    AND NOT EXISTS (SELECT 1 FROM sirkat_program_tanggal t WHERE t.program_id = p.id) ORDER BY u.nama, p.urut", $par));

$tambah('tanpa_target', rows("SELECT u.nama unit, $kodeProgram kode, p.program $dasar
    AND COALESCE(p.tw1,0) + COALESCE(p.tw2,0) + COALESCE(p.tw3,0) + COALESCE(p.tw4,0) = 0
    ORDER BY u.nama, p.urut", $par));

$tambah('tanpa_tw', rows("SELECT u.nama unit, $kodeProgram kode, p.program, ri.uraian
    FROM sirkat_rkat r JOIN sirkat_unit u ON u.id = r.unit_id JOIN sirkat_rkat_program p ON p.rkat_id = r.id
    JOIN sirkat_rab_item ri ON ri.program_id = p.id
    WHERE r.periode_id = ?$batas AND (ri.tw_penarikan IS NULL OR ri.tw_penarikan = '')
    ORDER BY u.nama, p.urut, ri.urut", $par));

$tambah('kembar', rows("SELECT u.nama unit, $kodeProgram kode, p.program, MIN(ri.uraian) uraian,
        CONCAT(COUNT(*), ' item dengan uraian yang sama') ket
    FROM sirkat_rkat r JOIN sirkat_unit u ON u.id = r.unit_id JOIN sirkat_rkat_program p ON p.rkat_id = r.id
    JOIN sirkat_rab_item ri ON ri.program_id = p.id
    WHERE r.periode_id = ?$batas
    GROUP BY u.nama, p.id, LOWER(TRIM(ri.uraian)) HAVING COUNT(*) > 1
    ORDER BY u.nama, p.urut", $par));

$tambah('renop', rows("SELECT u.nama unit, $kodeProgram kode, p.program, p.kode_renop ket $dasar
    AND p.kode_renop NOT LIKE 'NR.%'
    AND NOT EXISTS (SELECT 1 FROM sirkat_ref_indikator i WHERE i.kode = p.kode_renop)
    ORDER BY u.nama, p.urut", $par));

$tambah('keluaran', rows("SELECT u.nama unit, $kodeProgram kode, p.program $dasar
    AND (p.indikator_keluaran IS NULL OR TRIM(p.indikator_keluaran) = '') ORDER BY u.nama, p.urut", $par));

$daftarUnit = [];
foreach ($rincian as $b) {
    $daftarUnit[$b['unit']][$b['jenis']] = ($daftarUnit[$b['unit']][$b['jenis']] ?? 0) + 1;
}
ksort($daftarUnit, SORT_NATURAL | SORT_FLAG_CASE);

catat_log('unduh_data_bermasalah', 'periode', (int) $periode['id'], $semua ? 'seluruh unit' : 'unit sendiri');

$buku = new Xlsx();
$s = $buku->tambahLembar('Ringkasan per Unit');
$kolomJenis = array_keys($jenis);
$jmlKol = 2 + count($kolomJenis);
$lebar = [1 => 44];
for ($k = 2; $k <= $jmlKol; $k++) { $lebar[$k] = 15; }
$s->lebarKolom($lebar);

$s->set(1, 1, 'DATA YANG PERLU DILENGKAPI · RKAT ' . mb_strtoupper(label_periode($periode)), Xlsx::JUDUL);
for ($k = 2; $k <= $jmlKol; $k++) { $s->set(1, $k, '', Xlsx::JUDUL); }
$s->gabungkan(1, 1, 1, $jmlKol);
$s->tinggiBaris(1, 26);
$s->set(2, 1, 'Dibuat ' . tanggal_id(date('Y-m-d')) . ' pukul ' . date('H:i') . ' oleh ' . (user()['nama'] ?? '—')
    . '. Angka menunjukkan jumlah temuan; rinciannya ada di lembar "Rincian".', Xlsx::TEKS_KECIL);
$s->gabungkan(2, 1, 2, $jmlKol);
$s->tinggiBaris(2, 22);

$s->set(4, 1, 'Unit', Xlsx::KEPALA_KOLOM);
foreach ($kolomJenis as $i => $kunci) { $s->set(4, 2 + $i, $jenis[$kunci], Xlsx::KEPALA_KOLOM); }
$s->set(4, $jmlKol, 'Total temuan', Xlsx::KEPALA_KOLOM);
$s->tinggiBaris(4, 54);
$s->bekuBaris = 4;

$b = 5;
foreach ($daftarUnit as $unit => $hit) {
    $s->set($b, 1, $unit, Xlsx::TEKS);
    foreach ($kolomJenis as $i => $kunci) {
        $s->set($b, 2 + $i, (int) ($hit[$kunci] ?? 0), Xlsx::ANGKA, 'n');
    }
    $awal = Xlsx::sel($b, 2);
    $akhir = Xlsx::sel($b, $jmlKol - 1);
    $s->rumus($b, $jmlKol, "SUM($awal:$akhir)", array_sum($hit), Xlsx::UANG_OTOMATIS);
    $b++;
}
if (!$daftarUnit) {
    $s->set($b, 1, 'Tidak ada temuan. Seluruh data sudah lengkap.', Xlsx::TEKS);
    $b++;
}
$s->set($b, 1, 'TOTAL', Xlsx::TOTAL_LABEL);
for ($k = 2; $k <= $jmlKol; $k++) {
    $awal = Xlsx::sel(5, $k);
    $akhir = Xlsx::sel(max(5, $b - 1), $k);
    $nilai = 0;
    foreach ($daftarUnit as $hit) {
        $nilai += $k < $jmlKol ? (int) ($hit[$kolomJenis[$k - 2]] ?? 0) : array_sum($hit);
    }
    $s->rumus($b, $k, "SUM($awal:$akhir)", $nilai, Xlsx::TOTAL_UANG);
}

$d = $buku->tambahLembar('Rincian');
$d->lebarKolom([1 => 38, 2 => 34, 3 => 16, 4 => 52, 5 => 52, 6 => 34]);
$d->set(1, 1, 'RINCIAN TEMUAN', Xlsx::JUDUL);
for ($k = 2; $k <= 6; $k++) { $d->set(1, $k, '', Xlsx::JUDUL); }
$d->gabungkan(1, 1, 1, 6);
$d->tinggiBaris(1, 26);
foreach (['Unit', 'Jenis temuan', 'Kode Program', 'Program', 'Uraian item', 'Keterangan'] as $i => $judul) {
    $d->set(3, $i + 1, $judul, Xlsx::KEPALA_KOLOM);
}
$d->bekuBaris = 3;
$d->ulangBaris = [3, 3];
$r = 4;
usort($rincian, static fn($a, $b) => [$a['unit'], array_search($a['jenis'], array_keys($jenis)), $a['kode']]
                                     <=> [$b['unit'], array_search($b['jenis'], array_keys($jenis)), $b['kode']]);
foreach ($rincian as $x) {
    $d->set($r, 1, $x['unit'], Xlsx::TEKS);
    $d->set($r, 2, $jenis[$x['jenis']], Xlsx::TEKS);
    $d->set($r, 3, $x['kode'], Xlsx::TEKS_TENGAH);
    $d->set($r, 4, $x['program'], Xlsx::TEKS);
    $d->set($r, 5, $x['uraian'], Xlsx::TEKS);
    $d->set($r, 6, $x['ket'], Xlsx::TEKS);
    $r++;
}

$buku->unduh('Data-Perlu-Dilengkapi-' . date('Ymd-Hi') . '.xlsx');

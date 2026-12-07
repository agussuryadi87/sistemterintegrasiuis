<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/rekap.php';
require __DIR__ . '/../lib/xlsx.php';

mulai_sesi();
wajib_masuk();

if (!can('lihat_semua_unit')) {
    http_response_code(403);
    exit('Anda tidak berhak mengunduh rekapitulasi lintas unit.');
}

$periode = periode_aktif();
if (!$periode) {
    exit('Belum ada periode anggaran.');
}

$f     = rekap_saringan($_GET);
$baris = rekap_ambil($f, (int) $periode['id']);
$pohon = rekap_pohon($baris);
$perTw = rekap_per_tw($baris);
$tahun = rentang_periode($periode);
$tahunBerkas = rentang_periode($periode, '-');

$total = 0.0;
foreach ($baris as $b) {
    $total += (float) $b['anggaran'];
}
$totalSemesta = (float) val(
    'SELECT COALESCE(SUM(ri.jumlah), 0)
       FROM sirkat_rab_item ri
       JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
       JOIN sirkat_rkat r          ON r.id  = pr.rkat_id
      WHERE r.periode_id = ?',
    [$periode['id']], 0
);

catat_log('unduh_rekap_xlsx', 'rkat', 0, rekap_ringkas_saringan($f));

$buku = new Xlsx();

$s = $buku->tambahLembar('Ringkasan');
$s->lebarKolom([1 => 4.5, 2 => 46, 3 => 10, 4 => 11, 5 => 11, 6 => 20, 7 => 11]);
$s->bekuBaris  = 8;
$s->ulangBaris = [7, 8];
$s->skalaMuat  = 1;

$s->set(1, 1, 'REKAPITULASI USULAN RKAT ' . $tahun . ' · ' . APP_INST, Xlsx::JUDUL);
$s->gabungkan(1, 1, 1, 7);
for ($k = 2; $k <= 7; $k++) { $s->set(1, $k, '', Xlsx::JUDUL); }

$s->set(2, 1, 'Dijumlahkan menurut fakultas, biro, atau lembaga yang menaungi unit perencana.', Xlsx::SUBJUDUL);
$s->gabungkan(2, 1, 2, 7);
for ($k = 2; $k <= 7; $k++) { $s->set(2, $k, '', Xlsx::SUBJUDUL); }

$s->set(4, 1, 'Saringan', Xlsx::LABEL);
$s->set(4, 2, rekap_ringkas_saringan($f), Xlsx::NILAI);
$s->gabungkan(4, 2, 4, 7);

$s->set(5, 1, 'Dicetak', Xlsx::LABEL);
$s->set(5, 2, tanggal_id(date('Y-m-d')) . ' pukul ' . date('H:i') . ' oleh ' . (user()['nama'] ?? '—'), Xlsx::NILAI);
$s->gabungkan(5, 2, 5, 7);

$s->set(7, 1, 'RINGKASAN PER FAKULTAS / LEMBAGA', Xlsx::SEKSI);
for ($k = 2; $k <= 7; $k++) { $s->set(7, $k, '', Xlsx::SEKSI); }
$s->gabungkan(7, 1, 7, 7);

$s->baris(8, ['No', 'Fakultas / Lembaga', 'Unit', 'Program', 'Item RAB',
              'Usulan Anggaran (Rp)', 'Porsi'], Xlsx::KEPALA_KOLOM);

$b = 9;
$no = 0;
foreach ($pohon as $nama => $g) {
    $no++;
    $s->set($b, 1, $no, Xlsx::TEKS_TENGAH);
    $s->set($b, 2, $nama, Xlsx::TEKS);
    $s->set($b, 3, count($g['unit']), Xlsx::ANGKA, 'n');
    $s->set($b, 4, $g['program'], Xlsx::ANGKA, 'n');
    $s->set($b, 5, $g['item'], Xlsx::ANGKA, 'n');
    $s->set($b, 6, $g['total'], Xlsx::UANG, 'n');
    $s->set($b, 7, $total > 0 ? $g['total'] / $total : 0, Xlsx::PERSEN, 'n');
    $b++;
}
$s->set($b, 1, 'TOTAL', Xlsx::TOTAL_LABEL);
$s->set($b, 2, '', Xlsx::TOTAL_LABEL);
$s->gabungkan($b, 1, $b, 2);
$s->set($b, 3, array_sum(array_map(static fn($g) => count($g['unit']), $pohon)), Xlsx::TOTAL_LABEL, 'n');
$s->set($b, 4, count($baris), Xlsx::TOTAL_LABEL, 'n');
$s->set($b, 5, array_sum(array_column($baris, 'jumlah_item')), Xlsx::TOTAL_LABEL, 'n');
$s->set($b, 6, $total, Xlsx::TOTAL_UANG, 'n');
$s->set($b, 7, '', Xlsx::TOTAL_LABEL);

$b += 2;
$s->set($b, 1, 'RENCANA PENARIKAN DANA', Xlsx::SEKSI);
for ($k = 2; $k <= 7; $k++) { $s->set($b, $k, '', Xlsx::SEKSI); }
$s->gabungkan($b, 1, $b, 7);
$b++;
foreach (TRIWULAN as $k => $nama) {
    $s->set($b, 2, $nama, Xlsx::TEKS);
    $s->set($b, 6, $perTw[$k], Xlsx::UANG, 'n');
    $b++;
}
if ($perTw['belum'] > 0) {
    $s->set($b, 2, 'Belum ditetapkan triwulannya', Xlsx::SOROT);
    $s->set($b, 6, $perTw['belum'], Xlsx::UANG_SOROT, 'n');
    $b++;
}

$b++;
$s->set($b, 2, 'Porsi terhadap seluruh usulan universitas', Xlsx::LABEL);
$s->set($b, 6, $totalSemesta > 0 ? $total / $totalSemesta : 0, Xlsx::PERSEN, 'n');

$r = $buku->tambahLembar('Rincian');
$r->lebarKolom([1 => 4.5, 2 => 34, 3 => 34, 4 => 20, 5 => 16,
                6 => 16, 7 => 16, 8 => 12, 9 => 56, 10 => 10, 11 => 18]);
$r->bekuBaris  = 2;
$r->ulangBaris = [1, 2];
$r->skalaMuat  = 1;

$r->set(1, 1, 'RINCIAN PROGRAM: ' . rekap_ringkas_saringan($f), Xlsx::JUDUL);
$r->gabungkan(1, 1, 1, 11);
for ($k = 2; $k <= 11; $k++) { $r->set(1, $k, '', Xlsx::JUDUL); }

$r->baris(2, ['No', 'Fakultas / Lembaga', 'Unit Perencana', 'Jenis Unit', 'Status Dokumen',
              'Kode Renop', 'Kode Program', 'Prioritas', 'Program Kerja',
              'Item RAB', 'Usulan Anggaran (Rp)'], Xlsx::KEPALA_KOLOM);

$b = 3;
$no = 0;
foreach ($baris as $p) {
    $no++;
    $r->set($b, 1, $no, Xlsx::TEKS_TENGAH);
    $r->set($b, 2, $p['induk'] ?: 'Belum dikelompokkan', Xlsx::TEKS);
    $r->set($b, 3, $p['unit'], Xlsx::TEKS);
    $r->set($b, 4, $p['jenis'], Xlsx::TEKS);
    $r->set($b, 5, STATUS_DOK[$p['status']]['label'] ?? $p['status'], Xlsx::TEKS_TENGAH);
    $r->set($b, 6, $p['kode_renop'], Xlsx::TEKS_TENGAH);
    $r->set($b, 7, (string) $p['kode_program'], Xlsx::TEKS_TENGAH);
    $r->set($b, 8, $p['prioritas'], Xlsx::TEKS_TENGAH);
    $r->set($b, 9, nama_program($p['program']), Xlsx::TEKS);
    $r->set($b, 10, (int) $p['jumlah_item'], Xlsx::ANGKA, 'n');
    $r->set($b, 11, (float) $p['anggaran'], Xlsx::UANG, 'n');
    $b++;
}
$r->set($b, 1, 'TOTAL', Xlsx::TOTAL_LABEL);
for ($k = 2; $k <= 9; $k++) { $r->set($b, $k, '', Xlsx::TOTAL_LABEL); }
$r->gabungkan($b, 1, $b, 9);
$r->set($b, 10, array_sum(array_column($baris, 'jumlah_item')), Xlsx::TOTAL_LABEL, 'n');
$r->set($b, 11, $total, Xlsx::TOTAL_UANG, 'n');

$buku->unduh('Rekap-Universitas-' . $tahunBerkas . '-' . date('Ymd-Hi') . '.xlsx');

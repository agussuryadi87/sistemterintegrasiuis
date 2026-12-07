<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/integrasi.php';
require __DIR__ . '/../lib/rkat_excel.php';

mulai_sesi();
wajib_masuk();

$rkatId = (int) ($_GET['rkat'] ?? 0);
$dok    = $rkatId ? dokumen_get($rkatId) : null;

if (!$dok) {
    http_response_code(404);
    exit('Dokumen RKAT tidak ditemukan.');
}
if (!can('lihat_semua_unit') && (int) $dok['unit_id'] !== (int) unit_id()) {
    http_response_code(403);
    exit('Anda tidak berhak mengunduh dokumen unit lain.');
}

$tahun   = (int) $dok['tahun'];

$periode = row('SELECT * FROM sirkat_periode WHERE id = ?', [(int) $dok['periode_id']])
    ?: ['tahun' => $tahun];
$sebutanPeriode = label_periode($periode);

$program = program_list($rkatId);
$rab     = rab_list($rkatId);
$monev   = monev_pelaksanaan($rkatId);
$rekap   = rekap_dokumen($rkatId);
$nilai   = monev_rekap_pelaksanaan($monev);

$buku = new Xlsx();

$lembarProgram = $buku->tambahLembar(XL_LEMBAR_PROGRAM);
$lembarRab     = $buku->tambahLembar(XL_LEMBAR_RAB);
$letakRab = xl_tulis_rab($lembarRab, $dok, $sebutanPeriode, $program, $rab, $rekap);
xl_tulis_program($lembarProgram, $dok, $sebutanPeriode, $program, $rekap, $letakRab);

$barisProgram = [];
foreach ($program as $i => $p) { $barisProgram[(int) $p['id']] = XL_BARIS_AWAL_PROGRAM + $i; }

$m = $buku->tambahLembar('Monev ' . $tahun);
$kolomAkhir = 14;
$m->lebarKolom([
    1 => 4.5, 2 => 15, 3 => 42, 4 => 18, 5 => 16, 6 => 16, 7 => 17, 8 => 17,
    9 => 18, 10 => 20, 11 => 14, 12 => 36, 13 => 36, 14 => 40,
]);
$m->bekuBaris  = 7;
$m->ulangBaris = [6, 7];
$m->skalaMuat  = 1;

$m->set(1, 1, 'MONITORING & EVALUASI PELAKSANAAN PROGRAM KERJA RKAT ' . mb_strtoupper($sebutanPeriode), Xlsx::JUDUL);
$m->gabungkan(1, 1, 1, $kolomAkhir);
$m->tinggiBaris(1, 26);
for ($k = 2; $k <= $kolomAkhir; $k++) { $m->set(1, $k, '', Xlsx::JUDUL); }

$m->set(2, 1, 'Program dinyatakan terlaksana bila sudah ada tautan dokumen atau berkas bukti. '
             . 'Status dihitung pada tanggal unduh ' . tanggal_id(date('Y-m-d')) . '.', Xlsx::SUBJUDUL);
$m->gabungkan(2, 1, 2, $kolomAkhir);
for ($k = 2; $k <= $kolomAkhir; $k++) { $m->set(2, $k, '', Xlsx::SUBJUDUL); }

$m->set(4, 1, 'Unit Perencana', Xlsx::LABEL);
$m->set(4, 3, $dok['unit_nama'], Xlsx::NILAI);
$m->gabungkan(4, 3, 4, 4);
$m->set(4, 6, 'Terlaksana', Xlsx::LABEL);
$m->set(4, 7, $nilai['per_status']['terlaksana'] . ' dari ' . $nilai['total'] . ' program ('
             . persen($nilai['porsi']) . ')', Xlsx::NILAI);
$m->gabungkan(4, 7, 4, 8);
$m->set(4, 10, 'Lewat jadwal, belum ada bukti', Xlsx::LABEL);
$m->set(4, 11, $nilai['per_status']['tanpa_bukti'] . ' program', Xlsx::NILAI);
$m->set(4, 12, $nilai['selisih']['kode'] === 'kurang' ? 'Kekurangan dana unit' : 'Sisa dana unit', Xlsx::LABEL);
$m->set(4, 13, rupiah($nilai['selisih']['nilai']), Xlsx::NILAI);

$grupM = [
    [1, 4,   'A. PROGRAM KERJA'],
    [5, 8,   'B. BIAYA'],
    [9, 11,  'C. PELAKSANAAN'],
    [12, 13, 'D. BUKTI'],
    [14, 14, 'E. TINDAK LANJUT'],
];
foreach ($grupM as [$k1, $k2, $teks]) {
    $m->set(6, $k1, $teks, Xlsx::KEPALA_GRUP);
    for ($k = $k1 + 1; $k <= $k2; $k++) { $m->set(6, $k, '', Xlsx::KEPALA_GRUP); }
    if ($k2 > $k1) {
        $m->gabungkan(6, $k1, 6, $k2);
    }
}
$m->tinggiBaris(6, 20);

$m->baris(7, [
    'No', 'Kode Renop', 'Program Kerja', 'PIC',
    'Pagu Anggaran (Rp)', 'Realisasi Biaya (Rp)', 'Sisa / Kekurangan Dana (Rp)', 'Keterangan Dana',
    'Tanggal Pelaksanaan', 'Status Pelaksanaan', 'Tanggal Lapor Bukti',
    'Link Dokumen', 'Bukti Unggah Dokumen', 'Catatan / Kendala',
], Xlsx::KEPALA_KOLOM);
$m->tinggiBaris(7, 32);

$lp = "'" . XL_LEMBAR_PROGRAM . "'!";
$lr = "'" . XL_LEMBAR_RAB . "'!";
$b = 8;
$awalMonev = $b;
foreach ($monev as $p) {
    $bp = $barisProgram[(int) $p['id']] ?? null;
    $br = $letakRab['program'][(int) $p['id']] ?? null;
    $st = $p['status'];

    $m->set($b, 1, (int) $p['urut'], Xlsx::TEKS_TENGAH);
    if ($bp) {
        $m->rumus($b, 2, $lp . Xlsx::sel($bp, 2), (string) $p['kode_renop'], Xlsx::TEKS_TEBAL);
        $m->rumus($b, 3, $lp . Xlsx::sel($bp, 7), (string) $p['program'], Xlsx::TEKS);
    } else {
        $m->set($b, 2, $p['kode_renop'], Xlsx::TEKS_TEBAL);
        $m->set($b, 3, (string) $p['program'], Xlsx::TEKS);
    }
    $m->set($b, 4, pic_tampil($p), Xlsx::TEKS);

    if ($br) {
        $m->rumus($b, 5, $lr . Xlsx::sel($br, 8), (float) $p['total_anggaran'], Xlsx::UANG_OTOMATIS);
    } else {
        $m->set($b, 5, (float) $p['total_anggaran'], Xlsx::UANG, 'n');
    }
    $m->set($b, 6, (float) $p['realisasi_anggaran'], Xlsx::UANG, 'n');
    $E = Xlsx::sel($b, 5); $F = Xlsx::sel($b, 6); $G = Xlsx::sel($b, 7);
    $m->rumus($b, 7, $E . '-' . $F, (float) $p['total_anggaran'] - (float) $p['realisasi_anggaran'], Xlsx::UANG_OTOMATIS);
    $m->rumus($b, 8, 'IF(' . $F . '<=0,"Belum ada realisasi",IF(ABS(' . $G . ')<0.005,"Sesuai pagu",IF('
              . $G . '>0,"Sisa dana","Kekurangan dana")))',
              $p['selisih']['kode'] === 'belum' ? 'Belum ada realisasi' : $p['selisih']['label'], Xlsx::TEKS_OTOMATIS);

    $m->set($b, 9, implode("\n", array_map(
        static fn($t) => tanggal_id($t['tanggal']) . ($t['perkiraan'] ? '*' : ''), $p['tanggal']
    )), Xlsx::TEKS);
    $ketStatus = $st['label'];
    if ($st['kode'] === 'tanpa_bukti') {
        $ketStatus .= "\n(lewat " . $st['lewat'] . ' hari)';
    } elseif ($p['telat_lapor']) {
        $ketStatus .= "\n(dilaporkan terlambat " . $p['telat_lapor'] . ' hari)';
    }
    $m->set($b, 10, $ketStatus, Xlsx::TEKS_TENGAH);
    $m->set($b, 11, $p['tanggal_lapor'] ? tanggal_id($p['tanggal_lapor']) : '', Xlsx::TEKS_TENGAH);

    $m->set($b, 12, $p['tautan'], Xlsx::TEKS);
    $m->set($b, 13, implode("\n", array_map(
        static fn($i, $x) => ($i + 1) . '. ' . $x['nama'],
        array_keys($p['berkas']), $p['berkas']
    )), Xlsx::TEKS);
    $m->set($b, 14, (string) $p['catatan_monev'], Xlsx::TEKS);
    $b++;
}
$akhirMonev = max($awalMonev, $b - 1);

$m->set($b, 1, 'TOTAL', Xlsx::TOTAL_LABEL);
for ($k = 2; $k <= 4; $k++) { $m->set($b, $k, '', Xlsx::TOTAL_LABEL); }
$m->gabungkan($b, 1, $b, 4);
$m->rumus($b, 5, 'SUM(' . Xlsx::sel($awalMonev, 5) . ':' . Xlsx::sel($akhirMonev, 5) . ')', (float) $nilai['pagu'], Xlsx::TOTAL_UANG);
$m->rumus($b, 6, 'SUM(' . Xlsx::sel($awalMonev, 6) . ':' . Xlsx::sel($akhirMonev, 6) . ')', (float) $nilai['realisasi'], Xlsx::TOTAL_UANG);
$m->rumus($b, 7, Xlsx::sel($b, 5) . '-' . Xlsx::sel($b, 6), (float) $nilai['pagu'] - (float) $nilai['realisasi'], Xlsx::TOTAL_UANG);
$m->rumus($b, 8, 'IF(' . Xlsx::sel($b, 5) . '>0,' . Xlsx::sel($b, 6) . '/' . Xlsx::sel($b, 5) . ',0)',
          (float) $nilai['serapan'], Xlsx::TOTAL_SERAPAN);
$m->set($b, 9, '', Xlsx::TOTAL_LABEL);
$m->set($b, 10, $nilai['per_status']['terlaksana'] . ' / ' . $nilai['total'] . ' terlaksana', Xlsx::TOTAL_TEKS);
for ($k = 11; $k <= $kolomAkhir; $k++) { $m->set($b, $k, '', Xlsx::TOTAL_LABEL); }

$b += 2;
$m->set($b, 1, 'KETERANGAN STATUS PELAKSANAAN', Xlsx::LABEL);
$rubrik = [
    'Terlaksana = sudah ada tautan dokumen atau berkas bukti yang diunggah ke SIRKAT.',
    'Lewat jadwal, belum ada bukti = tanggal pelaksanaan terakhir sudah lewat tetapi belum ada bukti; perlu segera ditindaklanjuti.',
    'Sedang berjalan = tanggal unduh berada di antara tanggal pelaksanaan pertama dan terakhir. '
        . 'Terjadwal = tanggal pelaksanaan belum tiba. Belum dijadwalkan = tanggal pelaksanaan belum diisi.',
    'Sisa / Kekurangan Dana = Pagu dikurangi Realisasi; angka negatif berarti kekurangan dana (realisasi melebihi pagu). '
        . 'Kolom H pada baris TOTAL memuat serapan anggaran. Tanggal bertanda * masih perkiraan. '
        . 'Berkas bukti dibuka melalui menu Monitoring & Evaluasi di SIRKAT. Program yang ditolak komite tidak ikut dipantau.',
];
foreach ($rubrik as $i => $teks) {
    $m->set($b + 1 + $i, 1, $teks, Xlsx::TEKS_KECIL);
    $m->gabungkan($b + 1 + $i, 1, $b + 1 + $i, $kolomAkhir);
}

xl_tulis_petunjuk($buku, (int) $dok['unit_id']);

$namaBerkas = 'RKAT' . $tahun . '_'
    . preg_replace('/[^A-Za-z0-9]+/', '-', $dok['unit_nama']) . '.xlsx';
$namaBerkas = preg_replace('/-+/', '-', $namaBerkas);

catat_log('ekspor_excel', 'rkat', $rkatId, $dok['unit_nama']);
$buku->unduh($namaBerkas);

<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/integrasi.php';
require __DIR__ . '/../lib/penanda-tangan.php';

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
    exit('Anda tidak berhak mencetak dokumen unit lain.');
}

$lembar  = $_GET['lembar'] ?? 'semua';
$tahun   = (int) $dok['tahun'];

$periode = row('SELECT * FROM sirkat_periode WHERE id = ?', [(int) $dok['periode_id']])
    ?: ['tahun' => $tahun];
$sebutanPeriode = label_periode($periode);
$program = program_list($rkatId);
$rab     = rab_list($rkatId);
$monev   = monev_pelaksanaan($rkatId);
$rekap   = rekap_dokumen($rkatId);
$nilai   = monev_rekap_pelaksanaan($monev);
$penug   = rekap_penugasan((int) $dok['unit_id']);
$asalSitus = (pakai_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');

$tampil = fn(string $l) => $lembar === 'semua' || $lembar === $l;

$logoFile = __DIR__ . '/../assets/img/logo-uis.png';
$logo = is_file($logoFile)
    ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile))
    : '';

catat_log('cetak_pdf', 'rkat', $rkatId, $dok['unit_nama'] . ' / ' . $lembar);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title><?= e(label_periode($periode, true)) ?> · <?= e($dok['unit_nama']) ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<style>
    @page { size: <?= $tampil('rkat') ? 'A3' : 'A4' ?> landscape; margin: 9mm 8mm 12mm; }

  * { box-sizing: border-box; }
  body {
    margin: 0; background: #e4ece6;
    font-family: "Segoe UI", Arial, sans-serif; font-size: 8pt; color: #1f2422;
  }

    .halaman {
    background: #fff;
    width: <?= $tampil('rkat') ? '420mm' : '297mm' ?>;
    min-height: <?= $tampil('rkat') ? '297mm' : '210mm' ?>;
    margin: 12px auto; padding: 9mm 8mm 12mm; box-shadow: 0 2px 12px rgba(0,0,0,.15);
  }

  .kop { display: flex; align-items: center; gap: 12px;
         border-bottom: 2.5pt solid #1c5649; padding-bottom: 7px; margin-bottom: 12px; }
  .kop img { width: 58px; height: 58px; }
  .kop .t1 { font-size: 13pt; font-weight: 700; color: #1c5649; letter-spacing: .3px; }
  .kop .t2 { font-size: 10pt; font-weight: 600; margin-top: 1px; }
  .kop .t3 { font-size: 7.6pt; color: #4b544f; margin-top: 2px; }
  .kop .kanan { margin-left: auto; text-align: right; font-size: 7.4pt; color: #4b544f; }

  h2.lembar {
    font-size: 10pt; color: #1c5649; margin: 14px 0 7px;
    border-left: 3.5pt solid #4f9281; padding-left: 8px;
  }

  table.identitas { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 7.8pt; }
  table.identitas td { padding: 3px 6px; vertical-align: top; }
  table.identitas td.k { width: 130px; color: #4b544f; }
  table.identitas td.v { font-weight: 600; border-bottom: .5pt solid #000; }

  table.data { width: 100%; border-collapse: collapse; font-size: 6.9pt; table-layout: fixed; }
  table.data th, table.data td {
    border: .4pt solid #000; padding: 3px 4px;
    vertical-align: top; word-wrap: break-word; overflow-wrap: break-word;
  }
  table.data thead th {
    background: #d6e5de; color: #123f36; font-weight: 700;
    text-align: center; vertical-align: middle;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
  }
  table.data thead th.num, table.data thead th.ctr { text-align: center; }
  table.data .cacah {
    text-align: center;
    font-variant-numeric: tabular-nums; white-space: nowrap;
  }
  table.data td.cacah { vertical-align: top; }
  table.data th.cacah { vertical-align: middle; }

  table.data.lembar-penuh { font-size: 5.8pt; }
  table.data.lembar-penuh th { font-size: 5.4pt; padding: 3px 2px; letter-spacing: 0; }
  table.data.lembar-penuh td { padding: 2px 2px; }
  table.data.lembar-penuh .kode {
    font-family: Consolas, "Courier New", monospace; font-size: 5.4pt;
  }
  table.data.lembar-penuh tbody td { text-align: justify; text-justify: inter-word; }
  table.data.lembar-penuh tbody td.ctr { text-align: center; }
  table.data.lembar-penuh tbody td.num { text-align: right; }
  table.data.lembar-penuh tbody td.kode { text-align: left; }
  table.data thead tr.grup th {
    background: #1c5649; color: #fff; font-size: 7.1pt; letter-spacing: .2px;
  }
  table.data thead { display: table-header-group; }
  table.data tr { page-break-inside: avoid; }
  table.data td.num { text-align: right; }
  table.data td.ctr { text-align: center; }
  table.data tfoot td, table.data tr.total td {
    background: #d6e5de; font-weight: 700;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
  }
  table.data tr.grupbaris td {
    background: #f1f7f4; font-weight: 700;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
  }
  table.data tr.kegiatanbaris td {
    background: #f8fbf9; font-weight: 600; color: #1c5649;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
  }
  table.data tr.kegiatanbaris .kecil-cetak { font-weight: 400; color: #4b544f; }
  table.data td.dalam { padding-left: 10px; }

  .pri { font-weight: 700; }
  .pri-P1 { color: #c62828; } .pri-P2 { color: #e07c00; }
  .pri-P3 { color: #4b544f; } .pri-Rutin { color: #1c5649; }
  .pri-Non-Renop { color: #6a3cb5; }

  .ringkas { display: flex; gap: 8px; margin: 10px 0; }
  .ringkas div {
    flex: 1; border: .5pt solid #ccd3ce; border-left: 2.5pt solid #4f9281;
    padding: 6px 9px; font-size: 7.4pt;
  }
  .ringkas b { display: block; font-size: 9.6pt; color: #1c5649; margin-top: 2px; }

  .ttd {
    margin-top: 10mm; display: flex; justify-content: space-between;
    gap: 16mm; page-break-inside: avoid;
  }
  .ttd .kolom { flex: 1 1 0; text-align: center; font-size: 8pt; line-height: 1.5; }
  .ttd .kolom .peran { min-height: 12mm; }
  .ttd .kolom .garis {
    width: 62mm; max-width: 100%;
    margin: 17mm auto 0;
    border-bottom: .6pt solid #1f2422;
  }
  .ttd .kolom .nama {
    width: 62mm; max-width: 100%;
    margin: 1.6mm auto 0; font-weight: 700;
  }
  .ttd .kolom .ttd-nomor { display: inline-block; margin-top: .4mm;
    font-weight: 400; font-size: 7.4pt; }

  .catatan { margin-top: 12px; font-size: 6.9pt; color: #4b544f; line-height: 1.55; }
  .catatan b { color: #1c5649; }

  .bar {
    position: sticky; top: 0; z-index: 10; background: #1c5649; color: #fff;
    padding: 10px 16px; display: flex; gap: 10px; align-items: center; font-size: 9pt;
  }
  .bar b { font-size: 10pt; }
  .bar .kanan { margin-left: auto; display: flex; gap: 8px; }
  .bar button, .bar a {
    background: #e8dcc4; color: #0b2922; border: 0; border-radius: 6px;
    padding: 7px 15px; font-size: 9pt; font-weight: 700; cursor: pointer;
    text-decoration: none; font-family: inherit;
  }
  .bar a.putih { background: rgba(255,255,255,.18); color: #fff; }

  @media print {
    body { background: #fff; }
    .bar { display: none !important; }
    .halaman { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    .pecah { page-break-before: always; }
  }
</style>
</head>
<body>

<div class="bar">
  <b>Pratinjau Cetak</b>
    <span>Pilih <i>Save as PDF</i> atau <i>Microsoft Print to PDF</i> pada dialog cetak.
        Ukuran kertas <b><?= $tampil('rkat') ? 'A3' : 'A4' ?></b>, orientasi <b>Landscape</b>.<?php
        if ($tampil('rkat')): ?> Lembar Program Kerja sangat lebar dan tidak
        terbaca pada A4; bila pencetak Anda hanya A4, pilih <i>Scale: Fit to
        page</i> pada dialog cetak.<?php endif; ?></span>
  <span class="kanan">
    <a class="putih" href="<?= e(base_url('export/pdf.php?rkat=' . $rkatId . '&lembar=semua')) ?>">Semua lembar</a>
    <a class="putih" href="<?= e(base_url('export/pdf.php?rkat=' . $rkatId . '&lembar=rkat')) ?>">RKAT</a>
    <a class="putih" href="<?= e(base_url('export/pdf.php?rkat=' . $rkatId . '&lembar=rab')) ?>">RAB</a>
    <a class="putih" href="<?= e(base_url('export/pdf.php?rkat=' . $rkatId . '&lembar=monev')) ?>">Monev</a>
    <button onclick="window.print()">Cetak / Simpan PDF</button>
  </span>
</div>

<div class="halaman">

  <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div>
      <div class="t1"><?= e(mb_strtoupper(APP_INST)) ?></div>
      <div class="t2">RENCANA KEGIATAN DAN ANGGARAN TAHUNAN (RKAT) <?= e(mb_strtoupper($sebutanPeriode)) ?></div>
      <div class="t3">Penjabaran Rencana Operasional (Renop) UIS <?= e($tahun) ?> · <?= e(APP_UNIT) ?></div>
    </div>
    <div class="kanan">
      Status: <b><?= e(STATUS_DOK[$dok['status']]['label']) ?></b><br>
      Dicetak <?= e(date('d/m/Y H:i')) ?><br>
      <?= e(APP_NAME) ?> v<?= APP_VER ?>
    </div>
  </div>

  <table class="identitas">
    <tr>
      <td class="k">Nama Unit Perencana</td>
      <td class="v" style="width:33%"><?= e($dok['unit_nama']) ?></td>
            <td class="k">Periode</td>
      <td class="v"><?= e($sebutanPeriode) ?>
          (September <?= e($tahun - 1) ?> sampai Agustus <?= e($tahun) ?>)</td>
    </tr>
    <tr>
      <td class="k">Pejabat Penanggung Jawab</td>
      <td class="v"><?= e($dok['unit_nama']) ?></td>
      <td class="k">Tanggal Penyusunan</td>
      <td class="v"><?= e(tanggal_id($dok['tanggal_susun'])) ?></td>
    </tr>
    <tr>
      <td class="k">Penugasan Indikator</td>
      <td class="v" colspan="3">
        <?= (int) $penug['total'] ?> indikator Renop. P1: <?= (int) $penug['P1'] ?> ·
        P2: <?= (int) $penug['P2'] ?> · P3: <?= (int) $penug['P3'] ?> ·
        Rutin: <?= (int) $penug['Rutin'] ?>; tersedia 10 slot Non-Renop
      </td>
    </tr>
  </table>

  <div class="ringkas">
    <div>Total usulan anggaran <b><?= rupiah($rekap['total']) ?></b></div>
    <div>Program kerja <b><?= (int) $rekap['jumlah_program'] ?></b></div>
    <div>Item rincian biaya <b><?= (int) $rekap['jumlah_item'] ?></b></div>
    <div>Porsi Non-Renop
      <b style="<?= $rekap['lewat_ambang'] ? 'color:#c62828' : '' ?>">
        <?= persen($rekap['porsi_non_renop']) ?>
      </b>
      dari ambang <?= persen($rekap['ambang']) ?>
    </div>
  </div>

<?php if ($tampil('rkat')): ?>
  <h2 class="lembar">A. PROGRAM KERJA YANG DIUSULKAN</h2>
    <p style="font-size:7pt;color:#656e69;margin:0 0 4px">
    Tanggal bertanda <span style="color:#9a7b12">*</span> masih berupa perkiraan
    hasil alih dari jadwal triwulan, belum tanggal kegiatan yang ditetapkan unit.
  </p>
  <table class="data lembar-penuh">
        <colgroup>
      <col style="width:1.2%">
      <col style="width:3.6%"><col style="width:7.4%"><col style="width:3.8%"><col style="width:3.2%"><col style="width:1.8%">
      <col style="width:10.0%"><col style="width:4.4%"><col style="width:9.6%"><col style="width:13.8%"><col style="width:7.2%"><col style="width:2.4%">
      <col style="width:8.0%"><col style="width:5.4%"><col style="width:2.4%">
      <col style="width:1.4%"><col style="width:1.4%"><col style="width:1.4%"><col style="width:1.4%">
      <col style="width:2.2%"><col style="width:2.0%">
      <col style="width:6.0%">
    </colgroup>
    <thead>
      <tr class="grup">
        <th></th>
        <th colspan="5">A. Identitas Indikator Renop</th>
        <th colspan="6">B. Program Kerja yang Diusulkan</th>
        <th colspan="9">C. Target Terukur</th>
        <th colspan="1">D. Jadwal Pelaksanaan</th>
      </tr>
      <tr>
        <th>No</th>
        <th>Kode Renop</th><th>Indikator Renop</th><th>Target Renop</th>
        <th>PIC / Unit Pengampu</th><th>Skala Prioritas</th>
        <th>Program yang Diusulkan</th><th>Baseline</th><th>Deskripsi Kegiatan</th>
        <th>Tahapan Kegiatan</th><th>Analisis Risiko</th><th>Status</th>
        <th>Indikator Keluaran Program</th><th>Key Performance Indicator (KPI)</th>
        <th>Satuan</th>
        <th>TW1</th><th>TW2</th><th>TW3</th><th>TW4</th>
        <th>Target Tahunan</th><th>Lama Pekerjaan (satuan jam)</th>
        <th>Tanggal Pelaksanaan</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($program as $p): $nr = is_non_renop($p['kode_renop']); ?>
      <tr>
        <td class="ctr"><?= (int) $p['urut'] ?></td>

                <td class="kode"><?= e($p['kode_renop']) ?></td>
        <td><?= $nr ? '<i>Usulan di luar Renop</i>' : e((string) $p['indikator']) ?></td>
        <td><?= e((string) $p['target_renop']) ?></td>
        <td><?= e((string) $p['pic']) ?></td>
        <td class="ctr"><span class="pri pri-<?= e($p['prioritas']) ?>"><?= e($p['prioritas']) ?></span></td>

                <td><?= e((string) $p['program']) ?></td>
        <td><?= e((string) $p['baseline']) ?></td>
        <td><?= e((string) $p['justifikasi']) ?></td>
        <td><?= e((string) $p['mekanisme']) ?></td>
        <td><?= e((string) $p['analisis_risiko']) ?></td>
        <td class="ctr"><?= e((string) $p['status_program']) ?></td>

                <td><?= e((string) $p['indikator_keluaran']) ?></td>
        <td><?= e((string) $p['kpi']) ?></td>
        <td class="ctr"><?= e((string) $p['satuan']) ?></td>
        <?php foreach (['tw1','tw2','tw3','tw4'] as $t): ?>
          <td class="ctr"><?= $p[$t] === null ? '–' : e(rtrim(rtrim((string) $p[$t], '0'), '.')) ?></td>
        <?php endforeach; ?>
        <td class="ctr"><b><?= $p['target_tahunan'] === null ? '–' : angka_target($p['target_tahunan']) ?></b></td>
                <td class="ctr"><?= $p['lama_jam'] === null ? '–' : angka_target($p['lama_jam']) ?></td>

                <td>
          <?php if ($p['tanggal']): ?>
            <?php foreach ($p['tanggal'] as $t): ?>
              <?= e(tanggal_id($t['tanggal'])) ?><?= $t['perkiraan'] ? '<span style="color:#9a7b12">*</span>' : '' ?><br>
            <?php endforeach; ?>
          <?php else: ?>–<?php endif; ?>
        </td>
              </tr>
    <?php endforeach; ?>
    <?php if (!$program): ?>
      <tr><td colspan="22" class="ctr" style="padding:18px">Belum ada program kerja yang diusulkan.</td></tr>
    <?php endif; ?>
    </tbody>
    <tfoot>
            <tr><td colspan="6" style="text-align:center">TOTAL USULAN ANGGARAN UNIT</td>
          <td class="num" colspan="2"><?= rupiah($rekap['total']) ?></td>
          <td colspan="14"></td></tr>
    </tfoot>
  </table>
<?php endif; ?>

<?php if ($tampil('rab')): ?>
  <h2 class="lembar <?= $lembar === 'semua' ? 'pecah' : '' ?>">B. RINCIAN ANGGARAN BIAYA (RAB)</h2>
  <table class="data">
                <colgroup>
      <col style="width:3%"><col style="width:15%"><col style="width:38%">
      <col style="width:5.5%"><col style="width:6.5%"><col style="width:10%">
      <col style="width:6%"><col style="width:10.6%"><col style="width:5%">
    </colgroup>
    <thead>
      <tr>
        <th>No</th><th>Kelompok Biaya</th><th>Uraian Item Biaya</th>
        <th class="cacah">Volume</th><th>Satuan</th><th>Harga Satuan</th>
        <th class="cacah">Frekuensi</th><th>Jumlah</th><th>TW Tarik</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach (rab_per_program($rab) as $pid => $susun):
        $p = null;
        foreach ($program as $pp) { if ((int) $pp['id'] === (int) $pid) { $p = $pp; break; } }
        $subtotal = array_sum(array_map(fn($x) => (float) $x['jumlah'],
                                        array_merge(...array_column($susun['grup'], 'item'))));
    ?>
      <tr class="grupbaris">
        <td colspan="7">
          <span class="pri pri-<?= e($p['prioritas'] ?? 'P3') ?>">[<?= e($p['prioritas'] ?? '—') ?>]</span>
          <?= e($p['kode_program'] ?? '') ?> · <?= e($p['program'] ?? '(tanpa nama)') ?>
        </td>
        <td class="num"><?= rupiah($subtotal) ?></td>
        <td></td>
      </tr>
      <?php foreach ($susun['grup'] as $gi => $grup):
            $subKeg = array_sum(array_map(fn($x) => (float) $x['jumlah'], $grup['item'])); ?>
        <?php if ($susun['pakai_kegiatan']): ?>
          <tr class="kegiatanbaris">
            <td class="ctr"><?= e($grup['huruf']) ?></td>
            <td colspan="6">
              <?php if ($grup['nama'] !== ''): ?>
                Kegiatan: <?= e($grup['nama']) ?>
              <?php else: ?>
                <i>Belum dimasukkan ke kegiatan</i>
              <?php endif; ?>
              <span class="kecil-cetak">· <?= count($grup['item']) ?> item</span>
            </td>
            <td class="num"><?= rupiah($subKeg) ?></td>
            <td></td>
          </tr>
        <?php endif; ?>
        <?php $n = 0; foreach ($grup['item'] as $it): $n++; ?>
          <tr>
            <td class="ctr"><?= $n ?></td>
            <td><?= e($it['kelompok']) ?></td>
            <td<?= $susun['pakai_kegiatan'] ? ' class="dalam"' : '' ?>><?= e($it['uraian']) ?><?= $it['at_cost'] ? ' <b>(AT COST)</b>' : '' ?></td>
            <td class="cacah"><?= angka_target($it['volume']) ?></td>
            <td class="ctr"><?= e($it['satuan']) ?></td>
            <td class="num"><?= rupiah($it['harga_satuan']) ?></td>
            <td class="cacah"><?= angka_target($it['frekuensi']) ?></td>
            <td class="num"><?= rupiah($it['jumlah']) ?></td>
            <td class="ctr"><?= e($it['tw_penarikan'] ?: '–') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <?php if (!$rab): ?>
      <tr><td colspan="9" class="ctr" style="padding:18px">Belum ada item biaya yang dirinci.</td></tr>
    <?php endif; ?>
    </tbody>
    <tfoot>
      <tr><td colspan="7" style="text-align:right">TOTAL RINCIAN ANGGARAN UNIT</td>
          <td class="num"><?= rupiah($rekap['total']) ?></td><td></td></tr>
    </tfoot>
  </table>

  <div style="display:flex;gap:14px;margin-top:12px">
    <table class="data" style="width:48%">
      <thead><tr><th colspan="2">Rekap Penarikan Dana per Triwulan</th></tr></thead>
      <tbody>
      <?php foreach (TRIWULAN as $k => $nama): ?>
        <tr><td><?= e($nama) ?></td><td class="num"><?= rupiah($rekap['per_tw'][$k] ?? 0) ?></td></tr>
      <?php endforeach; ?>
      <tr><td>Belum ditetapkan triwulannya</td>
          <td class="num"><?= rupiah($rekap['per_tw']['belum'] ?? 0) ?></td></tr>
      </tbody>
      <tfoot><tr><td>Total</td><td class="num"><?= rupiah($rekap['total']) ?></td></tr></tfoot>
    </table>

    <table class="data" style="width:52%">
      <thead><tr><th colspan="2">Rekap per Kelompok Biaya</th></tr></thead>
      <tbody>
      <?php foreach ($rekap['per_kelompok'] as $kel => $n): ?>
        <tr><td><?= e($kel) ?></td><td class="num"><?= rupiah($n) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rekap['per_kelompok']): ?>
        <tr><td colspan="2" class="ctr">Belum ada data.</td></tr>
      <?php endif; ?>
      </tbody>
      <tfoot><tr><td>Total</td><td class="num"><?= rupiah($rekap['total']) ?></td></tr></tfoot>
    </table>
  </div>
<?php endif; ?>

<?php if ($tampil('monev')): ?>
  <h2 class="lembar <?= $lembar === 'semua' ? 'pecah' : '' ?>">
    C. MONITORING &amp; EVALUASI PELAKSANAAN PROGRAM KERJA
  </h2>
  <div class="ringkas">
    <div>Program terlaksana (ada bukti)
      <b><?= $nilai['per_status']['terlaksana'] ?> dari <?= $nilai['total'] ?> (<?= persen($nilai['porsi']) ?>)</b></div>
    <div>Lewat jadwal, belum ada bukti
      <b style="<?= $nilai['per_status']['tanpa_bukti'] > 0 ? 'color:#c62828' : '' ?>"><?= $nilai['per_status']['tanpa_bukti'] ?> program</b></div>
    <div>Pagu anggaran <b><?= rupiah($nilai['pagu']) ?></b></div>
    <div>Realisasi biaya <b><?= rupiah($nilai['realisasi']) ?></b> serapan <?= persen($nilai['serapan']) ?></div>
    <div><?= $nilai['selisih']['kode'] === 'kurang' ? 'Kekurangan dana' : 'Sisa dana' ?>
      <b style="<?= $nilai['selisih']['kode'] === 'kurang' ? 'color:#c62828' : '' ?>"><?= rupiah($nilai['selisih']['nilai']) ?></b>
      <?= $nilai['jml_kurang'] > 0 ? $nilai['jml_kurang'] . ' program melebihi pagu' : '' ?></div>
  </div>
  <table class="data">
    <colgroup>
      <col style="width:3%"><col style="width:22%"><col style="width:10%"><col style="width:10%">
      <col style="width:10%"><col style="width:15%"><col style="width:15%"><col style="width:15%">
    </colgroup>
    <thead>
      <tr>
        <th>No</th><th>Program Kerja</th><th>Biaya</th><th>Tanggal Pelaksanaan</th>
        <th>Status Pelaksanaan</th><th>Link Dokumen</th><th>Bukti Unggah Dokumen</th><th>Catatan / Kendala</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($monev as $p): $st = $p['status']; ?>
      <tr>
        <td class="ctr"><?= (int) $p['urut'] ?></td>
        <td>
          <b><?= e($p['kode_renop']) ?></b><?= trim((string) $p['kode_program']) !== '' ? ' · ' . e($p['kode_program']) : '' ?><br>
          <?= e(nama_program($p['program'])) ?>
          <?php if (pic_tampil($p) !== ''): ?>
            <br><span style="color:#656e69">PIC: <?= e(pic_tampil($p)) ?></span>
          <?php endif; ?>
        </td>
        <td class="num">
          <span style="color:#656e69">Pagu</span> <?= rupiah($p['total_anggaran']) ?><br>
          <span style="color:#656e69">Realisasi</span> <b><?= rupiah($p['realisasi_anggaran']) ?></b><br>
          <?php $sd = $p['selisih']; ?>
          <span style="color:<?= $sd['kode'] === 'kurang' ? '#c62828' : ($sd['kode'] === 'sisa' ? '#0a6b3d' : '#656e69') ?>">
            <?= e($sd['label']) ?><?= $sd['kode'] === 'pas' ? '' : ' ' . rupiah($sd['nilai']) ?>
          </span>
        </td>
        <td>
          <?php if ($p['tanggal']): ?>
            <?php foreach ($p['tanggal'] as $t): ?>
              <?= e(tanggal_id($t['tanggal'])) ?><?= $t['perkiraan'] ? '<span style="color:#9a7b12">*</span>' : '' ?><br>
            <?php endforeach; ?>
          <?php else: ?>–<?php endif; ?>
        </td>
        <td class="ctr">
          <b style="color:<?= ['hijau' => '#0a6b3d', 'merah' => '#c62828', 'kuning' => '#8a6a20', 'biru' => '#1565c0'][$st['warna']] ?? '#4b544f' ?>"><?= e($st['label']) ?></b>
          <?php if ($st['kode'] === 'tanpa_bukti'): ?>
            <br>lewat <?= $st['lewat'] ?> hari
          <?php elseif ($st['kode'] === 'terlaksana' && $p['tanggal_lapor']): ?>
            <br><span style="color:#656e69">dilaporkan <?= e(tanggal_id($p['tanggal_lapor'])) ?></span>
            <?php if ($p['telat_lapor']): ?><br><span style="color:#c62828">terlambat <?= $p['telat_lapor'] ?> hari</span><?php endif; ?>
          <?php endif; ?>
        </td>
        <td>
          <?php if ($p['tautan'] !== ''): ?>
            <a href="<?= e($p['tautan']) ?>" style="color:#1565c0"><?= e($p['tautan']) ?></a>
          <?php else: ?>–<?php endif; ?>
        </td>
        <td>
          <?php if ($p['berkas']): ?>
            <?php foreach ($p['berkas'] as $i => $b): ?>
              <?= $i + 1 ?>. <a style="color:#1565c0" href="<?= e($asalSitus . base_url('unduh-bukti.php?program=' . (int) $p['id'] . '&berkas=' . rawurlencode($b['berkas']))) ?>"><?= e($b['nama']) ?></a><br>
            <?php endforeach; ?>
          <?php else: ?>–<?php endif; ?>
        </td>
        <td><?= nl2br(e((string) $p['catatan_monev'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$monev): ?>
      <tr><td colspan="8" class="ctr" style="padding:18px">Belum ada program kerja untuk dipantau.</td></tr>
    <?php endif; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="2" style="text-align:right">TOTAL</td>
        <td class="num">Pagu <?= rupiah($nilai['pagu']) ?><br>Realisasi <?= rupiah($nilai['realisasi']) ?><br>
          <?= $nilai['selisih']['kode'] === 'kurang' ? 'Kekurangan' : 'Sisa' ?> <?= rupiah($nilai['selisih']['nilai']) ?></td>
        <td></td>
        <td class="ctr"><?= $nilai['per_status']['terlaksana'] ?> / <?= $nilai['total'] ?> terlaksana</td>
        <td colspan="3">Serapan anggaran <?= persen($nilai['serapan']) ?></td>
      </tr>
    </tfoot>
  </table>

  <div class="catatan">
    <b>Status pelaksanaan:</b> Terlaksana = sudah ada tautan dokumen atau berkas bukti ·
    Lewat jadwal, belum ada bukti = tanggal pelaksanaan terakhir sudah lewat tanpa bukti ·
    Sedang berjalan = hari ini di antara tanggal pertama dan terakhir · Terjadwal = tanggal belum tiba ·
    Belum dijadwalkan = tanggal pelaksanaan belum diisi.<br>
    Status dihitung pada tanggal cetak <?= e(tanggal_id(date('Y-m-d'))) ?>. Tanggal bertanda
    <span style="color:#9a7b12">*</span> masih perkiraan. Berkas bukti hanya dapat dibuka oleh pengguna SIRKAT yang berhak.
    Program yang ditolak komite tidak ikut dipantau.
  </div>
<?php endif; ?>

  <div class="ttd">
    <div class="kolom">
      <div class="peran">
        Mengetahui,<br>
        <?= e(APP_UNIT) ?><br>
        <?= e(APP_INST) ?>
      </div>
      <div class="garis"></div>
      <?= blok_ttd('lpmi') ?>
    </div>
    <div class="kolom">
      <div class="peran">
        Batam, <?= e(tanggal_id($dok['tanggal_susun'])) ?><br>
        Pejabat Penanggung Jawab<br>
        <?= e($dok['unit_nama']) ?>
      </div>
      <div class="garis"></div>
      <?= blok_ttd(penanda_tangan_unit_id((int) $dok['unit_id'], $dok['unit_nama'])) ?>
    </div>
  </div>

  <?php if ($dok['catatan_verifikasi']): ?>
    <div class="catatan" style="margin-top:14px">
      <b>Catatan verifikasi:</b> <?= nl2br(e($dok['catatan_verifikasi'])) ?>
    </div>
  <?php endif; ?>

</div>

<script>
  if (new URLSearchParams(location.search).get('cetak') === '1') {
    window.addEventListener('load', function () { setTimeout(window.print, 350); });
  }
</script>
</body>
</html>

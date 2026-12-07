<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/integrasi.php';
require __DIR__ . '/../lib/rekap.php';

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
    exit('Anda tidak berhak mencetak ringkasan unit lain.');
}

$periode = row('SELECT * FROM sirkat_periode WHERE id = ?', [(int) $dok['periode_id']])
    ?: ['tahun' => (int) $dok['tahun']];
$tahun = rentang_periode($periode);

$data  = ringkasan_data($rkatId, $_GET);
$blok  = ringkasan_blok($rkatId, $data);
$jmlItem = 0;
foreach ($blok as $bk) {
    foreach ($bk['baris'] as $r) { $jmlItem += $r['jenis'] === 'item' ? 1 : 0; }
}

$LEBAR_RINCI = [
    ['Uraian Item Biaya', '',      11.0],
    ['Vol',               'cacah', 2.5],
    ['Satuan',            'ctr',   4.0],
    ['Harga Satuan',      'num',   6.0],
    ['Frek (Keg.)',       'cacah', 3.0],
    ['Jumlah',            'num',   7.5],
];
$TOTAL_RINCI = array_sum(array_column($LEBAR_RINCI, 2));

$saringan = [];
if ($data['cari']   !== '') { $saringan[] = 'pencarian "' . $data['cari'] . '"'; }
if ($data['dari']   !== '') { $saringan[] = 'dari ' . tanggal_id($data['dari']); }
if ($data['sampai'] !== '') { $saringan[] = 'sampai ' . tanggal_id($data['sampai']); }

$logoFile = __DIR__ . '/../assets/img/logo-uis.png';
$logo = is_file($logoFile)
    ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile))
    : '';

catat_log('cetak_ringkasan_pdf', 'rkat', $rkatId, $dok['unit_nama']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Ringkasan · <?= e($dok['unit_nama']) ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<style>
  @page { size: A4 landscape; margin: 9mm 7mm 12mm; }

  * { box-sizing: border-box; }
  body {
    margin: 0; background: #e4ece6;
    font-family: "Segoe UI", Arial, sans-serif; font-size: 8pt; color: #1f2422;
  }
  .halaman {
    background: #fff; width: 297mm; min-height: 210mm;
    margin: 12px auto; padding: 9mm 7mm 12mm; box-shadow: 0 2px 12px rgba(0,0,0,.15);
  }

  .kop { display: flex; align-items: center; gap: 12px;
         border-bottom: 2.5pt solid #1c5649; padding-bottom: 7px; margin-bottom: 10px; }
  .kop img { width: 48px; height: 48px; }
  .kop .t1 { font-size: 12pt; font-weight: 700; color: #1c5649; letter-spacing: .3px; }
  .kop .t2 { font-size: 9.5pt; font-weight: 600; margin-top: 1px; }
  .kop .t3 { font-size: 7.4pt; color: #4b544f; margin-top: 2px; }
  .kop .kanan { margin-left: auto; text-align: right; font-size: 7.2pt; color: #4b544f; }

  .saringan {
    background: #f1f7f4; border: .6pt solid #ccd3ce; border-radius: 3px;
    padding: 6px 9px; font-size: 7.6pt; color: #4b544f; margin-bottom: 9px;
  }
  .saringan b { color: #1c5649; }

  table.data { width: 100%; border-collapse: collapse; font-size: 6.6pt; table-layout: fixed; }
  table.data th {
    background: #1c5649; color: #fff; font-weight: 600; font-size: 5.6pt;
    text-transform: uppercase; letter-spacing: 0;
    padding: 4px 2px; text-align: center; border: .4pt solid #000;
    vertical-align: middle; overflow-wrap: anywhere;
  }
  table.data td { padding: 2.5px 3px; border: .4pt solid #000; vertical-align: top;
                  overflow-wrap: anywhere; }
  table.data .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  table.data .ctr { text-align: center; }
  table.data .cacah {
    text-align: center;
    font-variant-numeric: tabular-nums; white-space: nowrap;
  }
  table.data td.cacah { vertical-align: top; }
  table.data th.cacah { vertical-align: middle; white-space: normal; }
  table.data th.num, table.data th.ctr { text-align: center; }
  table.data th.num { white-space: normal; }
  table.data .kode { font-family: Consolas, "Courier New", monospace; font-size: 5.5pt;
                     overflow-wrap: normal; word-break: normal; }
  table.data .kecil { font-size: 6.1pt; color: #3d4541; }
  table.data .narasi { white-space: pre-line; }

  table.data > tbody > tr.program > td { border-top: .9pt solid #000; }
  .no-program { font-weight: 700; }
  table.data td.sel-rinci { padding: 0; }
  table.rinci { width: 100%; border-collapse: collapse; table-layout: fixed;
                border-style: hidden; }

  table.data td.kegiatan { background: #f3f7f5; font-weight: 700; }
  table.data td.kegiatan .label { font-size: 5.6pt; letter-spacing: .04em; color: #1c5649;
                                  border: .5pt solid #b9cfc5; border-radius: 2px; padding: 0 3px; }
  table.data td.kegiatan .lemah { font-weight: 400; color: #656e69; }
  table.data td.uraian { padding-left: calc(3px + 1.7em); text-indent: -1.7em; }
  table.data td.uraian.dalam { padding-left: calc(9px + 1.7em); }
  table.data td.uraian .no { display: inline-block; width: 1.7em; text-indent: 0; color: #656e69; }
  table.data .atcost { font-size: 5.4pt; font-weight: 700; color: #8a6a20; border: .5pt solid #e3cf9a;
                       border-radius: 2px; padding: 0 2px; text-indent: 0; display: inline-block; }
  table.data td.total-program { background: #f1f7f4; font-weight: 700; }

  table.data tr.total > td {
    background: #e4ece6; font-weight: 700; border-top: 1pt solid #1c5649;
  }

  .kaki { margin-top: 12px; padding-top: 6px; border-top: .6pt solid #ccd3ce;
          font-size: 7pt; color: #656e69; display: flex; justify-content: space-between; }

  .bar {
    position: sticky; top: 0; z-index: 9; display: flex; align-items: center; gap: 12px;
    background: #1c5649; color: #fff; padding: 9px 16px; font-size: 8.5pt;
  }
  .bar .kanan { margin-left: auto; }
  .bar button {
    background: #e8dcc4; color: #0b2922; border: 0; border-radius: 4px;
    padding: 5px 12px; font: inherit; font-weight: 700; cursor: pointer;
  }
  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .halaman { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    table.data { page-break-inside: auto; }
    table.rinci tr { page-break-inside: avoid; break-inside: avoid; }
    table.data tr.total { page-break-inside: avoid; break-inside: avoid; }
    thead { display: table-header-group; }
  }
</style>
</head>
<body>

<div class="bar">
  <b>Pratinjau Cetak</b>
  <span>Pilih <i>Save as PDF</i> pada dialog cetak.
        Ukuran kertas <b>A4</b>, orientasi <b>Landscape</b>.</span>
  <span class="kanan"><button onclick="window.print()">Cetak / Simpan PDF</button></span>
</div>

<div class="halaman">

  <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div>
      <div class="t1"><?= e(mb_strtoupper(APP_INST)) ?></div>
      <div class="t2">RINGKASAN PROGRAM KERJA &amp; ANGGARAN <?= e($tahun) ?></div>
      <div class="t3"><?= e($dok['unit_nama']) ?> · satu blok = satu program, rincian biaya per kegiatan dan item</div>
    </div>
    <div class="kanan">
      Dicetak <?= e(tanggal_id(date('Y-m-d'))) ?> <?= e(date('H:i')) ?><br>
      oleh <?= e(user()['nama'] ?? '—') ?><br>
      <?= e(APP_NAME) ?> v<?= APP_VER ?>
    </div>
  </div>

  <div class="saringan">
    <b>Saringan:</b>
    <?= $saringan
          ? e(implode(', ', $saringan)) . ' — <b>' . count($data['program']) . '</b> dari '
            . $data['semula'] . ' program'
          : 'tanpa saringan — seluruh <b>' . $data['semula'] . '</b> program unit ini' ?>
    · <b><?= angka($jmlItem) ?></b> item biaya
  </div>

<?php if (!$blok): ?>
  <p>Tidak ada program yang cocok dengan saringan ini.</p>
<?php else: ?>
  <table class="data">
    <thead>
      <tr>
        <th style="width:2%">No</th>
        <th style="width:6%">Kode Renop</th>
        <th style="width:8.5%">Nama Program</th>
        <th style="width:4.5%">Baseline</th>
        <th style="width:6.5%">Tahapan Aktivitas</th>
        <th style="width:4.5%">KPI</th>
        <th style="width:3.5%">PIC</th>
        <th class="num" style="width:3%">JWD (Jam)</th>
        <th style="width:5.5%">Waktu Pelaksanaan</th>
        <?php
          foreach ($LEBAR_RINCI as [$judul, $kelas, $lebar]): ?>
          <th class="<?= $kelas ?>" style="width:<?= $lebar ?>%"><?= $judul ?></th>
        <?php endforeach; ?>
        <th style="width:9.5%">Saran Perbaikan</th>
        <th style="width:8%">Catatan Keputusan</th>
        <th class="ctr" style="width:4.5%">Keputusan Komite</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($blok as $bk):
        $p   = $bk['program'];
        $stK = STATUS_KOMITE[$p['status_komite'] ?? 'menunggu'] ?? STATUS_KOMITE['menunggu'];
    ?>
      <tr class="program">
        <td class="ctr"><span class="no-program"><?= e($bk['label']) ?></span></td>
        <td class="kode">
          <?= e($p['kode_renop']) ?>
          <?php if (trim((string) $p['kode_program']) !== ''): ?>
            <span class="kecil" style="display:block"><?= e($p['kode_program']) ?></span>
          <?php endif; ?>
        </td>
        <td><?= e(nama_program((string) $p['program'])) ?></td>
        <td class="kecil"><?= e((string) ($p['baseline'] ?? '')) ?></td>
        <td class="kecil"><?= e((string) ($p['mekanisme'] ?? '')) ?></td>
        <td class="kecil"><?= e((string) ($p['kpi'] ?? '')) ?></td>
        <td class="kecil"><?= e(pic_tampil($p)) ?></td>
        <td class="ctr"><?= $p['lama_jam'] !== null ? angka_target($p['lama_jam']) : '' ?></td>
        <td class="kecil"><?= implode('<br>', array_map('e', ringkasan_tanggal($bk['tanggal']))) ?></td>

        <td colspan="6" class="sel-rinci">
          <table class="rinci">
            <colgroup>
              <?php foreach ($LEBAR_RINCI as [, , $lebar]): ?>
                <col style="width:<?= round($lebar / $TOTAL_RINCI * 100, 3) ?>%">
              <?php endforeach; ?>
            </colgroup>
            <?php foreach ($bk['baris'] as $r): ?>
            <tr>
              <?php if ($r['jenis'] === 'kegiatan'): ?>
                <td colspan="5" class="kegiatan">
                  <?php if ($r['nama'] !== ''): ?>
                    <?= e($r['huruf']) ?>. <span class="label">KEGIATAN</span> <?= e($r['nama']) ?>
                  <?php else: ?>
                    <i class="lemah">Belum dimasukkan ke kegiatan</i>
                  <?php endif; ?>
                  <span class="lemah">· <?= $r['item'] ?> item</span>
                </td>
                <td class="num kegiatan"><?= rupiah($r['subtotal']) ?></td>
              <?php elseif ($r['jenis'] === 'item'): $it = $r['it']; ?>
                <td class="uraian<?= $bk['pakai_kegiatan'] ? ' dalam' : '' ?>"><span class="no"><?= $r['no'] ?>.</span><?= e($it['uraian']) ?><?php
                  if ($it['at_cost']): ?> <span class="atcost">AT COST</span><?php endif; ?></td>
                <td class="cacah"><?= angka_target($it['volume']) ?></td>
                <td class="ctr"><?= e($it['satuan']) ?></td>
                <td class="num"><?= rupiah($it['harga_satuan']) ?></td>
                <td class="cacah"><?= angka_target($it['frekuensi']) ?></td>
                <td class="num"><b><?= rupiah($it['jumlah']) ?></b></td>
              <?php elseif ($r['jenis'] === 'kosong'): ?>
                <td colspan="5"><i class="kecil">Belum ada rincian item biaya</i></td>
                <td></td>
              <?php else: ?>
                <td colspan="5" class="total-program" style="text-align:right">Total biaya program<?php
                  if ($bk['tolak']): ?> (ditolak — tidak dihitung pada TOTAL)<?php endif; ?></td>
                <td class="num total-program"><?= rupiah($p['total_anggaran']) ?></td>
              <?php endif; ?>
            </tr>
            <?php endforeach; ?>
          </table>
        </td>

        <td class="kecil narasi"><?= e(trim((string) ($p['rekomendasi'] ?? ''))) ?></td>
        <td class="kecil narasi"><?= e(trim((string) ($p['catatan_komite'] ?? ''))) ?></td>
        <td class="ctr kecil"><?= e($stK['label']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tbody>
      <tr class="total">
        <td colspan="14" style="text-align:right">
          TOTAL<?= $data['tersaring'] ? ' (hasil saringan)' : '' ?><?php
          if (($data['ditolak'] ?? 0) > 0): ?>
          <span class="kecil">di luar <?= angka($data['ditolak']) ?> program
          ditolak senilai <?= rupiah($data['nilai_tolak']) ?></span><?php endif; ?>
        </td>
        <td class="num"><?= rupiah($data['total']) ?></td>
        <td colspan="3"></td>
      </tr>
    </tbody>
  </table>

  <p class="kecil" style="margin:8px 0 0">
    Tanggal bertanda <b>*</b> masih perkiraan hasil alih dari jadwal triwulan,
    belum tanggal kegiatan yang ditetapkan unit.
  </p>
<?php endif; ?>

  <div class="kaki">
    <span><?= e(APP_INST) ?> · Ringkasan RKAT <?= e($tahun) ?> · <?= e($dok['unit_nama']) ?></span>
    <span><?= angka(count($data['program'])) ?> program ·
          <?= angka($jmlItem) ?> item biaya · <?= rupiah($data['total']) ?></span>
  </div>
</div>
</body>
</html>

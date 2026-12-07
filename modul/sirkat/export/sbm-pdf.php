<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';

mulai_sesi();
wajib_masuk();

$cari     = trim((string) ($_GET['q'] ?? ''));
$kelompok = trim((string) ($_GET['kelompok'] ?? ''));
$sql = 'SELECT * FROM sirkat_ref_sbm WHERE 1';
$par = [];
if ($cari !== '') {
    $sql .= ' AND (kode LIKE ? OR uraian LIKE ? OR kategori LIKE ? OR program_kegiatan LIKE ?)';
    $s = '%' . $cari . '%';
    array_push($par, $s, $s, $s, $s);
}
if ($kelompok !== '') {
    $sql .= ' AND kelompok = ?';
    $par[] = $kelompok;
}
$daftar = rows($sql . ' ORDER BY kelompok, kategori, kode', $par);

$pohon = [];
foreach ($daftar as $s) {
    $kel = trim((string) $s['kelompok']) !== '' ? trim((string) $s['kelompok']) : '(Tanpa kelompok biaya)';
    $coa = trim((string) $s['kategori']) !== '' ? trim((string) $s['kategori']) : '(Tanpa akun COA)';
    $pohon[$kel][$coa][] = $s;
}
$jmlCoa = array_sum(array_map('count', $pohon));

$saringan = [];
if ($cari !== '')     { $saringan[] = 'pencarian "' . $cari . '"'; }
if ($kelompok !== '') { $saringan[] = 'kelompok biaya ' . $kelompok; }

$logoFile = __DIR__ . '/../assets/img/logo-uis.png';
$logo = is_file($logoFile)
    ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile))
    : '';

catat_log('cetak_sbm_pdf', 'ref_sbm', 0, $saringan ? implode(', ', $saringan) : 'seluruh SBM');

$huruf = static fn(int $i): string => $i < 26 ? chr(65 + $i) : chr(64 + intdiv($i, 26)) . chr(65 + $i % 26);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Standar Biaya Masukan · <?= e(APP_INST) ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<style>
  @page { size: A4 portrait; margin: 12mm 11mm 14mm; }

  * { box-sizing: border-box; }
  body {
    margin: 0; background: #e4ece6;
    font-family: "Segoe UI", Arial, sans-serif; font-size: 9pt; color: #1f2422;
  }
  .halaman {
    background: #fff; width: 210mm; min-height: 297mm;
    margin: 12px auto; padding: 12mm 11mm 14mm; box-shadow: 0 2px 12px rgba(0,0,0,.15);
  }

  .kop { display: flex; align-items: center; gap: 12px;
         border-bottom: 2.5pt solid #1c5649; padding-bottom: 7px; margin-bottom: 10px; }
  .kop img { width: 50px; height: 50px; }
  .kop .t1 { font-size: 12.5pt; font-weight: 700; color: #1c5649; letter-spacing: .3px; }
  .kop .t2 { font-size: 10pt; font-weight: 600; margin-top: 1px; }
  .kop .t3 { font-size: 7.6pt; color: #4b544f; margin-top: 2px; }
  .kop .kanan { margin-left: auto; text-align: right; font-size: 7.4pt; color: #4b544f; }

  .saringan {
    background: #f1f7f4; border: .6pt solid #ccd3ce; border-radius: 3px;
    padding: 6px 9px; font-size: 8pt; color: #4b544f; margin-bottom: 10px;
  }
  .saringan b { color: #1c5649; }

  table.ringkas { width: 100%; border-collapse: collapse; font-size: 8.4pt; margin-bottom: 12px; }
  table.ringkas th, table.ringkas td { border: .4pt solid #9fb2a8; padding: 3px 6px; }
  table.ringkas th { background: #1c5649; color: #fff; font-weight: 600; font-size: 7.6pt;
                     text-transform: uppercase; letter-spacing: .03em; }
  table.ringkas td.n { text-align: center; width: 18%; }
  table.ringkas tfoot td { background: #e4ece6; font-weight: 700; }

  .kelompok {
    margin: 14px 0 6px; padding: 6px 10px;
    background: #e3efe8; border-left: 4pt solid #1c5649; border-radius: 2px;
    display: flex; align-items: baseline; gap: 8px;
    break-after: avoid; page-break-after: avoid;
  }
  .kelompok .judul { font-size: 10.5pt; font-weight: 700; color: #0f332b; }
  .kelompok .info { margin-left: auto; font-size: 7.8pt; color: #4b544f; white-space: nowrap; }

  table.data { width: 100%; border-collapse: collapse; font-size: 8.6pt; margin-bottom: 4px; }
  table.data th {
    background: #1c5649; color: #fff; font-weight: 600; font-size: 7.4pt;
    text-transform: uppercase; letter-spacing: .03em; padding: 4px 5px;
    border: .4pt solid #1c5649; text-align: center;
  }
  table.data td { border: .4pt solid #9fb2a8; padding: 3px 6px; vertical-align: top; }
  table.data tr { break-inside: avoid; page-break-inside: avoid; }
  table.data tr.coa td {
    background: #f3f7f5; font-weight: 700; color: #0f332b; padding: 4px 6px;
    border-top: .8pt solid #6f8f80;
  }
  table.data tr.coa .kode {
    font-family: Consolas, "Courier New", monospace; font-size: 7.8pt; font-weight: 600;
    background: #dcebe3; color: #1c5649; padding: 0 4px; border-radius: 2px; margin-right: 4px;
  }
  table.data tr.coa .jml { float: right; font-weight: 400; color: #4b544f; font-size: 7.8pt; }
  table.data td.no { text-align: center; color: #656e69; width: 7%; }
  table.data td.sat { width: 13%; }
  table.data td.tarif { width: 17%; text-align: right; white-space: nowrap; font-weight: 700;
                        font-variant-numeric: tabular-nums; }
  table.data .program { display: block; margin-top: 1px; font-size: 7.6pt; color: #656e69; }
  .manual { font-size: 7.4pt; font-weight: 700; color: #8a6a20; border: .5pt solid #e3cf9a;
            background: #faf3e2; border-radius: 2px; padding: 0 4px; }

  .kaki { margin-top: 14px; padding-top: 6px; border-top: .6pt solid #ccd3ce;
          font-size: 7.4pt; color: #656e69; display: flex; justify-content: space-between; }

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
    thead { display: table-header-group; }
  }
</style>
</head>
<body>

<div class="bar">
  <b>Pratinjau Cetak</b>
  <span>Pilih <i>Save as PDF</i> pada dialog cetak. Ukuran kertas <b>A4</b>, orientasi <b>Portrait</b>.</span>
  <span class="kanan"><button onclick="window.print()">Cetak / Simpan PDF</button></span>
</div>

<div class="halaman">

  <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div>
      <div class="t1"><?= e(mb_strtoupper(APP_INST)) ?></div>
      <div class="t2">STANDAR BIAYA MASUKAN (SBM) UIS 2026</div>
      <div class="t3">Disusun per Kelompok Biaya dan Akun COA</div>
    </div>
    <div class="kanan">
      Dicetak <?= e(tanggal_id(date('Y-m-d'))) ?> <?= e(date('H:i')) ?><br>
      oleh <?= e(user()['nama'] ?? '—') ?><br>
      <?= e(APP_NAME) ?> v<?= APP_VER ?>
    </div>
  </div>

  <div class="saringan">
    <b>Saringan:</b>
    <?= $saringan ? e(implode(', ', $saringan)) : 'tanpa saringan — seluruh Standar Biaya Masukan' ?>
    · <b><?= angka(count($pohon)) ?></b> kelompok biaya · <b><?= angka($jmlCoa) ?></b> akun COA
    · <b><?= angka(count($daftar)) ?></b> item
  </div>

<?php if (!$daftar): ?>
  <p>Tidak ada item SBM yang cocok dengan saringan ini.</p>
<?php else: ?>

  <?php if (count($pohon) > 1): ?>
    <table class="ringkas">
      <thead><tr><th style="text-align:left">Kelompok Biaya</th><th>Akun COA</th><th>Item</th></tr></thead>
      <tbody>
        <?php $i = 0; foreach ($pohon as $kel => $daftarCoa): ?>
          <tr>
            <td><?= e($huruf($i++) . '. ' . $kel) ?></td>
            <td class="n"><?= angka(count($daftarCoa)) ?></td>
            <td class="n"><?= angka(array_sum(array_map('count', $daftarCoa))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td>Jumlah</td><td class="n"><?= angka($jmlCoa) ?></td><td class="n"><?= angka(count($daftar)) ?></td></tr></tfoot>
    </table>
  <?php endif; ?>

  <?php $i = 0; foreach ($pohon as $kel => $daftarCoa):
        $jmlKel = array_sum(array_map('count', $daftarCoa)); ?>
    <div class="kelompok">
      <span class="judul"><?= e($huruf($i++) . '. ' . $kel) ?></span>
      <span class="info"><?= angka(count($daftarCoa)) ?> akun COA · <?= angka($jmlKel) ?> item</span>
    </div>
    <table class="data">
      <thead>
        <tr>
          <th>No</th>
          <th>Keterangan Kegiatan</th>
          <th>Satuan</th>
          <th>Tarif Biaya</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daftarCoa as $coa => $item):
              $kodeCoa = preg_match('/^(\d{3,20})\s*-\s*(.+)$/u', $coa, $m) ? $m[1] : '';
              $namaCoa = $kodeCoa !== '' ? $m[2] : $coa; ?>
          <tr class="coa">
            <td colspan="4">
              <?php if ($kodeCoa !== ''): ?><span class="kode"><?= e($kodeCoa) ?></span><?php endif; ?>
              <?= e($namaCoa) ?>
              <span class="jml"><?= angka(count($item)) ?> item</span>
            </td>
          </tr>
          <?php $n = 0; foreach ($item as $s):
                $atCost = stripos((string) $s['kategori'], 'AT COST') !== false; ?>
            <tr>
              <td class="no"><?= ++$n ?></td>
              <td>
                <?= e((string) $s['uraian']) ?>
                <?php if (trim((string) $s['program_kegiatan']) !== ''): ?>
                  <span class="program">Program: <?= e((string) $s['program_kegiatan']) ?></span>
                <?php endif; ?>
              </td>
              <td class="sat"><?= e((string) ($s['satuan'] ?: '—')) ?></td>
              <td class="tarif"><?= $atCost ? '<span class="manual">diisi manual</span>' : rupiah($s['harga']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endforeach; ?>
<?php endif; ?>

  <div class="kaki">
    <span><?= e(APP_INST) ?> · Standar Biaya Masukan UIS 2026</span>
    <span><?= angka(count($pohon)) ?> kelompok · <?= angka($jmlCoa) ?> akun COA · <?= angka(count($daftar)) ?> item</span>
  </div>
</div>
</body>
</html>

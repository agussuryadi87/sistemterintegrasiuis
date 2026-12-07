<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/rekap.php';
require __DIR__ . '/../lib/penanda-tangan.php';

mulai_sesi();
wajib_masuk();

if (!can('lihat_semua_unit')) {
    http_response_code(403);
    exit('Anda tidak berhak mencetak rekapitulasi lintas unit.');
}

$periode = periode_aktif();
if (!$periode) {
    exit('Belum ada periode anggaran.');
}

$f     = rekap_saringan($_GET);
$baris = rekap_ambil($f, (int) $periode['id']);
$pohon = rekap_pohon($baris);
$tahun = rentang_periode($periode);

$bawaRab   = ($_GET['rab']   ?? '1') === '1';
$pisahHal  = ($_GET['pisah'] ?? '1') === '1';

$item = $bawaRab ? rekap_rab_item(array_column($baris, 'program_id')) : [];

$total = 0.0;
foreach ($baris as $b) {
    $total += (float) $b['anggaran'];
}
$jmlItem = array_sum(array_column($baris, 'jumlah_item'));

$tanpaItem = 0;
foreach ($baris as $b) {
    if ((int) $b['jumlah_item'] === 0) {
        $tanpaItem++;
    }
}

$logoFile = __DIR__ . '/../assets/img/logo-uis.png';
$logo = is_file($logoFile) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile)) : '';

catat_log('cetak_program_rab', 'rkat', 0, rekap_ringkas_saringan($f));

$tautan = static function (array $ganti) use ($f, $bawaRab, $pisahHal): string {
    $p = array_merge([
        'induk' => $f['induk'], 'jenis' => $f['jenis'], 'status' => $f['status'],
        'pri' => $f['pri'], 'dari' => $f['dari'], 'sampai' => $f['sampai'], 'q' => $f['q'],
        'rab' => $bawaRab ? '1' : '0', 'pisah' => $pisahHal ? '1' : '0',
    ], $ganti);
    $p = array_filter($p, static fn($v) => $v !== '' && $v !== [] && $v !== null);
    return base_url('export/rekap-program.php?' . http_build_query($p));
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Program Kerja dan Rincian Anggaran <?= e($tahun) ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<style>
  @page { size: A4 portrait; margin: 12mm 10mm 14mm; }

  * { box-sizing: border-box; }
  body {
    margin: 0; background: #e4ece6;
    font-family: "Segoe UI", Arial, sans-serif; font-size: 9pt; color: #1f2422;
  }
  .halaman {
    background: #fff; width: 210mm; min-height: 297mm;
    margin: 12px auto; padding: 12mm 10mm 14mm; box-shadow: 0 2px 12px rgba(0,0,0,.15);
  }

  .kop { display: flex; align-items: center; gap: 12px;
         border-bottom: 2.5pt solid #1c5649; padding-bottom: 7px; margin-bottom: 12px; }
  .kop img { width: 54px; height: 54px; }
  .kop .t1 { font-size: 13pt; font-weight: 700; color: #1c5649; letter-spacing: .3px; }
  .kop .t2 { font-size: 10pt; font-weight: 600; margin-top: 1px; }
  .kop .t3 { font-size: 7.6pt; color: #4b544f; margin-top: 2px; }
  .kop .kanan { margin-left: auto; text-align: right; font-size: 7.4pt; color: #4b544f; }

  h2.bagian {
    font-size: 10.5pt; color: #1c5649; margin: 15px 0 7px;
    border-left: 3.5pt solid #4f9281; padding-left: 8px;
  }

  .saringan {
    background: #f1f7f4; border: .6pt solid #ccd3ce; border-radius: 3px;
    padding: 7px 10px; font-size: 8pt; color: #4b544f; margin-bottom: 12px;
  }
  .saringan b { color: #1c5649; }

  .ringkas { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
  .ringkas > div { flex: 1 1 120px; border: .6pt solid #ccd3ce; border-radius: 3px; padding: 7px 10px; }
  .ringkas .l { font-size: 7pt; text-transform: uppercase; letter-spacing: .05em; color: #656e69; }
  .ringkas .v { font-size: 12pt; font-weight: 700; color: #1c5649; margin-top: 2px; }

  .induk {
    background: #1c5649; color: #fff; padding: 6px 10px; margin: 14px 0 0;
    display: flex; align-items: baseline; gap: 10px;
  }
  .induk .n { font-size: 10pt; font-weight: 700; }
  .induk .k { margin-left: auto; font-size: 9.5pt; font-weight: 700; }
  .induk .s { font-size: 7.4pt; opacity: .85; }

  .unit {
    background: #e4ece6; border-left: 3pt solid #4f9281;
    padding: 5px 10px; margin-top: 9px;
    display: flex; align-items: baseline; gap: 10px;
  }
  .unit .n { font-weight: 700; color: #1c5649; font-size: 9pt; }
  .unit .s { font-size: 7.4pt; color: #4b544f; }
  .unit .k { margin-left: auto; font-weight: 700; font-size: 9pt; }

  .program { margin-top: 7px; padding: 4px 0 3px; border-bottom: .6pt solid #ccd3ce; }
  .program .baris { display: flex; align-items: baseline; gap: 7px; }
  .program .kode {
    font-family: Consolas, "Courier New", monospace; font-size: 7.6pt;
    background: #eaf1ec; border: .4pt solid #ccd3ce; border-radius: 2px; padding: 0 4px;
    white-space: nowrap;
  }
  .program .nm { font-weight: 600; font-size: 8.6pt; }
  .program .k { margin-left: auto; font-weight: 700; white-space: nowrap; }
  .pri {
    font-size: 6.8pt; font-weight: 700; padding: 1px 5px; border-radius: 2px;
    border: .4pt solid #ccd3ce; background: #fff; white-space: nowrap;
  }
  .pri-P1 { background: #fdecec; border-color: #e5a6a6; color: #9c2323; }
  .pri-P2 { background: #fff5e6; border-color: #e3bd86; color: #8a6a20; }
  .pri-P3 { background: #e9f2fc; border-color: #a8c6e6; color: #14508f; }
  .pri-Rutin { background: #eff9f3; border-color: #a5d6bb; color: #0b6b3c; }
  .pri-NR { background: #f2edfb; border-color: #c0acdf; color: #4b2a83; }

  table.data { width: 100%; border-collapse: collapse; font-size: 7.8pt; margin: 3px 0 2px; }
  table.data th {
    background: #2a6b5c; color: #fff; font-weight: 600; font-size: 6.9pt;
    text-transform: uppercase; letter-spacing: .04em;
    padding: 3px 5px; text-align: center; vertical-align: middle;
    border: .4pt solid #000;
  }
  table.data td { padding: 3px 5px; border: .4pt solid #000; vertical-align: top; }
  table.data tbody tr:nth-child(even) td { background: #f7f8f6; }
  table.data .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  table.data .ctr { text-align: center; }
  table.data th.num, table.data th.ctr { text-align: center; }
  table.data .cacah {
    text-align: center;
    font-variant-numeric: tabular-nums; white-space: nowrap;
  }
  table.data td.cacah { vertical-align: top; }
  table.data th.cacah { vertical-align: middle; }
  table.data tfoot td { background: #eaf1ec; font-weight: 700; }
  .acuan { color: #5f6e66; font-size: 6.9pt; display: block; }

  .kosong-rab {
    font-size: 7.6pt; color: #9c2323; background: #fdecec;
    border: .4pt solid #e5a6a6; border-radius: 2px; padding: 3px 7px; margin: 3px 0 2px;
  }

  .jumlah-akhir {
    margin-top: 16px; border: 1pt solid #1c5649; background: #e4ece6;
    padding: 9px 12px; display: flex; align-items: baseline; gap: 12px;
  }
  .jumlah-akhir .l { font-weight: 700; color: #1c5649; font-size: 10pt; }
  .jumlah-akhir .v { margin-left: auto; font-weight: 700; font-size: 13pt; color: #1c5649; }

  .ttd { margin-top: 20px; display: flex; gap: 24px; }
  .ttd > div { flex: 1; text-align: center; font-size: 8pt; }
  .ttd .jab { min-height: 54px; }
  .ttd .grs { border-top: .6pt solid #1f2422; padding-top: 3px; margin-top: 44px; }
  .ttd .ttd-nama  { font-weight: 700; }
  .ttd .ttd-nomor { font-weight: 400; font-size: 7.2pt; }

  .kaki { margin-top: 14px; padding-top: 7px; border-top: .6pt solid #ccd3ce;
          font-size: 7.2pt; color: #656e69; display: flex; justify-content: space-between; }

  .bar {
    position: sticky; top: 0; z-index: 9; display: flex; align-items: center; gap: 12px;
    background: #1c5649; color: #fff; padding: 9px 16px; font-size: 8.5pt; flex-wrap: wrap;
  }
  .bar .kanan { margin-left: auto; display: flex; gap: 8px; align-items: center; }
  .bar a.putih { color: #fff; text-decoration: underline; }
  .bar button {
    background: #e8dcc4; color: #0b2922; border: 0; border-radius: 4px;
    padding: 5px 12px; font: inherit; font-weight: 700; cursor: pointer;
  }
  .bar .awas { background: #8a6a20; border-radius: 3px; padding: 3px 8px; }

  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .halaman { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    .pecah { page-break-before: always; }
    table.data { page-break-inside: auto; }
    table.data tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
    .unit, .program, .induk { page-break-after: avoid; page-break-inside: avoid; }
    .jumlah-akhir, .ttd { page-break-inside: avoid; }
  }
</style>
</head>
<body>

<div class="bar">
  <b>Pratinjau Cetak</b>
  <span>Pilih <i>Save as PDF</i> pada dialog cetak.
        Ukuran kertas <b>A4</b>, orientasi <b>Portrait</b>.</span>
  <?php if ($bawaRab && count($baris) > 120): ?>
    <span class="awas">
      <?= angka(count($baris)) ?> program &amp; <?= angka($jmlItem) ?> item —
      cetakan ini akan sangat tebal. Saring dahulu bila hanya satu fakultas yang dibahas.
    </span>
  <?php endif; ?>
  <span class="kanan">
    <a class="putih" href="<?= e($tautan(['rab' => $bawaRab ? '0' : '1'])) ?>">
      <?= $bawaRab ? 'Tanpa rincian anggaran' : 'Sertakan rincian anggaran' ?>
    </a>
    <a class="putih" href="<?= e($tautan(['pisah' => $pisahHal ? '0' : '1'])) ?>">
      <?= $pisahHal ? 'Jangan pisah halaman' : 'Pisah halaman per fakultas' ?>
    </a>
    <button onclick="window.print()">Cetak / Simpan PDF</button>
  </span>
</div>

<div class="halaman">

  <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div>
      <div class="t1"><?= e(mb_strtoupper(APP_INST)) ?></div>
      <div class="t2">PROGRAM KERJA DAN RINCIAN ANGGARAN TAHUN <?= e($tahun) ?></div>
      <div class="t3">Bahan rapat pleno · disusun menurut fakultas, lembaga, dan unit perencana</div>
    </div>
    <div class="kanan">
      Dicetak <?= e(tanggal_id(date('Y-m-d'))) ?> <?= e(date('H:i')) ?><br>
      oleh <?= e(user()['nama'] ?? '—') ?><br>
      <?= e(APP_NAME) ?> v<?= APP_VER ?>
    </div>
  </div>

  <div class="saringan"><b>Saringan:</b> <?= e(rekap_ringkas_saringan($f)) ?></div>

  <div class="ringkas">
    <div>
      <div class="l">Total usulan</div>
      <div class="v"><?= rupiah($total) ?></div>
    </div>
    <div>
      <div class="l">Unit perencana</div>
      <div class="v"><?= array_sum(array_map(static fn($g) => count($g['unit']), $pohon)) ?></div>
    </div>
    <div>
      <div class="l">Program kerja</div>
      <div class="v"><?= angka(count($baris)) ?></div>
    </div>
    <div>
      <div class="l">Item anggaran</div>
      <div class="v"><?= angka($jmlItem) ?></div>
    </div>
  </div>

  <?php if ($tanpaItem > 0): ?>
    <div class="kosong-rab">
      <b><?= angka($tanpaItem) ?> program</b> belum memiliki satu pun item rincian anggaran.
      Program tersebut tetap dicantumkan dan ditandai, agar tidak luput dari pembahasan.
    </div>
  <?php endif; ?>

<?php if (!$baris): ?>
  <p style="padding:30px;text-align:center;color:#656e69">
    Tidak ada program yang cocok dengan saringan ini.
  </p>
<?php else: ?>

  <?php $nomorInduk = 0; foreach ($pohon as $namaInduk => $g): $nomorInduk++; ?>
    <div class="induk <?= ($pisahHal && $nomorInduk > 1) ? 'pecah' : '' ?>">
      <span class="n"><?= $nomorInduk ?>. <?= e($namaInduk) ?></span>
      <span class="s"><?= count($g['unit']) ?> unit · <?= $g['program'] ?> program</span>
      <span class="k"><?= rupiah($g['total']) ?></span>
    </div>

    <?php $nomorUnit = 0; foreach ($g['unit'] as $u): $nomorUnit++; ?>
      <div class="unit">
        <span class="n"><?= $nomorInduk ?>.<?= $nomorUnit ?> <?= e($u['nama']) ?></span>
        <span class="s"><?= e($u['jenis']) ?> ·
          <?= count($u['program']) ?> program ·
          <?= e(STATUS_DOK[$u['status']]['label'] ?? $u['status']) ?></span>
        <span class="k"><?= rupiah($u['total']) ?></span>
      </div>

      <?php $nomorProgram = 0; foreach ($u['program'] as $p): $nomorProgram++;
            $pid  = (int) $p['program_id'];
            $isi  = $item[$pid] ?? [];
            $kelasPri = 'pri-' . ($p['prioritas'] === 'Non-Renop' ? 'NR' : $p['prioritas']);
      ?>
        <div class="program">
          <div class="baris">
            <span class="pri <?= e($kelasPri) ?>"><?= e($p['prioritas']) ?></span>
            <span class="kode"><?= e($p['kode_program'] ?: $p['kode_renop']) ?></span>
            <span class="nm"><?= $nomorInduk ?>.<?= $nomorUnit ?>.<?= $nomorProgram ?>
              <?= e(nama_program($p['program'])) ?></span>
            <span class="k"><?= rupiah($p['anggaran']) ?></span>
          </div>
        </div>

        <?php if (!$bawaRab): ?>
                  <?php elseif (!$isi): ?>
          <div class="kosong-rab">Belum ada rincian anggaran untuk program ini.</div>
        <?php else: ?>
          <table class="data">
            <thead>
              <tr>
                <th style="width:4%" class="ctr">No</th>
                <th>Uraian Item Biaya</th>
                <th style="width:8%" class="cacah">Volume</th>
                <th style="width:11%">Satuan</th>
                <th style="width:15%" class="num">Harga Satuan</th>
                <th style="width:6%" class="ctr">TW</th>
                <th style="width:16%" class="num">Jumlah</th>
              </tr>
            </thead>
            <tbody>
            <?php $n = 0; foreach ($isi as $it): $n++; ?>
              <tr>
                <td class="ctr"><?= $n ?></td>
                <td>
                  <?= e($it['uraian']) ?>
                                    <?php $acuan = acuan_tanpa_kode($it['acuan_sbm']); ?>
                  <?php if ($acuan !== ''): ?>
                    <span class="acuan"><?= e($acuan) ?></span>
                  <?php endif; ?>
                </td>
                <td class="cacah"><?= angka_target($it['volume']) ?></td>
                <td><?= e($it['satuan']) ?></td>
                <td class="num"><?= rupiah($it['harga_satuan']) ?></td>
                <td class="ctr"><?= e(trim((string) $it['tw_penarikan']) !== ''
                      ? $it['tw_penarikan'] : '—') ?></td>
                <td class="num"><?= rupiah($it['jumlah']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr>
                <td colspan="6" style="text-align:right">Jumlah program</td>
                <td class="num"><?= rupiah($p['anggaran']) ?></td>
              </tr>
            </tfoot>
          </table>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endforeach; ?>
  <?php endforeach; ?>

  <div class="jumlah-akhir">
    <span class="l">TOTAL SELURUH USULAN</span>
    <span class="v"><?= rupiah($total) ?></span>
  </div>

    <div class="ttd">
    <div>
      <div class="jab">Menyetujui,<br>Rektor <?= e(APP_INST) ?></div>
      <?= blok_ttd('rektor', 'grs') ?>
    </div>
    <div>
      <div class="jab">Mengetahui,<br>Wakil Rektor II</div>
      <?= blok_ttd('wakil_rektor_2', 'grs') ?>
    </div>
    <div>
      <div class="jab">Disusun oleh,<br><?= e(APP_UNIT) ?></div>
      <?= blok_ttd('lpmi', 'grs') ?>
    </div>
  </div>

<?php endif; ?>

  <div class="kaki">
    <span><?= e(APP_INST) ?> · Program Kerja dan Rincian Anggaran <?= e($tahun) ?></span>
    <span><?= angka(count($baris)) ?> program · <?= angka($jmlItem) ?> item · <?= rupiah($total) ?></span>
  </div>
</div>

</body>
</html>

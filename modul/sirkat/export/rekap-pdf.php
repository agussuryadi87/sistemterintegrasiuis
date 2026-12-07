<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/rekap.php';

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

$f      = rekap_saringan($_GET);
$baris  = rekap_ambil($f, (int) $periode['id']);
$pohon  = rekap_pohon($baris);
$perTw  = rekap_per_tw($baris);
$tahun  = rentang_periode($periode);
$rinci  = ($_GET['rinci'] ?? '') === '1';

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

$logoFile = __DIR__ . '/../assets/img/logo-uis.png';
$logo = is_file($logoFile) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile)) : '';

catat_log('cetak_rekap_pdf', 'rkat', 0, rekap_ringkas_saringan($f));

$tautan = static function (array $ganti) use ($f): string {
    $p = array_merge([
        'induk' => $f['induk'], 'jenis' => $f['jenis'], 'status' => $f['status'],
        'pri' => $f['pri'], 'dari' => $f['dari'], 'sampai' => $f['sampai'], 'q' => $f['q'],
    ], $ganti);
    $p = array_filter($p, static fn($v) => $v !== '' && $v !== []);
    return base_url('export/rekap-pdf.php?' . http_build_query($p));
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Universitas <?= e($tahun) ?></title>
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
  .ringkas > div { flex: 1 1 130px; border: .6pt solid #ccd3ce; border-radius: 3px; padding: 7px 10px; }
  .ringkas .l { font-size: 7pt; text-transform: uppercase; letter-spacing: .05em; color: #656e69; }
  .ringkas .v { font-size: 12pt; font-weight: 700; color: #1c5649; margin-top: 2px; }

  table.data { width: 100%; border-collapse: collapse; font-size: 8pt; margin-bottom: 4px; }
  table.data th {
    background: #1c5649; color: #fff; font-weight: 600; font-size: 7.4pt;
    text-transform: uppercase; letter-spacing: .04em;
    padding: 5px 6px; text-align: center; vertical-align: middle;
    border: .4pt solid #000;
  }
  table.data td { padding: 4px 6px; border: .4pt solid #000; vertical-align: top; }
  table.data tbody tr:nth-child(even) td { background: #f7f8f6; }
  table.data .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  table.data .ctr { text-align: center; }
  table.data th.num, table.data th.ctr { text-align: center; }
  table.data tfoot td { background: #e4ece6; font-weight: 700; border-top: 1pt solid #1c5649; }

  .anak td { font-size: 7.4pt; color: #4b544f; }
  .anak .kode { color: #5f6e66; }

  .kaki { margin-top: 14px; padding-top: 7px; border-top: .6pt solid #ccd3ce;
          font-size: 7.2pt; color: #656e69; display: flex; justify-content: space-between; }

  .bar {
    position: sticky; top: 0; z-index: 9; display: flex; align-items: center; gap: 12px;
    background: #1c5649; color: #fff; padding: 9px 16px; font-size: 8.5pt;
  }
  .bar .kanan { margin-left: auto; display: flex; gap: 8px; align-items: center; }
  .bar a.putih { color: #fff; text-decoration: underline; }
  .bar button {
    background: #e8dcc4; color: #0b2922; border: 0; border-radius: 4px;
    padding: 5px 12px; font: inherit; font-weight: 700; cursor: pointer;
  }
  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .halaman { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    .pecah { page-break-before: always; }
    table.data { page-break-inside: auto; }
    table.data tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
  }
</style>
</head>
<body>

<div class="bar">
  <b>Pratinjau Cetak</b>
  <span>Pilih <i>Save as PDF</i> pada dialog cetak.
        Ukuran kertas <b>A4</b>, orientasi <b>Portrait</b>.</span>
  <span class="kanan">
    <a class="putih" href="<?= e($tautan(['rinci' => $rinci ? null : '1'])) ?>">
      <?= $rinci ? 'Tanpa rincian program' : 'Sertakan rincian program' ?>
    </a>
    <button onclick="window.print()">Cetak / Simpan PDF</button>
  </span>
</div>

<div class="halaman">

  <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div>
      <div class="t1"><?= e(mb_strtoupper(APP_INST)) ?></div>
      <div class="t2">REKAPITULASI USULAN RKAT TAHUN <?= e($tahun) ?></div>
      <div class="t3">Dijumlahkan menurut fakultas, biro, dan lembaga penaung unit perencana</div>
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
      <div class="l">Total usulan terpilih</div>
      <div class="v"><?= rupiah($total) ?></div>
    </div>
    <div>
      <div class="l">Porsi thd universitas</div>
      <div class="v"><?= $totalSemesta > 0 ? persen($total / $totalSemesta) : '0%' ?></div>
    </div>
    <div>
      <div class="l">Fakultas / lembaga</div>
      <div class="v"><?= count($pohon) ?></div>
    </div>
    <div>
      <div class="l">Program kerja</div>
      <div class="v"><?= angka(count($baris)) ?></div>
    </div>
  </div>

<?php if (!$baris): ?>
  <p style="padding:30px;text-align:center;color:#656e69">
    Tidak ada program yang cocok dengan saringan ini.
  </p>
<?php else: ?>

  <h2 class="bagian">A. RINGKASAN PER FAKULTAS / LEMBAGA</h2>
  <table class="data">
    <thead>
      <tr>
        <th style="width:4%">No</th>
        <th>Fakultas / Lembaga</th>
        <th style="width:7%" class="ctr">Unit</th>
        <th style="width:9%" class="ctr">Program</th>
        <th style="width:9%" class="ctr">Item RAB</th>
        <th style="width:20%" class="num">Usulan Anggaran</th>
        <th style="width:8%" class="num">Porsi</th>
      </tr>
    </thead>
    <tbody>
    <?php $no = 0; foreach ($pohon as $nama => $g): $no++; ?>
      <tr>
        <td class="ctr"><?= $no ?></td>
        <td><?= e($nama) ?></td>
        <td class="ctr"><?= count($g['unit']) ?></td>
        <td class="ctr"><?= $g['program'] ?></td>
        <td class="ctr"><?= angka($g['item']) ?></td>
        <td class="num"><b><?= rupiah($g['total']) ?></b></td>
        <td class="num"><?= $total > 0 ? persen($g['total'] / $total) : '0%' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="3" style="text-align:right">TOTAL</td>
        <td class="ctr"><?= count($baris) ?></td>
        <td class="ctr"><?= angka(array_sum(array_column($baris, 'jumlah_item'))) ?></td>
        <td class="num"><?= rupiah($total) ?></td>
        <td class="num">100%</td>
      </tr>
    </tfoot>
  </table>

  <h2 class="bagian">B. RENCANA PENARIKAN DANA</h2>
  <table class="data">
    <thead>
      <tr><th>Triwulan</th><th class="num" style="width:26%">Jumlah</th><th class="num" style="width:12%">Porsi</th></tr>
    </thead>
    <tbody>
    <?php foreach (TRIWULAN as $k => $nama): ?>
      <tr>
        <td><?= e($nama) ?></td>
        <td class="num"><?= rupiah($perTw[$k]) ?></td>
        <td class="num"><?= $total > 0 ? persen($perTw[$k] / $total) : '0%' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if ($perTw['belum'] > 0): ?>
      <tr>
        <td style="color:#b3352a">Belum ditetapkan triwulannya</td>
        <td class="num" style="color:#b3352a"><?= rupiah($perTw['belum']) ?></td>
        <td class="num" style="color:#b3352a"><?= persen($perTw['belum'] / $total) ?></td>
      </tr>
    <?php endif; ?>
    </tbody>
  </table>

  <h2 class="bagian pecah">C. RINCIAN PER UNIT PERENCANA</h2>
  <?php foreach ($pohon as $nama => $g): ?>
    <table class="data">
      <thead>
        <tr>
          <th colspan="5" style="background:#2a6b5c">
            <?= e($nama) ?> · <?= rupiah($g['total']) ?>
          </th>
        </tr>
        <tr>
          <th>Unit Perencana</th>
          <th style="width:20%">Jenis</th>
          <th style="width:9%" class="ctr">Program</th>
          <th style="width:9%" class="ctr">Item</th>
          <th style="width:20%" class="num">Usulan Anggaran</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($g['unit'] as $u): ?>
        <tr>
          <td><?= e($u['nama']) ?></td>
          <td><?= e($u['jenis']) ?></td>
          <td class="ctr"><?= count($u['program']) ?></td>
          <td class="ctr"><?= angka($u['item']) ?></td>
          <td class="num"><b><?= rupiah($u['total']) ?></b></td>
        </tr>
        <?php if ($rinci): ?>
          <?php foreach ($u['program'] as $p): ?>
            <tr class="anak">
              <td colspan="4" style="padding-left:16px">
                <span class="kode"><?= e($p['kode_program'] ?: $p['kode_renop']) ?></span>
                · <?= e($p['prioritas']) ?>
                · <?= e(nama_program($p['program'])) ?>
              </td>
              <td class="num"><?= rupiah($p['anggaran']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="4" style="text-align:right">Jumlah <?= e($nama) ?></td>
          <td class="num"><?= rupiah($g['total']) ?></td>
        </tr>
      </tfoot>
    </table>
  <?php endforeach; ?>
<?php endif; ?>

  <div class="kaki">
    <span><?= e(APP_INST) ?> · Rekapitulasi Usulan RKAT <?= e($tahun) ?></span>
    <span>Total terpilih <?= rupiah($total) ?> · <?= angka(count($baris)) ?> program</span>
  </div>
</div>
</body>
</html>

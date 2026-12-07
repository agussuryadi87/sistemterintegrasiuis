<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/penanda-tangan.php';

mulai_sesi();
wajib_masuk();

if (!can('periksa_komite') && !can('verifikasi') && !can('lihat_semua_unit')) {
    http_response_code(403);
    exit('Anda tidak berhak mencetak hasil pemeriksaan komite.');
}

$rkatId  = (int) ($_GET['rkat'] ?? 0);
$periode = periode_aktif();
$dok     = $rkatId ? dokumen_get($rkatId) : null;

if (!$periode || !$dok || (int) $dok['periode_id'] !== (int) $periode['id']) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan pada periode anggaran yang aktif.');
}

const KOMITE_URUT = ['tolak', 'revisi', 'terima'];
$pilihSt = $_GET['st'] ?? '';
$status  = in_array($pilihSt, KOMITE_URUT, true) ? [$pilihSt] : KOMITE_URUT;

$program = rows(
    'SELECT pr.*, ri.prioritas,
            COALESCE(rb.jumlah_item, 0) AS jumlah_item,
            COALESCE(rb.total, 0)       AS total_anggaran,
            pg.nama                     AS komite_nama
       FROM sirkat_rkat_program pr
       LEFT JOIN sirkat_ref_indikator ri ON ri.kode = pr.kode_renop
       LEFT JOIN sirkat_pengguna pg      ON pg.id  = pr.komite_id
       LEFT JOIN (
            SELECT program_id, COUNT(*) AS jumlah_item,
                   SUM(jumlah) AS total
              FROM sirkat_rab_item GROUP BY program_id
       ) rb ON rb.program_id = pr.id
      WHERE pr.rkat_id = ?
      ORDER BY pr.urut, pr.id',
    [$rkatId]
);

$temuan = [];
foreach (rows(
    'SELECT ri.program_id, ri.uraian, ri.volume, ri.satuan, ri.harga_satuan,
            ri.temuan, ri.jumlah
       FROM sirkat_rab_item ri
       JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
      WHERE pr.rkat_id = ? AND ri.temuan IS NOT NULL
      ORDER BY pr.urut, ri.urut',
    [$rkatId]
) as $it) {
    $temuan[(int) $it['program_id']][] = $it;
}

$perStatus = array_fill_keys(KOMITE_URUT, []);
$menunggu  = 0;
$nilai     = array_fill_keys(KOMITE_URUT, 0.0);
foreach ($program as $p) {
    $st = $p['status_komite'] ?? 'menunggu';
    if ($st === 'menunggu') {
        $menunggu++;
        continue;
    }
    if (isset($perStatus[$st])) {
        $perStatus[$st][] = $p;
        $nilai[$st] += (float) $p['total_anggaran'];
    }
}

$jmlDiputus = count($perStatus['tolak']) + count($perStatus['revisi']) + count($perStatus['terima']);
$totalUnit  = 0.0;
foreach ($program as $p) {
    $totalUnit += (float) $p['total_anggaran'];
}

$logoFile = __DIR__ . '/../assets/img/logo-uis.png';
$logo = is_file($logoFile) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile)) : '';

catat_log('cetak_keputusan_komite', 'rkat', $rkatId,
    $dok['unit_nama'] . ' · ' . implode('/', $status));

$bagian = [
    'tolak'  => ['A. PROGRAM YANG DITOLAK',   '#9c2323', '#fdecec', '#e5a6a6'],
    'revisi' => ['B. PROGRAM YANG DIREVISI',  '#8a6a20', '#fff5e6', '#e3bd86'],
    'terima' => ['C. PROGRAM YANG DITERIMA',  '#0b6b3c', '#eff9f3', '#a5d6bb'],
];
if (count($status) === 1) {
    $bagian[$status[0]][0] = preg_replace('/^[A-C]\.\s*/', '', $bagian[$status[0]][0]);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Keputusan Komite <?= e($dok['unit_nama']) ?></title>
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

  .unit-kop {
    background: #f7f8f6; border: .6pt solid #ccd3ce; border-radius: 3px;
    padding: 8px 11px; margin-bottom: 12px; font-size: 8.4pt; color: #4b544f;
  }
  .unit-kop b { color: #1c5649; font-size: 10pt; }

  .ringkas { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
  .ringkas > div { flex: 1 1 100px; border: .6pt solid #ccd3ce; border-radius: 3px; padding: 7px 10px; }
  .ringkas .l { font-size: 7pt; text-transform: uppercase; letter-spacing: .05em; color: #4b544f; }
  .ringkas .v { font-size: 12pt; font-weight: 700; margin-top: 2px; }

  h2.bagian {
    font-size: 10.5pt; margin: 16px 0 8px; padding: 5px 9px;
    border-left: 3.5pt solid currentColor; background: #f7f8f6;
  }
  h2.bagian .n { float: right; font-size: 9pt; }

  .prog { border: .6pt solid #ccd3ce; border-radius: 3px; margin-bottom: 9px; }
  .prog .judul {
    display: flex; align-items: baseline; gap: 7px;
    padding: 5px 9px; border-bottom: .6pt solid #ccd3ce;
  }
  .prog .kode {
    font-family: Consolas, "Courier New", monospace; font-size: 7.6pt;
    border: .4pt solid #ccd3ce; border-radius: 2px; padding: 0 4px;
    background: #fff; white-space: nowrap;
  }
  .prog .nm { font-weight: 600; font-size: 8.8pt; }
  .prog .rp { margin-left: auto; font-weight: 700; white-space: nowrap; }
  .pri {
    font-size: 6.8pt; font-weight: 700; padding: 1px 5px; border-radius: 2px;
    border: .4pt solid #ccd3ce; background: #fff; white-space: nowrap;
  }

  table.isi { width: 100%; border-collapse: collapse; font-size: 8pt; }
  table.isi th {
    width: 23%; text-align: left; vertical-align: top;
    padding: 4px 9px; color: #4b544f; font-weight: 600;
    background: #f7f8f6; border-bottom: .4pt solid #000;
    font-size: 7.4pt; text-transform: uppercase; letter-spacing: .03em;
  }
  table.isi td {
    padding: 4px 9px; vertical-align: top; line-height: 1.45;
    border-bottom: .4pt solid #000; white-space: pre-line;
  }
  table.isi tr:last-child th, table.isi tr:last-child td { border-bottom: 0; }
  .kosong-isi { color: #9aa29d; font-style: italic; }

  table.temuan { width: 100%; border-collapse: collapse; font-size: 7.6pt; }
  table.temuan caption {
    caption-side: top; text-align: left; padding: 4px 9px 2px;
    font-size: 7.2pt; font-weight: 700; color: #9c2323;
    text-transform: uppercase; letter-spacing: .04em;
  }
  table.temuan th {
    background: #f7f8f6; color: #4b544f; font-weight: 600; font-size: 6.9pt;
    text-transform: uppercase; padding: 3px 6px;
    text-align: center; vertical-align: middle;
    border: .4pt solid #000;
  }
  table.temuan th.num, table.temuan th.ctr { text-align: center; }
  table.temuan td { padding: 3px 6px; border: .4pt solid #000; vertical-align: top; }
  table.temuan .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  table.temuan .cacah {
    text-align: center;
    font-variant-numeric: tabular-nums; white-space: nowrap;
  }
  table.temuan td.cacah { vertical-align: top; }
  table.temuan th.cacah { vertical-align: middle; }

  .tidak-ada {
    padding: 10px 12px; border: .6pt dashed #ccd3ce; border-radius: 3px;
    color: #656e69; font-size: 8.2pt; margin-bottom: 9px;
  }

  .awas-menunggu {
    border: .6pt solid #e3bd86; background: #fff5e6; color: #8a6a20;
    border-radius: 3px; padding: 7px 10px; font-size: 8.2pt; margin-bottom: 12px;
  }

  .ttd { margin-top: 22px; display: flex; gap: 24px; }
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
  .bar a.putih.aktif { font-weight: 700; text-decoration: none; background: #e8dcc4;
                       color: #0b2922; border-radius: 3px; padding: 2px 7px; }
  .bar button {
    background: #e8dcc4; color: #0b2922; border: 0; border-radius: 4px;
    padding: 5px 12px; font: inherit; font-weight: 700; cursor: pointer;
  }

  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .halaman { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    .prog, .ttd, .awas-menunggu { page-break-inside: avoid; }
    h2.bagian { page-break-after: avoid; }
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
    <?php
    $tautan = static fn(string $st): string =>
        base_url('export/komite-pdf.php?rkat=' . $rkatId . ($st !== '' ? '&st=' . $st : ''));
    ?>
    <a class="putih <?= $pilihSt === '' ? 'aktif' : '' ?>" href="<?= e($tautan('')) ?>">Ketiganya</a>
    <a class="putih <?= $pilihSt === 'tolak'  ? 'aktif' : '' ?>" href="<?= e($tautan('tolak')) ?>">Ditolak</a>
    <a class="putih <?= $pilihSt === 'revisi' ? 'aktif' : '' ?>" href="<?= e($tautan('revisi')) ?>">Revisi</a>
    <a class="putih <?= $pilihSt === 'terima' ? 'aktif' : '' ?>" href="<?= e($tautan('terima')) ?>">Diterima</a>
    <button onclick="window.print()">Cetak / Simpan PDF</button>
  </span>
</div>

<div class="halaman">

  <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div>
      <div class="t1"><?= e(mb_strtoupper(APP_INST)) ?></div>
      <div class="t2">HASIL PEMERIKSAAN KOMITE ANGGARAN TAHUN AKADEMIK <?= e(rentang_periode($periode)) ?></div>
      <div class="t3">Keputusan atas program kerja yang diusulkan unit perencana</div>
    </div>
    <div class="kanan">
      Dicetak <?= e(tanggal_id(date('Y-m-d'))) ?> <?= e(date('H:i')) ?><br>
      oleh <?= e(user()['nama'] ?? '—') ?><br>
      <?= e(APP_NAME) ?> v<?= APP_VER ?>
    </div>
  </div>

  <div class="unit-kop">
    <b><?= e($dok['unit_nama']) ?></b><br>
    <?= angka(count($program)) ?> program diusulkan ·
    total usulan <?= rupiah($totalUnit) ?> ·
    status dokumen <?= e(STATUS_DOK[$dok['status']]['label'] ?? $dok['status']) ?>
  </div>

  <div class="ringkas">
    <div>
      <div class="l">Ditolak</div>
      <div class="v" style="color:#9c2323"><?= count($perStatus['tolak']) ?></div>
    </div>
    <div>
      <div class="l">Revisi</div>
      <div class="v" style="color:#8a6a20"><?= count($perStatus['revisi']) ?></div>
    </div>
    <div>
      <div class="l">Diterima</div>
      <div class="v" style="color:#0b6b3c"><?= count($perStatus['terima']) ?></div>
    </div>
    <div>
      <div class="l">Nilai diterima</div>
      <div class="v" style="font-size:9.5pt"><?= rupiah($nilai['terima']) ?></div>
    </div>
  </div>

  <?php if ($menunggu > 0): ?>
    <div class="awas-menunggu">
      <b><?= angka($menunggu) ?> program belum diputus komite</b> dan karena itu tidak
      tercantum dalam berita acara ini. Pemeriksaan atas dokumen
      <?= e($dok['unit_nama']) ?> belum selesai seluruhnya.
    </div>
  <?php endif; ?>

  <?php if ($jmlDiputus === 0): ?>
    <p style="padding:30px;text-align:center;color:#656e69">
      Belum ada satu pun keputusan komite atas dokumen ini.
    </p>
  <?php else: ?>

  <?php foreach ($status as $st):
        [$judul, $warna, $latar, $garis] = $bagian[$st];
        $daftar = $perStatus[$st];
  ?>
    <h2 class="bagian" style="color:<?= $warna ?>;background:<?= $latar ?>">
      <?= e($judul) ?>
      <span class="n"><?= count($daftar) ?> program · <?= rupiah($nilai[$st]) ?></span>
    </h2>

    <?php if (!$daftar): ?>
      <div class="tidak-ada">Tidak ada program pada kelompok ini.</div>
    <?php else: ?>
      <?php $no = 0; foreach ($daftar as $p): $no++;
            $pid = (int) $p['id'];
            $pri = $p['prioritas'] ?: 'Non-Renop';
      ?>
        <div class="prog" style="border-color:<?= $garis ?>">
          <div class="judul" style="background:<?= $latar ?>">
            <span class="pri"><?= e($pri) ?></span>
            <span class="kode"><?= e($p['kode_program'] ?: $p['kode_renop']) ?></span>
            <span class="nm"><?= $no ?>. <?= e(nama_program($p['program'])) ?></span>
            <span class="rp"><?= rupiah($p['total_anggaran']) ?></span>
          </div>

          <table class="isi">
            <tr>
              <th>Analisis komite</th>
              <td><?= trim((string) $p['analisis_komite']) !== ''
                    ? e($p['analisis_komite'])
                    : '<span class="kosong-isi">tidak diisi</span>' ?></td>
            </tr>
            <tr>
              <th>Rekomendasi</th>
              <td><?= trim((string) $p['rekomendasi']) !== ''
                    ? e($p['rekomendasi'])
                    : '<span class="kosong-isi">tidak diisi</span>' ?></td>
            </tr>
            <tr>
              <th>Catatan keputusan</th>
              <td><?= trim((string) $p['catatan_komite']) !== ''
                    ? e($p['catatan_komite'])
                    : '<span class="kosong-isi">tidak diisi</span>' ?></td>
            </tr>
            <tr>
              <th>Diputus</th>
              <td><?= $p['komite_nama'] ? e($p['komite_nama']) : '<span class="kosong-isi">tanpa nama pemeriksa</span>' ?><?php
                  if (!empty($p['diputus_pada'])) {
                      echo ' · ' . e(tanggal_id(substr((string) $p['diputus_pada'], 0, 10)));
                  } ?>
                  <?php if (trim((string) $p['usul_komite']) !== ''): ?>
                    · usul analis: <?= e($p['usul_komite']) ?>
                  <?php endif; ?>
              </td>
            </tr>
          </table>

          <?php if (!empty($temuan[$pid])): ?>
            <table class="temuan">
              <caption>Item RAB bertemuan (<?= count($temuan[$pid]) ?>)</caption>
              <thead>
                <tr>
                  <th>Uraian item</th>
                  <th style="width:9%" class="cacah">Volume</th>
                  <th style="width:11%">Satuan</th>
                  <th style="width:15%" class="num">Harga Satuan</th>
                  <th style="width:15%" class="num">Jumlah</th>
                  <th style="width:24%">Temuan</th>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($temuan[$pid] as $it): ?>
                <tr>
                  <td><?= e($it['uraian']) ?></td>
                  <td class="cacah"><?= angka_target($it['volume']) ?></td>
                  <td><?= e($it['satuan']) ?></td>
                  <td class="num"><?= rupiah($it['harga_satuan']) ?></td>
                  <td class="num"><?= rupiah($it['jumlah']) ?></td>
                  <td style="color:#9c2323"><?= e($it['temuan']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  <?php endforeach; ?>

  <div class="ttd">
    <div>
      <div class="jab">Menyetujui,<br>Ketua Komite Anggaran</div>
      <?= blok_ttd('ketua_komite', 'grs') ?>
    </div>
    <div>
      <div class="jab">Mengetahui,<br>Wakil Rektor II</div>
      <?= blok_ttd('wakil_rektor_2', 'grs') ?>
    </div>
    <div>
      <div class="jab">Diperiksa oleh,<br><?= e(APP_UNIT) ?></div>
      <?= blok_ttd('lpmi', 'grs') ?>
    </div>
  </div>

  <?php endif; ?>

  <div class="kaki">
    <span><?= e(APP_INST) ?> · Hasil Pemeriksaan Komite TA <?= e(rentang_periode($periode)) ?></span>
    <span><?= e($dok['unit_nama']) ?> · <?= angka($jmlDiputus) ?> keputusan</span>
  </div>
</div>

</body>
</html>

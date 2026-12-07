<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/berita-acara.php';

mulai_sesi();
wajib_masuk();

if (!can('lihat_semua_unit')) {
    http_response_code(403);
    exit('Anda tidak berhak mencetak berita acara penetapan RKAT.');
}

const BA_TTD_KIRI = [
    'salam'   => 'Menyetujui,',
    'jabatan' => 'Ketua Umum',
    'lembaga' => 'Yayasan Pendidikan Ibnu Sina Batam (YAPISTA)',
    'nama'    => 'drg. Andi Tenri Ummu, MM',
    'nomor'   => 'NUP. 777.0713.591',
];
const BA_TTD_KANAN = [
    'salam'   => 'Mengetahui,',
    'lembaga' => 'Universitas Ibnu Sina (UIS)',
    'jabatan' => 'Rektor Universitas Ibnu Sina,',
    'nama'    => 'Assoc. Prof. Dr. Ir. Larisang, MT., IPU, ASEAN Eng',
    'nomor'   => 'NIP. 196505132005011001',
];

$periode = periode_aktif();
if (!$periode) {
    exit('Belum ada periode anggaran.');
}

$sebutanPeriode = label_periode($periode);

$hitung = ba_hitung((int) $periode['id']);
$baris  = $hitung['baris'];
$total  = (float) $hitung['total'];

$isi = static function (string $kunci, string $bawaan = '') : string {
    $v = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($_GET[$kunci] ?? ''));
    $v = trim($v);
    return $v !== '' ? mb_substr($v, 0, 120) : $bawaan;
};

$tglRapat = strtotime($isi('tanggal')) ?: time();

function ba_tanggal(int $ts, bool $denganHari = false): string
{
    $hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
              'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $tgl = date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    return $denganHari ? $hari[(int) date('w', $ts)] . ' / ' . $tgl : $tgl;
}

$keterangan = array_filter([
    'Hari / Tanggal' => ba_tanggal($tglRapat, true),
    'Waktu'          => $isi('waktu', '09.00 s.d 15.00 WIB'),
    'Agenda'         => $isi('agenda', 'Penetapan Rencana Anggaran Tahunan (RKAT)'),
    'Tempat'         => $isi('tempat'),
], static fn($v) => $v !== '');

$kota = $isi('kota', 'Batam');

$logoFile = __DIR__ . '/../assets/img/kop-uis.png';
if (!is_file($logoFile)) { $logoFile = __DIR__ . '/../assets/img/logo-uis.png'; }
$logo = is_file($logoFile) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile)) : '';

catat_log('cetak_berita_acara', 'rkat', (int) $periode['id'],
          $sebutanPeriode . ' · total ' . rupiah($total));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Berita Acara Penetapan RKAT <?= e($sebutanPeriode) ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<style>
  @page { size: A4 portrait; margin: 15mm 20mm 12mm; }

  * { box-sizing: border-box; }
  body {
    margin: 0; background: #e4ece6;
    font-family: "Segoe UI", Arial, sans-serif; font-size: 10pt; color: #1f2422;
  }
  .halaman {
    background: #fff; width: 210mm; min-height: 297mm;
    margin: 12px auto; padding: 15mm 20mm 12mm; box-shadow: 0 2px 12px rgba(0,0,0,.15);
  }

  .kop {
    display: flex; align-items: center; gap: 5mm;
    font-family: "Times New Roman", Times, serif;
    color: #000;
  }
  .kop img { width: 29.1mm; height: 28.6mm; flex: 0 0 29.1mm; object-fit: contain; }
  .kop .teks { flex: 1; text-align: center; line-height: 1.15; }
  .kop .k1 { font-size: 13pt; font-weight: 700; color: #007033; }
  .kop .k2 { font-size: 24pt; font-weight: 700; color: #007033; letter-spacing: .2px; }
  .kop .k3 { font-size: 10pt; }
  .kop .surel { color: #0000ee; text-decoration: underline; }

  .kop-garis {
    height: 1.5mm; margin: 2mm 0 3mm;
    border-top: 3pt solid #21612D;
    border-bottom: 1.5pt solid #21612D;
  }

  .judul { text-align: center; font-weight: 700; line-height: 1.35; margin-bottom: 14px; }
  .judul div { font-size: 11.5pt; }

  p { margin: 0 0 9px; text-align: justify; line-height: 1.45; }

  table.rapat { margin: 0 0 11px 6mm; border-collapse: collapse; }
  table.rapat td { padding: 1px 0; vertical-align: top; line-height: 1.4; }
  table.rapat td.l { width: 34mm; }
  table.rapat td.s { width: 5mm; }

  ol.poin { margin: 0 0 9px; padding-left: 6mm; }
  ol.poin > li { margin-bottom: 4px; text-align: justify; line-height: 1.45; }
  ol.poin > li:last-child { margin-bottom: 0; }

  table.alokasi {
    width: 105mm; margin: 4px 0 7px; border-collapse: collapse;
  }
  table.alokasi td { padding: .6mm 0; line-height: 1.2; }
  table.alokasi td.rp  { width: 10mm; padding-left: 4mm; }
  table.alokasi td.jml {
    text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap;
  }
  table.alokasi tr.total td {
    border-top: .8pt solid #1f2422; font-weight: 700; padding-top: 1.6mm;
  }

  .terbilang { margin: 0 0 8px; line-height: 1.45; }
  .terbilang .l { display: block; }
  .terbilang .v { display: block; font-style: italic; }

  table.ttd { width: 100%; margin-top: 14px; border-collapse: collapse; }
  table.ttd td {
    width: 45%; vertical-align: top; text-align: left;
    line-height: 1.4; border: 0;
  }
  table.ttd td + td { width: 55%; padding-left: 6mm; }
  table.ttd .jab { height: 20mm; }
  table.ttd .ruang { height: 13mm; }
  table.ttd .nama {
    font-weight: 700; text-decoration: underline;
    white-space: nowrap; font-size: 9.5pt;
  }
  table.ttd .nomor { font-size: 9.5pt; }

  .bar {
    position: sticky; top: 0; z-index: 9; display: flex; align-items: center; gap: 12px;
    background: #1c5649; color: #fff; padding: 9px 16px; font-size: 8.5pt; flex-wrap: wrap;
  }
  .bar .kanan { margin-left: auto; display: flex; gap: 8px; align-items: center; }
  .bar button {
    background: #e8dcc4; color: #0b2922; border: 0; border-radius: 4px;
    padding: 5px 12px; font: inherit; font-weight: 700; cursor: pointer;
  }
  .bar .awas { background: #8a6a20; border-radius: 3px; padding: 3px 8px; }

  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .halaman { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    table.alokasi, table.ttd, .terbilang { page-break-inside: avoid; }
  }
</style>
</head>
<body>

<div class="bar">
  <b>Pratinjau Cetak</b>
  <span>Pilih <i>Save as PDF</i> pada dialog cetak.
        Ukuran kertas <b>A4</b>, orientasi <b>Portrait</b>, satu halaman.</span>
      <?php if ($hitung['tak_tercakup_beranggaran']): ?>
    <span class="awas">
      <?= angka(count($hitung['tak_tercakup_beranggaran'])) ?> unit beranggaran belum
      tercakup baris mana pun dan tidak ikut terhitung. Periksa susunan pada
      lib/berita-acara.php sebelum dokumen ini ditandatangani.
    </span>
  <?php endif; ?>
  <span class="kanan">
    <button onclick="window.print()">Cetak / Simpan PDF</button>
  </span>
</div>

<div class="halaman">

    <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div class="teks">
      <div class="k1">YAYASAN PENDIDIKAN IBNU SINA BATAM (YAPISTA)</div>
      <div class="k2">UNIVERSITAS&nbsp; IBNU&nbsp; SINA (UIS)</div>
      <div class="k3">Jalan Teuku Umar, Lubuk Baja, Kota Batam-Indonesia Telp. 0778 &ndash; 408 3113</div>
      <div class="k3">Email : <span class="surel">info@uis.ac.id /</span>
        <span class="surel">uibnusina@gmail.com</span> Website : uis.ac.id</div>
    </div>
  </div>
  <div class="kop-garis"></div>

  <div class="judul">
    <div>BERITA ACARA PENETAPAN</div>
    <div>RENCANA KERJA ANGGARAN TAHUNAN (RKAT) <?= e(mb_strtoupper($sebutanPeriode)) ?></div>
    <div><?= e(mb_strtoupper(APP_INST)) ?></div>
  </div>

  <p>Telah terlaksana Penetapan Rencana Kerja Anggaran Tahunan (RKAT)
     <?= e($sebutanPeriode) ?> <?= e(APP_INST) ?>, pada:</p>

  <table class="rapat">
    <?php foreach ($keterangan as $label => $nilai): ?>
      <tr>
        <td class="l"><?= e($label) ?></td>
        <td class="s">:</td>
        <td><?= e($nilai) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <p>Rapat tersebut menyepakati dua hal, yaitu:</p>

    <ol class="poin">
    <li>RKAT yang disusun oleh rektorat, biro, perpustakaan, lembaga, dan
        fakultas disetujui serta ditetapkan menjadi pedoman pelaksanaan
        kegiatan akademik dan nonakademik di lingkungan universitas sepanjang
        <?= e($sebutanPeriode) ?>.</li>

    <li>Anggaran dialokasikan kepada setiap unit kerja dengan rincian:
      <table class="alokasi">
        <?php foreach ($baris as $b): ?>
          <tr>
            <td><?= e($b['label']) ?></td>
            <td class="rp">Rp.</td>
            <td class="jml"><?= e(angka($b['anggaran'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="total">
          <td>Total Anggaran</td>
          <td class="rp">Rp.</td>
          <td class="jml"><?= e(angka($total)) ?></td>
        </tr>
      </table>

      <div class="terbilang">
        <span class="l">Terbilang :</span>
        <span class="v"><?= e(terbilang($total)) ?> Rupiah.</span>
      </div>
    </li>
  </ol>

  <p>Demikian berita acara ini dibuat dengan sebenar-benarnya untuk dapat
     dipergunakan sebagaimana mestinya.</p>

  <table class="ttd">
    <tr>
      <td>
        <div class="jab">
          <?= e(BA_TTD_KIRI['salam']) ?><br>
          <?= e(BA_TTD_KIRI['jabatan']) ?><br>
          <?= e(BA_TTD_KIRI['lembaga']) ?>
        </div>
        <div class="ruang"></div>
        <div class="nama"><?= e(BA_TTD_KIRI['nama']) ?></div>
        <div class="nomor"><?= e(BA_TTD_KIRI['nomor']) ?></div>
      </td>
      <td>
        <div class="jab">
          <?= e($kota) ?>, <?= e(ba_tanggal($tglRapat)) ?><br>
          <?= e(BA_TTD_KANAN['salam']) ?><br>
          <?= e(BA_TTD_KANAN['lembaga']) ?><br>
          <?= e(BA_TTD_KANAN['jabatan']) ?>
        </div>
        <div class="ruang"></div>
        <div class="nama"><?= e(BA_TTD_KANAN['nama']) ?></div>
        <div class="nomor"><?= e(BA_TTD_KANAN['nomor']) ?></div>
      </td>
    </tr>
  </table>

</div>

</body>
</html>

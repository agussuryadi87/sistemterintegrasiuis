<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';

mulai_sesi();
wajib_masuk();

if (!can('kelola_pengguna')) {
    http_response_code(403);
    exit('Anda tidak berhak mencetak daftar akun.');
}

const SANDI_STANDAR = 'password123$';

$periode = periode_aktif();
$cari    = trim((string) ($_GET['q'] ?? ''));

$sebutanPeriode = label_periode($periode);

// nama pengguna & status sandi diambil dari akun portal (yang benar-benar dipakai untuk masuk)
$sql = 'SELECT p.id, COALESCE(c.username, p.username) AS username, p.nama, p.role, p.aktif,
               COALESCE(c.sandi_bawaan, p.sandi_bawaan) AS sandi_bawaan, COALESCE(c.password_hash, p.password_hash) AS hash,
               c.id AS akun_portal, u.nama AS unit_nama
          FROM sirkat_pengguna p
          LEFT JOIN sirkat_unit u ON u.id = p.unit_id
          LEFT JOIN core_akses_modul a ON a.akun_modul_id = p.id AND a.modul_id = (SELECT id FROM core_modul WHERE kode = \'sirkat\')
          LEFT JOIN core_pengguna c ON c.id = a.pengguna_id
         WHERE 1';
$par = [];
if ($cari !== '') {
    $sql .= ' AND (p.username LIKE ? OR p.nama LIKE ? OR u.nama LIKE ?)';
    $s = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari) . '%';
    array_push($par, $s, $s, $s);
}
$daftar = rows($sql . ' ORDER BY FIELD(p.role,"admin","pimpinan","pejabat","unit"), p.username', $par);

$jmlStandar = 0;
$jmlSendiri = 0;
$cocok = [];
set_time_limit(300);
foreach ($daftar as $i => $p) {
    // sandi standar hanya dicetak bila memang itu yang tersimpan (bukan sandi sementara acak)
    $standar = (int) $p['sandi_bawaan'] === 1 && ($cocok[$p['hash']] ??= password_verify(SANDI_STANDAR, (string) $p['hash']));
    $daftar[$i]['jenis_sandi'] = !$p['akun_portal'] ? 'belum' : ($standar ? 'standar' : ((int) $p['sandi_bawaan'] === 1 ? 'sementara' : 'sendiri'));
    if ($standar) { $jmlStandar++; } elseif ((int) $p['sandi_bawaan'] !== 1) { $jmlSendiri++; }
}

$logoFile = __DIR__ . '/../assets/img/logo-uis.png';
$logo = is_file($logoFile) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile)) : '';

catat_log('cetak_daftar_akun', 'pengguna', 0, count($daftar) . ' akun');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Daftar Akun SIRKAT UIS</title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<meta name="robots" content="noindex, nofollow, noarchive">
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
  .ringkas { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
  .ringkas > div { flex: 1 1 130px; border: .6pt solid #ccd3ce; border-radius: 3px; padding: 7px 10px; }
  .ringkas .l { font-size: 7pt; text-transform: uppercase; letter-spacing: .05em; color: #4b544f; }
  .ringkas .v { font-size: 12pt; font-weight: 700; color: #1c5649; margin-top: 2px; }

  table.data { width: 100%; border-collapse: collapse; font-size: 8.2pt; }
  table.data th {
    background: #1c5649; color: #fff; font-weight: 600; font-size: 7.2pt;
    text-transform: uppercase; letter-spacing: .04em;
    padding: 5px 6px; text-align: center; vertical-align: middle;
    border: .4pt solid #000;
  }
  table.data td { padding: 4px 6px; border: .4pt solid #000; vertical-align: top; }
  table.data tbody tr:nth-child(even) td { background: #f7f8f6; }
  table.data .ctr { text-align: center; }
  table.data th.num, table.data th.ctr { text-align: center; }
  table.data .akun, table.data .sandi {
    font-family: Consolas, "Courier New", monospace; font-weight: 700;
    white-space: nowrap;
  }
  table.data .sandi { color: #8a2a22; }
  .sendiri { color: #656e69; font-style: italic; font-weight: 400; font-family: inherit; }
  .peran { font-size: 7.4pt; color: #4b544f; }

  .kaki { margin-top: 14px; padding-top: 7px; border-top: .6pt solid #ccd3ce;
          font-size: 7.2pt; color: #656e69; display: flex; justify-content: space-between; }

  .bar {
    position: sticky; top: 0; z-index: 9; display: flex; align-items: center; gap: 12px;
    background: #1c5649; color: #fff; padding: 9px 16px; font-size: 8.5pt; flex-wrap: wrap;
  }
  .bar .kanan { margin-left: auto; display: flex; gap: 8px; align-items: center; }
  .bar button {
    background: #e8dcc4; color: #0b2922; border: 0; border-radius: 4px;
    padding: 5px 12px; font: inherit; font-weight: 700; cursor: pointer;
  }
  .bar .rahasia { background: #8a2a22; border-radius: 3px; padding: 3px 9px; font-weight: 700; }

  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .halaman { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    table.data { page-break-inside: auto; }
    table.data tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
  }
</style>
</head>
<body>

<div class="bar">
  <b>Pratinjau Cetak</b>
  <span class="rahasia">BERISI KATA SANDI — JANGAN DISEBAR KE GRUP UMUM</span>
  <span>Ukuran kertas <b>A4</b>, orientasi <b>Portrait</b>.</span>
  <span class="kanan">
    <button onclick="window.print()">Cetak / Simpan PDF</button>
  </span>
</div>

<div class="halaman">

  <div class="kop">
    <?php if ($logo): ?><img src="<?= $logo ?>" alt="Logo Universitas Ibnu Sina"><?php endif; ?>
    <div>
      <div class="t1"><?= e(mb_strtoupper(APP_INST)) ?></div>
      <div class="t2">DAFTAR AKUN SIRKAT<?php
        echo $sebutanPeriode !== '' ? ' · ' . e(mb_strtoupper($sebutanPeriode)) : '';
      ?></div>
      <div class="t3">Nama pengguna dan kata sandi awal untuk unit perencana</div>
    </div>
    <div class="kanan">
      Dicetak <?= e(tanggal_id(date('Y-m-d'))) ?> <?= e(date('H:i')) ?><br>
      oleh <?= e(user()['nama'] ?? '—') ?><br>
      <?= e(APP_NAME) ?> v<?= APP_VER ?>
    </div>
  </div>
  <div class="ringkas">
    <div>
      <div class="l">Jumlah akun</div>
      <div class="v"><?= angka(count($daftar)) ?></div>
    </div>
    <div>
      <div class="l">Memakai sandi standar</div>
      <div class="v"><?= angka($jmlStandar) ?></div>
    </div>
    <div>
      <div class="l">Sudah diganti sendiri</div>
      <div class="v"><?= angka($jmlSendiri) ?></div>
    </div>
    <div>
      <div class="l">Kata sandi standar</div>
      <div class="v" style="font-family:Consolas,monospace;font-size:10.5pt"><?= e(SANDI_STANDAR) ?></div>
    </div>
  </div>

  <table class="data">
    <thead>
      <tr>
        <th style="width:5%" class="ctr">No</th>
        <th style="width:22%">Nama Pengguna (login)</th>
        <th style="width:18%">Kata Sandi</th>
        <th>Nama / Jabatan</th>
        <th style="width:22%">Unit Perencana</th>
        <th style="width:9%" class="ctr">Peran</th>
      </tr>
    </thead>
    <tbody>
    <?php $no = 0; foreach ($daftar as $p): $no++; ?>
      <tr>
        <td class="ctr"><?= $no ?></td>
        <td class="akun"><?= e($p['username']) ?></td>
        <td class="sandi">
          <?php if ($p['jenis_sandi'] === 'standar'): ?>
            <?= e(SANDI_STANDAR) ?>
          <?php else: ?>
            <span class="sendiri"><?= ['sementara' => 'sandi sementara (setel ulang bila lupa)', 'sendiri' => 'sudah diganti sendiri', 'belum' => 'belum punya akun portal'][$p['jenis_sandi']] ?></span>
          <?php endif; ?>
        </td>
        <td><?= e($p['nama']) ?><?= (int) $p['aktif'] === 0 ? ' <span class="sendiri">(nonaktif)</span>' : '' ?></td>
        <td><?= e($p['unit_nama'] ?: '—') ?></td>
        <td class="ctr peran"><?= e(ucfirst($p['role'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$daftar): ?>
      <tr><td colspan="6" class="ctr" style="padding:24px;color:#656e69">Tidak ada akun yang cocok.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <div class="kaki">
    <span><?= e(APP_INST) ?> · Daftar Akun SIRKAT</span>
    <span><?= angka(count($daftar)) ?> akun · dicetak <?= e(tanggal_id(date('Y-m-d'))) ?></span>
  </div>
</div>

</body>
</html>

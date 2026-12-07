<?php
$u        = user();
$periode  = periode_aktif();
$unitAkt  = unit_aktif();
$unitNama = $unitAkt ? (unit_get($unitAkt)['nama'] ?? '—') : null;

function menu(string $kunci, string $label, string $namaIkon, string $lencana = ''): void
{
    global $h;
    $aktif = ($h === $kunci) ? ' class="aktif"' : '';
    echo '<a href="' . e(base_url('index.php?h=' . $kunci)) . '"' . $aktif
       . ' title="' . e($label) . '">'
       . ikon($namaIkon, 18)
       . '<span>' . e($label) . '</span>'
       . ($lencana !== '' ? '<span class="lencana">' . e($lencana) . '</span>' : '')
       . '</a>';
}

$menunggu = can('verifikasi')
    ? (int) val("SELECT COUNT(*) FROM sirkat_rkat WHERE status = 'diajukan'", [], 0)
    : 0;

$menungguKomite = can('periksa_komite') ? menunggu_komite_global() : 0;

function aset(string $relatif): string
{
    $berkas = APP_ROOT . '/' . ltrim($relatif, '/');
    $versi  = is_file($berkas) ? filemtime($berkas) : APP_VER;
    return base_url($relatif) . '?v=' . $versi;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> · <?= APP_NAME ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/tema-macos.css')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/tema-hijau.css')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/teks-hitam.css')) ?>">
<script>(function () { try { if (localStorage.getItem('sirkat.tema') === 'hijau') document.documentElement.classList.add('tema-hijau'); } catch (e) {} if (window.top !== window.self) document.documentElement.classList.add('layar-penuh', 'dalam-bingkai'); })();</script>
</head>
<body<?= !empty($layarPenuh) ? ' class="layar-penuh"' : '' ?>>
<div class="tata-letak" id="tataLetak">
<script>
  try {
    if (localStorage.getItem('sirkat.ciut') === '1') {
      document.getElementById('tataLetak').classList.add('ringkas');
    }
  } catch (e) {}
</script>

  <aside class="sisi" id="sisi">
    <div class="titik-jendela" aria-hidden="true"><i></i><i></i><i id="macLayarPenuh" title="Layar penuh"></i></div>
    <label class="cari-menu"><?= ikon('cari', 15) ?><input type="search" placeholder="Cari menu" id="cariMenu" aria-label="Cari menu"></label>
    <div class="sisi-merek">
      <img src="<?= e(base_url('assets/img/logo-uis.png')) ?>" alt="Logo Universitas Ibnu Sina">
      <div>
        <div class="nm"><?= APP_NAME ?></div>
        <div class="sub">Rencana Kerja Anggaran Tahunan</div>
      </div>
    </div>

    <div class="sisi-grup">Ringkasan</div>
    <nav class="sisi-nav">
      <?php menu('dashboard', 'Beranda', 'beranda'); ?>
    </nav>

    <?php if (can('lihat_rkat')): ?>
    <div class="sisi-grup">Penyusunan</div>
    <nav class="sisi-nav">
      <?php
        menu('rkat', 'Program Kerja', 'program');
        menu('rab', 'Rincian Anggaran', 'anggaran');
        menu('ringkasan', 'Ringkasan', 'rekap');
        menu('periksa', 'Periksa & Ajukan', 'periksa');
      ?>
    </nav>
    <?php endif; ?>

        <?php if (can('periksa_komite') || can('verifikasi')): ?>
    <div class="sisi-grup">Pemeriksaan</div>
    <nav class="sisi-nav">
      <?php
        if (can('periksa_komite')) {
            menu('komite', 'Pemeriksaan Komite', 'periksa',
                $menungguKomite > 0 ? (string) $menungguKomite : '');
        }
        if (can('verifikasi')) {
            menu('verifikasi', 'Verifikasi Usulan', 'verifikasi',
                $menunggu > 0 ? (string) $menunggu : '');
        }
      ?>
    </nav>
    <?php endif; ?>

    <?php if (can('lihat_rkat')): ?>
    <div class="sisi-grup">Pelaksanaan</div>
    <nav class="sisi-nav">
      <?php menu('monev', 'Monitoring & Evaluasi', 'monev'); ?>
      <?php menu('telusur', 'Kinerja vs Anggaran', 'rekap'); ?>
    </nav>
    <?php endif; ?>

    <?php if (can('lihat_semua_unit')): ?>
    <div class="sisi-grup">Laporan</div>
    <nav class="sisi-nav">
      <?php
        menu('fakultas', 'Rekap Universitas', 'gedung');
        menu('berita-acara', 'Berita Acara', 'dokumen');
      ?>
    </nav>
    <?php endif; ?>

    <div class="sisi-grup">Acuan</div>
    <nav class="sisi-nav">
      <?php
        menu('referensi', 'Indikator & SBM', 'acuan');
        if (can('kelola_pengguna')) {
            menu('pengguna', 'Pengguna & Periode', 'pengguna');
        }
        menu('profil', 'Profil Saya', 'profil');
      ?>
    </nav>

    <div class="sisi-kaki" title="<?= e(APP_NAME) ?> · <?= e(APP_LONG) ?> · versi <?= APP_VER ?>">
            <span class="inst"><?= APP_INST ?> TA <?= e(rentang_periode($periode)) ?></span>
      <span class="hak">@copyright Bidang Perencanaan <?= APP_INST_PENDEK ?></span>
    </div>
  </aside>

  <div class="utama">
    <header class="atas">
      <button class="tombol-menu" onclick="document.getElementById('sisi').classList.toggle('buka')"
              aria-label="Buka menu"><?= ikon('menu', 21) ?></button>

      <button class="tombol-ciut" id="tombolCiut" type="button"
              title="Ciutkan menu agar tabel lebih lega"
              aria-label="Ciutkan menu"><?= ikon('panel', 18) ?></button>

      <div class="judul">
        <?= e($judul) ?>
        <small><?= $subjudul !== '' ? e($subjudul) : ($unitNama ? e($unitNama) : APP_LONG) ?></small>
      </div>

      <div class="kanan">
        <?php if (can('lihat_semua_unit')
                  && in_array($h, ['rkat','ringkasan','rab','monev','periksa'], true)): ?>
          <form method="get" style="display:flex;gap:6px;align-items:center">
            <input type="hidden" name="h" value="<?= e($h) ?>">
                                    <select class="pilih-unit" name="unit" onchange="this.form.submit()">
              <option value="">Pilih unit perencana</option>
              <?php foreach (unit_per_induk() as $namaInduk => $daftar): ?>
                <optgroup label="<?= e($namaInduk) ?>">
                  <?php foreach ($daftar as $un): ?>
                    <option value="<?= (int) $un['id'] ?>" <?= $unitAkt == $un['id'] ? 'selected' : '' ?>>
                      <?= e($un['nama']) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
          </form>
        <?php endif; ?>

        <?php
          $labelPeran = ROLES[$u['role']] ?? $u['role'];
          $tampilPeran = mb_strtolower(trim($labelPeran)) !== mb_strtolower(trim($u['nama']));
        ?>
        <?= uis_tombol_portal('btn btn-garis btn-kecil') ?>

        <div class="pengguna-menu" id="penggunaMenu">
          <button type="button" class="pengguna-chip" id="penggunaChip" aria-haspopup="true" aria-expanded="false">
            <div class="avatar"><?= e(mb_strtoupper(mb_substr($u['nama'], 0, 2))) ?></div>
            <div class="info<?= $tampilPeran ? '' : ' satu-baris' ?>">
              <b><?= e($u['nama']) ?></b>
              <?php if ($tampilPeran): ?><span><?= e($labelPeran) ?></span><?php endif; ?>
            </div>
          </button>
          <div class="pengguna-tarik" role="menu">
            <div class="pt-kepala">
              <b><?= e($u['nama']) ?></b>
              <span><?= e($labelPeran) ?></span>
            </div>
            <a href="<?= e(base_url('index.php?h=profil')) ?>"><?= ikon('profil', 16) ?> Profil modul</a>
            <a href="<?= e(uis_portal_url('index.php?h=profil')) ?>"><?= ikon('kunci', 16) ?> Akun &amp; kata sandi (SSO)</a>
            <div class="pilih-tema-grup" id="pilihTema"><small>Tampilan</small><div class="pilih-tema-pilihan"><button type="button" data-tema="kantor"><i></i>Kantor</button><button type="button" data-tema="hijau"><i></i>Hijau klasik</button></div></div>
            <form method="post" action="<?= e(base_url('index.php?h=logout')) ?>"><?= csrf_field() ?><button type="submit" class="keluar"><?= ikon('keluar', 16) ?> Keluar</button></form>
          </div>
        </div>
      </div>
    </header>

    <main class="isi">
      <?php
      $ikonNotif = ['ok' => 'centang', 'galat' => 'silang', 'warn' => 'seru', 'info' => 'info'];
      foreach (ambil_flash() as $f): ?>
        <div class="notif notif-<?= e($f['tipe']) ?>">
          <?= ikon($ikonNotif[$f['tipe']] ?? 'info', 17) ?>
          <div><?= $f['pesan'] ?></div>
          <button class="tutup" onclick="this.parentNode.remove()" aria-label="Tutup"><?= ikon('tutup', 15) ?></button>
        </div>
      <?php endforeach; ?>

      <?= $konten ?>
    </main>
  </div>
</div>

<script>window.API_URL = <?= json_encode(base_url('api.php')) ?>;</script>
<script src="<?= e(aset('assets/js/app.js')) ?>"></script>
<script src="<?= e(aset('assets/js/tema-macos.js')) ?>"></script>
</body>
</html>

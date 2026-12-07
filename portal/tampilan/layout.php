<?php
/**
 * Kerangka tampilan portal (setelah masuk): kepala + kotak isi di atas latar foto kampus.
 * Susunan tetap; gaya warna/desain mengikuti SIM Kinerja (putih bersih ala macOS) — lihat bagian akhir portal.css.
 * Variabel: $judul, $isi (HTML halaman), $h (kunci halaman).
 */
$p = pengguna();
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($judul) ?> · <?= e(APP_NAMA) ?> <?= e(APP_INSTITUSI) ?></title>
  <link rel="icon" href="<?= e(aset('img/favicon.png')) ?>">
  <link rel="stylesheet" href="<?= e(aset('css/portal.css')) ?>">
  <script src="<?= e(aset('js/portal.js')) ?>" defer></script>
</head>
<body class="portal">
  <div class="latar" aria-hidden="true"></div>

  <div class="bingkai">
    <div class="kartu-utama">
      <header class="kepala">
        <a class="merek" href="<?= e(url()) ?>">
          <span class="logo"><img src="<?= e(aset('img/logo-uis-mark.png')) ?>" alt="Logo Universitas Ibnu Sina"></span>
          <span class="merek-teks">
            <small><?= e(APP_NAMA) ?></small>
            <b><?= e(mb_strtoupper(APP_INSTITUSI)) ?></b>
          </span>
        </a>

        <?php if ($p): ?>
        <nav class="aksi-kepala" aria-label="Akun">
          <?php if ($h !== 'beranda'): ?>
            <a class="tombol-kepala" href="<?= e(url()) ?>"><?= ikon('menu', 15) ?><span>Daftar Modul</span></a>
          <?php endif; ?>
          <a class="tombol-kepala<?= $h === 'profil' ? ' aktif' : '' ?>" href="<?= e(url('profil')) ?>"><?= ikon('profil', 15) ?><span>Halaman Profil</span></a>
          <form method="post" action="<?= e(url('keluar')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="tombol-kepala"><?= ikon('keluar', 15) ?><span>Keluar</span></button>
          </form>
        </nav>
        <?php endif; ?>
      </header>

      <main class="badan badan-<?= e($h) ?>">
        <?php foreach (ambil_flash() as $f): ?>
          <div class="notif notif-<?= e($f['tipe']) ?>" role="status">
            <?= ikon($f['tipe'] === 'ok' ? 'centang' : ($f['tipe'] === 'galat' ? 'silang' : 'info'), 17) ?>
            <div><?= e($f['pesan']) ?></div>
          </div>
        <?php endforeach; ?>
        <?= $isi ?>
      </main>
    </div>

    <footer class="kaki">
      &copy; <?= date('Y') ?> <?= e(APP_INSTITUSI) ?>
    </footer>
  </div>
</body>
</html>

<?php
/** Halaman masuk tunggal (SSO). */

$tanpaLayout = true;

if (pengguna()) {
    redirect(url());
}

$galat = '';
$username = '';

if (adalah_post()) {
    csrf_cek();
    $username = post('username');
    $tujuan = (string) ($_SESSION['tujuan'] ?? ''); // dibaca dulu: masuk() mengosongkan sesi (anti session fixation)
    $hasil = $username === '' || post('sandi') === '' ? 'kosong' : masuk($username, (string) ($_POST['sandi'] ?? ''));
    if ($hasil === 'ok') {
        redirect($tujuan !== '' && strpos($tujuan, base_url()) === 0 && strpos($tujuan, '//') === false ? $tujuan : url());
    }
    $galat = [
        'kosong'    => 'Isi username dan kata sandi.',
        'salah'     => 'Username atau kata sandi tidak sesuai.',
        'terhambat' => 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . JEDA_MASUK_MENIT . ' menit.',
    ][$hasil] ?? 'Gagal masuk.';
}

$pesan = [
    'tiket' => 'Tautan modul sudah kedaluwarsa atau tidak sah. Silakan masuk kembali.',
    'keluar' => 'Anda telah keluar dari seluruh layanan.',
][get('pesan')] ?? '';
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk · <?= e(APP_NAMA) ?> <?= e(APP_INSTITUSI) ?></title>
  <link rel="icon" href="<?= e(aset('img/favicon.png')) ?>">
  <link rel="stylesheet" href="<?= e(aset('css/portal.css')) ?>">
  <script src="<?= e(aset('js/portal.js')) ?>" defer></script>
</head>
<body class="portal halaman-masuk">
  <header class="masuk-merek">
    <img src="<?= e(aset('img/logo-uis-mark.png')) ?>" alt="Logo Universitas Ibnu Sina">
    <div><b><?= e(APP_INSTITUSI) ?></b><span><?= e(APP_NAMA) ?></span></div>
  </header>

  <main class="masuk-tengah">
    <div class="masuk-kartu">
      <img class="logo-kartu" src="<?= e(aset('img/logo-uis-mark.png')) ?>" alt="">
      <h2>Sistem <span>Terintegrasi</span></h2>
      <p class="sub">Satu akun untuk seluruh layanan <?= e(APP_INSTITUSI) ?></p>

      <?php if ($pesan): ?><div class="notif notif-info"><?= ikon('info', 17) ?><div><?= e($pesan) ?></div></div><?php endif; ?>
      <?php if ($galat): ?><div class="notif notif-galat" role="alert"><?= ikon('silang', 17) ?><div><?= e($galat) ?></div></div><?php endif; ?>

      <form method="post" action="<?= e(url('masuk')) ?>" autocomplete="on">
        <?= csrf_field() ?>
        <label class="medan">
          <span>Nama Pengguna</span>
          <input type="text" name="username" value="<?= e($username) ?>" placeholder="Masukkan nama pengguna" required autofocus autocomplete="username" maxlength="60">
        </label>
        <label class="medan">
          <span>Kata Sandi</span>
          <span class="sandi-wadah">
            <input type="password" name="sandi" placeholder="Masukkan kata sandi" required autocomplete="current-password" id="sandiMasuk">
            <button type="button" class="lihat-sandi" data-lihat="sandiMasuk" aria-label="Tampilkan kata sandi">Lihat</button>
          </span>
        </label>
        <button type="submit" class="tombol tombol-penuh"><?= ikon('panah', 16) ?> Masuk</button>
      </form>

      <p class="masuk-bantuan"><?= ikon('perisai', 15) ?> <span>Gunakan akun SIM Kinerja atau SIRKAT yang sudah Anda miliki.
        Lupa kata sandi? Hubungi administrator LPTI.</span></p>
    </div>
    <p class="masuk-kaki">&copy; <?= date('Y') ?> <?= e(APP_INSTITUSI) ?> · <?= e(APP_NAMA) ?></p>
  </main>
</body>
</html>

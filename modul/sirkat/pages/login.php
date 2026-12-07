<?php

$galat   = '';
$lupa    = isset($_GET['lupa']);
$periode = periode_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $ingat    = !empty($_POST['ingat']);

    if ($username === '' || $password === '') {
        $galat = 'Nama pengguna dan kata sandi wajib diisi.';
    } else {
        switch (login($username, $password)) {
            case 'ok':
                ingat_saya($ingat);
                $tujuan = $_SESSION['tujuan'] ?? base_url('index.php');
                unset($_SESSION['tujuan']);
                redirect($tujuan);
                break;

            case 'terhambat':
                $sisa = (int) ceil((jeda_percobaan() ?? (JEDA_MASUK_MENIT * 60)) / 60);
                $galat = 'Terlalu banyak percobaan gagal dari jaringan Anda. '
                       . 'Coba lagi dalam ' . max(1, $sisa) . ' menit.';
                break;

            case 'sandi_bawaan':
                $galat = 'Akun ini masih memakai kata sandi bawaan, sehingga tidak dapat '
                       . 'dipakai dari luar kampus. Masuklah dari jaringan kampus terlebih '
                       . 'dahulu, lalu ganti kata sandi pada menu Profil Saya.';
                break;

            default:
                $galat = 'Nama pengguna atau kata sandi tidak sesuai.';
                usleep(400000);
        }
    }
}

$lkGaya = 'terang';

$css = base_url('assets/css/app.css') . '?v='
     . (is_file(APP_ROOT . '/assets/css/app.css') ? filemtime(APP_ROOT . '/assets/css/app.css') : APP_VER);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · <?= APP_NAME ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e($css) ?>">
</head>
<body class="masuk latar-<?= e($lkGaya) ?>">

  <div class="latar" aria-hidden="true">
    <?php require __DIR__ . '/../views/latar-kampus.php'; ?>
  </div>

  <header class="masuk-judul">
    <h1><?= APP_LONG ?></h1>
    <p>
      <?= ikon('kalender', 16) ?>
      <?= e(tanggal_id(date('Y-m-d'))) ?>
      <?php if ($periode): ?>
        <span class="pisah"></span>
        <?= e(label_periode($periode)) ?>
      <?php endif; ?>
    </p>
  </header>

  <main class="masuk-kartu">

    <section class="panel-form">
      <img class="logo" src="<?= e(base_url('assets/img/logo-uis.png')) ?>"
           alt="Logo Universitas Ibnu Sina">
      <h2 class="tajuk">Portal <?= APP_NAME ?></h2>
      <p class="sub"><?= APP_LONG ?></p>
      <p class="inst"><?= APP_INST ?></p>

      <?php if ($galat): ?>
        <div class="notif notif-galat"><?= ikon('silang', 17) ?><div><?= e($galat) ?></div></div>
      <?php endif; ?>

      <?php if ($lupa): ?>
        <div class="notif notif-info">
          <?= ikon('info', 17) ?>
          <div>Kata sandi hanya dapat disetel ulang oleh administrator.
               Hubungi <?= APP_UNIT ?> dengan menyebutkan nama pengguna dan unit Anda.</div>
        </div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <?= csrf_field() ?>

        <div class="form-baris">
          <label class="fl" for="username">Nama Pengguna</label>
          <div class="medan">
            <input type="text" id="username" name="username" required autofocus
                   value="<?= e($_POST['username'] ?? '') ?>" placeholder="Nama pengguna unit Anda">
            <span class="ikon-bungkus"><?= ikon('profil', 18) ?></span>
          </div>
        </div>

        <div class="form-baris">
          <label class="fl" for="password">Kata Sandi</label>
          <div class="medan">
            <input type="password" id="password" name="password" required
                   placeholder="Masukkan kata sandi">
            <span class="ikon-bungkus"><?= ikon('gembok', 18) ?></span>
            <button type="button" class="mata" id="tombolMata"
                    title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi">
              <span class="buka"><?= ikon('mata', 17) ?></span>
              <span class="tutup"><?= ikon('mata-tutup', 17) ?></span>
            </button>
          </div>
        </div>

        <div class="baris-bantu">
          <label for="ingat">
            <input type="checkbox" id="ingat" name="ingat" value="1">
            Ingat saya
          </label>
          <a href="<?= e(base_url('index.php?h=login&lupa=1')) ?>">Lupa kata sandi?</a>
        </div>

        <button class="btn btn-utama btn-masuk" type="submit">
          <?= ikon('masuk', 16) ?> Masuk ke Sistem
        </button>
      </form>

      <p class="catatan-akses">
        <?= ikon('verifikasi', 16) ?>
        Akses hanya untuk unit perencana dan pejabat penanggung jawab <?= APP_INST_PENDEK ?>.
      </p>
    </section>

  </main>

<script>
  (function () {
    var tombol = document.getElementById('tombolMata');
    var medan  = document.getElementById('password');
    if (!tombol || !medan) return;
    tombol.addEventListener('click', function () {
      var terlihat = medan.type === 'text';
      medan.type = terlihat ? 'password' : 'text';
      tombol.classList.toggle('terlihat', !terlihat);
      tombol.title = terlihat ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi';
      tombol.setAttribute('aria-label', tombol.title);
      medan.focus();
    });
  })();
</script>
</body>
</html>

<?php
/**
 * Beranda BAUK — indikator utama, pekerjaan yang menunggu, lalu rincian empat bidang sesuai hak akses:
 * Bidang Keuangan · Kepegawaian & BKD · Sarana dan Prasarana · Perencanaan dan Hibah.
 * Data dan grafik: lib/dasbor.php · tampilan: views/dasbor.php · gaya: assets/css/dasbor.css.
 */
require_once APP_ROOT . '/lib/dasbor.php';
require_once APP_ROOT . '/views/dasbor.php';

$u = user();
$jam = (int) date('G');
$salam = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam'));
$data = dsb_data();
?>
<section class="sambut">
  <div class="sambut-latar" aria-hidden="true">
    <div class="matahari"></div>
    <div class="lapis awan"></div>
    <div class="lapis burung"></div>
    <div class="lapis gunung"></div>
    <div class="lapis candi"></div>
    <div class="lapis laut"></div>
    <div class="perahu"><img src="<?= e(base_url('assets/img/nusantara/pinisi.svg')) ?>" alt=""></div>
    <div class="lapis laut2"></div>
    <div class="lapis batik"></div>
  </div>
  <div class="baris">
    <?= avatar($u['nama'], 'besar') ?>
    <div>
      <span class="salam"><?= e($salam) ?>,</span>
      <h1><?= e($u['nama']) ?></h1>
      <p><?= e($u['jabatan'] ?: $u['peran_nama']) ?><?= $u['unit_nama'] ? ' · ' . e($u['unit_nama']) : '' ?></p>
    </div>
  </div>
  <div class="jam-digital" id="jamDigital">
    <div class="jd-hari" data-jd="hari"><?= e(NAMA_HARI[(int) date('w')]) ?></div>
    <div class="jd-waktu">
      <span class="jd-jam" data-jd="jam"><?= date('H:i') ?></span>
      <span class="jd-sisi"><span class="jd-detik" data-jd="detik"><?= date('s') ?></span><span class="jd-zona">WIB</span></span>
    </div>
    <div class="jd-tanggal" data-jd="tanggal"><?= e(tanggal_id(date('Y-m-d'))) ?></div>
  </div>
</section>

<?php if (!$data): ?>
  <div class="kartu"><div class="kartu-isi">
    <p class="mb0">Anda belum memiliki akses ke bidang di BAUK. Hubungi administrator agar hak akses Anda diatur
      (menu <b>Pengguna</b> atau <b>Peran &amp; Hak Akses</b>).</p>
  </div></div>
<?php else: ?>
  <?php dsb_tampil($data); ?>
<?php endif; ?>

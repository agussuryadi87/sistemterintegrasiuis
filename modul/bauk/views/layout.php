<?php
$u = user();
$periodeLihat = null;
$notif = ['baru' => 0, 'daftar' => []];
$bolehUmumkan = false;
$bolehAset = false;
try {
    $bolehAset = boleh_aset();
} catch (Throwable $e) {
}
$bolehJad = false;
try {
    $bolehJad = boleh_jad();
} catch (Throwable $e) {
}
$bolehKeu = false;
try {
    $bolehKeu = boleh_keu();
} catch (Throwable $e) {
}
$rtlTerbukaMenu = 0;

function grup_awal(string $judul, string $kunci, array $halaman, string $kelas = '', bool $awalBuka = false): void
{
    echo '<div class="sisi-grup">' . e($judul) . '</div><nav class="sisi-nav' . ($kelas !== '' ? ' ' . e($kelas) : '') . '" id="nav-' . e($kunci) . '">';
}

function menu(string $kunci, string $label, string $namaIkon, string $lencana = '', string $nomor = ''): void
{
    global $h;
    $aktif = ($h === $kunci) ? ' class="aktif"' : '';
    echo '<a href="' . e(url($kunci)) . '"' . $aktif . ' title="' . e($label) . '">'
       . ($nomor !== '' ? '<i class="no-siklus">' . e($nomor) . '</i>' : ikon($namaIkon, 18))
       . '<span>' . e($label) . '</span>'
       . ($lencana !== '' ? '<span class="lencana">' . e($lencana) . '</span>' : '')
       . '</a>';
}

function aset(string $relatif): string
{
    $berkas = APP_ROOT . '/' . ltrim($relatif, '/');
    return base_url($relatif) . '?v=' . (is_file($berkas) ? filemtime($berkas) : APP_VER);
}

$tahapKini = $periodeLihat['tahap'] ?? 'pelaksanaan';
$menuAdmin = can_salah_satu(['pengguna_kelola', 'peran_kelola', 'unit_kelola']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> · <?= APP_NAME ?> · <?= APP_INST_PENDEK ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/tema-kantor.css')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/tema-hijau.css')) ?>">
<link rel="stylesheet" href="<?= e(aset('assets/css/teks-hitam.css')) ?>">
<?php if ($h === 'dashboard'): ?><link rel="stylesheet" href="<?= e(aset('assets/css/dasbor.css')) ?>"><?php endif; ?>
<script nonce="<?= csp_nonce() ?>">
  (function () { var t = 'kantor'; try { t = localStorage.getItem('bauk.tema') || 'kantor'; } catch (e) {} document.documentElement.classList.add('tema-kantor'); if (t === 'hijau') document.documentElement.classList.add('tema-hijau'); try { localStorage.removeItem('bauk.penuh'); } catch (e) {} if (window.top !== window.self) document.documentElement.classList.add('layar-penuh', 'dalam-bingkai'); })();
</script>
</head>
<body data-hal="<?= e($h) ?>" class="<?= in_array($h, ['kegiatan', 'pantau', 'evaluasi', 'pengembangan', 'pengguna', 'peran', 'unit', 'periode', 'absensi', 'laporan', 'rapb_lkps', 'hibah', 'hibah_rekap', 'hibah_dokumen', 'jad_data', 'jad_eligible', 'aset_kk_rekap'], true) ? 'lanskap' : (in_array($h, ['rapb_prodi', 'rapb_upps'], true) ? 'rapb-a4' : '') ?>">
<div class="tata-letak" id="tataLetak">
<script nonce="<?= csp_nonce() ?>">
  try { if (localStorage.getItem('bauk.ciut') === '1') document.getElementById('tataLetak').classList.add('ringkas'); } catch (e) {}
</script>

  <aside class="sisi" id="sisi">
    <div class="mac-lampu" aria-hidden="true"><i class="m"></i><i class="k"></i><i class="h" id="macLayarPenuh" title="Layar penuh"></i></div>
    <label class="mac-cari"><?= ikon('cari', 15) ?><input type="search" id="cariMenu" placeholder="Cari menu" aria-label="Cari menu" autocomplete="off"></label>
    <a class="sisi-merek" href="<?= e(url('dashboard')) ?>">
      <img src="<?= e(base_url('assets/img/logo-uis.png')) ?>" alt="Logo <?= APP_INST ?>">
      <div>
        <div class="nm"><?= APP_NAME ?></div>
        <div class="sub"><?= APP_INST ?></div>
      </div>
    </a>

    <nav class="sisi-nav sisi-nav-beranda">
      <?php menu('dashboard', 'Beranda', 'beranda'); ?>
      <button class="tombol-ciut sisi-ciut" id="tombolCiut" type="button" title="Ciutkan menu" aria-label="Ciutkan menu"><?= ikon('panel', 18) ?></button>
    </nav>

    <?php $bolehKk = !$bolehAset && kk_boleh(); ?>
    <?php if ($bolehAset || $bolehKk || $bolehKeu || $bolehJad || can('menu_hibah')): ?>
    <?php grup_awal('Bidang BAUK', 'terintegrasi', array_merge(['hibah', 'hibah_rekap', 'hibah_dokumen'], keu_halaman_aktif(), jad_halaman_aktif(), aset_halaman_aktif())); ?>
      <?php $keuAktif = in_array($h, keu_halaman_aktif(), true); ?>
      <?php if ($bolehKeu): ?>
      <a href="<?= e(url('rapb')) ?>"<?= $keuAktif ? ' class="aktif"' : '' ?> title="Bidang Keuangan"><?= ikon('audit', 18) ?><span>Bidang Keuangan</span></a>
      <?php endif; ?>
      <?php if ($bolehJad): ?>
      <a href="<?= e(url('jad')) ?>"<?= in_array($h, jad_halaman_aktif(), true) ? ' class="aktif"' : '' ?> title="Kepegawaian & BKD"><?= ikon('topi', 18) ?><span>Kepegawaian &amp; BKD</span></a>
      <?php endif; ?>
      <?php if ($bolehKk): ?>
      <a href="<?= e(url('aset_kk_ruang')) ?>"<?= in_array($h, KK_HALAMAN_CS, true) ? ' class="aktif"' : '' ?> title="Sarana dan Prasarana"><?= ikon('aset', 18) ?><span>Sarana dan Prasarana</span></a>
      <?php endif; ?>
      <?php if ($bolehAset): ?>
      <a href="<?= e(url('aset')) ?>"<?= in_array($h, aset_halaman_aktif(), true) ? ' class="aktif"' : '' ?> title="Sarana dan Prasarana"><?= ikon('aset', 18) ?><span>Sarana dan Prasarana</span></a>
      <?php endif; ?>
      <?php if (can('menu_hibah')): ?><a href="<?= e(url('hibah')) ?>"<?= in_array($h, ['hibah', 'hibah_rekap', 'hibah_dokumen'], true) ? ' class="aktif"' : '' ?> title="Perencanaan dan Hibah"><?= ikon('hibah', 18) ?><span>Perencanaan dan Hibah</span></a><?php endif; ?>
    </nav>
    <?php endif; ?>

    <?php if ($menuAdmin): ?>
    <?php grup_awal('Pengaturan', 'pengaturan', ['pengguna', 'peran', 'unit']); ?>
      <?php
        if (can('pengguna_kelola')) menu('pengguna', 'Pengguna', 'pengguna');
        if (can('peran_kelola'))    menu('peran', 'Peran & Hak Akses', 'perisai');
        if (can('unit_kelola'))     menu('unit', 'Unit Kerja', 'gedung');
      ?>
    </nav>
    <?php endif; ?>

    <div class="sisi-kaki">
      <span class="inst"><?= APP_UNIT ?></span>
      <span class="hak">Layanan BAUK · <?= APP_INST_PENDEK ?></span>
    </div>
  </aside>
  <div class="tirai-sisi" id="tiraiSisi"></div>

  <div class="utama">
    <header class="atas">
      <button class="tombol-menu" id="tombolMenu" type="button" aria-label="Buka menu"><?= ikon('menu', 21) ?></button>
      <span class="mac-navigasi"><button type="button" id="navMundur" title="Kembali" aria-label="Kembali"><?= ikon('kiri', 18) ?></button><button type="button" id="navMaju" title="Maju" aria-label="Maju"><?= ikon('kanan', 18) ?></button></span>


      <div class="judul">
        <?= e($judul) ?>
        <small><?= $subjudul !== '' ? e($subjudul) : e(APP_LONG) ?></small>
      </div>

      <div class="kanan">
        <?= uis_tombol_portal('btn btn-garis btn-kecil') ?>

        <button class="btn btn-garis btn-kecil tombol-cetak" type="button" data-cetak title="Cetak halaman ini atau simpan sebagai PDF">
          <?= ikon('cetak', 15) ?> <span>Cetak PDF</span>
        </button>


        <div class="pengguna-menu" id="penggunaMenu">
          <button type="button" class="pengguna-chip" id="penggunaChip" aria-haspopup="true" aria-expanded="false">
            <?= avatar($u['nama']) ?>
            <span class="info">
              <b><?= e($u['nama']) ?></b>
              <span><?= e($u['peran_nama']) ?></span>
            </span>
          </button>
          <div class="pengguna-tarik" role="menu">
            <div class="pt-kepala">
              <b><?= e($u['nama']) ?></b>
              <span><?= e($u['jabatan'] ?: $u['peran_nama']) ?></span>
              <?php if ($u['unit_nama']): ?><span class="lemah"><?= e($u['unit_nama']) ?></span><?php endif; ?>
            </div>
            <a href="<?= e(url('profil')) ?>"><?= ikon('profil', 16) ?> Profil modul</a>
            <a href="<?= e(uis_portal_url('index.php?h=profil')) ?>"><?= ikon('kunci', 16) ?> Akun &amp; kata sandi (SSO)</a>
            <div class="pilih-tema-grup" id="pilihTema"><small>Tampilan</small><div class="pilih-tema-pilihan"><button type="button" data-tema="kantor"><i></i>Kantor</button><button type="button" data-tema="hijau"><i></i>Hijau klasik</button></div></div>
            <form method="post" action="<?= e(url('logout')) ?>">
              <?= csrf_field() ?>
              <button type="submit"><?= ikon('keluar', 16) ?> Keluar</button>
            </form>
          </div>
        </div>
      </div>
    </header>

    <main class="isi">
      <?php if (!in_array($h, ['laporan', 'aset_laporan', 'rapb_prodi', 'rapb_upps', 'rapb_lkps'], true)): ?>
        <div class="cetak-saja cetak-kop">
          <img src="<?= e(base_url('assets/img/logo-uis.png')) ?>" alt="">
          <div>
            <b><?= e(APP_INST) ?></b>
            <span><?= e(APP_UNIT) ?></span>
            <h2><?= e($judul) ?><?= $subjudul !== '' ? ' · ' . e($subjudul) : '' ?></h2>
            <span>Dicetak oleh <?= e($u['nama']) ?>, <?= e(tanggal_id(date('Y-m-d'))) ?> <?= e(date('H:i')) ?> WIB</span>
          </div>
        </div>
      <?php endif; ?>
      <?php
      $ikonNotif = ['ok' => 'centang', 'galat' => 'silang', 'warn' => 'seru', 'info' => 'info'];
      foreach (ambil_flash() as $f): ?>
        <div class="notif notif-<?= e($f['tipe']) ?>">
          <?= ikon($ikonNotif[$f['tipe']] ?? 'info', 17) ?>
          <div><?= $f['pesan'] ?></div>
          <button class="tutup" type="button" data-tutup-notif aria-label="Tutup"><?= ikon('tutup', 15) ?></button>
        </div>
      <?php endforeach; ?>

      <?php if ($bolehAset && in_array($h, aset_halaman_aktif(), true)) { echo aset_navigasi($h); } elseif (in_array($h, KK_HALAMAN_CS, true) && kk_boleh()) { echo kk_navigasi($h); } ?>
      <?php if ($bolehJad && in_array($h, jad_halaman_aktif(), true)) { echo jad_navigasi($h); } ?>
      <?php if ($bolehKeu && in_array($h, keu_halaman_aktif(), true)) { echo keu_navigasi($h); } ?>
      <?= $konten ?>
    </main>
  </div>
</div>

<div class="tirai" id="tiraiKonfirmasi" hidden>
  <div class="modal sempit" role="dialog" aria-modal="true" aria-labelledby="konfJudul">
    <div class="modal-kepala"><h2 id="konfJudul">Konfirmasi</h2>
      <button type="button" class="tutup" data-tutup aria-label="Tutup"><?= ikon('tutup', 16) ?></button></div>
    <div class="modal-isi"><p id="konfPesan" class="mb0"></p></div>
    <div class="modal-kaki">
      <button type="button" class="btn btn-garis" data-tutup>Batal</button>
      <button type="button" class="btn btn-bahaya" id="konfYa">Ya, lanjutkan</button>
    </div>
  </div>
</div>

<script src="<?= e(aset('assets/js/app.js')) ?>"></script>
<?php if ($h === 'dashboard'): ?><script src="<?= e(aset('assets/js/dasbor.js')) ?>"></script><?php endif; ?>
</body>
</html>

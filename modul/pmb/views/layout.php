<?php
/** Tata letak modul PMB (gaya macOS seperti SIM Kinerja; tema Kantor & Hijau klasik). */

/**
 * Menu ringkas: satu menu per seksi, halaman di dalamnya menjadi tab di atas isi.
 * kunci => [label, ikon, warna, bagian menu samping, halaman => [ikon tab, warna tab]]; halaman pertama = tujuan menu.
 */
const MENU_PMB = [
    'promosi' => ['Promosi', 'gedung', '#4b5bd6', 'Seksi', [
        'surat' => ['surat', '#4b5bd6'], 'mitra' => ['gedung', '#e08a1e'], 'tautan' => ['qr', '#d9465f']]],
    'pendaftaran' => ['Pendaftaran', 'grup', '#2c8fc4', 'Seksi', [
        'pendaftar' => ['grup', '#2c8fc4']]],
    'followup' => ['Follow-up', 'telepon', '#2e9d63', 'Seksi', [
        'followup' => ['telepon', '#2e9d63'], 'peminat' => ['target', '#e08a1e'], 'siaran' => ['kirim', '#1f8a4c']]],
    'seleksi' => ['Seleksi Tes', 'topi', '#7a52c7', 'Seksi', [
        'jadwal' => ['kalender', '#7a52c7'], 'nilai' => ['ubah', '#1f5fbf'], 'wawancara' => ['pesan', '#2a9d97'], 'kesehatan' => ['medis', '#d9463b'], 'kelulusan' => ['topi', '#b8860b']]],
    'data' => ['Laporan & Data', 'grafik', '#e08a1e', 'Lainnya', [
        'laporan' => ['grafik', '#4b5bd6'], 'impor' => ['database', '#2e9d63']]],
    'atur' => ['Pengaturan', 'atur', '#6e6e73', 'Lainnya', [
        'referensi' => ['atur', '#6e6e73'], 'templat' => ['dokumen', '#8a6d4b'], 'wa' => ['pesan', '#1f8a4c'], 'petugas' => ['perisai', '#1f5fbf']]],
];

/** Halaman dalam satu menu yang boleh dibuka pengguna ini. */
function pmb_isi_menu(string $kunci): array
{
    return array_values(array_filter(array_keys(MENU_PMB[$kunci][4]), static fn ($h) => $h === 'kesehatan' ? boleh_kesehatan() : boleh_lihat(HALAMAN_PMB[$h][1])));
}

function pmb_menu_dari(string $h): ?string
{
    foreach (MENU_PMB as $k => $m) {
        if (isset($m[4][$h])) {
            return $k;
        }
    }
    return null;
}

/** Jumlah pekerjaan yang menunggu per halaman (angka merah di menu dan tab). */
function pmb_menunggu(): array
{
    static $d = null;
    if ($d !== null) {
        return $d;
    }
    $per = pid_periode();
    $d = ['followup' => 0, 'kelulusan' => 0];
    if (boleh_lihat('followup')) {
        $d['followup'] = (int) val("SELECT COUNT(*) FROM pmb_peminat WHERE (periode_id = " . $per . " OR periode_id IS NULL) AND status IN ('baru','dihubungi','tertarik','ragu') AND " . sql_peminat_jatuh()
            . (boleh_ubah('followup') && !pmb_admin() ? ' AND petugas_id = ' . pid() : ''));
    }
    if (boleh_ubah('tes')) {
        $d['kelulusan'] = (int) val("SELECT COUNT(*) FROM pmb_pendaftar WHERE periode_id = ? AND status = 'tes'", [$per]);
    }
    return $d;
}

function pmb_angka_menu(int $n): string
{
    return $n > 0 ? '<span class="lencana">' . ($n > 999 ? '999+' : $n) . '</span>' : '';
}

function pmb_sisi(string $h): string
{
    $aktif = pmb_menu_dari($h);
    $s = '<nav class="sisi-nav sisi-nav-beranda"><a href="' . e(pmb_url()) . '"' . ($h === 'beranda' ? ' class="aktif"' : '') . ' title="Beranda">' . pmb_ikon('beranda', 18) . '<span>Beranda</span></a>'
        . '<button class="tombol-ciut sisi-ciut" id="tombolCiut" type="button" title="Ciutkan menu" aria-label="Ciutkan menu">' . pmb_ikon('panel', 18) . '</button></nav>';
    $bagian = [];
    foreach (MENU_PMB as $k => [$label, $ikon, $warna, $bg]) {
        $isi = pmb_isi_menu($k);
        if (!$isi) {
            continue;
        }
        if (count($isi) === 1 && count(MENU_PMB[$k][4]) > 1) { // hanya satu halaman yang boleh dibuka: pakai nama halamannya
            $label = HALAMAN_PMB[$isi[0]][0];
            [$ikon, $warna] = MENU_PMB[$k][4][$isi[0]];
        }
        $n = 0;
        $anak = [];
        foreach ($isi as $p) {
            $n += pmb_menunggu()[$p] ?? 0;
            $anak[] = [HALAMAN_PMB[$p][0], pmb_url($p)];
        }
        $bagian[$bg] = ($bagian[$bg] ?? '') . '<a href="' . e($anak[0][1]) . '"' . ($aktif === $k ? ' class="aktif"' : '') . ' style="--w:' . $warna . '" title="' . e($label) . '"'
            . ' data-anak="' . e((string) json_encode($anak)) . '">' . pmb_ikon($ikon, 18) . '<span>' . e($label) . '</span>' . pmb_angka_menu($n) . '</a>';
    }
    foreach ($bagian as $judul => $isi) {
        $s .= '<div class="sisi-grup">' . e($judul) . '</div><nav class="sisi-nav">' . $isi . '</nav>';
    }
    return $s;
}

/** Tab halaman di dalam menu yang sedang dibuka (tidak tampil bila hanya satu halaman). */
function pmb_tab(string $h): string
{
    $k = pmb_menu_dari($h);
    $isi = $k ? pmb_isi_menu($k) : [];
    if (count($isi) < 2) {
        return '';
    }
    $s = '<nav class="pmb-sub no-cetak" aria-label="Halaman ' . e(MENU_PMB[$k][0]) . '">';
    foreach ($isi as $p) {
        [$ikon, $warna] = MENU_PMB[$k][4][$p];
        $s .= '<a href="' . e(pmb_url($p)) . '"' . ($p === $h ? ' class="aktif" aria-current="page"' : '') . ' style="--c:' . $warna . '"><span class="pmb-ik">' . pmb_ikon($ikon, 14) . '</span>'
            . e(HALAMAN_PMB[$p][0]) . pmb_angka_menu(pmb_menunggu()[$p] ?? 0) . '</a>';
    }
    return $s . '</nav>';
}

function pmb_layout(string $judul, string $h, string $konten, string $subjudul = '', string $aksi = ''): void
{
    $u = pengguna();
    $lanskap = in_array($h, ['pendaftar', 'peminat', 'surat', 'mitra', 'laporan', 'kelulusan', 'nilai', 'wawancara', 'kesehatan', 'jadwal'], true);
    $ikonFlash = ['ok' => 'centang', 'galat' => 'silang', 'warn' => 'seru', 'info' => 'info'];
    ?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> · <?= PMB_NAMA ?> UIS</title>
<link rel="icon" href="<?= e(pmb_aset('img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/tema-kantor.css')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/tema-hijau.css')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/teks-hitam.css')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/pmb.css')) ?>">
<?php if ($h === 'beranda'): ?><link rel="stylesheet" href="<?= e(pmb_aset('css/dasbor.css')) ?>">
<?php endif; ?>
<script src="<?= e(pmb_aset('js/tema.js')) ?>"></script>
</head>
<body data-hal="pmb-<?= e($h) ?>"<?= $lanskap ? ' class="lanskap"' : '' ?>>
<div class="tata-letak" id="tataLetak">
  <aside class="sisi" id="sisi">
    <div class="mac-lampu" aria-hidden="true"><i class="m"></i><i class="k"></i><i class="h" id="macLayarPenuh" title="Layar penuh"></i></div>
    <label class="mac-cari"><?= pmb_ikon('cari', 15) ?><input type="search" id="cariMenu" placeholder="Cari menu" aria-label="Cari menu" autocomplete="off"></label>
    <a class="sisi-merek" href="<?= e(pmb_url()) ?>">
      <img src="<?= e(pmb_aset('img/logo-uis.png')) ?>" alt="Logo UIS">
      <div><div class="nm"><?= PMB_NAMA ?> <span class="pmb-merek-uis">UIS</span></div><div class="sub">Universitas Ibnu Sina</div></div>
    </a>
    <?= $u && pmb_peran() ? pmb_sisi($h) : '' ?>
    <div class="sisi-kaki"><span class="inst"><?= PMB_PANITIA ?></span><span class="hak">TA <?= e(periode_pilih()['tahun_akademik']) ?></span></div>
  </aside>
  <div class="tirai-sisi" id="tiraiSisi"></div>
  <div class="utama">
    <header class="atas">
      <button class="tombol-menu" id="tombolMenu" type="button" aria-label="Buka menu"><?= pmb_ikon('menu', 21) ?></button>
      <span class="mac-navigasi"><button type="button" id="navMundur" title="Kembali" aria-label="Kembali"><?= pmb_ikon('kiri', 18) ?></button><button type="button" id="navMaju" title="Maju" aria-label="Maju"><?= pmb_ikon('kanan', 18) ?></button></span>
      <div class="judul"><?= e($judul) ?><small><?= e($subjudul !== '' ? $subjudul : PMB_PANITIA) ?></small></div>
      <div class="kanan">
        <form method="get" class="pmb-periode no-cetak" title="Periode PMB yang ditampilkan">
          <?php foreach ($_GET as $k => $v): if ($k !== 'pilih_periode' && $k !== 'hal'): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
          <?= pmb_ikon('kalender', 16) ?>
          <select name="pilih_periode" data-auto-kirim aria-label="Periode PMB">
            <?php foreach (periode_semua() as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === pid_periode() ? 'selected' : '' ?>>PMB <?= e($p['nama']) ?><?= $p['aktif'] ? ' • aktif' : '' ?></option><?php endforeach; ?>
          </select>
        </form>
        <?= uis_tombol_portal('btn btn-garis btn-kecil') ?>
        <button class="btn btn-garis btn-kecil tombol-cetak" type="button" data-cetak title="Cetak halaman ini atau simpan sebagai PDF"><?= pmb_ikon('cetak', 15) ?> <span>Cetak</span></button>
        <div class="pengguna-menu" id="penggunaMenu">
          <button type="button" class="pengguna-chip" id="penggunaChip" aria-haspopup="true" aria-expanded="false">
            <?= avatar((string) $u['nama']) ?><span class="info"><b><?= e($u['nama']) ?></b><span><?= e(label_peran()) ?></span></span>
          </button>
          <div class="pengguna-tarik" role="menu">
            <div class="pt-kepala"><b><?= e($u['nama']) ?></b><span><?= e($u['jabatan'] ?: label_peran()) ?></span><?php if ($u['unit_nama']): ?><span class="lemah"><?= e($u['unit_nama']) ?></span><?php endif; ?></div>
            <a href="<?= e(uis_portal_url('index.php?h=profil')) ?>"><?= pmb_ikon('kunci', 16) ?> Akun &amp; kata sandi (SSO)</a>
            <div class="pilih-tema-grup" id="pilihTema"><small>Tampilan</small><div class="pilih-tema-pilihan"><button type="button" data-tema="kantor"><i></i>Kantor</button><button type="button" data-tema="hijau"><i></i>Hijau klasik</button></div></div>
            <form method="post" action="<?= e(pmb_url('keluar')) ?>"><?= csrf_field() ?><button type="submit"><?= pmb_ikon('keluar', 16) ?> Keluar</button></form>
          </div>
        </div>
      </div>
    </header>
    <main class="isi">
      <div class="cetak-saja cetak-kop">
        <img src="<?= e(pmb_aset('img/logo-uis.png')) ?>" alt="">
        <div><b>Universitas Ibnu Sina</b><span><?= PMB_PANITIA ?></span><h2><?= e($judul) ?><?= $subjudul !== '' ? ' · ' . e($subjudul) : '' ?></h2>
          <span>PMB <?= e(periode_pilih()['nama']) ?> · dicetak <?= e($u['nama']) ?>, <?= e(tgl_indo(date('Y-m-d'))) ?> <?= date('H:i') ?> WIB</span></div>
      </div>
      <?= $u && pmb_peran() ? pmb_tab($h) : '' ?>
      <?php foreach (ambil_flash() as $f): ?>
        <div class="notif notif-<?= e($f['tipe']) ?>"><?= pmb_ikon($ikonFlash[$f['tipe']] ?? 'info', 17) ?><div><?= e($f['pesan']) ?></div>
          <button class="tutup" type="button" data-tutup-notif aria-label="Tutup"><?= pmb_ikon('tutup', 15) ?></button></div>
      <?php endforeach; ?>
      <?php if ($aksi !== ''): ?><div class="pmb-aksi-kepala no-cetak"><?= $aksi ?></div><?php endif; ?>
      <?= $konten ?>
    </main>
  </div>
</div>
<div class="tirai" id="tiraiKonfirmasi" hidden>
  <div class="modal sempit" role="dialog" aria-modal="true" aria-labelledby="konfJudul">
    <div class="modal-kepala"><h2 id="konfJudul">Konfirmasi</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
    <div class="modal-isi"><p id="konfPesan" class="mb0"></p></div>
    <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="button" class="btn btn-bahaya" id="konfYa">Ya, lanjutkan</button></div>
  </div>
</div>
<script src="<?= e(pmb_aset('js/pmb.js')) ?>"></script>
<?php if ($h === 'beranda'): ?><script src="<?= e(pmb_aset('js/dasbor.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
<?php
}

/** Halaman publik tanpa masuk (formulir siswa, dsb.). */
function pmb_halaman_publik(string $judul, string $isi, string $skrip = ''): void
{
    ?><!DOCTYPE html>
<html lang="id" class="tema-kantor">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($judul) ?> · PMB UIS</title>
<link rel="icon" href="<?= e(pmb_aset('img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/tema-kantor.css')) ?>">
<link rel="stylesheet" href="<?= e(pmb_aset('css/pmb.css')) ?>">
</head>
<body class="publik">
  <header class="publik-merek">
    <img src="<?= e(pmb_aset('img/logo-uis.png')) ?>" alt="Logo Universitas Ibnu Sina">
    <div><b>Universitas Ibnu Sina</b><span><?= PMB_PANITIA ?></span></div>
  </header>
  <main class="publik-isi">
    <?= $isi ?>
    <p class="publik-catatan">&copy; <?= date('Y') ?> <?= PMB_PANITIA ?> · UIS Batam</p>
  </main>
  <?php if ($skrip !== ''): ?><script src="<?= e(pmb_aset('js/' . $skrip)) ?>"></script><?php endif; ?>
</body>
</html>
<?php
}

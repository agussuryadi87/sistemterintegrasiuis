<?php
/** Beranda portal: Daftar Modul (kiri) + panel pengguna, pengumuman, ringkasan (kanan). */

$p = pengguna();
$modul = daftar_modul_pengguna(pid());
$aktif = array_values(array_filter($modul, static fn ($m) => $m['status'] === 'aktif'));
$segera = array_values(array_filter($modul, static fn ($m) => $m['status'] === 'pengembangan'));
$aksesSaya = array_values(array_filter($aktif, static fn ($m) => (int) $m['boleh'] === 1));

$pengumuman = rows("SELECT * FROM core_pengumuman WHERE aktif = 1
                     AND (mulai IS NULL OR mulai <= CURDATE()) AND (selesai IS NULL OR selesai >= CURDATE())
                   ORDER BY FIELD(tingkat, 'darurat', 'penting', 'info'), dibuat DESC LIMIT 4");

$menuAdmin = [
    ['dasbor',     'Dasbor Pimpinan',          'log',        '#1f5fbf'],
    ['integrasi',  'Integrasi Kinerja & RKAT', 'integrasi',  '#1f5fbf'],
    ['pengguna',   'Pengguna & Akses Modul',   'pengguna',   '#1f5fbf'],
    ['unit',       'Struktur Unit Kerja',      'unit',       '#1f5fbf'],
    ['periode',    'Tahun Anggaran & Periode', 'kalender',   '#1f5fbf'],
    ['modul',      'Registri Modul',           'modul',      '#1f5fbf'],
    ['pengumuman', 'Pengumuman',               'pengumuman', '#1f5fbf'],
    ['log',        'Log Aktivitas',            'log',        '#1f5fbf'],
];

if (superadmin()) {
    $statistik = row("SELECT
        (SELECT COUNT(*) FROM core_pengguna WHERE aktif = 1) AS pengguna,
        (SELECT COUNT(*) FROM core_unit WHERE aktif = 1) AS unit,
        (SELECT COUNT(*) FROM core_modul WHERE status = 'aktif') AS modul,
        (SELECT COUNT(*) FROM core_sesi WHERE dicabut IS NULL AND aktif_terakhir > NOW() - INTERVAL 15 MINUTE) AS daring");
}

$kartuModul = static function (array $m): string {
    $boleh = (int) $m['boleh'] === 1;
    $segera = $m['status'] !== 'aktif';
    $kelas = 'kartu-modul' . ($segera ? ' segera' : (!$boleh ? ' terkunci' : ''));
    $judul = $segera ? 'Dalam pengembangan' : (!$boleh ? 'Belum ada akses — hubungi administrator' : 'Buka ' . $m['nama']);
    $tag = $segera ? 'div' : 'a';
    $href = $segera ? '' : ' href="' . e(url('buka', ['modul' => $m['kode']])) . '"';
    $s = '<' . $tag . ' class="' . $kelas . '"' . $href . ' title="' . e($judul . ' — ' . $m['deskripsi']) . '">';
    $s .= ikon_modul($m['ikon'], $m['warna'], 40);
    $s .= '<span class="nama-modul">' . e($m['nama']) . '</span>';
    if ($segera) {
        $s .= '<span class="lencana lencana-segera">Segera</span>';
    } elseif (!$boleh) {
        $s .= '<span class="lencana lencana-kunci">' . ikon('gembok', 11) . ' Tanpa akses</span>';
    }
    return $s . '</' . $tag . '>';
};
?>
<div class="beranda">
  <section class="kolom-modul">
    <?php if ((int) $p['sandi_bawaan'] === 1): ?>
      <div class="notif notif-peringatan" style="margin-bottom:16px"><?= ikon('kunci', 17) ?>
        <div>Anda masih memakai kata sandi bawaan. <a href="<?= e(url('profil')) ?>#sandi">Ganti sekarang</a>.</div></div>
    <?php endif; ?>
    <h2 class="judul-bagian">Daftar Modul</h2>
    <div class="kisi-modul">
      <?php foreach ($aktif as $m): ?><?= $kartuModul($m) ?><?php endforeach; ?>
      <?php foreach ($segera as $m): ?><?= $kartuModul($m) ?><?php endforeach; ?>
    </div>

    <?php if (!superadmin() && boleh_integrasi()): ?>
      <h2 class="judul-bagian judul-bagian-2">Laporan Terpadu</h2>
      <div class="kisi-modul kisi-admin">
        <a class="kartu-modul" href="<?= e(url('dasbor')) ?>">
          <?= ikon_modul('log', '#1f5fbf', 40) ?>
          <span class="nama-modul">Dasbor Pimpinan</span>
        </a>
        <a class="kartu-modul" href="<?= e(url('integrasi')) ?>">
          <?= ikon_modul('integrasi', '#1f5fbf', 40) ?>
          <span class="nama-modul">Integrasi Kinerja &amp; RKAT</span>
        </a>
      </div>
    <?php endif; ?>

    <?php if (superadmin()): ?>
      <h2 class="judul-bagian judul-bagian-2">Administrasi Sistem</h2>
      <div class="kisi-modul kisi-admin">
        <?php foreach ($menuAdmin as [$hal, $nama, $ikon, $warna]): ?>
          <a class="kartu-modul" href="<?= e(url($hal)) ?>">
            <?= ikon_modul($ikon, $warna, 40) ?>
            <span class="nama-modul"><?= e($nama) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

</div>

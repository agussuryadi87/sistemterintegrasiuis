<?php
/**
 * DASBOR PIMPINAN — ringkasan lintas modul dalam satu layar (angka agregat saja, tanpa data pribadi).
 * Tiap blok = satu modul; blok disembunyikan bila modul tidak aktif. Kueri memakai view / tabel modul (hanya baca).
 */

$blok = [
    ['sirkat', 'Perencanaan & Anggaran (RKAT)', 'anggaran', '#102544', [
        ['Program RKAT', "SELECT COUNT(*) FROM sirkat_rkat_program WHERE status_komite <> 'tolak'"],
        ['Usulan anggaran (tanpa yang ditolak)', "SELECT COALESCE(SUM(ri.jumlah), 0) FROM sirkat_rab_item ri JOIN sirkat_rkat_program rp ON rp.id = ri.program_id WHERE rp.status_komite <> 'tolak'", 'uang'],
        ['Pagu disetujui komite', "SELECT COALESCE(SUM(ri.jumlah), 0) FROM sirkat_rab_item ri JOIN sirkat_rkat_program rp ON rp.id = ri.program_id WHERE rp.status_komite = 'terima'", 'uang'],
        ['Program disetujui komite', "SELECT COALESCE(100 * SUM(status_komite = 'terima') / NULLIF(COUNT(*), 0), 0) FROM sirkat_rkat_program WHERE status_komite <> 'tolak'", 'persen'],
    ]],
    ['kinerja', 'Kinerja Pegawai', 'kinerja', '#0b8a5f', [
        ['Pegawai tercatat', "SELECT COUNT(*) FROM kinerja_pengguna WHERE aktif = 1"],
        ['Kegiatan bulan ini', "SELECT COUNT(*) FROM kinerja_kegiatan WHERE tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"],
        ['Kegiatan terverifikasi', "SELECT COALESCE(100 * SUM(status = 'disetujui') / NULLIF(COUNT(*), 0), 0) FROM kinerja_kegiatan WHERE tanggal >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)", 'persen'],
        ['Program RKAT punya bukti kinerja', "SELECT COALESCE(100 * COUNT(DISTINCT t.sirkat_program_id) / NULLIF((SELECT COUNT(*) FROM sirkat_rkat_program WHERE status_komite <> 'tolak'), 0), 0) FROM int_tautan_program t JOIN kinerja_kegiatan k ON k.id = t.objek_id JOIN sirkat_rkat_program rp ON rp.id = t.sirkat_program_id AND rp.status_komite <> 'tolak' WHERE t.objek = 'kegiatan'", 'persen'],
    ]],
];

$aktif = array_column(rows("SELECT kode, path FROM core_modul WHERE status = 'aktif'"), 'path', 'kode');
$nilaiKartu = static function (string $sql, string $fmt) {
    try {
        $v = val($sql, [], 0);
    } catch (Throwable $e) {
        error_log('dasbor pimpinan: ' . $e->getMessage());
        return '<span class="lemah">n/a</span>';
    }
    switch ($fmt) {
        case 'uang':
            return e(rupiah_ringkas((float) $v));
        case 'persen':
            return e(number_format((float) $v, 1, ',', '.') . '%');
        case 'desimal':
            return e(number_format((float) $v, 1, ',', '.') . ' : 1');
        default:
            return e(angka($v));
    }
};
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Dasbor Pimpinan</div>
    <h1>Dasbor Pimpinan</h1>
    <p>Ringkasan seluruh modul dalam satu layar · diperbarui <?= e(tgl_indo(date('Y-m-d H:i:s'), true)) ?>. Angka agregat; rincian ada di masing-masing modul.</p>
  </div>
</div>

<?php foreach ($blok as [$kode, $namaBlok, $ikon, $warna, $kartu]): if (!isset($aktif[$kode])) { continue; } ?>
  <section class="blok-dasbor" style="--aksen:<?= e($warna) ?>">
    <div class="blok-kepala">
      <?= ikon_modul($ikon, $warna, 34) ?>
      <h2><?= e($namaBlok) ?></h2>
      <a class="tombol tombol-garis tombol-kecil" href="<?= e(url('buka', ['modul' => $kode])) ?>">Buka modul <?= ikon('panah', 13) ?></a>
    </div>
    <div class="kartu-angka">
      <?php foreach ($kartu as $k): ?>
        <div><b><?= $nilaiKartu($k[1], $k[2] ?? 'angka') ?></b><span><?= e($k[0]) ?></span></div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>

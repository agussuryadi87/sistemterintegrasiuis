<?php
/** Laporan PMB (cetak & Excel). */
$periode = periode_pilih();
$id = (int) $periode['id'];
$tab = get('tab', 'ringkasan');
$tabAda = ['ringkasan' => 'Ringkasan', 'prodi' => 'Program Studi', 'jalur' => 'Jalur & Gelombang', 'asal' => 'Asal Sekolah & Kota', 'promosi' => 'Promosi', 'followup' => 'Peminat & Follow-up', 'tes' => 'Seleksi'];
if (!isset($tabAda[$tab])) {
    $tab = 'ringkasan';
}
$r = lap_ringkasan($id);
$lalu = null;
foreach (periode_semua() as $p) {
    if ($p['tahun_akademik'] < $periode['tahun_akademik'] && $p['semester'] === $periode['semester']) {
        $lalu = $p;
        break;
    }
}
$rl = $lalu ? lap_ringkasan((int) $lalu['id']) : null;
$banding = static fn (string $k): string => $rl ? '<div class="ket">' . e($lalu['tahun_akademik']) . ': ' . angka($rl[$k]) . '</div>' : '';
$subjudul = 'PMB ' . $periode['nama'];
$aksiKepala = '<a class="btn btn-utama" href="' . e(pmb_url('impor', ['ekspor' => 'laporan'])) . '">' . pmb_ikon('ekspor', 15) . ' Unduh laporan lengkap (Excel)</a>'
    . '<button class="btn btn-garis" type="button" data-cetak>' . pmb_ikon('cetak', 15) . ' Cetak / PDF</button>';

$tabelKelompok = static function (string $judul, string $kolom, array $data, bool $uang = false): void {
    $maks = max(1, ...array_map(static fn ($x) => (int) $x['pendaftar'], $data ?: [['pendaftar' => 1]]));
    echo '<div class="kartu"><div class="kartu-kepala"><h2>' . e($judul) . '</h2></div>';
    if (!$data) {
        echo sel_kosong('Belum ada data') . '</div>';
        return;
    }
    echo '<div class="tabel-bungkus"><table class="tabel"><thead><tr><th>' . e($kolom) . '</th><th class="tengah">Pendaftar</th><th style="min-width:120px" class="no-cetak"></th><th class="tengah">Lunas</th><th class="tengah">Lulus</th><th class="tengah">Daftar ulang</th>' . ($uang ? '<th class="angka">Penerimaan</th>' : '') . '</tr></thead><tbody>';
    $t = [0, 0, 0, 0, 0];
    foreach ($data as $x) {
        $label = $kolom === 'Jenis kelamin' ? (['L' => 'Laki-laki', 'P' => 'Perempuan'][$x['label']] ?? $x['label']) : $x['label'];
        echo '<tr><td>' . e($label) . '</td><td class="tengah"><b>' . angka($x['pendaftar']) . '</b></td><td class="no-cetak">' . meter($x['pendaftar'] / $maks * 100) . '</td><td class="tengah">' . angka($x['lunas']) . '</td><td class="tengah">' . angka($x['lulus']) . '</td><td class="tengah">' . angka($x['ulang']) . '</td>' . ($uang ? '<td class="angka">' . rupiah($x['uang']) . '</td>' : '') . '</tr>';
        foreach (['pendaftar', 'lunas', 'lulus', 'ulang', 'uang'] as $i => $k) {
            $t[$i] += (int) $x[$k];
        }
    }
    echo '</tbody><tfoot><tr><td>Jumlah</td><td class="tengah">' . angka($t[0]) . '</td><td class="no-cetak"></td><td class="tengah">' . angka($t[1]) . '</td><td class="tengah">' . angka($t[2]) . '</td><td class="tengah">' . angka($t[3]) . '</td>' . ($uang ? '<td class="angka">' . rupiah($t[4]) . '</td>' : '') . '</tr></tfoot></table></div></div>';
};
?>
<nav class="tab no-cetak"><?php foreach ($tabAda as $k => $l): ?><a href="<?= e(pmb_url('laporan', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'aktif' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'ringkasan'): ?>
  <div class="grid-stat">
    <div class="stat emas"><span class="ik"><?= pmb_ikon('target', 22) ?></span><div><div class="label">Peminat</div><div class="nilai"><?= angka($r['peminat']) ?></div><?= $banding('peminat') ?></div></div>
    <div class="stat"><span class="ik"><?= pmb_ikon('grup', 22) ?></span><div><div class="label">Pendaftar</div><div class="nilai"><?= angka($r['pendaftar']) ?></div><?= $banding('pendaftar') ?></div></div>
    <div class="stat biru"><span class="ik"><?= pmb_ikon('uang', 22) ?></span><div><div class="label">Formulir lunas</div><div class="nilai"><?= angka($r['lunas']) ?></div><div class="ket"><?= rupiah($r['uang']) ?></div></div></div>
    <div class="stat toska"><span class="ik"><?= pmb_ikon('topi', 22) ?></span><div><div class="label">Lulus</div><div class="nilai"><?= angka($r['lulus']) ?></div><?= $banding('lulus') ?></div></div>
    <div class="stat toska"><span class="ik"><?= pmb_ikon('centang', 22) ?></span><div><div class="label">Daftar ulang</div><div class="nilai"><?= angka($r['ulang']) ?></div><?= $banding('ulang') ?></div></div>
  </div>
  <div class="pmb-dua">
    <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('grafik', 18) ?> Tren 12 bulan</h2></div><div class="kartu-isi"><?= grafik_tren(lap_tren($id)) ?></div></div>
    <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('target', 18) ?> Corong seleksi</h2></div><div class="kartu-isi"><div class="pmb-corong">
      <?php foreach (['Peminat' => $r['peminat'], 'Pendaftar' => $r['pendaftar'], 'Formulir lunas' => $r['lunas'], 'Ikut seleksi' => $r['tes'], 'Lulus' => $r['lulus'], 'Daftar ulang' => $r['ulang']] as $l => $n): ?><div style="width:<?= max(45, min(100, round($n / max(1, $r['peminat'], $r['pendaftar']) * 100))) ?>%"><span><?= $l ?></span><b><?= angka($n) ?></b></div><?php endforeach; ?>
    </div></div></div>
  </div>
  <?php $prodi = lap_per_prodi($id); $maks = max(1, ...array_column($prodi, 'pendaftar')); ?>
  <div class="pmb-dua">
    <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('topi', 18) ?> Pendaftar per program studi</h2></div><div class="kartu-isi"><?php foreach ($prodi as $x): ?><?= bar_baris($x['prodi'], $x['pendaftar'], $maks) ?><?php endforeach; ?></div></div>
    <div><?php $tabelKelompok('Jenis kelamin', 'Jenis kelamin', lap_kelompok($id, 'jk')); $tabelKelompok('Jenjang', 'Jenjang', lap_kelompok($id, 'jenjang')); ?></div>
  </div>

<?php elseif ($tab === 'prodi'): $prodi = lap_per_prodi($id); $fak = ''; $t = array_fill_keys(['kuota', 'target', 'peminat', 'pendaftar', 'lunas', 'lulus', 'ulang'], 0); ?>
  <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('topi', 18) ?> Rekap per program studi</h2><p class="ket">Capaian = pendaftar terhadap target</p></div></div>
    <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Program studi</th><th class="tengah">Kuota</th><th class="tengah">Target</th><th class="tengah">Peminat</th><th class="tengah">Pendaftar</th><th class="tengah">Lunas</th><th class="tengah">Lulus</th><th class="tengah">Daftar ulang</th><th style="min-width:150px">Capaian target</th></tr></thead><tbody>
    <?php foreach ($prodi as $x): if ($x['fakultas'] !== $fak): $fak = $x['fakultas']; ?><tr class="baris-induk"><td colspan="9"><?= e($fak) ?></td></tr><?php endif; foreach ($t as $k => $_) { $t[$k] += $x[$k]; } ?>
      <tr><td><?= e($x['prodi']) ?></td><td class="tengah"><?= $x['kuota'] ?: '-' ?></td><td class="tengah"><?= $x['target'] ?: '-' ?></td><td class="tengah"><?= angka($x['peminat']) ?></td><td class="tengah"><b><?= angka($x['pendaftar']) ?></b></td><td class="tengah"><?= angka($x['lunas']) ?></td><td class="tengah"><?= angka($x['lulus']) ?></td><td class="tengah"><?= angka($x['ulang']) ?></td>
        <td><?= $x['target'] ? meter($x['pendaftar'] / $x['target'] * 100, $x['pendaftar'] >= $x['target'] ? 'hijau' : 'emas') . '<span class="sub">' . persen($x['pendaftar'], $x['target'], 0) . '</span>' : '-' ?></td></tr><?php endforeach; ?>
    </tbody><tfoot><tr><td>Jumlah</td><?php foreach ($t as $v): ?><td class="tengah"><?= angka($v) ?></td><?php endforeach; ?><td><?= persen($t['pendaftar'], $t['target'], 0) ?></td></tr></tfoot></table></div></div>

<?php elseif ($tab === 'jalur'):
    $tabelKelompok('Per jalur pendaftaran', 'Jalur', lap_kelompok($id, 'jalur'), true);
    $tabelKelompok('Per gelombang', 'Gelombang', lap_kelompok($id, 'gelombang'), true);
    $tabelKelompok('Per sistem kuliah', 'Sistem kuliah', lap_kelompok($id, 'sistem_kuliah'));

elseif ($tab === 'asal'):
    $tabelKelompok('40 asal sekolah / instansi terbanyak', 'Asal sekolah', lap_kelompok($id, 'asal_sekolah', 40));
    $tabelKelompok('25 kota asal terbanyak', 'Kota', lap_kelompok($id, 'kota', 25));

elseif ($tab === 'promosi'): $mitra = lap_mitra($id);
    $surat = array_column(rows('SELECT jenis, COUNT(*) AS n FROM pmb_surat WHERE periode_id = ? AND status <> \'batal\' GROUP BY jenis', [$id]), 'n', 'jenis'); ?>
  <div class="grid-stat"><?php foreach (JENIS_MITRA as $k => $d): ?><div class="stat"><span class="ik"><?= pmb_ikon('surat', 22) ?></span><div><div class="label">Surat ke <?= e(strtolower($d['label'])) ?></div><div class="nilai"><?= angka($surat[$k] ?? 0) ?></div></div></div><?php endforeach; ?>
    <div class="stat toska"><span class="ik"><?= pmb_ikon('centang', 22) ?></span><div><div class="label">Kunjungan terlaksana</div><div class="nilai"><?= angka($r['kunjungan']) ?></div></div></div></div>
  <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('gedung', 18) ?> Hasil promosi per sekolah / instansi</h2><p class="ket">Urut menurut pendaftar yang dihasilkan</p></div></div>
    <?php if (!$mitra): ?><?= sel_kosong('Belum ada kegiatan promosi') ?><?php else: ?><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Nama</th><th>Jenis</th><th class="tengah">Surat</th><th class="tengah">Kunjungan</th><th class="tengah">Hadir</th><th class="tengah">Peminat</th><th class="tengah">Pendaftar</th></tr></thead><tbody>
    <?php foreach ($mitra as $x): ?><tr><td><a href="<?= e(pmb_url('mitra', ['aksi' => 'lihat', 'id' => $x['id']])) ?>"><?= e($x['nama']) ?></a><span class="sub"><?= e($x['kota']) ?></span></td><td><?= lencana_dari(JENIS_MITRA, $x['jenis']) ?></td><td class="tengah"><?= (int) $x['surat'] ?></td><td class="tengah"><?= (int) $x['kunjungan'] ?></td><td class="tengah"><?= angka($x['hadir']) ?></td><td class="tengah"><?= angka($x['peminat']) ?></td><td class="tengah"><b><?= angka($x['pendaftar']) ?></b></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<?php elseif ($tab === 'followup'): $sumber = lap_sumber($id); $petugas = lap_petugas($id); ?>
  <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('target', 18) ?> Sumber peminat &amp; konversi</h2></div>
    <?php if (!$sumber): ?><?= sel_kosong('Belum ada peminat') ?><?php else: ?><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Sumber</th><th class="tengah">Peminat</th><th class="tengah">Dihubungi</th><th class="tengah">Mendaftar</th><th style="min-width:150px">Konversi</th></tr></thead><tbody>
    <?php foreach ($sumber as $x): ?><tr><td><?= e(SUMBER_PEMINAT[$x['sumber']] ?? $x['sumber']) ?></td><td class="tengah"><?= angka($x['peminat']) ?></td><td class="tengah"><?= angka($x['dihubungi']) ?></td><td class="tengah"><?= angka($x['mendaftar']) ?></td><td><?= meter($x['peminat'] ? $x['mendaftar'] / $x['peminat'] * 100 : 0, 'hijau') ?><span class="sub"><?= persen($x['mendaftar'], $x['peminat']) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
  <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('grup', 18) ?> Kinerja petugas follow-up</h2></div>
    <?php if (!$petugas): ?><?= sel_kosong('Belum ada penugasan') ?><?php else: ?><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Petugas</th><th class="tengah">Dipegang</th><th class="tengah">Dihubungi</th><th class="tengah">Jumlah kontak</th><th class="tengah">Mendaftar</th><th class="tengah">Konversi</th></tr></thead><tbody>
    <?php foreach ($petugas as $x): ?><tr><td><?= e(nama_pengguna((int) $x['petugas_id'])) ?></td><td class="tengah"><?= angka($x['pegang']) ?></td><td class="tengah"><?= angka($x['dihubungi']) ?></td><td class="tengah"><?= angka($x['kontak']) ?></td><td class="tengah"><?= angka($x['mendaftar']) ?></td><td class="tengah"><b><?= persen($x['mendaftar'], $x['pegang']) ?></b></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<?php else: $tes = lap_tes($id); ?>
  <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('topi', 18) ?> Seleksi per program studi</h2></div>
    <?php if (!$tes['prodi']): ?><?= sel_kosong('Belum ada peserta seleksi') ?><?php else: ?><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Program studi</th><th class="tengah">Peserta</th><th class="tengah">Rata tulis</th><th class="tengah">Rata wawancara</th><th class="tengah">Rata akhir</th><th class="tengah">Lulus</th><th class="tengah">Cadangan</th><th class="tengah">Tidak lulus</th></tr></thead><tbody>
    <?php foreach ($tes['prodi'] as $x): ?><tr><td><?= e($x['prodi']) ?></td><td class="tengah"><?= $x['peserta'] ?></td><td class="tengah"><?= nilai_teks($x['tulis']) ?></td><td class="tengah"><?= nilai_teks($x['wawancara']) ?></td><td class="tengah"><b><?= nilai_teks($x['akhir']) ?></b></td><td class="tengah"><?= $x['lulus'] ?></td><td class="tengah"><?= $x['cadangan'] ?></td><td class="tengah"><?= $x['tidak'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
  <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('medis', 18) ?> Sebaran hasil kesehatan</h2></div><div class="kartu-isi"><?php $mk = max(1, ...array_values($tes['kesehatan'] ?: [1])); foreach (HASIL_KESEHATAN as $k => $d) { if (isset($tes['kesehatan'][$k])) { echo bar_baris($d['label'], (int) $tes['kesehatan'][$k], $mk, $d['warna'] === 'merah' ? 'merah' : ($d['warna'] === 'emas' ? 'emas' : 'hijau')); } } echo $tes['kesehatan'] ? '' : sel_kosong('Belum ada pemeriksaan'); ?></div></div>
<?php endif;

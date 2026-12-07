<?php
/** Log aktivitas portal (masuk, keluar, buka modul, perubahan data inti). */

$aksiF = get('aksi');
$cari = get('cari');
$where = ['1=1'];
$param = [];
if ($aksiF !== '') {
    $where[] = 'l.aksi = ?';
    $param[] = $aksiF;
}
if ($cari !== '') {
    $where[] = '(p.nama LIKE ? OR l.keterangan LIKE ? OR l.ip LIKE ?)';
    array_push($param, "%$cari%", "%$cari%", "%$cari%");
}
$w = implode(' AND ', $where);
$total = (int) val("SELECT COUNT(*) FROM core_log l LEFT JOIN core_pengguna p ON p.id = l.pengguna_id WHERE $w", $param);
[$offset, $batas, $hal, $jumlahHal] = paginasi($total, 40);
$daftar = rows("SELECT l.*, p.nama, p.username FROM core_log l LEFT JOIN core_pengguna p ON p.id = l.pengguna_id
                 WHERE $w ORDER BY l.id DESC LIMIT $batas OFFSET $offset", $param);
$jenisAksi = array_column(rows('SELECT DISTINCT aksi FROM core_log ORDER BY aksi'), 'aksi');
$warna = ['login' => 'label-hijau', 'logout' => '', 'login_gagal' => 'label-merah', 'akses_ditolak' => 'label-merah', 'buka_modul' => 'label-biru'];
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Log Aktivitas</div>
    <h1>Log Aktivitas</h1>
    <p>Jejak audit portal. Aktivitas rinci di dalam modul tetap tercatat pada log masing-masing modul.</p>
  </div>
</div>

<div class="bilah-alat">
  <form method="get">
    <input type="hidden" name="h" value="log">
    <select name="aksi" data-kirim-otomatis><option value="">Semua aksi</option>
      <?php foreach ($jenisAksi as $a): ?><option <?= $aksiF === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select>
    <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama, keterangan, IP…">
    <button class="tombol tombol-garis" type="submit"><?= ikon('cari', 15) ?> Cari</button>
  </form>
  <span class="lemah"><?= angka($total) ?> entri</span>
</div>

<div class="kotak tabel-wadah" style="padding:0">
  <table class="tabel">
    <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Keterangan</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($daftar as $l): ?>
      <tr>
        <td style="white-space:nowrap"><?= e(tgl_indo($l['waktu'], true)) ?></td>
        <td><?= $l['nama'] ? e($l['nama']) . '<br><span class="lemah">' . e($l['username']) . '</span>' : '<span class="lemah">—</span>' ?></td>
        <td><span class="label <?= $warna[$l['aksi']] ?? '' ?>"><?= e($l['aksi']) ?></span> <span class="lemah"><?= e($l['modul']) ?></span></td>
        <td><?= e($l['keterangan']) ?></td>
        <td class="lemah"><?= e($l['ip']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= tautan_halaman($hal, $jumlahHal, 'log', array_filter(['aksi' => $aksiF, 'cari' => $cari])) ?>

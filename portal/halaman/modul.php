<?php
/**
 * Registri Modul: daftar modul yang tampil di "Daftar Modul", statusnya, dan peta jalan pengembangan.
 */

if (adalah_post()) {
    csrf_cek();
    $mid = (int) post('id');
    $data = [
        'kode'      => strtolower(mb_substr(preg_replace('/[^a-z0-9]/i', '', post('kode')), 0, 30)),
        'nama'      => mb_substr(post('nama'), 0, 120),
        'singkatan' => mb_substr(post('singkatan'), 0, 40),
        'deskripsi' => mb_substr(post('deskripsi'), 0, 255),
        'kategori'  => array_key_exists(post('kategori'), KATEGORI_MODUL) ? post('kategori') : 'umum',
        'ikon'      => preg_replace('/[^a-z]/', '', post('ikon')) ?: 'modul',
        'warna'     => preg_match('/^#[0-9a-f]{6}$/i', post('warna')) ? post('warna') : '#102544',
        'path'      => preg_replace('/[^a-z0-9_-]/i', '', post('path')),
        'status'    => array_key_exists(post('status'), STATUS_MODUL) ? post('status') : 'pengembangan',
        'urut'      => (int) post('urut'),
        'unit_pengelola_id' => (int) post('unit_pengelola_id') ?: null,
    ];
    if ($data['kode'] === '' || $data['nama'] === '') {
        flash('galat', 'Kode dan nama modul wajib diisi.');
    } elseif ((int) val('SELECT COUNT(*) FROM core_modul WHERE kode = ? AND id <> ?', [$data['kode'], $mid]) > 0) {
        flash('galat', 'Kode modul sudah dipakai.');
    } elseif ($data['status'] === 'aktif' && ($data['path'] === '' || !is_file(UIS_ROOT . '/modul/' . $data['path'] . '/index.php'))) {
        flash('galat', 'Modul hanya bisa diaktifkan bila folder modul/' . ($data['path'] ?: '<path>') . '/index.php sudah ada.');
    } else {
        if ($mid) {
            update('core_modul', $data, 'id = ?', [$mid]);
        } else {
            $mid = insert('core_modul', $data);
        }
        catat('simpan_modul', 'modul', $mid, $data['kode']);
        flash('ok', 'Modul ' . $data['nama'] . ' disimpan.');
        redirect(url('modul'));
    }
    redirect(url('modul', ['id' => $mid ?: 'baru']));
}

$daftar = rows('SELECT m.*, u.nama AS pengelola,
                  (SELECT COUNT(*) FROM core_akses_modul a WHERE a.modul_id = m.id AND a.aktif = 1) AS pengguna
                 FROM core_modul m LEFT JOIN core_unit u ON u.id = m.unit_pengelola_id ORDER BY m.status = \'aktif\' DESC, m.urut');
$id = get('id');
$ikonTersedia = ['kinerja', 'anggaran', 'akademik', 'pegawai', 'keuangan', 'mutu', 'riset', 'pmb', 'modul', 'unit', 'pengguna', 'integrasi', 'log', 'pengumuman'];
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Registri Modul</div>
    <h1>Registri Modul</h1>
    <p>Setiap bidang / unit / lembaga menjadi modul. Kode modul juga menjadi awalan nama tabelnya di database terpadu.</p>
  </div>
  <a class="tombol" href="<?= e(url('modul', ['id' => 'baru'])) ?>"><?= ikon('tambah', 16) ?> Daftarkan Modul</a>
</div>

<?php if ($id !== ''):
    $m = $id === 'baru' ? ['id' => 0, 'kode' => '', 'nama' => '', 'singkatan' => '', 'deskripsi' => '', 'kategori' => 'umum', 'ikon' => 'modul',
                           'warna' => '#102544', 'path' => '', 'status' => 'pengembangan', 'urut' => 50, 'unit_pengelola_id' => null]
                        : row('SELECT * FROM core_modul WHERE id = ?', [(int) $id]);
    if (!$m) { redirect(url('modul')); }
    $unit = rows("SELECT id, nama FROM core_unit WHERE aktif = 1 AND jenis IN ('biro','lembaga','fakultas','bidang','upt','pimpinan') ORDER BY nama");
?>
  <section class="kotak" style="max-width:820px">
    <h2><?= $m['id'] ? 'Ubah Modul' : 'Daftarkan Modul Baru' ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
      <div class="kisi-form">
        <label class="medan"><span>Kode (awalan tabel, huruf kecil)</span><input type="text" name="kode" value="<?= e($m['kode']) ?>" required maxlength="30" <?= $m['id'] ? 'readonly' : '' ?>></label>
        <label class="medan"><span>Nama</span><input type="text" name="nama" value="<?= e($m['nama']) ?>" required maxlength="120"></label>
        <label class="medan"><span>Singkatan</span><input type="text" name="singkatan" value="<?= e($m['singkatan']) ?>" maxlength="40"></label>
        <label class="medan"><span>Kategori</span><select name="kategori"><?php foreach (KATEGORI_MODUL as $k => $v): ?><option value="<?= e($k) ?>" <?= $m['kategori'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="medan penuh"><span>Deskripsi</span><input type="text" name="deskripsi" value="<?= e($m['deskripsi']) ?>" maxlength="255"></label>
        <label class="medan"><span>Ikon</span><select name="ikon"><?php foreach ($ikonTersedia as $ik): ?><option <?= $m['ikon'] === $ik ? 'selected' : '' ?>><?= e($ik) ?></option><?php endforeach; ?></select></label>
        <label class="medan"><span>Warna</span><input type="text" name="warna" value="<?= e($m['warna']) ?>" maxlength="7" placeholder="#102544"></label>
        <label class="medan"><span>Folder (modul/&lt;folder&gt;)</span><input type="text" name="path" value="<?= e($m['path']) ?>" maxlength="120"></label>
        <label class="medan"><span>Status</span><select name="status"><?php foreach (STATUS_MODUL as $k => $v): ?><option value="<?= e($k) ?>" <?= $m['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="medan"><span>Unit pengelola</span><select name="unit_pengelola_id"><option value="">—</option><?php foreach ($unit as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $m['unit_pengelola_id'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['nama']) ?></option><?php endforeach; ?></select></label>
        <label class="medan"><span>Urutan tampil</span><input type="number" name="urut" value="<?= (int) $m['urut'] ?>"></label>
      </div>
      <div class="bilah-alat" style="margin:0">
        <button class="tombol" type="submit"><?= ikon('centang', 16) ?> Simpan</button>
        <a class="tombol tombol-garis" href="<?= e(url('modul')) ?>">Batal</a>
      </div>
    </form>
  </section>
<?php else: ?>
  <div class="kotak tabel-wadah" style="padding:0">
    <table class="tabel">
      <thead><tr><th></th><th>Modul</th><th>Kode / tabel</th><th>Kategori</th><th>Pengelola</th><th class="angka">Pengguna</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($daftar as $m): ?>
        <tr>
          <td style="width:44px"><?= ikon_modul($m['ikon'], $m['warna'], 34) ?></td>
          <td><b><?= e($m['nama']) ?></b><br><span class="lemah"><?= e($m['deskripsi']) ?></span></td>
          <td><code><?= e($m['kode']) ?>_*</code><?= $m['path'] ? '<br><span class="lemah">modul/' . e($m['path']) . '</span>' : '' ?></td>
          <td><?= e(KATEGORI_MODUL[$m['kategori']] ?? $m['kategori']) ?></td>
          <td><?= e($m['pengelola'] ?: '-') ?></td>
          <td class="angka"><?= angka($m['pengguna']) ?></td>
          <td><span class="label <?= $m['status'] === 'aktif' ? 'label-hijau' : ($m['status'] === 'pengembangan' ? 'label-emas' : '') ?>"><?= e(STATUS_MODUL[$m['status']]) ?></span></td>
          <td class="aksi"><a class="tombol tombol-garis tombol-kecil" href="<?= e(url('modul', ['id' => $m['id']])) ?>"><?= ikon('ubah', 14) ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="lemah">Panduan menambah modul baru: lihat <code>docs/PANDUAN-MODUL-BARU.md</code>.</p>
<?php endif; ?>

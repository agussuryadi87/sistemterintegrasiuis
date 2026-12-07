<?php
/** Pengumuman portal (tampil di panel kanan Daftar Modul). */

if (adalah_post()) {
    csrf_cek();
    if (post('aksi') === 'hapus') {
        q('DELETE FROM core_pengumuman WHERE id = ?', [(int) post('id')]);
        flash('ok', 'Pengumuman dihapus.');
    } else {
        $data = [
            'judul'   => mb_substr(post('judul'), 0, 200),
            'isi'     => mb_substr(post('isi'), 0, 3000),
            'tingkat' => in_array(post('tingkat'), ['info', 'penting', 'darurat'], true) ? post('tingkat') : 'info',
            'mulai'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', post('mulai')) ? post('mulai') : null,
            'selesai' => preg_match('/^\d{4}-\d{2}-\d{2}$/', post('selesai')) ? post('selesai') : null,
            'aktif'   => post('aktif') === '1' ? 1 : 0,
        ];
        if ($data['judul'] === '' || $data['isi'] === '') {
            flash('galat', 'Judul dan isi wajib diisi.');
        } elseif ((int) post('id')) {
            update('core_pengumuman', $data, 'id = ?', [(int) post('id')]);
            flash('ok', 'Pengumuman diperbarui.');
        } else {
            insert('core_pengumuman', $data + ['dibuat_oleh' => pid()]);
            flash('ok', 'Pengumuman diterbitkan.');
        }
    }
    redirect(url('pengumuman'));
}

$ubah = get('id') ? row('SELECT * FROM core_pengumuman WHERE id = ?', [(int) get('id')]) : null;
$u = $ubah ?: ['id' => 0, 'judul' => '', 'isi' => '', 'tingkat' => 'info', 'mulai' => date('Y-m-d'), 'selesai' => '', 'aktif' => 1];
$daftar = rows('SELECT pg.*, p.nama AS pembuat FROM core_pengumuman pg LEFT JOIN core_pengguna p ON p.id = pg.dibuat_oleh ORDER BY pg.dibuat DESC');
$label = ['info' => 'label-biru', 'penting' => 'label-emas', 'darurat' => 'label-merah'];
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Pengumuman</div>
    <h1>Pengumuman Portal</h1>
    <p>Disampaikan kepada seluruh pengguna pada halaman Daftar Modul.</p>
  </div>
</div>

<div class="dua-kolom-lebar">
  <section class="kotak tabel-wadah">
    <table class="tabel">
      <thead><tr><th>Judul</th><th>Berlaku</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($daftar as $d): ?>
        <tr>
          <td><b><?= e($d['judul']) ?></b> <span class="label <?= $label[$d['tingkat']] ?>"><?= e($d['tingkat']) ?></span><br>
            <span class="lemah"><?= e(mb_strimwidth($d['isi'], 0, 120, '…')) ?></span></td>
          <td class="lemah"><?= e(tgl_indo($d['mulai'])) ?> – <?= e($d['selesai'] ? tgl_indo($d['selesai']) : 'seterusnya') ?></td>
          <td><?= (int) $d['aktif'] ? '<span class="label label-hijau">Tampil</span>' : '<span class="label">Disembunyikan</span>' ?></td>
          <td class="aksi">
            <a class="tombol tombol-garis tombol-kecil" href="<?= e(url('pengumuman', ['id' => $d['id']])) ?>"><?= ikon('ubah', 13) ?></a>
            <form method="post" style="display:inline" data-konfirmasi="Hapus pengumuman ini?"><?= csrf_field() ?>
              <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
              <button class="tombol tombol-garis tombol-kecil" type="submit"><?= ikon('hapus', 13) ?></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$daftar): ?><tr><td colspan="4" class="lemah">Belum ada pengumuman.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </section>

  <section class="kotak">
    <h2><?= $u['id'] ? 'Ubah Pengumuman' : 'Pengumuman Baru' ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
      <label class="medan"><span>Judul</span><input type="text" name="judul" value="<?= e($u['judul']) ?>" required maxlength="200"></label>
      <label class="medan"><span>Isi</span><textarea name="isi" required maxlength="3000"><?= e($u['isi']) ?></textarea></label>
      <div class="kisi-form">
        <label class="medan"><span>Tingkat</span><select name="tingkat"><?php foreach (['info' => 'Info', 'penting' => 'Penting', 'darurat' => 'Darurat'] as $k => $v): ?><option value="<?= $k ?>" <?= $u['tingkat'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
        <label class="medan"><span>&nbsp;</span><label class="cek" style="margin:8px 0 0"><input type="checkbox" name="aktif" value="1" <?= (int) $u['aktif'] ? 'checked' : '' ?>> Tampilkan</label></label>
        <label class="medan"><span>Mulai</span><input type="date" name="mulai" value="<?= e($u['mulai']) ?>"></label>
        <label class="medan"><span>Selesai (opsional)</span><input type="date" name="selesai" value="<?= e($u['selesai']) ?>"></label>
      </div>
      <button class="tombol" type="submit"><?= ikon('centang', 16) ?> <?= $u['id'] ? 'Simpan' : 'Terbitkan' ?></button>
      <?php if ($u['id']): ?><a class="tombol tombol-garis" href="<?= e(url('pengumuman')) ?>">Batal</a><?php endif; ?>
    </form>
  </section>
</div>

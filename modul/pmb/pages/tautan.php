<?php
/** Link & QR formulir biodata siswa (per sekolah/instansi, atau umum). */
$periode = periode_pilih();

if (adalah_post()) {
    wajib_ubah('promosi');
    $op = post('op');
    $tid = (int) post('id');
    if ($op === 'buat') {
        $mitra = row('SELECT * FROM pmb_mitra WHERE id = ?', [(int) post('mitra_id')]);
        $nama = mb_substr(post('nama'), 0, 190) ?: ($mitra['nama'] ?? '');
        if ($nama === '') {
            flash('galat', 'Isi nama link atau pilih sekolah/instansi.');
            ke('tautan');
        }
        $id = tautan_buat($nama, $mitra ? (int) $mitra['id'] : null, null, (int) $periode['id'], tanggal_sah(post('berlaku_sampai')) ? post('berlaku_sampai') : null);
        pmb_catat('buat_tautan', 'tautan', $id, $nama);
        flash('ok', 'Link biodata dibuat.');
        ke('tautan', ['baru' => $id]);
    }
    if ($op === 'aktif') {
        q('UPDATE pmb_tautan SET aktif = 1 - aktif WHERE id = ?', [$tid]);
        flash('ok', 'Status link diubah.');
    } elseif ($op === 'masa') {
        update('pmb_tautan', ['berlaku_sampai' => tanggal_sah(post('berlaku_sampai')) ? post('berlaku_sampai') : null, 'nama' => mb_substr(post('nama'), 0, 190)], 'id = ?', [$tid]);
        flash('ok', 'Link diperbarui.');
    } elseif ($op === 'hapus') {
        if (val('SELECT 1 FROM pmb_peminat WHERE tautan_id = ? LIMIT 1', [$tid])) {
            flash('warn', 'Link ini sudah dipakai mengisi biodata; nonaktifkan saja agar riwayatnya tetap ada.');
        } else {
            q('DELETE FROM pmb_tautan WHERE id = ?', [$tid]);
            flash('ok', 'Link dihapus.');
        }
    }
    ke('tautan');
}

if (get('aksi') === 'poster') {
    $t = row('SELECT t.*, m.nama AS mitra FROM pmb_tautan t LEFT JOIN pmb_mitra m ON m.id = t.mitra_id WHERE t.id = ?', [(int) get('id')]);
    if (!$t) {
        ke('tautan');
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $url = pmb_url_publik('biodata', ['k' => $t['kode']]);
    $isi = '<section class="publik-kartu pmb-poster"><h1>Daftar Minat Kuliah di UIS</h1>'
        . '<p class="sub">Pindai kode QR ini dengan HP, lalu isi nama, nomor WhatsApp, email, dan jurusanmu.</p>'
        . '<div class="pmb-qr-besar">' . qr_svg($url) . '</div>'
        . '<p class="pmb-poster-nama">' . e($t['mitra'] ?: $t['nama']) . '</p>'
        . '<p class="kecil">Atau buka: <b>' . e($url) . '</b></p>'
        . '<button type="button" class="btn btn-utama no-cetak" data-cetak>' . pmb_ikon('cetak', 15) . ' Cetak poster</button></section>';
    pmb_halaman_publik('Poster QR · ' . $t['nama'], $isi, 'pmb.js');
    exit;
}

$boleh = boleh_ubah('promosi');
$daftar = rows('SELECT t.*, m.nama AS mitra, s.nomor, (SELECT COUNT(*) FROM pmb_peminat p WHERE p.tautan_id = t.id) AS jml,
        (SELECT COUNT(*) FROM pmb_peminat p WHERE p.tautan_id = t.id AND p.status = \'mendaftar\') AS mendaftar
      FROM pmb_tautan t LEFT JOIN pmb_mitra m ON m.id = t.mitra_id LEFT JOIN pmb_surat s ON s.id = t.surat_id
     WHERE t.periode_id = ? OR t.periode_id IS NULL ORDER BY t.id DESC', [$periode['id']]);
$mitra = rows('SELECT id, nama, jenis FROM pmb_mitra WHERE aktif = 1 ORDER BY jenis, nama');
$baru = (int) get('baru');
$lokal = preg_match('~//(localhost|127\.0\.0\.1)~', pmb_url_publik('biodata', ['k' => 'x']));
if ($boleh) {
    $aksiKepala = '<button class="btn btn-utama" type="button" data-buka="tiraiTautan" data-reset>' . pmb_ikon('tambah', 15) . ' Buat link</button>';
}
$aksiKepala .= '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'biodata'])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor biodata (Excel)</a>';
?>
<?php if ($lokal): ?><div class="notif notif-warn no-cetak"><?= pmb_ikon('seru', 17) ?><div>Link masih beralamat <b>localhost</b> sehingga belum bisa dibuka dari HP siswa. Buka sistem lewat alamat IP/domain, atau isi <b>Alamat publik</b> di Pengaturan → Referensi PMB.</div></div><?php endif; ?>
<div class="grid-stat">
  <div class="stat"><span class="ik"><?= pmb_ikon('qr', 22) ?></span><div><div class="label">Link aktif</div><div class="nilai"><?= count(array_filter($daftar, static fn ($t) => $t['aktif'])) ?></div></div></div>
  <div class="stat biru"><span class="ik"><?= pmb_ikon('grup', 22) ?></span><div><div class="label">Biodata masuk</div><div class="nilai"><?= angka(array_sum(array_column($daftar, 'jml'))) ?></div></div></div>
  <div class="stat toska"><span class="ik"><?= pmb_ikon('centang', 22) ?></span><div><div class="label">Jadi pendaftar</div><div class="nilai"><?= angka(array_sum(array_column($daftar, 'mendaftar'))) ?></div></div></div>
</div>
<div class="kartu">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('qr', 18) ?> Link biodata siswa</h2><p class="ket">PMB <?= e($periode['nama']) ?> · isian langsung masuk ke Data Peminat</p></div></div>
  <?php if (!$daftar): ?><?= sel_kosong('Belum ada link', 'Link dibuat otomatis saat membuat surat, atau klik "Buat link".') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th>Nama / sekolah</th><th>Link</th><th class="tengah">Dibuka</th><th class="tengah">Isian</th><th class="tengah">Mendaftar</th><th>Status</th><th class="kolom-aksi no-cetak">Aksi</th></tr></thead>
    <tbody><?php foreach ($daftar as $t): $u = pmb_url_publik('biodata', ['k' => $t['kode']]); $kedaluwarsa = $t['berlaku_sampai'] && $t['berlaku_sampai'] < date('Y-m-d'); ?>
    <tr<?= $baru === (int) $t['id'] ? ' class="pmb-baris-baru"' : '' ?>>
      <td><b><?= e($t['nama']) ?></b><span class="sub"><?= e(trim(($t['mitra'] && $t['mitra'] !== $t['nama'] ? $t['mitra'] : '') . ($t['nomor'] ? ' · surat ' . $t['nomor'] : ''), ' ·')) ?></span></td>
      <td><div class="pmb-link kecil"><input type="text" readonly id="l<?= (int) $t['id'] ?>" value="<?= e($u) ?>" aria-label="Link biodata"><button type="button" class="btn btn-garis btn-ikon" data-salin="#l<?= (int) $t['id'] ?>" title="Salin"><?= pmb_ikon('salin', 14) ?></button></div></td>
      <td class="tengah"><?= (int) $t['dibuka'] ?></td><td class="tengah"><a href="<?= e(pmb_url('peminat', ['tautan' => $t['id']])) ?>"><b><?= (int) $t['jml'] ?></b></a></td><td class="tengah"><?= (int) $t['mendaftar'] ?: '-' ?></td>
      <td><?= !$t['aktif'] ? lencana('Nonaktif', 'abu') : ($kedaluwarsa ? lencana('Berakhir', 'merah') : lencana('Aktif', 'hijau')) ?><?= $t['berlaku_sampai'] ? '<span class="sub">s.d. ' . e(tanggal_pendek($t['berlaku_sampai'])) . '</span>' : '' ?></td>
      <td class="no-cetak"><div class="aksi-baris">
        <a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('tautan', ['aksi' => 'poster', 'id' => $t['id']])) ?>" target="_blank" rel="noopener" title="Poster QR"><?= pmb_ikon('qr', 15) ?></a>
        <a class="btn btn-hantu btn-ikon" href="<?= e(wa_tautan('', 'Isi biodata minat kuliah di Universitas Ibnu Sina: ' . $u)) ?>" target="_blank" rel="noopener" title="Bagikan lewat WhatsApp"><?= pmb_ikon('kirim', 15) ?></a>
        <?php if ($boleh): ?><button class="btn btn-hantu btn-ikon" type="button" title="Ubah" data-buka="tiraiUbahTautan" data-isi='<?= e(json_encode(['id' => $t['id'], 'nama' => $t['nama'], 'berlaku_sampai' => $t['berlaku_sampai']])) ?>'><?= pmb_ikon('ubah', 15) ?></button>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="aktif"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-hantu btn-ikon" type="submit" title="<?= $t['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?>"><?= pmb_ikon($t['aktif'] ? 'jeda' : 'putar', 15) ?></button></form>
        <?php if (!$t['jml']): ?><form method="post" data-konfirmasi="Hapus link ini?"><?= csrf_field() ?><input type="hidden" name="op" value="hapus"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-hantu btn-ikon" type="submit" title="Hapus"><?= pmb_ikon('hapus', 15) ?></button></form><?php endif; ?><?php endif; ?>
      </div></td></tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div>
<?php if ($boleh): ?>
<div class="tirai" id="tiraiTautan" hidden><div class="modal"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="buat">
  <div class="modal-kepala"><h2>Buat link biodata</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi">
    <div class="form-baris"><label class="fl">Sekolah / instansi (opsional)</label><select name="mitra_id"><option value="">— Link umum (pameran, media sosial) —</option><?php foreach ($mitra as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['nama']) ?></option><?php endforeach; ?></select></div>
    <div class="form-baris"><label class="fl">Nama link</label><input type="text" name="nama" maxlength="190" placeholder="Mis. Expo Kampus Batam 2027"></div>
    <div class="form-baris mb0"><label class="fl">Berlaku sampai (opsional)</label><input type="date" name="berlaku_sampai"></div>
  </div>
  <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama">Buat link</button></div>
</form></div></div>
<div class="tirai" id="tiraiUbahTautan" hidden><div class="modal"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="masa"><input type="hidden" name="id" value="">
  <div class="modal-kepala"><h2>Ubah link</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi"><div class="form-baris"><label class="fl">Nama link</label><input type="text" name="nama" maxlength="190" required></div>
    <div class="form-baris mb0"><label class="fl">Berlaku sampai</label><input type="date" name="berlaku_sampai"></div></div>
  <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama">Simpan</button></div>
</form></div></div>
<?php endif;

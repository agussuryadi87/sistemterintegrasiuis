<?php
/** Data sekolah, instansi pemerintah, dan industri sasaran promosi. */
$aksi = get('aksi');
$id = (int) get('id');
$periode = periode_pilih();

if (adalah_post()) {
    wajib_ubah('promosi');
    $op = post('op');
    $mid = (int) post('id');
    if ($op === 'simpan') {
        $data = [
            'jenis' => isset(JENIS_MITRA[post('jenis')]) ? post('jenis') : 'sekolah', 'nama' => mb_substr(post('nama'), 0, 190),
            'kategori' => mb_substr(post('kategori'), 0, 40), 'sebutan' => mb_substr(post('sebutan'), 0, 120), 'nama_pimpinan' => mb_substr(post('nama_pimpinan'), 0, 150),
            'alamat' => mb_substr(post('alamat'), 0, 300), 'kecamatan' => mb_substr(post('kecamatan'), 0, 80), 'kota' => mb_substr(post('kota'), 0, 80),
            'kontak_nama' => mb_substr(post('kontak_nama'), 0, 120), 'kontak_hp' => norm_hp(post('kontak_hp')), 'kontak_email' => mb_substr(post('kontak_email'), 0, 150),
            'catatan' => mb_substr(post('catatan'), 0, 500), 'aktif' => post('aktif') === '1' ? 1 : 0,
        ];
        if ($data['nama'] === '') {
            flash('galat', 'Nama wajib diisi.');
            ke('mitra');
        }
        if ($mid) {
            update('pmb_mitra', $data, 'id = ?', [$mid]);
            flash('ok', 'Data diperbarui.');
        } else {
            if (val('SELECT 1 FROM pmb_mitra WHERE jenis = ? AND nama = ? AND kota = ?', [$data['jenis'], $data['nama'], $data['kota']])) {
                flash('warn', 'Data dengan nama dan kota yang sama sudah ada.');
                ke('mitra', ['cari' => $data['nama']]);
            }
            $mid = insert('pmb_mitra', $data + ['dibuat_oleh' => pid()]);
            flash('ok', $data['nama'] . ' ditambahkan.');
        }
        pmb_catat('simpan_mitra', 'mitra', $mid, $data['nama']);
        ke('mitra', ['aksi' => 'lihat', 'id' => $mid]);
    }
    if ($op === 'hapus') {
        if (val('SELECT 1 FROM pmb_surat WHERE mitra_id = ? LIMIT 1', [$mid]) || val('SELECT 1 FROM pmb_peminat WHERE mitra_id = ? LIMIT 1', [$mid])) {
            update('pmb_mitra', ['aktif' => 0], 'id = ?', [$mid]);
            flash('info', 'Data sudah punya surat atau peminat, sehingga hanya dinonaktifkan.');
        } else {
            q('DELETE FROM pmb_mitra WHERE id = ?', [$mid]);
            flash('ok', 'Data dihapus.');
        }
        pmb_catat('hapus_mitra', 'mitra', $mid);
        ke('mitra');
    }
    ke('mitra');
}

$boleh = boleh_ubah('promosi');
$isiModal = static fn (array $m): string => e(json_encode(array_intersect_key($m, array_flip(['id', 'jenis', 'nama', 'kategori', 'sebutan', 'nama_pimpinan', 'alamat', 'kecamatan', 'kota', 'kontak_nama', 'kontak_hp', 'kontak_email', 'catatan', 'aktif']))));
$modal = static function (): void { ?>
<div class="tirai" id="tiraiMitra" hidden><div class="modal lebar"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="">
  <div class="modal-kepala"><h2>Data sekolah / instansi</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi"><div class="form-grid">
    <div class="form-baris"><label class="fl">Jenis</label><select name="jenis"><?= opsi(JENIS_MITRA, 'sekolah') ?></select></div>
    <div class="form-baris"><label class="fl">Kategori</label><input type="text" name="kategori" maxlength="40" list="daftarKategori" placeholder="SMA / SMK / MA / Dinas / PT"></div>
    <datalist id="daftarKategori"><option value="SMA"><option value="SMK"><option value="MA"><option value="PKBM"><option value="Dinas"><option value="Badan"><option value="BUMN"><option value="PT"></datalist>
    <div class="form-baris penuh"><label class="fl">Nama <span class="wajib">*</span></label><input type="text" name="nama" maxlength="190" required></div>
    <div class="form-baris penuh"><label class="fl">Alamat</label><input type="text" name="alamat" maxlength="300"></div>
    <div class="form-baris"><label class="fl">Kecamatan</label><input type="text" name="kecamatan" maxlength="80"></div>
    <div class="form-baris"><label class="fl">Kota / Kabupaten</label><input type="text" name="kota" maxlength="80"></div>
    <div class="form-baris"><label class="fl">Sebutan pimpinan (untuk surat)</label><input type="text" name="sebutan" maxlength="120" placeholder="Kosong = sesuai templat"></div>
    <div class="form-baris"><label class="fl">Nama pimpinan</label><input type="text" name="nama_pimpinan" maxlength="150"></div>
    <div class="form-baris"><label class="fl">Narahubung (guru BK / HRD)</label><input type="text" name="kontak_nama" maxlength="120"></div>
    <div class="form-baris"><label class="fl">HP / WhatsApp narahubung</label><input type="tel" name="kontak_hp" maxlength="20"></div>
    <div class="form-baris"><label class="fl">Email narahubung</label><input type="email" name="kontak_email" maxlength="150"></div>
    <div class="form-baris"><label class="fl">&nbsp;</label><label class="cek"><input type="checkbox" name="aktif" value="1" checked> <span>Masih menjadi sasaran promosi</span></label></div>
    <div class="form-baris penuh"><label class="fl">Catatan</label><textarea name="catatan" rows="2" maxlength="500"></textarea></div>
  </div></div>
  <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
</form></div></div>
<?php };
$tombolBaru = '<button class="btn btn-utama" type="button" data-buka="tiraiMitra" data-reset data-judul="Tambah sekolah / instansi" data-isi=\'' . e(json_encode(['id' => '', 'aktif' => 1])) . '\'>' . pmb_ikon('tambah', 15) . ' Tambah</button>';

if ($aksi === 'lihat') {
    $m = row('SELECT * FROM pmb_mitra WHERE id = ?', [$id]);
    if (!$m) {
        ke('mitra');
    }
    $subjudul = $m['nama'];
    $surat = rows('SELECT * FROM pmb_surat WHERE mitra_id = ? ORDER BY tanggal DESC, id DESC', [$id]);
    $tautan = rows('SELECT t.*, (SELECT COUNT(*) FROM pmb_peminat p WHERE p.tautan_id = t.id) AS jml FROM pmb_tautan t WHERE t.mitra_id = ? ORDER BY t.id DESC', [$id]);
    $peminat = row("SELECT COUNT(*) AS total, SUM(status = 'mendaftar') AS daftar FROM pmb_peminat WHERE mitra_id = ?", [$id]);
    $pendaftar = (int) val('SELECT COUNT(*) FROM pmb_pendaftar WHERE periode_id = ? AND (asal_sekolah = ? OR peminat_id IN (SELECT id FROM pmb_peminat WHERE mitra_id = ?))', [$periode['id'], $m['nama'], $id]);
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('mitra')) . '">' . pmb_ikon('kiri', 15) . ' Daftar</a>';
    if ($boleh) {
        $aksiKepala .= '<a class="btn btn-utama" href="' . e(pmb_url('surat', ['aksi' => 'buat', 'mitra' => $id])) . '">' . pmb_ikon('surat', 15) . ' Buat surat</a>'
            . '<button class="btn btn-garis" type="button" data-buka="tiraiMitra" data-reset data-judul="Ubah data" data-isi=\'' . $isiModal($m) . '\'>' . pmb_ikon('ubah', 15) . ' Ubah</button>';
    }
    ?>
    <div class="grid-stat">
      <div class="stat"><span class="ik"><?= pmb_ikon('surat', 22) ?></span><div><div class="label">Surat</div><div class="nilai"><?= count($surat) ?></div></div></div>
      <div class="stat biru"><span class="ik"><?= pmb_ikon('target', 22) ?></span><div><div class="label">Peminat</div><div class="nilai"><?= angka($peminat['total'] ?? 0) ?></div><div class="ket"><?= angka($peminat['daftar'] ?? 0) ?> sudah mendaftar</div></div></div>
      <div class="stat toska"><span class="ik"><?= pmb_ikon('grup', 22) ?></span><div><div class="label">Pendaftar periode ini</div><div class="nilai"><?= angka($pendaftar) ?></div></div></div>
    </div>
    <div class="pmb-dua">
      <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('gedung', 18) ?> <?= e($m['nama']) ?></h2><p class="ket"><?= e($m['kategori']) ?></p></div><div><?= lencana_dari(JENIS_MITRA, $m['jenis']) ?> <?= $m['aktif'] ? '' : lencana('Nonaktif', 'abu') ?></div></div>
        <div class="kartu-isi"><dl class="rinci">
          <dt>Alamat</dt><dd><?= e(trim(implode(', ', array_filter([$m['alamat'], $m['kecamatan'], $m['kota']]))) ?: '-') ?></dd>
          <dt>Pimpinan</dt><dd><?= e(trim(($m['sebutan'] ?: JENIS_MITRA[$m['jenis']]['sebutan']) . ' ' . $m['nama_pimpinan'])) ?></dd>
          <dt>Narahubung</dt><dd><?= e($m['kontak_nama'] ?: '-') ?><?php if ($m['kontak_hp']): ?><br><a href="<?= e(wa_tautan($m['kontak_hp'])) ?>" target="_blank" rel="noopener"><?= pmb_ikon('pesan', 13) ?> <?= e(tampil_hp($m['kontak_hp'])) ?></a><?php endif; ?><?= $m['kontak_email'] ? '<br>' . e($m['kontak_email']) : '' ?></dd>
          <dt>Catatan</dt><dd><?= e($m['catatan'] ?: '-') ?></dd>
        </dl>
        <?php if ($boleh): ?><form method="post" data-konfirmasi="Hapus data ini?" class="no-cetak"><?= csrf_field() ?><input type="hidden" name="op" value="hapus"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-garis btn-kecil" type="submit"><?= pmb_ikon('hapus', 14) ?> Hapus</button></form><?php endif; ?>
        </div></div>
      <div>
        <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('surat', 18) ?> Riwayat surat</h2></div>
          <?php if (!$surat): ?><?= sel_kosong('Belum ada surat') ?><?php else: ?><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Nomor</th><th>Tanggal</th><th>Status</th><th></th></tr></thead><tbody>
          <?php foreach ($surat as $s): ?><tr><td><a href="<?= e(pmb_url('surat', ['aksi' => 'lihat', 'id' => $s['id']])) ?>"><?= e($s['nomor']) ?></a></td><td><?= e(tanggal_pendek($s['tanggal'])) ?></td><td><?= lencana_dari(STATUS_SURAT, $s['status']) ?></td>
            <td><a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('surat', ['aksi' => 'pdf', 'id' => $s['id']])) ?>" title="Unduh"><?= pmb_ikon('unduh', 14) ?></a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
        <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('qr', 18) ?> Link biodata</h2></div>
          <?php if (!$tautan): ?><?= sel_kosong('Belum ada link') ?><?php else: ?><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Link</th><th class="tengah">Isian</th><th></th></tr></thead><tbody>
          <?php foreach ($tautan as $t): ?><tr><td><?= e($t['nama']) ?><span class="sub"><?= e(tanggal_pendek($t['dibuat'])) ?><?= $t['aktif'] ? '' : ' · nonaktif' ?></span></td><td class="tengah"><a href="<?= e(pmb_url('peminat', ['tautan' => $t['id']])) ?>"><?= (int) $t['jml'] ?></a></td>
            <td><a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('tautan', ['aksi' => 'poster', 'id' => $t['id']])) ?>" target="_blank" rel="noopener" title="Poster QR"><?= pmb_ikon('qr', 14) ?></a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
      </div>
    </div>
    <?php
    if ($boleh) {
        $modal();
    }
    return;
}

$fJenis = isset(JENIS_MITRA[get('jenis')]) ? get('jenis') : '';
$kota = get('kota');
$cari = get('cari');
$syarat = ['1=1'];
$par = [];
if ($fJenis) {
    $syarat[] = 'm.jenis = ?';
    $par[] = $fJenis;
}
if ($kota !== '') {
    $syarat[] = 'm.kota = ?';
    $par[] = $kota;
}
if ($cari !== '') {
    $syarat[] = '(m.nama LIKE ? OR m.alamat LIKE ? OR m.kontak_nama LIKE ?)';
    array_push($par, "%$cari%", "%$cari%", "%$cari%");
}
$where = implode(' AND ', $syarat);
$total = (int) val("SELECT COUNT(*) FROM pmb_mitra m WHERE $where", $par);
[$off, $per, $hal, $jh] = pmb_paginasi($total, 50);
$daftar = rows("SELECT m.*, (SELECT COUNT(*) FROM pmb_surat s WHERE s.mitra_id = m.id AND s.periode_id = ? AND s.status <> 'batal') AS surat,
        (SELECT COUNT(*) FROM pmb_peminat p WHERE p.mitra_id = m.id) AS peminat,
        (SELECT COUNT(*) FROM pmb_peminat p WHERE p.mitra_id = m.id AND p.status = 'mendaftar') AS mendaftar
      FROM pmb_mitra m WHERE $where ORDER BY m.aktif DESC, m.jenis, m.kota, m.nama LIMIT $per OFFSET $off", array_merge([$periode['id']], $par));
$kotaAda = array_column(rows("SELECT DISTINCT kota FROM pmb_mitra WHERE kota <> '' ORDER BY kota"), 'kota');
$rekap = array_column(rows('SELECT jenis, COUNT(*) AS n FROM pmb_mitra WHERE aktif = 1 GROUP BY jenis'), 'n', 'jenis');
$aksiKepala = ($boleh ? $tombolBaru . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['jenis' => 'mitra'])) . '">' . pmb_ikon('impor', 15) . ' Impor Excel</a>' : '')
    . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'mitra', 'jenis' => $fJenis])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor Excel</a>';
?>
<div class="grid-stat">
  <?php foreach (JENIS_MITRA as $k => $d): ?><a class="stat <?= $k === 'sekolah' ? '' : ($k === 'pemerintah' ? 'toska' : 'emas') ?> pmb-stat-taut" href="<?= e(pmb_url('mitra', ['jenis' => $k])) ?>"><span class="ik"><?= pmb_ikon('gedung', 22) ?></span><div><div class="label"><?= e($d['label']) ?></div><div class="nilai"><?= angka($rekap[$k] ?? 0) ?></div></div></a><?php endforeach; ?>
</div>
<form method="get" class="saring">
  <input type="hidden" name="h" value="mitra">
  <div class="form-baris" style="flex:1"><label class="fl">Cari</label><input type="search" name="cari" value="<?= e($cari) ?>" placeholder="Nama, alamat, atau narahubung"></div>
  <div class="form-baris"><label class="fl">Jenis</label><select name="jenis" data-auto-kirim><?= opsi(JENIS_MITRA, $fJenis, 'Semua jenis') ?></select></div>
  <div class="form-baris"><label class="fl">Kota</label><select name="kota" data-auto-kirim><?= opsi(array_combine($kotaAda, $kotaAda), $kota, 'Semua kota') ?></select></div>
  <button class="btn btn-garis" type="submit"><?= pmb_ikon('cari', 15) ?> Cari</button>
</form>
<div class="kartu">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('gedung', 18) ?> Sekolah, pemerintah &amp; industri</h2><p class="ket">Sasaran sosialisasi PMB</p></div></div>
  <?php if (!$daftar): ?><?= sel_kosong('Belum ada data', 'Tambah satu per satu atau impor dari Excel.') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th>Nama</th><th>Jenis</th><th>Alamat</th><th>Narahubung</th><th class="tengah">Surat</th><th class="tengah">Peminat</th><th class="tengah">Mendaftar</th><th class="kolom-aksi no-cetak">Aksi</th></tr></thead>
    <tbody><?php foreach ($daftar as $m): ?><tr<?= $m['aktif'] ? '' : ' class="pmb-pudar"' ?>>
      <td><a href="<?= e(pmb_url('mitra', ['aksi' => 'lihat', 'id' => $m['id']])) ?>"><b><?= e($m['nama']) ?></b></a><span class="sub"><?= e($m['kategori']) ?></span></td>
      <td><?= lencana_dari(JENIS_MITRA, $m['jenis']) ?></td><td><?= e($m['alamat'] ?: '-') ?><span class="sub"><?= e($m['kota']) ?></span></td>
      <td><?= e($m['kontak_nama'] ?: '-') ?><span class="sub"><?= e($m['kontak_hp'] ? tampil_hp($m['kontak_hp']) : '') ?></span></td>
      <td class="tengah"><?= (int) $m['surat'] ?: '-' ?></td><td class="tengah"><?= (int) $m['peminat'] ?: '-' ?></td><td class="tengah"><?= (int) $m['mendaftar'] ?: '-' ?></td>
      <td class="no-cetak"><div class="aksi-baris">
        <?php if ($boleh): ?><a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('surat', ['aksi' => 'buat', 'mitra' => $m['id']])) ?>" title="Buat surat"><?= pmb_ikon('surat', 15) ?></a>
        <button class="btn btn-hantu btn-ikon" type="button" title="Ubah" data-buka="tiraiMitra" data-reset data-judul="Ubah data" data-isi='<?= $isiModal($m) ?>'><?= pmb_ikon('ubah', 15) ?></button><?php endif; ?>
        <a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('mitra', ['aksi' => 'lihat', 'id' => $m['id']])) ?>" title="Buka"><?= pmb_ikon('mata', 15) ?></a>
      </div></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?= nav_halaman($hal, $jh, $total) ?>
  <?php endif; ?>
</div>
<?php
if ($boleh) {
    $modal();
}

<?php
/** Seksi Tes: jadwal tes tulis, wawancara, dan kesehatan beserta pesertanya. */
$periode = periode_pilih();
$id = (int) get('id');

if (adalah_post()) {
    wajib_ubah('tes');
    $op = post('op');
    $jid = (int) post('id');
    if ($op === 'simpan') {
        $data = ['jenis' => isset(JENIS_TES[post('jenis')]) ? post('jenis') : 'tulis', 'nama' => mb_substr(post('nama'), 0, 150),
            'tanggal' => post('tanggal'), 'jam_mulai' => preg_match('/^\d{2}:\d{2}$/', post('jam_mulai')) ? post('jam_mulai') : null,
            'jam_selesai' => preg_match('/^\d{2}:\d{2}$/', post('jam_selesai')) ? post('jam_selesai') : null, 'lokasi' => mb_substr(post('lokasi'), 0, 190),
            'penguji' => mb_substr(post('penguji'), 0, 190), 'kuota' => max(0, (int) post('kuota')), 'catatan' => mb_substr(post('catatan'), 0, 500)];
        if ($data['nama'] === '' || !tanggal_sah($data['tanggal'])) {
            flash('galat', 'Nama dan tanggal jadwal wajib diisi.');
            ke('jadwal');
        }
        if ($jid) {
            update('pmb_jadwal', $data, 'id = ?', [$jid]);
        } else {
            $jid = insert('pmb_jadwal', $data + ['periode_id' => $periode['id']]);
        }
        pmb_catat('simpan_jadwal', 'jadwal', $jid, $data['nama']);
        flash('ok', 'Jadwal disimpan.');
        ke('jadwal', ['id' => $jid]);
    }
    $j = row('SELECT * FROM pmb_jadwal WHERE id = ?', [$jid]);
    if (!$j) {
        ke('jadwal');
    }
    if ($op === 'hapus') {
        q('DELETE FROM pmb_jadwal WHERE id = ?', [$jid]);
        flash('ok', 'Jadwal dihapus. Nilai yang sudah diisi tetap tersimpan.');
        ke('jadwal');
    }
    if ($op === 'tambah') {
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['id_pilih'] ?? []))));
        if (post('semua') === '1') {
            $f = ['prodi' => (int) post('prodi') ?: '', 'gelombang' => post('gelombang')];
            [$w, $v] = saring_pendaftar($f, (int) $j['periode_id']);
            $lunas = post('hanya_lunas') === '1' ? ' AND p.lunas = 1' : '';
            $ids = array_column(rows("SELECT p.id FROM pmb_pendaftar p WHERE $w $lunas AND p.status IN ('daftar','verifikasi','tes')
                AND NOT EXISTS (SELECT 1 FROM pmb_peserta s JOIN pmb_jadwal x ON x.id = s.jadwal_id WHERE s.pendaftar_id = p.id AND x.jenis = ?)
                ORDER BY p.tgl_daftar, p.id", array_merge($v, [$j['jenis']])), 'id');
        }
        $sisa = $j['kuota'] ? max(0, $j['kuota'] - (int) val('SELECT COUNT(*) FROM pmb_peserta WHERE jadwal_id = ?', [$jid])) : PHP_INT_MAX;
        $lebih = max(0, count($ids) - $sisa);
        $ids = array_slice($ids, 0, min($sisa, 2000));
        foreach ($ids as $x) {
            q('INSERT IGNORE INTO pmb_peserta (jadwal_id, pendaftar_id) VALUES (?, ?)', [$jid, $x]);
            q("UPDATE pmb_pendaftar SET status = 'tes' WHERE id = ? AND status IN ('daftar','verifikasi')", [$x]);
        }
        flash($lebih ? 'warn' : 'ok', count($ids) . ' peserta ditambahkan.' . ($lebih ? " $lebih tidak masuk karena kuota penuh." : ''));
    } elseif ($op === 'keluarkan') {
        q('DELETE FROM pmb_peserta WHERE jadwal_id = ? AND pendaftar_id = ?', [$jid, (int) post('pendaftar_id')]);
        flash('ok', 'Peserta dikeluarkan dari jadwal.');
    } elseif ($op === 'hadir') {
        $h = (array) ($_POST['hadir'] ?? []);
        foreach (rows('SELECT pendaftar_id FROM pmb_peserta WHERE jadwal_id = ?', [$jid]) as $r) {
            $v = $h[$r['pendaftar_id']] ?? '';
            q('UPDATE pmb_peserta SET hadir = ? WHERE jadwal_id = ? AND pendaftar_id = ?', [$v === '' ? null : (int) $v, $jid, $r['pendaftar_id']]);
        }
        flash('ok', 'Kehadiran disimpan.');
    }
    ke('jadwal', ['id' => $jid]);
}

$boleh = boleh_ubah('tes');
$modal = static function (): void { ?>
<div class="tirai" id="tiraiJadwal" hidden><div class="modal lebar"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="">
  <div class="modal-kepala"><h2>Jadwal tes</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi"><div class="form-grid">
    <div class="form-baris"><label class="fl">Jenis</label><select name="jenis"><?= opsi(JENIS_TES, 'tulis') ?></select></div>
    <div class="form-baris"><label class="fl">Nama jadwal <span class="wajib">*</span></label><input type="text" name="nama" maxlength="150" required placeholder="Mis. Tes Tulis Gelombang 1 Sesi 1"></div>
    <div class="form-baris"><label class="fl">Tanggal <span class="wajib">*</span></label><input type="date" name="tanggal" required></div>
    <div class="form-baris"><label class="fl">Kuota peserta (0 = tanpa batas)</label><input type="number" name="kuota" min="0" value="0"></div>
    <div class="form-baris"><label class="fl">Jam mulai</label><input type="time" name="jam_mulai"></div>
    <div class="form-baris"><label class="fl">Jam selesai</label><input type="time" name="jam_selesai"></div>
    <div class="form-baris"><label class="fl">Lokasi / ruangan</label><input type="text" name="lokasi" maxlength="190"></div>
    <div class="form-baris"><label class="fl">Penguji / pemeriksa</label><input type="text" name="penguji" maxlength="190"></div>
    <div class="form-baris penuh"><label class="fl">Catatan</label><textarea name="catatan" rows="2" maxlength="500"></textarea></div>
  </div></div>
  <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
</form></div></div>
<?php };
$isian = static fn (array $j): string => e(json_encode(['id' => $j['id'], 'jenis' => $j['jenis'], 'nama' => $j['nama'], 'tanggal' => $j['tanggal'], 'kuota' => $j['kuota'],
    'jam_mulai' => substr((string) $j['jam_mulai'], 0, 5), 'jam_selesai' => substr((string) $j['jam_selesai'], 0, 5), 'lokasi' => $j['lokasi'], 'penguji' => $j['penguji'], 'catatan' => $j['catatan']]));

if ($id) {
    $j = row('SELECT * FROM pmb_jadwal WHERE id = ?', [$id]);
    if (!$j) {
        ke('jadwal');
    }
    $peserta = rows('SELECT p.*, s.hadir FROM pmb_peserta s JOIN pmb_pendaftar p ON p.id = s.pendaftar_id WHERE s.jadwal_id = ? ORDER BY p.nama', [$id]);
    $cari = get('cari');
    $fProdi = (int) get('prodi') ?: '';
    [$w, $v] = saring_pendaftar(['cari' => $cari, 'prodi' => $fProdi], (int) $j['periode_id']);
    $calon = $boleh ? rows("SELECT p.id, p.no_daftar, p.nama, p.prodi_id, p.lunas, p.gelombang FROM pmb_pendaftar p WHERE $w AND p.status IN ('daftar','verifikasi','tes')
        AND NOT EXISTS (SELECT 1 FROM pmb_peserta s JOIN pmb_jadwal x ON x.id = s.jadwal_id WHERE s.pendaftar_id = p.id AND x.jenis = ?) ORDER BY p.nama LIMIT 100", array_merge($v, [$j['jenis']])) : [];
    $gel = array_column(rows("SELECT DISTINCT gelombang FROM pmb_pendaftar WHERE periode_id = ? AND gelombang <> '' ORDER BY gelombang", [$j['periode_id']]), 'gelombang');
    $subjudul = $j['nama'] . ' · ' . tgl_indo($j['tanggal']);
    $tujuanNilai = ['tulis' => 'nilai', 'wawancara' => 'wawancara', 'kesehatan' => 'kesehatan'][$j['jenis']];
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('jadwal')) . '">' . pmb_ikon('kiri', 15) . ' Semua jadwal</a>'
        . ($tujuanNilai !== 'kesehatan' || boleh_kesehatan() ? '<a class="btn btn-utama" href="' . e(pmb_url($tujuanNilai, ['jadwal' => $id])) . '">' . pmb_ikon('ubah', 15) . ' Isi ' . e(strtolower(JENIS_TES[$j['jenis']])) . '</a>' : '')
        . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'jadwal', 'id' => $id])) . '">' . pmb_ikon('ekspor', 15) . ' Daftar hadir (Excel)</a>'
        . ($boleh ? '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['jenis' => $tujuanNilai, 'jadwal' => $id])) . '">' . pmb_ikon('impor', 15) . ' Impor nilai</a>' : '')
        . (boleh_ubah('siaran') ? '<a class="btn btn-garis" href="' . e(pmb_url('siaran', ['aksi' => 'baru', 'sasaran' => 'pendaftar', 'jadwal' => $id])) . '">' . pmb_ikon('kirim', 15) . ' Undang lewat WA</a>' : '')
        . ($boleh ? '<button class="btn btn-garis" type="button" data-buka="tiraiJadwal" data-reset data-isi=\'' . $isian($j) . '\'>' . pmb_ikon('ubah', 15) . ' Ubah</button>' : '');
    ?>
    <div class="kartu"><div class="kartu-isi"><dl class="rinci">
      <dt>Jenis</dt><dd><?= e(JENIS_TES[$j['jenis']]) ?></dd><dt>Waktu</dt><dd><?= e(tgl_indo($j['tanggal'])) ?><?= $j['jam_mulai'] ? ' · ' . e(substr($j['jam_mulai'], 0, 5)) . ($j['jam_selesai'] ? '–' . e(substr($j['jam_selesai'], 0, 5)) : '') . ' WIB' : '' ?></dd>
      <dt>Lokasi</dt><dd><?= e($j['lokasi'] ?: '-') ?></dd><dt>Penguji</dt><dd><?= e($j['penguji'] ?: '-') ?></dd><dt>Peserta</dt><dd><?= count($peserta) ?><?= $j['kuota'] ? ' dari kuota ' . (int) $j['kuota'] : '' ?></dd>
    </dl></div></div>
    <form method="post" class="kartu">
      <?= csrf_field() ?><input type="hidden" name="op" value="hadir"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="kartu-kepala"><div><h2><?= pmb_ikon('grup', 18) ?> Daftar hadir peserta</h2></div><?php if ($boleh && $peserta): ?><div class="aksi no-cetak"><button class="btn btn-utama btn-kecil" type="submit"><?= pmb_ikon('simpan', 14) ?> Simpan kehadiran</button></div><?php endif; ?></div>
      <?php if (!$peserta): ?><?= sel_kosong('Belum ada peserta', 'Tambahkan dari daftar di bawah.') ?><?php else: ?>
      <div class="tabel-bungkus"><table class="tabel"><thead><tr><th class="kolom-no">No</th><th>No. daftar</th><th>Nama</th><th>Program studi</th><th>Asal sekolah</th><th>Kehadiran</th><th class="cetak-saja">Tanda tangan</th><th class="no-cetak"></th></tr></thead><tbody>
      <?php foreach ($peserta as $i => $p): ?><tr><td class="kolom-no"><?= $i + 1 ?></td><td><code><?= e($p['no_daftar']) ?></code></td><td><a href="<?= e(pmb_url('pendaftar', ['aksi' => 'lihat', 'id' => $p['id']])) ?>"><?= e($p['nama']) ?></a></td><td><?= e(prodi_nama($p['prodi_id'], $p['prodi_teks'] ?: '-')) ?></td><td><?= e($p['asal_sekolah']) ?></td>
        <td><select name="hadir[<?= (int) $p['id'] ?>]" class="pmb-isian-pilih no-cetak" <?= $boleh ? '' : 'disabled' ?>><?= opsi(['1' => 'Hadir', '0' => 'Tidak hadir'], $p['hadir'] === null ? '' : (string) $p['hadir'], '-') ?></select></td>
        <td class="cetak-saja" style="width:120px"></td>
        <td class="no-cetak"><?php if ($boleh): ?><button class="btn btn-hantu btn-ikon" type="submit" form="fKeluar<?= (int) $p['id'] ?>" title="Keluarkan"><?= pmb_ikon('tutup', 14) ?></button><?php endif; ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </form>
    <?php if ($boleh): foreach ($peserta as $p): ?><form method="post" id="fKeluar<?= (int) $p['id'] ?>" data-konfirmasi="Keluarkan <?= e($p['nama']) ?> dari jadwal ini?"><?= csrf_field() ?><input type="hidden" name="op" value="keluarkan"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="pendaftar_id" value="<?= (int) $p['id'] ?>"></form><?php endforeach; ?>
    <div class="kartu no-cetak"><div class="kartu-kepala"><div><h2><?= pmb_ikon('tambah', 18) ?> Tambah peserta</h2><p class="ket">Pendaftar yang belum punya jadwal <?= e(strtolower(JENIS_TES[$j['jenis']])) ?></p></div></div><div class="kartu-isi">
      <form method="post" class="saring" data-konfirmasi="Masukkan semua pendaftar yang sesuai saringan ke jadwal ini?" data-gaya="utama">
        <?= csrf_field() ?><input type="hidden" name="op" value="tambah"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="semua" value="1">
        <div class="form-baris"><label class="fl">Prodi</label><select name="prodi"><?= opsi_prodi(0, 'Semua prodi') ?></select></div>
        <div class="form-baris"><label class="fl">Gelombang</label><select name="gelombang"><?= opsi(array_combine($gel, $gel), '', 'Semua') ?></select></div>
        <div class="form-baris"><label class="fl">&nbsp;</label><label class="cek"><input type="checkbox" name="hanya_lunas" value="1"> <span>Hanya yang lunas</span></label></div>
        <button class="btn btn-utama" type="submit"><?= pmb_ikon('grup', 15) ?> Tambahkan semua yang cocok</button>
      </form>
      <form method="get" class="saring"><input type="hidden" name="h" value="jadwal"><input type="hidden" name="id" value="<?= $id ?>">
        <div class="form-baris" style="flex:1"><label class="fl">Atau pilih satu per satu</label><input type="search" name="cari" value="<?= e($cari) ?>" placeholder="Nama / nomor daftar"></div>
        <div class="form-baris"><label class="fl">Prodi</label><select name="prodi" data-auto-kirim><?= opsi_prodi((int) $fProdi, 'Semua prodi') ?></select></div>
        <button class="btn btn-garis" type="submit">Cari</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="tambah"><input type="hidden" name="id" value="<?= $id ?>">
        <?php if (!$calon): ?><?= sel_kosong('Tidak ada pendaftar yang belum dijadwalkan') ?><?php else: ?>
        <div class="tabel-bungkus"><table class="tabel"><thead><tr><th class="kolom-no"><input type="checkbox" data-pilih-semua="id_pilih[]"></th><th>No. daftar</th><th>Nama</th><th>Prodi</th><th>Gelombang</th><th>Bayar</th></tr></thead><tbody>
        <?php foreach ($calon as $c): ?><tr><td class="kolom-no"><input type="checkbox" name="id_pilih[]" value="<?= (int) $c['id'] ?>"></td><td><code><?= e($c['no_daftar']) ?></code></td><td><?= e($c['nama']) ?></td><td><?= e(prodi_nama($c['prodi_id'])) ?></td><td><?= e($c['gelombang']) ?></td><td><?= $c['lunas'] ? 'Lunas' : '-' ?></td></tr><?php endforeach; ?></tbody></table></div>
        <div class="pmb-aksi-form"><span class="kecil"><b data-jumlah-pilih="id_pilih[]">0</b> dipilih</span><button class="btn btn-utama btn-kecil" type="submit" data-butuh-pilihan>Tambahkan terpilih</button></div><?php endif; ?>
      </form>
    </div></div>
    <form method="post" class="no-cetak" data-konfirmasi="Hapus jadwal ini beserta daftar pesertanya?"><?= csrf_field() ?><input type="hidden" name="op" value="hapus"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-garis btn-kecil" type="submit"><?= pmb_ikon('hapus', 14) ?> Hapus jadwal</button></form>
    <?php $modal(); endif;
    return;
}

$daftar = rows('SELECT j.*, (SELECT COUNT(*) FROM pmb_peserta s WHERE s.jadwal_id = j.id) AS peserta, (SELECT COUNT(*) FROM pmb_peserta s WHERE s.jadwal_id = j.id AND s.hadir = 1) AS hadir
                  FROM pmb_jadwal j WHERE j.periode_id = ? ORDER BY j.tanggal DESC, j.jam_mulai DESC', [$periode['id']]);
$belum = [];
foreach (array_keys(JENIS_TES) as $k) {
    $belum[$k] = (int) val("SELECT COUNT(*) FROM pmb_pendaftar p WHERE p.periode_id = ? AND p.status IN ('daftar','verifikasi','tes')
        AND NOT EXISTS (SELECT 1 FROM pmb_peserta s JOIN pmb_jadwal x ON x.id = s.jadwal_id WHERE s.pendaftar_id = p.id AND x.jenis = ?)", [$periode['id'], $k]);
}
if ($boleh) {
    $aksiKepala = '<button class="btn btn-utama" type="button" data-buka="tiraiJadwal" data-reset data-isi=\'{"id":""}\'>' . pmb_ikon('tambah', 15) . ' Jadwal baru</button>';
}
?>
<div class="grid-stat"><?php foreach (JENIS_TES as $k => $l): ?><div class="stat <?= $k === 'wawancara' ? 'biru' : ($k === 'kesehatan' ? 'toska' : '') ?>"><span class="ik"><?= pmb_ikon($k === 'tulis' ? 'ubah' : ($k === 'wawancara' ? 'pesan' : 'medis'), 22) ?></span><div><div class="label">Belum dijadwalkan · <?= e($l) ?></div><div class="nilai"><?= angka($belum[$k]) ?></div></div></div><?php endforeach; ?></div>
<div class="kartu">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('kalender', 18) ?> Jadwal tes</h2><p class="ket">PMB <?= e($periode['nama']) ?></p></div></div>
  <?php if (!$daftar): ?><?= sel_kosong('Belum ada jadwal', 'Buat jadwal tes, lalu masukkan pesertanya.') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Tanggal</th><th>Jadwal</th><th>Jenis</th><th>Lokasi</th><th>Penguji</th><th class="tengah">Peserta</th><th class="tengah">Hadir</th></tr></thead><tbody>
  <?php foreach ($daftar as $j): ?><tr><td class="nowrap"><?= e(tanggal_pendek($j['tanggal'])) ?><span class="sub"><?= $j['jam_mulai'] ? e(substr($j['jam_mulai'], 0, 5)) : '' ?></span></td>
    <td><a href="<?= e(pmb_url('jadwal', ['id' => $j['id']])) ?>"><b><?= e($j['nama']) ?></b></a><?= $j['tanggal'] >= date('Y-m-d') ? ' ' . lencana('Akan datang', 'biru') : '' ?></td>
    <td><?= e(JENIS_TES[$j['jenis']]) ?></td><td><?= e($j['lokasi'] ?: '-') ?></td><td><?= e($j['penguji'] ?: '-') ?></td><td class="tengah"><?= (int) $j['peserta'] ?><?= $j['kuota'] ? '/' . (int) $j['kuota'] : '' ?></td><td class="tengah"><?= (int) $j['hadir'] ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<?php if ($boleh) {
    $modal();
}

<?php
/** Seksi Follow-up: data peminat, dari mana pun sumbernya. */
$aksi = get('aksi');
$id = (int) get('id');
$periode = periode_pilih();

if (adalah_post()) {
    wajib_ubah('followup');
    $op = post('op');
    $mid = (int) post('id');
    if ($op === 'simpan') {
        $hp = norm_hp(post('hp'));
        $email = filter_var(post('email'), FILTER_VALIDATE_EMAIL) ? mb_strtolower(post('email')) : '';
        $data = ['nama' => mb_substr(post('nama'), 0, 150), 'hp' => $hp, 'email' => $email, 'asal' => mb_substr(post('asal'), 0, 190),
            'mitra_id' => (int) post('mitra_id') ?: null, 'jurusan_asal' => mb_substr(post('jurusan_asal'), 0, 100), 'kelas' => mb_substr(post('kelas'), 0, 30),
            'prodi_id' => isset(prodi_peta()[(int) post('prodi_id')]) ? (int) post('prodi_id') : null,
            'tahun_masuk' => preg_match('/^20\d{2}$/', post('tahun_masuk')) ? (int) post('tahun_masuk') : null,
            'sumber' => isset(SUMBER_PEMINAT[post('sumber')]) ? post('sumber') : 'manual', 'setuju' => post('setuju') === '1' ? 1 : 0,
            'status' => isset(STATUS_PEMINAT[post('status')]) ? post('status') : 'baru', 'suhu' => isset(SUHU_PEMINAT[post('suhu')]) ? post('suhu') : 'hangat',
            'petugas_id' => (int) post('petugas_id') ?: null, 'tindak_lanjut' => tanggal_sah(post('tindak_lanjut')) ? post('tindak_lanjut') : null,
            'catatan' => mb_substr(post('catatan'), 0, 1000)];
        if ($data['nama'] === '' || ($hp === '' && $email === '')) {
            flash('galat', 'Nama serta nomor HP atau email yang sah wajib diisi.');
            ke('peminat', $mid ? ['aksi' => 'lihat', 'id' => $mid] : ['aksi' => 'baru']);
        }
        if ($mid) {
            update('pmb_peminat', $data, 'id = ?', [$mid]);
            flash('ok', 'Data peminat diperbarui.');
        } else {
            $ada = row('SELECT id FROM pmb_peminat WHERE periode_id = ? AND ((? <> \'\' AND hp = ?) OR (? <> \'\' AND email = ?))', [$periode['id'], $hp, $hp, $email, $email]);
            if ($ada) {
                flash('warn', 'Nomor HP atau email ini sudah terdaftar sebagai peminat.');
                ke('peminat', ['aksi' => 'lihat', 'id' => $ada['id']]);
            }
            $mid = insert('pmb_peminat', $data + ['periode_id' => $periode['id'], 'tindak_lanjut' => $data['tindak_lanjut'] ?? date('Y-m-d')]);
            flash('ok', 'Peminat ditambahkan.');
        }
        pmb_catat('simpan_peminat', 'peminat', $mid, $data['nama']);
        ke('peminat', ['aksi' => 'lihat', 'id' => $mid]);
    }
    if ($op === 'kontak') {
        $m = row('SELECT * FROM pmb_peminat WHERE id = ?', [$mid]);
        if ($m) {
            $kanal = in_array(post('kanal'), ['whatsapp', 'telepon', 'email', 'kunjungan', 'lainnya'], true) ? post('kanal') : 'whatsapp';
            $hasil = in_array(post('hasil'), ['pesan_terkirim', 'terhubung', 'tidak_diangkat', 'janji_temu', 'salah_nomor', 'lainnya'], true) ? post('hasil') : 'lainnya';
            catat_kontak($mid, null, $kanal, $hasil, post('catatan'), post('status'), tanggal_sah(post('berikutnya')) ? post('berikutnya') : null, post('suhu'));
            flash('ok', 'Hasil kontak ' . $m['nama'] . ' dicatat.');
        }
        redirect(post('kembali') === 'followup' ? (pmb_asal(pmb_url('followup'))) : pmb_url('peminat', ['aksi' => 'lihat', 'id' => $mid]));
    }
    if ($op === 'massal') {
        $ids = array_slice(array_values(array_filter(array_map('intval', (array) ($_POST['id_pilih'] ?? [])))), 0, 2000);
        $t = post('tindakan');
        $kembali = pmb_asal(pmb_url('peminat'));
        if (!$ids) {
            flash('galat', 'Pilih peminat terlebih dahulu.');
            redirect($kembali);
        }
        $in = in_placeholder($ids);
        if ($t === 'tugaskan') {
            $ke = (int) post('petugas_id');
            q("UPDATE pmb_peminat SET petugas_id = ? WHERE id IN ($in)", array_merge([$ke ?: null], $ids));
            flash('ok', count($ids) . ' peminat ' . ($ke ? 'ditugaskan kepada ' . nama_pengguna($ke) : 'dilepas dari petugas') . '.');
        } elseif ($t === 'bagi') {
            $petugas = array_column(petugas_daftar('followup'), 'id');
            if (!$petugas) {
                flash('galat', 'Belum ada petugas Seksi Follow-up. Atur di Pengaturan → Petugas & Seksi.');
            } else {
                foreach ($ids as $i => $x) {
                    q('UPDATE pmb_peminat SET petugas_id = ? WHERE id = ?', [$petugas[$i % count($petugas)], $x]);
                }
                flash('ok', count($ids) . ' peminat dibagi rata ke ' . count($petugas) . ' petugas.');
            }
        } elseif (str_starts_with($t, 'status:') && isset(STATUS_PEMINAT[substr($t, 7)])) {
            $s = substr($t, 7);
            q("UPDATE pmb_peminat SET status = ?" . (in_array($s, STATUS_PEMINAT_TERBUKA, true) ? '' : ', tindak_lanjut = NULL') . " WHERE id IN ($in)", array_merge([$s], $ids));
            flash('ok', count($ids) . ' status diubah.');
        } elseif ($t === 'jadwalkan' && tanggal_sah(post('tanggal'))) {
            q("UPDATE pmb_peminat SET tindak_lanjut = ? WHERE id IN ($in) AND status IN ('baru','dihubungi','tertarik','ragu')", array_merge([post('tanggal')], $ids));
            flash('ok', 'Tindak lanjut dijadwalkan.');
        } elseif ($t === 'siaran' && boleh_ubah('siaran')) {
            $_SESSION['pmb_pilihan'] = ['peminat' => $ids];
            ke('siaran', ['aksi' => 'baru', 'sasaran' => 'peminat', 'pilihan' => 1]);
        } elseif ($t === 'hapus' && pmb_admin()) {
            q("DELETE FROM pmb_peminat WHERE id IN ($in)", $ids);
            flash('ok', count($ids) . ' peminat dihapus.');
        }
        pmb_catat('massal_peminat', 'peminat', 0, $t . ' ' . count($ids));
        redirect($kembali);
    }
    ke('peminat');
}

$boleh = boleh_ubah('followup');
$petugas = petugas_daftar('followup');
$petugasPilih = array_column($petugas, 'nama', 'id');
$formData = static function (array $m) use ($petugasPilih): void {
    $mitra = rows('SELECT id, nama FROM pmb_mitra WHERE aktif = 1 ORDER BY nama'); ?>
  <div class="form-grid">
    <div class="form-baris"><label class="fl">Nama lengkap <span class="wajib">*</span></label><input type="text" name="nama" maxlength="150" required value="<?= e($m['nama']) ?>"></div>
    <div class="form-baris"><label class="fl">HP / WhatsApp</label><input type="tel" name="hp" maxlength="20" value="<?= e($m['hp'] ? tampil_hp($m['hp']) : '') ?>"></div>
    <div class="form-baris"><label class="fl">Email</label><input type="email" name="email" maxlength="150" value="<?= e($m['email']) ?>"></div>
    <div class="form-baris"><label class="fl">Asal sekolah / instansi</label><input type="text" name="asal" maxlength="190" value="<?= e($m['asal']) ?>"></div>
    <div class="form-baris"><label class="fl">Sekolah / instansi terdata</label><select name="mitra_id"><option value="">-</option><?php foreach ($mitra as $x): ?><option value="<?= (int) $x['id'] ?>" <?= (int) $m['mitra_id'] === (int) $x['id'] ? 'selected' : '' ?>><?= e($x['nama']) ?></option><?php endforeach; ?></select></div>
    <div class="form-baris"><label class="fl">Jurusan</label><input type="text" name="jurusan_asal" maxlength="100" value="<?= e($m['jurusan_asal']) ?>"></div>
    <div class="form-baris"><label class="fl">Kelas</label><input type="text" name="kelas" maxlength="30" value="<?= e($m['kelas']) ?>"></div>
    <div class="form-baris"><label class="fl">Prodi diminati</label><select name="prodi_id"><?= opsi_prodi((int) $m['prodi_id'], '— Belum tahu —') ?></select></div>
    <div class="form-baris"><label class="fl">Rencana tahun masuk</label><input type="number" name="tahun_masuk" min="2020" max="2040" value="<?= e((string) $m['tahun_masuk']) ?>"></div>
    <div class="form-baris"><label class="fl">Sumber</label><select name="sumber"><?= opsi(SUMBER_PEMINAT, $m['sumber']) ?></select></div>
    <div class="form-baris"><label class="fl">Status</label><select name="status"><?= opsi(STATUS_PEMINAT, $m['status']) ?></select></div>
    <div class="form-baris"><label class="fl">Suhu minat</label><select name="suhu"><?= opsi(SUHU_PEMINAT, $m['suhu']) ?></select></div>
    <div class="form-baris"><label class="fl">Petugas</label><select name="petugas_id"><?= opsi($petugasPilih, $m['petugas_id'], '— Belum ditugaskan —') ?></select></div>
    <div class="form-baris"><label class="fl">Tindak lanjut berikutnya</label><input type="date" name="tindak_lanjut" value="<?= e((string) $m['tindak_lanjut']) ?>"></div>
    <div class="form-baris penuh"><label class="cek"><input type="checkbox" name="setuju" value="1" <?= $m['setuju'] ? 'checked' : '' ?>> <span>Bersedia dihubungi Panitia PMB</span></label></div>
    <div class="form-baris penuh"><label class="fl">Catatan</label><textarea name="catatan" rows="2" maxlength="1000"><?= e($m['catatan']) ?></textarea></div>
  </div>
<?php };

if ($aksi === 'baru' && $boleh) {
    $subjudul = 'Tambah peminat';
    echo '<form method="post" class="kartu">' . csrf_field() . '<input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="0"><div class="kartu-kepala"><h2>' . pmb_ikon('target', 18) . ' Peminat baru</h2></div><div class="kartu-isi">';
    $formData(['nama' => '', 'hp' => '', 'email' => '', 'asal' => '', 'mitra_id' => 0, 'jurusan_asal' => '', 'kelas' => '', 'prodi_id' => 0, 'tahun_masuk' => '', 'sumber' => 'walk_in', 'status' => 'baru', 'suhu' => 'hangat', 'petugas_id' => pid(), 'tindak_lanjut' => date('Y-m-d'), 'setuju' => 1, 'catatan' => '']);
    echo '<div class="pmb-aksi-form"><a class="btn btn-garis" href="' . e(pmb_url('peminat')) . '">Batal</a><button class="btn btn-utama" type="submit">' . pmb_ikon('simpan', 15) . ' Simpan</button></div></div></form>';
    return;
}

if ($aksi === 'lihat') {
    $m = row('SELECT m.*, x.nama AS mitra, t.nama AS tautan FROM pmb_peminat m LEFT JOIN pmb_mitra x ON x.id = m.mitra_id LEFT JOIN pmb_tautan t ON t.id = m.tautan_id WHERE m.id = ?', [$id]);
    if (!$m) {
        flash('galat', 'Peminat tidak ditemukan.');
        ke('peminat');
    }
    $subjudul = $m['nama'];
    $kontak = rows('SELECT * FROM pmb_kontak WHERE peminat_id = ? ORDER BY waktu DESC', [$id]);
    $templat = rows('SELECT * FROM pmb_wa_template ORDER BY id');
    $dataWa = wa_data_umum($periode) + ['nama' => $m['nama'], 'prodi' => prodi_nama($m['prodi_id'], 'pilihanmu'), 'asal' => $m['asal'] ?: (string) $m['mitra'], 'jurusan' => $m['jurusan_asal']];
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('peminat')) . '">' . pmb_ikon('kiri', 15) . ' Daftar peminat</a>';
    if ($boleh) {
        $aksiKepala .= '<button class="btn btn-utama" type="button" data-buka="tiraiUbah">' . pmb_ikon('ubah', 15) . ' Ubah data</button>';
    }
    ?>
    <div class="pmb-dua">
      <div>
        <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('profil', 18) ?> <?= e($m['nama']) ?></h2><p class="ket"><?= e(SUMBER_PEMINAT[$m['sumber']] ?? $m['sumber']) ?> · masuk <?= e(tgl_indo($m['dibuat'], true)) ?></p></div>
          <div><?= lencana_dari(STATUS_PEMINAT, $m['status']) ?> <?= lencana_dari(SUHU_PEMINAT, $m['suhu']) ?></div></div>
          <div class="kartu-isi"><dl class="rinci">
            <dt>HP / WhatsApp</dt><dd><?= $m['hp'] ? e(tampil_hp($m['hp'])) : '-' ?></dd><dt>Email</dt><dd><?= e($m['email'] ?: '-') ?></dd>
            <dt>Asal</dt><dd><?= e($m['asal'] ?: ($m['mitra'] ?: '-')) ?><?= $m['jurusan_asal'] ? ' · ' . e($m['jurusan_asal']) : '' ?><?= $m['kelas'] ? ' · kelas ' . e($m['kelas']) : '' ?></dd>
            <dt>Prodi diminati</dt><dd><?= e(prodi_nama($m['prodi_id'])) ?><?= $m['tahun_masuk'] ? ' · masuk ' . (int) $m['tahun_masuk'] : '' ?></dd>
            <?php if ($m['tautan']): ?><dt>Link biodata</dt><dd><?= e($m['tautan']) ?></dd><?php endif; ?>
            <dt>Petugas</dt><dd><?= e($m['petugas_id'] ? nama_pengguna((int) $m['petugas_id']) : 'Belum ditugaskan') ?></dd>
            <dt>Tindak lanjut</dt><dd><?= $m['tindak_lanjut'] ? e(tgl_indo($m['tindak_lanjut'])) . ($m['tindak_lanjut'] < date('Y-m-d') ? ' ' . lencana('Terlambat', 'merah') : '') : '-' ?></dd>
            <dt>Bersedia dihubungi</dt><dd><?= $m['setuju'] ? 'Ya' : 'Belum / tidak' ?></dd>
            <?php if ($m['pendaftar_id']): ?><dt>Pendaftaran</dt><dd><a href="<?= e(pmb_url('pendaftar', ['aksi' => 'lihat', 'id' => $m['pendaftar_id']])) ?>">Lihat data pendaftar</a></dd><?php endif; ?>
            <?php if ($m['catatan']): ?><dt>Catatan</dt><dd><?= nl2br(e($m['catatan'])) ?></dd><?php endif; ?>
          </dl></div></div>
        <?php if ($m['hp']): ?><div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('pesan', 18) ?> Pesan WhatsApp cepat</h2></div><div class="kartu-isi pmb-tombol-baris">
          <a class="btn btn-garis btn-kecil" href="<?= e(wa_tautan($m['hp'])) ?>" target="_blank" rel="noopener">Chat kosong</a>
          <?php foreach ($templat as $t): ?><a class="btn btn-garis btn-kecil" href="<?= e(wa_tautan($m['hp'], wa_isi($t['isi'], $dataWa))) ?>" target="_blank" rel="noopener"><?= e($t['nama']) ?></a><?php endforeach; ?>
        </div></div><?php endif; ?>
      </div>
      <div>
        <?php if ($boleh): ?><div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('telepon', 18) ?> Catat hasil kontak</h2></div><div class="kartu-isi"><?= form_kontak($m) ?></div></div><?php endif; ?>
        <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('jam', 18) ?> Riwayat (<?= count($kontak) ?>)</h2></div><div class="kartu-isi">
          <?php if (!$kontak): ?><?= sel_kosong('Belum pernah dihubungi') ?><?php else: ?><ul class="pmb-riwayat"><?php foreach ($kontak as $k): ?><li><b><?= e(ucfirst($k['kanal'])) ?></b> · <?= e(str_replace('_', ' ', $k['hasil'])) ?><?= $k['status_baru'] && isset(STATUS_PEMINAT[$k['status_baru']]) ? ' → ' . e(STATUS_PEMINAT[$k['status_baru']]['label']) : '' ?><?= $k['catatan'] ? '<br>' . e($k['catatan']) : '' ?><small><?= e(tgl_indo($k['waktu'], true)) ?> · <?= e(nama_pengguna((int) $k['petugas_id'])) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
        </div></div>
      </div>
    </div>
    <?php if ($boleh): ?><div class="tirai" id="tiraiUbah" hidden><div class="modal lebar"><form method="post">
      <?= csrf_field() ?><input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-kepala"><h2>Ubah data peminat</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
      <div class="modal-isi"><?php $formData($m); ?></div>
      <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
    </form></div></div><?php endif;
    return;
}

// ---------- daftar ----------
$f = ['cari' => get('cari'), 'status' => get('status'), 'suhu' => isset(SUHU_PEMINAT[get('suhu')]) ? get('suhu') : '', 'sumber' => isset(SUMBER_PEMINAT[get('sumber')]) ? get('sumber') : '',
    'prodi' => (int) get('prodi') ?: '', 'mitra' => (int) get('mitra') ?: '', 'tautan' => (int) get('tautan') ?: '', 'petugas' => get('petugas')];
if ($f['status'] !== 'terbuka' && !isset(STATUS_PEMINAT[$f['status']])) {
    $f['status'] = '';
}
[$w, $v] = saring_peminat($f, (int) $periode['id']);
$total = (int) val("SELECT COUNT(*) FROM pmb_peminat m WHERE $w", $v);
[$off, $per, $hal, $jh] = pmb_paginasi($total, 50);
$daftar = rows("SELECT m.*, x.nama AS mitra FROM pmb_peminat m LEFT JOIN pmb_mitra x ON x.id = m.mitra_id WHERE $w ORDER BY m.dibuat DESC, m.id DESC LIMIT $per OFFSET $off", $v);
$rekap = array_column(rows('SELECT status, COUNT(*) AS n FROM pmb_peminat WHERE periode_id = ? OR periode_id IS NULL GROUP BY status', [$periode['id']]), 'n', 'status');
$q = array_filter($f, static fn ($x) => $x !== '');
if ($boleh) {
    $aksiKepala = '<a class="btn btn-utama" href="' . e(pmb_url('peminat', ['aksi' => 'baru'])) . '">' . pmb_ikon('tambah', 15) . ' Tambah peminat</a>'
        . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['jenis' => 'peminat'])) . '">' . pmb_ikon('impor', 15) . ' Impor Excel</a>';
}
$aksiKepala .= '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'peminat'] + $q)) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor</a>';
?>
<div class="pmb-deret no-cetak">
  <a class="pmb-chip<?= $f['status'] === '' ? ' aktif' : '' ?>" href="<?= e(pmb_url('peminat')) ?>">Semua <b><?= angka(array_sum($rekap)) ?></b></a>
  <?php foreach (STATUS_PEMINAT as $k => $d): ?><a class="pmb-chip<?= $f['status'] === $k ? ' aktif' : '' ?>" href="<?= e(pmb_url('peminat', ['status' => $k])) ?>"><?= e($d['label']) ?> <b><?= angka($rekap[$k] ?? 0) ?></b></a><?php endforeach; ?>
</div>
<form method="get" class="saring">
  <input type="hidden" name="h" value="peminat">
  <?php foreach (['status', 'mitra', 'tautan'] as $k): if ($f[$k] !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e((string) $f[$k]) ?>"><?php endif; endforeach; ?>
  <div class="form-baris" style="flex:1"><label class="fl">Cari</label><input type="search" name="cari" value="<?= e($f['cari']) ?>" placeholder="Nama, HP, email, atau sekolah"></div>
  <div class="form-baris"><label class="fl">Sumber</label><select name="sumber" data-auto-kirim><?= opsi(SUMBER_PEMINAT, $f['sumber'], 'Semua sumber') ?></select></div>
  <div class="form-baris"><label class="fl">Suhu</label><select name="suhu" data-auto-kirim><?= opsi(SUHU_PEMINAT, $f['suhu'], 'Semua') ?></select></div>
  <div class="form-baris"><label class="fl">Prodi</label><select name="prodi" data-auto-kirim><?= opsi_prodi((int) $f['prodi'], 'Semua prodi') ?></select></div>
  <div class="form-baris"><label class="fl">Petugas</label><select name="petugas" data-auto-kirim><?= opsi(['kosong' => 'Belum ditugaskan'] + $petugasPilih, $f['petugas'], 'Semua petugas') ?></select></div>
  <button class="btn btn-garis" type="submit"><?= pmb_ikon('cari', 15) ?> Cari</button>
</form>
<form method="post" class="kartu">
  <?= csrf_field() ?><input type="hidden" name="op" value="massal">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('target', 18) ?> Data peminat</h2><p class="ket"><?= angka($total) ?> data<?= $f['tautan'] ? ' dari satu link biodata' : '' ?></p></div>
    <?php if ($boleh): ?><div class="aksi no-cetak">
      <span class="kecil"><b data-jumlah-pilih="id_pilih[]">0</b> dipilih</span>
      <select name="tindakan" aria-label="Tindakan massal">
        <?php if (boleh_ubah('siaran')): ?><option value="siaran">Kirim siaran WhatsApp</option><?php endif; ?>
        <option value="bagi">Bagi rata ke petugas follow-up</option><option value="tugaskan">Tugaskan ke petugas →</option><option value="jadwalkan">Jadwalkan tindak lanjut →</option>
        <?php foreach (STATUS_PEMINAT as $k => $d): ?><option value="status:<?= $k ?>">Ubah status: <?= e($d['label']) ?></option><?php endforeach; ?>
        <?php if (pmb_admin()): ?><option value="hapus">Hapus data terpilih</option><?php endif; ?>
      </select>
      <select name="petugas_id" aria-label="Petugas tujuan"><?= opsi($petugasPilih, '', 'Petugas…') ?></select>
      <input type="date" name="tanggal" aria-label="Tanggal tindak lanjut" value="<?= date('Y-m-d', strtotime('+1 day')) ?>">
      <button class="btn btn-utama btn-kecil" type="submit" data-butuh-pilihan data-konfirmasi="Jalankan tindakan untuk peminat terpilih?" data-gaya="utama">Jalankan</button>
    </div><?php endif; ?></div>
  <?php if (!$daftar): ?><?= sel_kosong($q ? 'Tidak ada data yang cocok' : 'Belum ada peminat', $q ? '' : 'Bagikan link biodata saat sosialisasi, impor Excel, atau tambah manual.') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th class="kolom-no"><input type="checkbox" data-pilih-semua="id_pilih[]" aria-label="Pilih semua"></th><th>Nama</th><th>Kontak</th><th>Asal / jurusan</th><th>Prodi diminati</th><th>Sumber</th><th>Status</th><th>Petugas</th><th>Tindak lanjut</th><th class="kolom-aksi no-cetak">Aksi</th></tr></thead>
    <tbody><?php foreach ($daftar as $m): ?><tr>
      <td class="kolom-no"><input type="checkbox" name="id_pilih[]" value="<?= (int) $m['id'] ?>"></td>
      <td><a href="<?= e(pmb_url('peminat', ['aksi' => 'lihat', 'id' => $m['id']])) ?>"><b><?= e($m['nama']) ?></b></a><span class="sub"><?= e(tanggal_pendek($m['dibuat'])) ?></span></td>
      <td class="nowrap"><?= $m['hp'] ? e(tampil_hp($m['hp'])) : '-' ?><span class="sub"><?= e($m['email']) ?></span></td>
      <td><?= e($m['asal'] ?: ($m['mitra'] ?: '-')) ?><span class="sub"><?= e($m['jurusan_asal']) ?></span></td>
      <td><?= e(prodi_nama($m['prodi_id'])) ?></td><td><?= e(SUMBER_PEMINAT[$m['sumber']] ?? $m['sumber']) ?></td>
      <td><?= lencana_dari(STATUS_PEMINAT, $m['status']) ?><span class="sub"><?= lencana_dari(SUHU_PEMINAT, $m['suhu']) ?></span></td>
      <td><?= e($m['petugas_id'] ? nama_pengguna((int) $m['petugas_id']) : '-') ?><span class="sub"><?= (int) $m['jumlah_kontak'] ?>x kontak</span></td>
      <td class="nowrap"><?= $m['tindak_lanjut'] ? e(tanggal_pendek($m['tindak_lanjut'])) : '-' ?></td>
      <td class="no-cetak"><div class="aksi-baris"><?php if ($m['hp']): ?><a class="btn btn-hantu btn-ikon" href="<?= e(wa_tautan($m['hp'])) ?>" target="_blank" rel="noopener" title="WhatsApp"><?= pmb_ikon('pesan', 15) ?></a><?php endif; ?>
        <a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('peminat', ['aksi' => 'lihat', 'id' => $m['id']])) ?>" title="Buka"><?= pmb_ikon('mata', 15) ?></a></div></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?= nav_halaman($hal, $jh, $total) ?>
  <?php endif; ?>
</form>

<?php
/** Seksi Pendaftaran: data pendaftar hasil impor Excel (Sevima), rincian, dan ekspor. */
$aksi = get('aksi');
$id = (int) get('id');
$periode = periode_pilih();

if (adalah_post()) {
    wajib_ubah('pendaftar');
    $op = post('op');
    $pid = (int) post('id');
    if ($op === 'simpan') {
        $data = [
            'nama' => mb_substr(post('nama'), 0, 150), 'nik' => mb_substr(preg_replace('/\D/', '', post('nik')), 0, 20),
            'jk' => in_array(post('jk'), ['L', 'P'], true) ? post('jk') : '', 'tempat_lahir' => mb_substr(post('tempat_lahir'), 0, 80),
            'tgl_lahir' => tanggal_sah(post('tgl_lahir')) ? post('tgl_lahir') : null, 'hp' => norm_hp(post('hp')),
            'email' => filter_var(post('email'), FILTER_VALIDATE_EMAIL) ? mb_strtolower(post('email')) : '', 'alamat' => mb_substr(post('alamat'), 0, 300),
            'kota' => mb_substr(post('kota'), 0, 80), 'asal_sekolah' => mb_substr(post('asal_sekolah'), 0, 190), 'jurusan_asal' => mb_substr(post('jurusan_asal'), 0, 100),
            'jalur' => mb_substr(post('jalur'), 0, 100), 'gelombang' => mb_substr(post('gelombang'), 0, 60), 'sistem_kuliah' => mb_substr(post('sistem_kuliah'), 0, 60),
            'prodi_id' => isset(prodi_peta()[(int) post('prodi_id')]) ? (int) post('prodi_id') : null,
            'prodi2_id' => isset(prodi_peta()[(int) post('prodi2_id')]) ? (int) post('prodi2_id') : null,
            'lunas' => post('lunas') === '1' ? 1 : 0, 'nim' => mb_substr(post('nim'), 0, 20), 'catatan' => mb_substr(post('catatan'), 0, 1000),
        ];
        $data['jenjang'] = (string) (prodi_peta()[$data['prodi_id']]['jenjang'] ?? '');
        $status = post('status');
        if (isset(STATUS_PENDAFTAR[$status])) {
            $data['status'] = $status;
        }
        $no = mb_substr(post('no_daftar'), 0, 40);
        if ($data['nama'] === '' || (!$pid && $no === '')) {
            flash('galat', 'Nomor pendaftaran dan nama wajib diisi.');
            ke('pendaftar', $pid ? ['aksi' => 'lihat', 'id' => $pid] : []);
        }
        if ($pid) {
            update('pmb_pendaftar', $data, 'id = ?', [$pid]);
            flash('ok', 'Data pendaftar diperbarui.');
        } else {
            if (val('SELECT 1 FROM pmb_pendaftar WHERE periode_id = ? AND no_daftar = ?', [$periode['id'], $no])) {
                flash('galat', 'Nomor pendaftaran sudah ada pada periode ini.');
                ke('pendaftar');
            }
            $pid = insert('pmb_pendaftar', $data + ['periode_id' => $periode['id'], 'no_daftar' => $no, 'tgl_daftar' => date('Y-m-d')]);
            flash('ok', 'Pendaftar ditambahkan.');
        }
        cocokkan_peminat($pid, $data['hp'], $data['email']);
        pmb_catat('simpan_pendaftar', 'pendaftar', $pid, $data['nama']);
        ke('pendaftar', ['aksi' => 'lihat', 'id' => $pid]);
    }
    if ($op === 'massal') {
        $ids = array_slice(array_values(array_filter(array_map('intval', (array) ($_POST['id_pilih'] ?? [])))), 0, 1000);
        $tindakan = post('tindakan');
        if (!$ids) {
            flash('galat', 'Pilih pendaftar terlebih dahulu.');
        } elseif (in_array($tindakan, ['verifikasi', 'daftar_ulang', 'mundur'], true)) {
            $n = q('UPDATE pmb_pendaftar SET status = ? WHERE id IN (' . in_placeholder($ids) . ')', array_merge([$tindakan], $ids))->rowCount();
            flash('ok', $n . ' pendaftar diubah statusnya menjadi ' . STATUS_PENDAFTAR[$tindakan]['label'] . '.');
        } elseif ($tindakan === 'lunas') {
            $n = q('UPDATE pmb_pendaftar SET lunas = 1 WHERE id IN (' . in_placeholder($ids) . ')', $ids)->rowCount();
            flash('ok', $n . ' pendaftar ditandai lunas.');
        } elseif ($tindakan === 'siaran' && boleh_ubah('siaran')) {
            $_SESSION['pmb_pilihan'] = ['pendaftar' => $ids];
            ke('siaran', ['aksi' => 'baru', 'sasaran' => 'pendaftar', 'pilihan' => 1]);
        } elseif ($tindakan === 'hapus' && pmb_admin()) {
            $n = q('DELETE FROM pmb_pendaftar WHERE id IN (' . in_placeholder($ids) . ')', $ids)->rowCount();
            flash('ok', $n . ' pendaftar dihapus.');
            pmb_catat('hapus_pendaftar', 'pendaftar', 0, $n . ' data');
        }
        redirect(pmb_asal(pmb_url('pendaftar')));
    }
    ke('pendaftar');
}

$boleh = boleh_ubah('pendaftar');
$formData = static function (array $p) use ($periode): void { ?>
  <div class="form-grid">
    <div class="form-baris"><label class="fl">No. pendaftaran<?= $p['id'] ? '' : ' <span class="wajib">*</span>' ?></label><input type="text" name="no_daftar" maxlength="40" value="<?= e($p['no_daftar']) ?>" <?= $p['id'] ? 'readonly' : 'required' ?>></div>
    <div class="form-baris"><label class="fl">Nama lengkap <span class="wajib">*</span></label><input type="text" name="nama" maxlength="150" required value="<?= e($p['nama']) ?>"></div>
    <div class="form-baris"><label class="fl">NIK</label><input type="text" name="nik" maxlength="20" inputmode="numeric" value="<?= e($p['nik']) ?>"></div>
    <div class="form-baris"><label class="fl">Jenis kelamin</label><select name="jk"><?= opsi(['L' => 'Laki-laki', 'P' => 'Perempuan'], $p['jk'], '-') ?></select></div>
    <div class="form-baris"><label class="fl">Tempat lahir</label><input type="text" name="tempat_lahir" maxlength="80" value="<?= e($p['tempat_lahir']) ?>"></div>
    <div class="form-baris"><label class="fl">Tanggal lahir</label><input type="date" name="tgl_lahir" value="<?= e((string) $p['tgl_lahir']) ?>"></div>
    <div class="form-baris"><label class="fl">HP / WhatsApp</label><input type="tel" name="hp" maxlength="20" value="<?= e($p['hp'] ? tampil_hp($p['hp']) : '') ?>"></div>
    <div class="form-baris"><label class="fl">Email</label><input type="email" name="email" maxlength="150" value="<?= e($p['email']) ?>"></div>
    <div class="form-baris penuh"><label class="fl">Alamat</label><input type="text" name="alamat" maxlength="300" value="<?= e($p['alamat']) ?>"></div>
    <div class="form-baris"><label class="fl">Kota</label><input type="text" name="kota" maxlength="80" value="<?= e($p['kota']) ?>"></div>
    <div class="form-baris"><label class="fl">Asal sekolah</label><input type="text" name="asal_sekolah" maxlength="190" value="<?= e($p['asal_sekolah']) ?>"></div>
    <div class="form-baris"><label class="fl">Jurusan di sekolah</label><input type="text" name="jurusan_asal" maxlength="100" value="<?= e($p['jurusan_asal']) ?>"></div>
    <div class="form-baris"><label class="fl">Jalur</label><input type="text" name="jalur" maxlength="100" list="dJalur" value="<?= e($p['jalur']) ?>">
      <datalist id="dJalur"><?php foreach (rows('SELECT nama FROM pmb_jalur WHERE aktif = 1 ORDER BY urut') as $j): ?><option value="<?= e($j['nama']) ?>"><?php endforeach; ?></datalist></div>
    <div class="form-baris"><label class="fl">Gelombang</label><input type="text" name="gelombang" maxlength="60" list="dGel" value="<?= e($p['gelombang']) ?>">
      <datalist id="dGel"><?php foreach (rows('SELECT nama FROM pmb_gelombang WHERE periode_id = ? ORDER BY urut', [$periode['id']]) as $g): ?><option value="<?= e($g['nama']) ?>"><?php endforeach; ?></datalist></div>
    <div class="form-baris"><label class="fl">Sistem kuliah</label><input type="text" name="sistem_kuliah" maxlength="60" list="dSis" value="<?= e($p['sistem_kuliah']) ?>"><datalist id="dSis"><option value="Reguler A"><option value="Reguler B"><option value="Reguler C"></datalist></div>
    <div class="form-baris"><label class="fl">Program studi pilihan 1</label><select name="prodi_id"><?= opsi_prodi((int) $p['prodi_id']) ?></select></div>
    <div class="form-baris"><label class="fl">Program studi pilihan 2</label><select name="prodi2_id"><?= opsi_prodi((int) $p['prodi2_id'], '— Tidak ada —') ?></select></div>
    <div class="form-baris"><label class="fl">Status</label><select name="status"><?= opsi(STATUS_PENDAFTAR, $p['status']) ?></select></div>
    <div class="form-baris"><label class="fl">NIM</label><input type="text" name="nim" maxlength="20" value="<?= e($p['nim']) ?>"></div>
    <div class="form-baris"><label class="fl">&nbsp;</label><label class="cek"><input type="checkbox" name="lunas" value="1" <?= $p['lunas'] ? 'checked' : '' ?>> <span>Biaya formulir lunas</span></label></div>
    <div class="form-baris penuh"><label class="fl">Catatan</label><textarea name="catatan" rows="2" maxlength="1000"><?= e($p['catatan']) ?></textarea></div>
  </div>
<?php };

if ($aksi === 'lihat' || ($aksi === 'baru' && $boleh)) {
    $p = $aksi === 'lihat' ? row('SELECT * FROM pmb_pendaftar WHERE id = ?', [$id]) : null;
    if ($aksi === 'lihat' && !$p) {
        flash('galat', 'Pendaftar tidak ditemukan.');
        ke('pendaftar');
    }
    $p ??= ['id' => 0, 'no_daftar' => '', 'nama' => '', 'nik' => '', 'jk' => '', 'tempat_lahir' => '', 'tgl_lahir' => null, 'hp' => '', 'email' => '', 'alamat' => '', 'kota' => '',
        'asal_sekolah' => '', 'jurusan_asal' => '', 'jalur' => '', 'gelombang' => '', 'sistem_kuliah' => '', 'prodi_id' => 0, 'prodi2_id' => 0, 'status' => 'daftar', 'nim' => '', 'lunas' => 0, 'catatan' => ''];
    $subjudul = $p['id'] ? $p['no_daftar'] . ' · ' . $p['nama'] : 'Tambah manual (umumnya lewat impor Excel)';
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('pendaftar')) . '">' . pmb_ikon('kiri', 15) . ' Daftar pendaftar</a>';
    if (!$p['id']) {
        echo '<form method="post" class="kartu">' . csrf_field() . '<input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="0"><div class="kartu-kepala"><h2>Pendaftar baru</h2></div><div class="kartu-isi">';
        $formData($p);
        echo '<div class="pmb-aksi-form"><button class="btn btn-utama" type="submit">' . pmb_ikon('simpan', 15) . ' Simpan</button></div></div></form>';
        return;
    }
    if ($p['hp']) {
        $aksiKepala .= '<a class="btn btn-garis" href="' . e(wa_tautan($p['hp'])) . '" target="_blank" rel="noopener">' . pmb_ikon('pesan', 15) . ' WhatsApp</a>';
    }
    if ($boleh) {
        $aksiKepala .= '<button class="btn btn-utama" type="button" data-buka="tiraiUbah">' . pmb_ikon('ubah', 15) . ' Ubah data</button>';
    }
    $kontak = rows('SELECT * FROM pmb_kontak WHERE pendaftar_id = ? OR (peminat_id IS NOT NULL AND peminat_id = ?) ORDER BY waktu DESC LIMIT 50', [$p['id'], (int) $p['peminat_id']]);
    $peminat = $p['peminat_id'] ? row('SELECT p.*, m.nama AS mitra FROM pmb_peminat p LEFT JOIN pmb_mitra m ON m.id = p.mitra_id WHERE p.id = ?', [$p['peminat_id']]) : null;
    $nilai = nilai_pendaftar([$p['id']])[$p['id']] ?? [];
    $kes = row('SELECT * FROM pmb_kesehatan WHERE pendaftar_id = ?', [$p['id']]);
    $waw = row('SELECT * FROM pmb_wawancara WHERE pendaftar_id = ?', [$p['id']]);
    $jadwal = rows('SELECT j.*, s.hadir FROM pmb_peserta s JOIN pmb_jadwal j ON j.id = s.jadwal_id WHERE s.pendaftar_id = ? ORDER BY j.tanggal', [$p['id']]);
    $asli = (array) json_decode((string) $p['data_asli'], true);
    ?>
    <div class="pmb-dua pmb-dua-lebar">
      <div>
        <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('profil', 18) ?> <?= e($p['nama']) ?></h2><p class="ket"><code><?= e($p['no_daftar']) ?></code> · daftar <?= e(tanggal_pendek($p['tgl_daftar'])) ?></p></div>
          <div><?= lencana_dari(STATUS_PENDAFTAR, $p['status']) ?> <?= $p['lunas'] ? lencana('Lunas', 'hijau') : lencana('Belum lunas', 'abu') ?></div></div>
          <div class="kartu-isi"><dl class="rinci">
            <dt>NIK</dt><dd><?= e($p['nik'] ?: '-') ?></dd>
            <dt>Jenis kelamin</dt><dd><?= ['L' => 'Laki-laki', 'P' => 'Perempuan'][$p['jk']] ?? '-' ?></dd>
            <dt>Tempat, tanggal lahir</dt><dd><?= e(trim($p['tempat_lahir'] . ', ' . ($p['tgl_lahir'] ? tgl_indo($p['tgl_lahir']) : ''), ', ') ?: '-') ?></dd>
            <dt>HP / WhatsApp</dt><dd><?= $p['hp'] ? e(tampil_hp($p['hp'])) : '-' ?></dd>
            <dt>Email</dt><dd><?= e($p['email'] ?: '-') ?></dd>
            <dt>Alamat</dt><dd><?= e(trim($p['alamat'] . ', ' . $p['kota'], ', ') ?: '-') ?></dd>
            <dt>Asal sekolah</dt><dd><?= e(trim($p['asal_sekolah'] . ($p['jurusan_asal'] ? ' (' . $p['jurusan_asal'] . ')' : '')) ?: '-') ?><?= $p['tahun_lulus'] ? ' · lulus ' . (int) $p['tahun_lulus'] : '' ?></dd>
            <dt>Jalur / gelombang</dt><dd><?= e(trim($p['jalur'] . ' / ' . $p['gelombang'], ' /') ?: '-') ?><?= $p['sistem_kuliah'] ? ' · ' . e($p['sistem_kuliah']) : '' ?></dd>
            <dt>Pilihan 1</dt><dd><?= e(prodi_nama($p['prodi_id'], $p['prodi_teks'] ?: '-')) ?></dd>
            <dt>Pilihan 2</dt><dd><?= e(prodi_nama($p['prodi2_id'])) ?></dd>
            <?php if ($p['diputuskan']): ?><dt>Keputusan</dt><dd><?= lencana_dari(STATUS_PENDAFTAR, $p['status']) ?> <?= $p['prodi_lulus_id'] ? e(prodi_nama($p['prodi_lulus_id'])) : '' ?><br><span class="lemah kecil"><?= e(tgl_indo($p['diputuskan'], true)) ?> oleh <?= e(nama_pengguna((int) $p['diputuskan_oleh'])) ?></span></dd><?php endif; ?>
            <?php if ($p['nim']): ?><dt>NIM</dt><dd><?= e($p['nim']) ?></dd><?php endif; ?>
            <?php if ($p['catatan']): ?><dt>Catatan</dt><dd><?= nl2br(e($p['catatan'])) ?></dd><?php endif; ?>
          </dl></div></div>
        <?php if ($asli): ?><div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('tabel', 18) ?> Data asli dari berkas impor</h2><p class="ket">Seluruh kolom Excel disimpan apa adanya</p></div></div>
          <div class="kartu-isi"><details><summary>Tampilkan <?= count($asli) ?> kolom</summary><dl class="rinci"><?php foreach ($asli as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= e(is_scalar($v) ? (string) $v : '') ?></dd><?php endforeach; ?></dl></details></div></div><?php endif; ?>
      </div>
      <div>
        <?php if (boleh_lihat('tes')): ?><div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('topi', 18) ?> Hasil seleksi</h2></div><div class="kartu-isi">
          <?php $t = nilai_berbobot($nilai, 'tulis'); $w = nilai_berbobot($nilai, 'wawancara'); ?>
          <dl class="rinci">
            <dt>Tes tulis</dt><dd><?= $t === null ? '<span class="lemah">belum lengkap</span>' : '<b>' . nilai_teks($t) . '</b>' ?></dd>
            <dt>Wawancara</dt><dd><?= $w === null ? '<span class="lemah">belum lengkap</span>' : '<b>' . nilai_teks($w) . '</b>' ?><?= $waw && $waw['rekomendasi'] ? ' · ' . e(REKOMENDASI_WAWANCARA[$waw['rekomendasi']]) : '' ?></dd>
            <?php if (boleh_kesehatan()): ?><dt>Kesehatan</dt><dd><?= lencana_dari(HASIL_KESEHATAN, $kes['hasil'] ?? '') ?></dd><?php endif; ?>
            <dt>Jadwal</dt><dd><?php if (!$jadwal): ?>-<?php endif; foreach ($jadwal as $j): ?><div><?= e($j['nama']) ?> · <?= e(tanggal_pendek($j['tanggal'])) ?><?= $j['hadir'] === null ? '' : ($j['hadir'] ? ' ✓ hadir' : ' ✗ tidak hadir') ?></div><?php endforeach; ?></dd>
          </dl></div></div><?php endif; ?>
        <?php if ($peminat): ?><div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('target', 18) ?> Berasal dari peminat</h2></div><div class="kartu-isi">
          <a href="<?= e(pmb_url('peminat', ['aksi' => 'lihat', 'id' => $peminat['id']])) ?>"><b><?= e($peminat['nama']) ?></b></a>
          <p class="kecil lemah"><?= e(SUMBER_PEMINAT[$peminat['sumber']] ?? $peminat['sumber']) ?><?= $peminat['mitra'] ? ' · ' . e($peminat['mitra']) : '' ?> · <?= e(tanggal_pendek($peminat['dibuat'])) ?></p></div></div><?php endif; ?>
        <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('telepon', 18) ?> Riwayat kontak</h2></div><div class="kartu-isi">
          <?php if (!$kontak): ?><?= sel_kosong('Belum ada kontak') ?><?php else: ?><ul class="pmb-riwayat"><?php foreach ($kontak as $k): ?><li><b><?= e(ucfirst($k['kanal'])) ?></b> · <?= e(str_replace('_', ' ', $k['hasil'])) ?><?= $k['catatan'] ? '<br>' . e($k['catatan']) : '' ?><small><?= e(tgl_indo($k['waktu'], true)) ?> · <?= e(nama_pengguna((int) $k['petugas_id'])) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
        </div></div>
      </div>
    </div>
    <?php if ($boleh): ?><div class="tirai" id="tiraiUbah" hidden><div class="modal lebar"><form method="post">
      <?= csrf_field() ?><input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
      <div class="modal-kepala"><h2>Ubah data pendaftar</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
      <div class="modal-isi"><?php $formData($p); ?></div>
      <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
    </form></div></div><?php endif;
    return;
}

// ---------- daftar ----------
$saring = [
    'cari' => get('cari'), 'status' => isset(STATUS_PENDAFTAR[get('status')]) ? get('status') : '', 'prodi' => (int) get('prodi') ?: '',
    'jalur' => get('jalur'), 'gelombang' => get('gelombang'), 'lunas' => in_array(get('lunas'), ['0', '1'], true) ? get('lunas') : '',
];
[$where, $par] = saring_pendaftar($saring, (int) $periode['id']);
$total = (int) val("SELECT COUNT(*) FROM pmb_pendaftar p WHERE $where", $par);
[$off, $per, $hal, $jh] = pmb_paginasi($total, 50);
$daftar = rows("SELECT p.* FROM pmb_pendaftar p WHERE $where ORDER BY p.tgl_daftar DESC, p.id DESC LIMIT $per OFFSET $off", $par);
$rekap = row("SELECT COUNT(*) AS total, SUM(lunas) AS lunas, SUM(status IN ('lulus','daftar_ulang')) AS lulus, SUM(status = 'daftar_ulang') AS ulang, SUM(hp <> '') AS wa
                FROM pmb_pendaftar WHERE periode_id = ?", [$periode['id']]);
$pilihan = static fn (string $kolom): array => array_column(rows("SELECT DISTINCT $kolom AS v FROM pmb_pendaftar WHERE periode_id = ? AND $kolom <> '' ORDER BY $kolom", [$periode['id']]), 'v', 'v');
$q = array_filter($saring, static fn ($v) => $v !== '');
if ($boleh) {
    $aksiKepala = '<a class="btn btn-utama" href="' . e(pmb_url('impor', ['jenis' => 'pendaftar'])) . '">' . pmb_ikon('impor', 15) . ' Impor Excel Sevima</a>'
        . '<a class="btn btn-garis" href="' . e(pmb_url('pendaftar', ['aksi' => 'baru'])) . '">' . pmb_ikon('tambah', 15) . ' Tambah manual</a>';
}
$aksiKepala .= '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'pendaftar'] + $q)) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor data</a>'
    . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'olah'] + $q)) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor olahan (+hasil tes)</a>'
    . (boleh_lihat('siaran') ? '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'wa'] + $q)) . '">' . pmb_ikon('pesan', 15) . ' Ekspor nomor WA</a>' : '');
?>
<div class="grid-stat">
  <div class="stat"><span class="ik"><?= pmb_ikon('grup', 22) ?></span><div><div class="label">Pendaftar</div><div class="nilai"><?= angka($rekap['total']) ?></div><div class="ket">PMB <?= e($periode['nama']) ?></div></div></div>
  <div class="stat toska"><span class="ik"><?= pmb_ikon('uang', 22) ?></span><div><div class="label">Formulir lunas</div><div class="nilai"><?= angka($rekap['lunas'] ?? 0) ?></div><div class="ket"><?= persen($rekap['lunas'] ?? 0, $rekap['total']) ?></div></div></div>
  <div class="stat biru"><span class="ik"><?= pmb_ikon('topi', 22) ?></span><div><div class="label">Lulus</div><div class="nilai"><?= angka($rekap['lulus'] ?? 0) ?></div><div class="ket"><?= angka($rekap['ulang'] ?? 0) ?> daftar ulang</div></div></div>
  <div class="stat emas"><span class="ik"><?= pmb_ikon('pesan', 22) ?></span><div><div class="label">Punya nomor WA</div><div class="nilai"><?= angka($rekap['wa'] ?? 0) ?></div></div></div>
</div>
<form method="get" class="saring">
  <input type="hidden" name="h" value="pendaftar">
  <div class="form-baris" style="flex:1"><label class="fl">Cari</label><input type="search" name="cari" value="<?= e($saring['cari']) ?>" placeholder="Nama, no. daftar, HP, email, sekolah"></div>
  <div class="form-baris"><label class="fl">Program studi</label><select name="prodi" data-auto-kirim><?= opsi_prodi((int) $saring['prodi'], 'Semua prodi') ?></select></div>
  <div class="form-baris"><label class="fl">Status</label><select name="status" data-auto-kirim><?= opsi(STATUS_PENDAFTAR, $saring['status'], 'Semua status') ?></select></div>
  <div class="form-baris"><label class="fl">Jalur</label><select name="jalur" data-auto-kirim><?= opsi($pilihan('jalur'), $saring['jalur'], 'Semua jalur') ?></select></div>
  <div class="form-baris"><label class="fl">Gelombang</label><select name="gelombang" data-auto-kirim><?= opsi($pilihan('gelombang'), $saring['gelombang'], 'Semua') ?></select></div>
  <div class="form-baris"><label class="fl">Pembayaran</label><select name="lunas" data-auto-kirim><?= opsi(['1' => 'Lunas', '0' => 'Belum'], $saring['lunas'], 'Semua') ?></select></div>
  <button class="btn btn-garis" type="submit"><?= pmb_ikon('cari', 15) ?> Cari</button>
</form>
<form method="post" class="kartu">
  <?= csrf_field() ?><input type="hidden" name="op" value="massal">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('grup', 18) ?> Data pendaftar</h2><p class="ket"><?= angka($total) ?> data<?= $q ? ' (tersaring)' : '' ?></p></div>
    <?php if ($boleh || boleh_ubah('siaran')): ?><div class="aksi no-cetak">
      <span class="kecil"><b data-jumlah-pilih="id_pilih[]">0</b> dipilih</span>
      <select name="tindakan" aria-label="Tindakan massal">
        <?php if (boleh_ubah('siaran')): ?><option value="siaran">Kirim siaran WhatsApp</option><?php endif; ?>
        <?php if ($boleh): ?><option value="verifikasi">Tandai berkas lengkap</option><option value="lunas">Tandai formulir lunas</option><option value="daftar_ulang">Tandai daftar ulang</option><option value="mundur">Tandai mengundurkan diri</option><?php endif; ?>
        <?php if (pmb_admin()): ?><option value="hapus">Hapus data terpilih</option><?php endif; ?>
      </select>
      <button class="btn btn-utama btn-kecil" type="submit" data-butuh-pilihan data-konfirmasi="Jalankan tindakan untuk data yang dipilih?" data-gaya="utama">Jalankan</button>
    </div><?php endif; ?></div>
  <?php if (!$daftar): ?><?= sel_kosong($q ? 'Tidak ada data yang cocok' : 'Belum ada data pendaftar', $q ? '' : 'Ekspor data pendaftar dari Sevima ke Excel, lalu klik "Impor Excel Sevima".') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th class="kolom-no"><input type="checkbox" data-pilih-semua="id_pilih[]" aria-label="Pilih semua"></th><th>No. daftar</th><th>Nama</th><th>Program studi</th><th>Asal sekolah</th><th>Jalur / gelombang</th><th>HP / email</th><th>Status</th><th class="kolom-aksi no-cetak">Aksi</th></tr></thead>
    <tbody><?php foreach ($daftar as $p): ?><tr>
      <td class="kolom-no"><input type="checkbox" name="id_pilih[]" value="<?= (int) $p['id'] ?>"></td>
      <td class="nowrap"><code><?= e($p['no_daftar']) ?></code><span class="sub"><?= e(tanggal_pendek($p['tgl_daftar'])) ?></span></td>
      <td><a href="<?= e(pmb_url('pendaftar', ['aksi' => 'lihat', 'id' => $p['id']])) ?>"><b><?= e($p['nama']) ?></b></a><?= $p['peminat_id'] ? '<span class="sub">dari peminat</span>' : '' ?></td>
      <td><?= e(prodi_nama($p['prodi_id'], $p['prodi_teks'] ?: '-')) ?></td><td><?= e($p['asal_sekolah'] ?: '-') ?><span class="sub"><?= e($p['kota']) ?></span></td>
      <td><?= e($p['jalur'] ?: '-') ?><span class="sub"><?= e($p['gelombang']) ?></span></td>
      <td class="nowrap"><?= $p['hp'] ? e(tampil_hp($p['hp'])) : '-' ?><span class="sub"><?= e($p['email']) ?></span></td>
      <td><?= lencana_dari(STATUS_PENDAFTAR, $p['status']) ?><span class="sub"><?= $p['lunas'] ? 'Lunas' : 'Belum lunas' ?></span></td>
      <td class="no-cetak"><div class="aksi-baris"><?php if ($p['hp']): ?><a class="btn btn-hantu btn-ikon" href="<?= e(wa_tautan($p['hp'])) ?>" target="_blank" rel="noopener" title="WhatsApp"><?= pmb_ikon('pesan', 15) ?></a><?php endif; ?>
        <a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('pendaftar', ['aksi' => 'lihat', 'id' => $p['id']])) ?>" title="Buka"><?= pmb_ikon('mata', 15) ?></a></div></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?= nav_halaman($hal, $jh, $total) ?>
  <?php endif; ?>
</form>

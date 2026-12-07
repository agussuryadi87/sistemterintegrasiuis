<?php
/** Referensi PMB: informasi umum, periode, program studi, jalur, gelombang, dan komponen tes. */
$tab = get('tab', 'umum');
$tabAda = ['umum' => 'Umum', 'periode' => 'Periode', 'prodi' => 'Program Studi', 'jalur' => 'Jalur', 'gelombang' => 'Gelombang', 'komponen' => 'Komponen Tes'];
if (!isset($tabAda[$tab])) {
    $tab = 'umum';
}
$periode = periode_pilih();

if (adalah_post()) {
    wajib_ubah('atur');
    $op = post('op');
    $id = (int) post('id');
    try {
        if ($op === 'umum') {
            $alamat = rtrim(post('alamat_publik'), '/');
            if ($alamat !== '' && !preg_match('~^https?://[^\s?#]+$~i', $alamat)) {
                flash('galat', 'Alamat publik harus diawali http:// atau https://.');
                ke('referensi');
            }
            simpan_pengaturan('alamat_publik', $alamat);
            simpan_pengaturan('kontak_pmb', mb_substr(post('kontak_pmb'), 0, 30));
            simpan_pengaturan('link_daftar', filter_var(post('link_daftar'), FILTER_VALIDATE_URL) ? post('link_daftar') : 'https://pmb.uis.ac.id');
            $bt = max(0, min(100, (float) post('bobot_tulis')));
            simpan_pengaturan('bobot_tulis', (string) $bt);
            simpan_pengaturan('bobot_wawancara', (string) (100 - $bt));
            simpan_pengaturan('skl_catatan', mb_substr(post('skl_catatan'), 0, 800));
        } elseif ($op === 'periode') {
            $ta = post('tahun_akademik');
            if (!preg_match('~^20\d{2}/20\d{2}$~', $ta)) {
                flash('galat', 'Tahun akademik ditulis seperti 2027/2028.');
                ke('referensi', ['tab' => 'periode']);
            }
            $sm = post('semester') === 'genap' ? 'genap' : 'gasal';
            $d = ['tahun_akademik' => $ta, 'semester' => $sm, 'nama' => $ta . ' ' . ucfirst($sm), 'mulai' => tanggal_sah(post('mulai')) ? post('mulai') : null, 'selesai' => tanggal_sah(post('selesai')) ? post('selesai') : null];
            $id ? update('pmb_periode', $d, 'id = ?', [$id]) : insert('pmb_periode', $d);
        } elseif ($op === 'aktifkan') {
            q('UPDATE pmb_periode SET aktif = (id = ?)', [$id]);
            $_SESSION['pmb_periode'] = $id;
        } elseif ($op === 'prodi') {
            $d = ['kode' => mb_substr(post('kode'), 0, 10), 'nama' => mb_substr(post('nama'), 0, 120), 'jenjang' => in_array(post('jenjang'), ['D3', 'D4', 'S1', 'S2', 'S3', 'Profesi'], true) ? post('jenjang') : 'S1',
                'fakultas' => mb_substr(post('fakultas'), 0, 120), 'kuota' => max(0, (int) post('kuota')), 'target' => max(0, (int) post('target')),
                'nilai_min' => max(0, min(100, (float) str_replace(',', '.', post('nilai_min')))), 'syarat_warna' => post('syarat_warna') === '1' ? 1 : 0, 'aktif' => post('aktif') === '1' ? 1 : 0, 'urut' => (int) post('urut')];
            if ($d['kode'] === '' || $d['nama'] === '') {
                flash('galat', 'Kode dan nama program studi wajib diisi.');
                ke('referensi', ['tab' => 'prodi']);
            }
            $id ? update('pmb_prodi', $d, 'id = ?', [$id]) : insert('pmb_prodi', $d);
        } elseif ($op === 'jalur') {
            $d = ['nama' => mb_substr(post('nama'), 0, 100), 'kelompok' => mb_substr(post('kelompok'), 0, 60), 'aktif' => post('aktif') === '1' ? 1 : 0, 'urut' => (int) post('urut')];
            if ($d['nama'] !== '') {
                $id ? update('pmb_jalur', $d, 'id = ?', [$id]) : insert('pmb_jalur', $d);
            }
        } elseif ($op === 'gelombang') {
            $d = ['nama' => mb_substr(post('nama'), 0, 60), 'mulai' => tanggal_sah(post('mulai')) ? post('mulai') : null, 'selesai' => tanggal_sah(post('selesai')) ? post('selesai') : null, 'biaya' => max(0, (int) preg_replace('/\D/', '', post('biaya'))), 'urut' => (int) post('urut')];
            if ($d['nama'] !== '') {
                $id ? update('pmb_gelombang', $d, 'id = ?', [$id]) : insert('pmb_gelombang', $d + ['periode_id' => $periode['id']]);
            }
        } elseif ($op === 'hapus_gelombang') {
            q('DELETE FROM pmb_gelombang WHERE id = ?', [$id]);
        } elseif ($op === 'komponen') {
            $d = ['jenis' => post('jenis') === 'wawancara' ? 'wawancara' : 'tulis', 'nama' => mb_substr(post('nama'), 0, 80), 'bobot' => max(0, min(100, (float) str_replace(',', '.', post('bobot')))), 'aktif' => post('aktif') === '1' ? 1 : 0, 'urut' => (int) post('urut')];
            if ($d['nama'] !== '') {
                $id ? update('pmb_komponen', $d, 'id = ?', [$id]) : insert('pmb_komponen', $d);
            }
        }
        pmb_catat('referensi', $op, $id);
        flash('ok', 'Referensi disimpan.');
    } catch (PDOException $ex) {
        flash('galat', $ex->getCode() === '23000' ? 'Data yang sama sudah ada.' : 'Gagal menyimpan.');
        error_log($ex->getMessage());
    }
    ke('referensi', ['tab' => $tab]);
}

$tombol = static fn (string $modal, array $d, string $label = 'Ubah'): string => '<button class="btn btn-hantu btn-ikon" type="button" title="' . $label . '" data-buka="' . $modal . '" data-reset data-isi=\'' . e(json_encode($d)) . '\'>' . pmb_ikon('ubah', 15) . '</button>';
$kepalaModal = static fn (string $id, string $op, string $judul): string => '<div class="tirai" id="' . $id . '" hidden><div class="modal"><form method="post" action="' . e(pmb_url('referensi', ['tab' => get('tab', 'umum')])) . '">' . csrf_field() . '<input type="hidden" name="op" value="' . $op . '"><input type="hidden" name="id" value=""><div class="modal-kepala"><h2>' . $judul . '</h2><button type="button" class="tutup" data-tutup aria-label="Tutup">' . pmb_ikon('tutup', 16) . '</button></div><div class="modal-isi">';
$kakiModal = '</div><div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama">' . pmb_ikon('simpan', 15) . ' Simpan</button></div></form></div></div>';
$tambah = static fn (string $modal, array $d, string $label): string => '<button class="btn btn-utama btn-kecil" type="button" data-buka="' . $modal . '" data-reset data-isi=\'' . e(json_encode($d)) . '\'>' . pmb_ikon('tambah', 14) . ' ' . $label . '</button>';
?>
<nav class="tab"><?php foreach ($tabAda as $k => $l): ?><a href="<?= e(pmb_url('referensi', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'aktif' : '' ?>"><?= $l ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'umum'): [$bt, $bw] = bobot_akhir(); ?>
<form method="post" class="kartu"><?= csrf_field() ?><input type="hidden" name="op" value="umum">
  <div class="kartu-kepala"><h2><?= pmb_ikon('atur', 18) ?> Pengaturan umum</h2></div><div class="kartu-isi"><div class="form-grid">
    <div class="form-baris penuh"><label class="fl">Alamat publik sistem (untuk link & QR biodata)</label><input type="text" name="alamat_publik" value="<?= e(pengaturan('alamat_publik')) ?>" placeholder="mis. http://192.168.1.10/SistemTerintegrasiUIS atau https://siti.uis.ac.id">
      <span class="kecil lemah">Kosong = mengikuti alamat yang sedang dibuka (<?= e(pmb_url_publik('biodata', ['k' => '…'])) ?>)</span></div>
    <div class="form-baris"><label class="fl">WhatsApp Panitia PMB</label><input type="text" name="kontak_pmb" maxlength="30" value="<?= e(pmb_info('kontak_pmb')) ?>"></div>
    <div class="form-baris"><label class="fl">Link pendaftaran online</label><input type="text" name="link_daftar" value="<?= e(pmb_info('link_daftar')) ?>"></div>
    <div class="form-baris"><label class="fl">Bobot tes tulis (%) — wawancara <?= nilai_teks($bw) ?>%</label><input type="number" name="bobot_tulis" min="0" max="100" value="<?= e((string) $bt) ?>"></div>
    <div class="form-baris penuh"><label class="fl">Catatan pada surat hasil seleksi (lulus)</label><textarea name="skl_catatan" rows="3" maxlength="800"><?= e(pengaturan('skl_catatan', 'Selanjutnya Saudara diharapkan melakukan daftar ulang sesuai jadwal yang ditetapkan. Surat keterangan ini dipakai sebagai salah satu syarat daftar ulang.')) ?></textarea></div>
  </div><button class="btn btn-utama" type="submit"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div></form>

<?php elseif ($tab === 'periode'): ?>
<div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('kalender', 18) ?> Periode PMB</h2></div><div class="aksi"><?= $tambah('mPeriode', ['id' => '', 'tahun_akademik' => '', 'semester' => 'gasal', 'mulai' => '', 'selesai' => ''], 'Periode baru') ?></div></div>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Periode</th><th>Mulai</th><th>Selesai</th><th class="tengah">Pendaftar</th><th class="tengah">Peminat</th><th>Status</th><th class="kolom-aksi"></th></tr></thead><tbody>
  <?php foreach (periode_semua() as $p): ?><tr><td><b><?= e($p['nama']) ?></b></td><td><?= e(tanggal_pendek($p['mulai'])) ?></td><td><?= e(tanggal_pendek($p['selesai'])) ?></td><td class="tengah"><?= angka(val('SELECT COUNT(*) FROM pmb_pendaftar WHERE periode_id = ?', [$p['id']])) ?></td><td class="tengah"><?= angka(val('SELECT COUNT(*) FROM pmb_peminat WHERE periode_id = ?', [$p['id']])) ?></td>
    <td><?= $p['aktif'] ? lencana('Aktif', 'hijau') : '' ?></td><td><div class="aksi-baris"><?php if (!$p['aktif']): ?><form method="post" data-konfirmasi="Jadikan <?= e($p['nama']) ?> periode aktif? Surat dan link baru memakai periode ini." data-gaya="utama"><?= csrf_field() ?><input type="hidden" name="op" value="aktifkan"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn btn-garis btn-kecil" type="submit">Aktifkan</button></form><?php endif; ?>
    <?= $tombol('mPeriode', ['id' => $p['id'], 'tahun_akademik' => $p['tahun_akademik'], 'semester' => $p['semester'], 'mulai' => $p['mulai'], 'selesai' => $p['selesai']]) ?></div></td></tr><?php endforeach; ?></tbody></table></div></div>
<?= $kepalaModal('mPeriode', 'periode', 'Periode PMB') ?>
  <div class="form-baris"><label class="fl">Tahun akademik</label><input type="text" name="tahun_akademik" placeholder="2028/2029" required></div>
  <div class="form-baris"><label class="fl">Semester</label><select name="semester"><option value="gasal">Gasal</option><option value="genap">Genap</option></select></div>
  <div class="form-grid"><div class="form-baris mb0"><label class="fl">Mulai</label><input type="date" name="mulai"></div><div class="form-baris mb0"><label class="fl">Selesai</label><input type="date" name="selesai"></div></div>
<?= $kakiModal ?>

<?php elseif ($tab === 'prodi'): ?>
<div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('topi', 18) ?> Program studi</h2><p class="ket">Kuota, target, dan batas nilai kelulusan</p></div><div class="aksi"><?= $tambah('mProdi', ['id' => '', 'jenjang' => 'S1', 'kuota' => 0, 'target' => 0, 'nilai_min' => 60, 'aktif' => 1, 'urut' => 50], 'Prodi baru') ?></div></div>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Kode</th><th>Program studi</th><th>Fakultas</th><th class="tengah">Kuota</th><th class="tengah">Target</th><th class="tengah">Batas nilai</th><th>Syarat</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach (prodi_semua(false) as $p): ?><tr<?= $p['aktif'] ? '' : ' class="pmb-pudar"' ?>><td><code><?= e($p['kode']) ?></code></td><td><b><?= e($p['nama']) ?></b></td><td><?= e($p['fakultas']) ?></td><td class="tengah"><?= (int) $p['kuota'] ?: '∞' ?></td><td class="tengah"><?= (int) $p['target'] ?></td><td class="tengah"><?= nilai_teks($p['nilai_min']) ?></td><td><?= $p['syarat_warna'] ? lencana('Tidak buta warna', 'emas') : '-' ?></td><td><?= $p['aktif'] ? 'Aktif' : 'Nonaktif' ?></td>
    <td><?= $tombol('mProdi', array_intersect_key($p, array_flip(['id', 'kode', 'nama', 'jenjang', 'fakultas', 'kuota', 'target', 'nilai_min', 'syarat_warna', 'aktif', 'urut']))) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?= $kepalaModal('mProdi', 'prodi', 'Program studi') ?>
  <div class="form-grid"><div class="form-baris"><label class="fl">Kode PDDikti</label><input type="text" name="kode" maxlength="10" required></div><div class="form-baris"><label class="fl">Jenjang</label><select name="jenjang"><?php foreach (['D3', 'D4', 'S1', 'S2', 'S3', 'Profesi'] as $j): ?><option><?= $j ?></option><?php endforeach; ?></select></div></div>
  <div class="form-baris"><label class="fl">Nama program studi</label><input type="text" name="nama" maxlength="120" required></div>
  <div class="form-baris"><label class="fl">Fakultas</label><input type="text" name="fakultas" maxlength="120" list="dFak"><datalist id="dFak"><?php foreach (array_unique(array_column(prodi_semua(false), 'fakultas')) as $f): ?><option value="<?= e($f) ?>"><?php endforeach; ?></datalist></div>
  <div class="form-grid"><div class="form-baris"><label class="fl">Kuota (0 = tanpa batas)</label><input type="number" name="kuota" min="0"></div><div class="form-baris"><label class="fl">Target pendaftar</label><input type="number" name="target" min="0"></div>
    <div class="form-baris"><label class="fl">Batas nilai lulus</label><input type="text" name="nilai_min" inputmode="decimal"></div><div class="form-baris"><label class="fl">Urutan tampil</label><input type="number" name="urut"></div></div>
  <label class="cek"><input type="checkbox" name="syarat_warna" value="1"> <span>Mensyaratkan tidak buta warna</span></label>
  <label class="cek"><input type="checkbox" name="aktif" value="1"> <span>Aktif (dibuka)</span></label>
<?= $kakiModal ?>

<?php elseif ($tab === 'jalur'): ?>
<div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('panah', 18) ?> Jalur pendaftaran</h2></div><div class="aksi"><?= $tambah('mJalur', ['id' => '', 'kelompok' => 'Peserta Didik Baru', 'aktif' => 1, 'urut' => 20], 'Jalur baru') ?></div></div>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Jalur</th><th>Kelompok</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach (rows('SELECT * FROM pmb_jalur ORDER BY urut, nama') as $j): ?><tr<?= $j['aktif'] ? '' : ' class="pmb-pudar"' ?>><td><b><?= e($j['nama']) ?></b></td><td><?= e($j['kelompok']) ?></td><td><?= $j['aktif'] ? 'Aktif' : 'Nonaktif' ?></td><td><?= $tombol('mJalur', $j) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?= $kepalaModal('mJalur', 'jalur', 'Jalur') ?>
  <div class="form-baris"><label class="fl">Nama jalur</label><input type="text" name="nama" maxlength="100" required></div><div class="form-baris"><label class="fl">Kelompok</label><input type="text" name="kelompok" maxlength="60"></div>
  <div class="form-baris"><label class="fl">Urutan</label><input type="number" name="urut"></div><label class="cek"><input type="checkbox" name="aktif" value="1"> <span>Aktif</span></label>
<?= $kakiModal ?>

<?php elseif ($tab === 'gelombang'): ?>
<div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('jam', 18) ?> Gelombang · PMB <?= e($periode['nama']) ?></h2><p class="ket">Ganti periode di kepala halaman</p></div><div class="aksi"><?= $tambah('mGel', ['id' => '', 'biaya' => 0, 'urut' => 10], 'Gelombang baru') ?></div></div>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Gelombang</th><th>Mulai</th><th>Selesai</th><th class="angka">Biaya formulir</th><th></th></tr></thead><tbody>
  <?php foreach (rows('SELECT * FROM pmb_gelombang WHERE periode_id = ? ORDER BY urut, nama', [$periode['id']]) as $g): ?><tr><td><b><?= e($g['nama']) ?></b></td><td><?= e(tanggal_pendek($g['mulai'])) ?></td><td><?= e(tanggal_pendek($g['selesai'])) ?></td><td class="angka"><?= rupiah($g['biaya']) ?></td>
    <td><div class="aksi-baris"><?= $tombol('mGel', ['id' => $g['id'], 'nama' => $g['nama'], 'mulai' => $g['mulai'], 'selesai' => $g['selesai'], 'biaya' => $g['biaya'], 'urut' => $g['urut']]) ?><form method="post" data-konfirmasi="Hapus gelombang ini?"><?= csrf_field() ?><input type="hidden" name="op" value="hapus_gelombang"><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><button class="btn btn-hantu btn-ikon" type="submit" title="Hapus"><?= pmb_ikon('hapus', 15) ?></button></form></div></td></tr><?php endforeach; ?></tbody></table></div></div>
<?= $kepalaModal('mGel', 'gelombang', 'Gelombang') ?>
  <div class="form-baris"><label class="fl">Nama</label><input type="text" name="nama" maxlength="60" required></div><div class="form-grid"><div class="form-baris"><label class="fl">Mulai</label><input type="date" name="mulai"></div><div class="form-baris"><label class="fl">Selesai</label><input type="date" name="selesai"></div>
  <div class="form-baris mb0"><label class="fl">Biaya formulir (Rp)</label><input type="text" name="biaya" inputmode="numeric"></div><div class="form-baris mb0"><label class="fl">Urutan</label><input type="number" name="urut"></div></div>
<?= $kakiModal ?>

<?php else: ?>
<div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('ubah', 18) ?> Komponen tes</h2><p class="ket">Nilai = rata-rata berbobot komponen aktif</p></div><div class="aksi"><?= $tambah('mKomp', ['id' => '', 'jenis' => 'tulis', 'bobot' => 25, 'aktif' => 1, 'urut' => 10], 'Komponen baru') ?></div></div>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Jenis</th><th>Komponen</th><th class="tengah">Bobot</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach (komponen_semua() as $k): ?><tr<?= $k['aktif'] ? '' : ' class="pmb-pudar"' ?>><td><?= e(JENIS_TES[$k['jenis']]) ?></td><td><b><?= e($k['nama']) ?></b></td><td class="tengah"><?= nilai_teks($k['bobot']) ?></td><td><?= $k['aktif'] ? 'Aktif' : 'Nonaktif' ?></td><td><?= $tombol('mKomp', ['id' => $k['id'], 'jenis' => $k['jenis'], 'nama' => $k['nama'], 'bobot' => $k['bobot'], 'aktif' => $k['aktif'], 'urut' => $k['urut']]) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?= $kepalaModal('mKomp', 'komponen', 'Komponen tes') ?>
  <div class="form-baris"><label class="fl">Jenis</label><select name="jenis"><option value="tulis">Tes Tulis</option><option value="wawancara">Wawancara</option></select></div><div class="form-baris"><label class="fl">Nama komponen</label><input type="text" name="nama" maxlength="80" required></div>
  <div class="form-grid"><div class="form-baris"><label class="fl">Bobot</label><input type="text" name="bobot" inputmode="decimal"></div><div class="form-baris"><label class="fl">Urutan</label><input type="number" name="urut"></div></div><label class="cek"><input type="checkbox" name="aktif" value="1"> <span>Aktif</span></label>
<?= $kakiModal ?>
<?php endif;

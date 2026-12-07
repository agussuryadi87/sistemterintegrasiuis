<?php
/** Hasil tes kesehatan (data pribadi: hanya Seksi Tes dan administrator). */
$periode = periode_pilih();
$boleh = boleh_ubah('tes');

if (adalah_post()) {
    wajib_ubah('tes');
    $op = post('op');
    if ($op === 'simpan') {
        $pid = (int) post('id');
        if (val('SELECT 1 FROM pmb_pendaftar WHERE id = ? AND periode_id = ?', [$pid, $periode['id']])) {
            $angka = static fn (string $k, float $min, float $max): ?float => is_numeric($v = str_replace(',', '.', post($k))) && $v >= $min && $v <= $max ? (float) $v : null;
            simpan_baris_tes('pmb_kesehatan', $pid, [
                'tinggi' => $angka('tinggi', 50, 250), 'berat' => $angka('berat', 20, 300), 'tensi' => mb_substr(post('tensi'), 0, 15),
                'buta_warna' => isset(BUTA_WARNA[post('buta_warna')]) ? post('buta_warna') : '', 'penglihatan' => mb_substr(post('penglihatan'), 0, 100),
                'riwayat' => mb_substr(post('riwayat'), 0, 500), 'hasil' => isset(HASIL_KESEHATAN[post('hasil')]) ? post('hasil') : '',
                'catatan' => mb_substr(post('catatan'), 0, 500), 'pemeriksa' => mb_substr(post('pemeriksa'), 0, 150), 'tanggal' => tanggal_sah(post('tanggal')) ? post('tanggal') : date('Y-m-d'),
            ]);
            tandai_proses_tes($pid);
            pmb_catat('isi_kesehatan', 'pendaftar', $pid);
            flash('ok', 'Hasil kesehatan disimpan.');
        }
    } elseif ($op === 'massal') {
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['id_pilih'] ?? []))));
        $sah = $ids ? array_column(rows('SELECT id FROM pmb_pendaftar WHERE periode_id = ? AND id IN (' . in_placeholder($ids) . ')', array_merge([$periode['id']], $ids)), 'id') : [];
        foreach ($sah as $pid) {
            simpan_baris_tes('pmb_kesehatan', (int) $pid, ['hasil' => 'memenuhi', 'buta_warna' => 'tidak', 'pemeriksa' => mb_substr(post('pemeriksa'), 0, 150), 'tanggal' => date('Y-m-d')]);
            tandai_proses_tes((int) $pid);
        }
        flash('ok', count($sah) . ' peserta ditandai memenuhi syarat dan tidak buta warna.');
    }
    redirect(pmb_asal(pmb_url('kesehatan')));
}

$jadwalId = (int) get('jadwal');
$f = ['cari' => get('cari'), 'prodi' => (int) get('prodi') ?: ''];
$hasil = get('hasil');
[$w, $v] = saring_pendaftar($f, (int) $periode['id']);
if ($jadwalId) {
    $w .= ' AND p.id IN (SELECT pendaftar_id FROM pmb_peserta WHERE jadwal_id = ?)';
    $v[] = $jadwalId;
} else {
    $w .= " AND p.status IN ('daftar','verifikasi','tes','lulus','cadangan','tidak_lulus')";
}
if ($hasil === 'belum') {
    $w .= " AND (k.hasil IS NULL OR k.hasil = '')";
} elseif ($hasil !== '' && isset(HASIL_KESEHATAN[$hasil])) {
    $w .= ' AND k.hasil = ?';
    $v[] = $hasil;
}
$dari = 'FROM pmb_pendaftar p LEFT JOIN pmb_kesehatan k ON k.pendaftar_id = p.id';
$total = (int) val("SELECT COUNT(*) $dari WHERE $w", $v);
[$off, $per, $hal, $jh] = pmb_paginasi($total, 50);
$daftar = rows("SELECT p.id, p.no_daftar, p.nama, p.prodi_id, p.jk, k.tinggi, k.berat, k.tensi, k.buta_warna, k.penglihatan, k.riwayat, k.hasil, k.catatan, k.pemeriksa, k.tanggal $dari WHERE $w ORDER BY p.nama LIMIT $per OFFSET $off", $v);
$jadwal = array_column(rows("SELECT id, CONCAT(nama, ' · ', DATE_FORMAT(tanggal, '%d/%m/%Y')) AS l FROM pmb_jadwal WHERE periode_id = ? AND jenis = 'kesehatan' ORDER BY tanggal DESC", [$periode['id']]), 'l', 'id');
$prodi = prodi_peta();
$subjudul = 'Data pribadi · hanya Seksi Tes';
$aksiKepala = ($boleh ? '<a class="btn btn-utama" href="' . e(pmb_url('impor', ['jenis' => 'kesehatan'] + ($jadwalId ? ['jadwal' => $jadwalId] : []))) . '">' . pmb_ikon('impor', 15) . ' Impor Excel</a>'
    . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['templat' => 'kesehatan'] + ($jadwalId ? ['jadwal' => $jadwalId] : []))) . '">' . pmb_ikon('unduh', 15) . ' Templat isian</a>' : '')
    . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'kesehatan'])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor</a>';
?>
<form method="get" class="saring">
  <input type="hidden" name="h" value="kesehatan">
  <div class="form-baris"><label class="fl">Jadwal</label><select name="jadwal" data-auto-kirim><?= opsi($jadwal, $jadwalId ?: '', 'Semua pendaftar') ?></select></div>
  <div class="form-baris" style="flex:1"><label class="fl">Cari</label><input type="search" name="cari" value="<?= e($f['cari']) ?>" placeholder="Nama / nomor daftar"></div>
  <div class="form-baris"><label class="fl">Prodi</label><select name="prodi" data-auto-kirim><?= opsi_prodi((int) $f['prodi'], 'Semua prodi') ?></select></div>
  <div class="form-baris"><label class="fl">Hasil</label><select name="hasil" data-auto-kirim><?= opsi(['belum' => 'Belum diperiksa', 'memenuhi' => 'Memenuhi', 'catatan' => 'Dengan catatan', 'tidak_memenuhi' => 'Tidak memenuhi'], $hasil, 'Semua') ?></select></div>
  <button class="btn btn-garis" type="submit"><?= pmb_ikon('cari', 15) ?> Cari</button>
</form>
<form method="post" class="kartu">
  <?= csrf_field() ?><input type="hidden" name="op" value="massal">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('medis', 18) ?> Hasil tes kesehatan</h2><p class="ket"><?= angka($total) ?> peserta</p></div>
    <?php if ($boleh): ?><div class="aksi no-cetak"><input type="text" name="pemeriksa" maxlength="150" placeholder="Nama pemeriksa" aria-label="Nama pemeriksa">
      <button class="btn btn-garis btn-kecil" type="submit" data-butuh-pilihan data-konfirmasi="Tandai peserta terpilih: memenuhi syarat dan tidak buta warna?" data-gaya="utama">✓ <b data-jumlah-pilih="id_pilih[]">0</b> memenuhi</button></div><?php endif; ?></div>
  <?php if (!$daftar): ?><?= sel_kosong('Tidak ada peserta') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th class="kolom-no"><input type="checkbox" data-pilih-semua="id_pilih[]"></th><th>No. daftar</th><th>Nama</th><th>Prodi</th><th>TB / BB</th><th>Tensi</th><th>Buta warna</th><th>Hasil</th><th>Pemeriksa</th><th class="no-cetak"></th></tr></thead><tbody>
  <?php foreach ($daftar as $p): $wajibWarna = !empty($prodi[$p['prodi_id']]['syarat_warna']); ?><tr>
    <td class="kolom-no"><input type="checkbox" name="id_pilih[]" value="<?= (int) $p['id'] ?>"></td><td><code><?= e($p['no_daftar']) ?></code></td><td><?= e($p['nama']) ?></td>
    <td><?= e(prodi_nama($p['prodi_id'])) ?><?= $wajibWarna ? '<span class="sub">wajib tidak buta warna</span>' : '' ?></td>
    <td class="nowrap"><?= $p['tinggi'] ? nilai_teks($p['tinggi']) . ' cm' : '-' ?> / <?= $p['berat'] ? nilai_teks($p['berat']) . ' kg' : '-' ?></td><td><?= e($p['tensi'] ?: '-') ?></td>
    <td><?= $wajibWarna && in_array($p['buta_warna'], ['parsial', 'total'], true) ? lencana(BUTA_WARNA[$p['buta_warna']], 'merah') : e(BUTA_WARNA[(string) $p['buta_warna']]) ?></td>
    <td><?= lencana_dari(HASIL_KESEHATAN, (string) $p['hasil']) ?></td><td><?= e($p['pemeriksa'] ?: '-') ?><span class="sub"><?= $p['tanggal'] ? e(tanggal_pendek($p['tanggal'])) : '' ?></span></td>
    <td class="no-cetak"><?php if ($boleh): ?><button class="btn btn-garis btn-kecil" type="button" data-buka="tiraiKes" data-reset data-judul="Pemeriksaan · <?= e($p['nama']) ?>" data-isi='<?= e(json_encode(['id' => (int) $p['id'], 'tinggi' => $p['tinggi'], 'berat' => $p['berat'], 'tensi' => $p['tensi'], 'buta_warna' => $p['buta_warna'], 'penglihatan' => $p['penglihatan'], 'riwayat' => $p['riwayat'], 'hasil' => (string) $p['hasil'], 'catatan' => $p['catatan'], 'pemeriksa' => $p['pemeriksa'] ?: pengguna()['nama'], 'tanggal' => $p['tanggal'] ?: date('Y-m-d')])) ?>'><?= pmb_ikon('ubah', 14) ?> Isi</button><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table></div>
  <?= nav_halaman($hal, $jh, $total) ?>
  <?php endif; ?>
</form>
<?php if ($boleh): ?><div class="tirai" id="tiraiKes" hidden><div class="modal lebar"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="">
  <div class="modal-kepala"><h2>Pemeriksaan kesehatan</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi"><div class="form-grid">
    <div class="form-baris"><label class="fl">Tinggi badan (cm)</label><input type="text" name="tinggi" inputmode="decimal" maxlength="6"></div>
    <div class="form-baris"><label class="fl">Berat badan (kg)</label><input type="text" name="berat" inputmode="decimal" maxlength="6"></div>
    <div class="form-baris"><label class="fl">Tekanan darah</label><input type="text" name="tensi" maxlength="15" placeholder="120/80"></div>
    <div class="form-baris"><label class="fl">Buta warna</label><select name="buta_warna"><?= opsi(BUTA_WARNA, '') ?></select></div>
    <div class="form-baris"><label class="fl">Penglihatan</label><input type="text" name="penglihatan" maxlength="100"></div>
    <div class="form-baris"><label class="fl">Kesimpulan</label><select name="hasil"><?= opsi(HASIL_KESEHATAN, '') ?></select></div>
    <div class="form-baris penuh"><label class="fl">Riwayat penyakit</label><textarea name="riwayat" rows="2" maxlength="500"></textarea></div>
    <div class="form-baris penuh"><label class="fl">Catatan pemeriksa</label><textarea name="catatan" rows="2" maxlength="500"></textarea></div>
    <div class="form-baris"><label class="fl">Pemeriksa</label><input type="text" name="pemeriksa" maxlength="150"></div>
    <div class="form-baris"><label class="fl">Tanggal periksa</label><input type="date" name="tanggal"></div>
  </div></div>
  <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
</form></div></div><?php endif;

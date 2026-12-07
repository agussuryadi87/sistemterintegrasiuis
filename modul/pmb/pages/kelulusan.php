<?php
/** Hasil seleksi: peringkat, saran sistem, penetapan kelulusan, dan surat keterangan hasil. */
$periode = periode_pilih();
$boleh = boleh_ubah('tes');

if (get('aksi') === 'skl') {
    $ids = array_values(array_filter(array_map('intval', explode(',', get('ids')))));
    $syarat = $ids ? 'id IN (' . in_placeholder($ids) . ')' : "periode_id = ? AND status IN ('lulus','cadangan','daftar_ulang')";
    $daftar = rows("SELECT * FROM pmb_pendaftar WHERE $syarat AND diputuskan IS NOT NULL ORDER BY nama LIMIT 500", $ids ?: [$periode['id']]);
    if (!$daftar) {
        flash('galat', 'Belum ada pendaftar dengan keputusan untuk dicetak.');
        ke('kelulusan');
    }
    $nama = count($daftar) === 1 ? 'Surat-Hasil-Seleksi-' . $daftar[0]['no_daftar'] . '.pdf' : 'Surat-Hasil-Seleksi-PMB-' . count($daftar) . '.pdf';
    Pdf::kirim(skl_pdf($daftar, $periode), $nama);
}

if (adalah_post()) {
    wajib_ubah('tes');
    $op = post('op');
    $ids = array_values(array_filter(array_map('intval', (array) ($_POST['id_pilih'] ?? []))));
    $kembali = pmb_asal(pmb_url('kelulusan'));
    if ($op === 'satu') {
        $pid = (int) post('id');
        $p = row('SELECT * FROM pmb_pendaftar WHERE id = ? AND periode_id = ?', [$pid, $periode['id']]);
        if ($p) {
            if (post('status') === 'batal') {
                update('pmb_pendaftar', ['status' => 'tes', 'prodi_lulus_id' => null, 'nilai_akhir' => null, 'diputuskan' => null, 'diputuskan_oleh' => null, 'catatan_keputusan' => ''], "id = ? AND status <> 'daftar_ulang'", [$pid]);
                flash('ok', 'Keputusan ' . $p['nama'] . ' dibatalkan.');
            } else {
                $pl = isset(prodi_peta()[(int) post('prodi_lulus')]) ? (int) post('prodi_lulus') : (int) $p['prodi_id'];
                putuskan($pid, post('status'), $pl ?: null, post('catatan'));
                flash('ok', 'Keputusan ' . $p['nama'] . ' disimpan.');
            }
            pmb_catat('keputusan', 'pendaftar', $pid, post('status'));
        }
        redirect($kembali);
    }
    $tindakan = post('tindakan');
    $semua = hasil_seleksi((int) $periode['id']);
    $pilih = $ids ? array_values(array_filter($semua, static fn ($p) => in_array((int) $p['id'], $ids, true))) : [];
    if ($op === 'saran_semua') {
        $pilih = array_values(array_filter($semua, static fn ($p) => !$p['diputuskan'] && $p['saran'] !== 'belum' && (!(int) post('prodi') || (int) $p['prodi_id'] === (int) post('prodi'))));
        $tindakan = 'saran';
    }
    if (!$pilih) {
        flash('galat', $op === 'saran_semua' ? 'Tidak ada peserta lengkap yang belum diputuskan.' : 'Pilih peserta terlebih dahulu.');
        redirect($kembali);
    }
    if ($tindakan === 'skl') {
        ke('kelulusan', ['aksi' => 'skl', 'ids' => implode(',', array_column($pilih, 'id'))]);
    }
    if ($tindakan === 'siaran' && boleh_ubah('siaran')) {
        $_SESSION['pmb_pilihan'] = ['pendaftar' => array_map('intval', array_column($pilih, 'id'))];
        ke('siaran', ['aksi' => 'baru', 'sasaran' => 'pendaftar', 'pilihan' => 1]);
    }
    $n = 0;
    db()->beginTransaction();
    foreach ($pilih as $p) {
        if ($p['status'] === 'daftar_ulang') {
            continue;
        }
        if ($tindakan === 'saran' && $p['saran'] !== 'belum') {
            putuskan((int) $p['id'], $p['saran'], $p['saran'] === 'tidak_lulus' ? null : (int) $p['prodi_id'], $p['alasan']);
            $n++;
        } elseif (in_array($tindakan, ['lulus', 'cadangan', 'tidak_lulus'], true)) {
            putuskan((int) $p['id'], $tindakan, (int) $p['prodi_id'] ?: null, 'Ditetapkan petugas');
            $n++;
        } elseif ($tindakan === 'batal' && $p['diputuskan']) {
            update('pmb_pendaftar', ['status' => 'tes', 'prodi_lulus_id' => null, 'nilai_akhir' => null, 'diputuskan' => null, 'diputuskan_oleh' => null, 'catatan_keputusan' => ''], 'id = ?', [$p['id']]);
            $n++;
        }
    }
    db()->commit();
    pmb_catat('keputusan_massal', 'pendaftar', 0, "$tindakan $n");
    flash('ok', "$n keputusan diperbarui.");
    redirect($kembali);
}

$semua = hasil_seleksi((int) $periode['id']);
$fProdi = (int) get('prodi');
$fLihat = get('lihat');
$daftar = array_values(array_filter($semua, static function ($p) use ($fProdi, $fLihat) {
    if ($fProdi && (int) $p['prodi_id'] !== $fProdi) {
        return false;
    }
    return match ($fLihat) {
        'siap' => !$p['diputuskan'] && $p['saran'] !== 'belum',
        'belum' => $p['saran'] === 'belum' && !$p['diputuskan'],
        'lulus' => in_array($p['status'], ['lulus', 'daftar_ulang'], true),
        'cadangan' => $p['status'] === 'cadangan',
        'tidak' => $p['status'] === 'tidak_lulus',
        default => true,
    };
}));
$rekap = [];
foreach (prodi_semua() as $pr) {
    $milik = array_filter($semua, static fn ($p) => (int) $p['prodi_id'] === (int) $pr['id']);
    $lulus = (int) val("SELECT COUNT(*) FROM pmb_pendaftar WHERE periode_id = ? AND prodi_lulus_id = ? AND status IN ('lulus','daftar_ulang')", [$periode['id'], $pr['id']]);
    if ($milik || $lulus) {
        $rekap[] = ['pr' => $pr, 'peserta' => count($milik), 'lulus' => $lulus, 'siap' => count(array_filter($milik, static fn ($p) => !$p['diputuskan'] && $p['saran'] !== 'belum'))];
    }
}
$jmlSiap = count(array_filter($semua, static fn ($p) => !$p['diputuskan'] && $p['saran'] !== 'belum'));
[$bt, $bw] = bobot_akhir();
$subjudul = 'Nilai akhir = ' . nilai_teks($bt) . '% tes tulis + ' . nilai_teks($bw) . '% wawancara; kesehatan sebagai syarat';
$kesehatan = boleh_kesehatan();
$aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'kelulusan'])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor hasil seleksi</a>'
    . '<a class="btn btn-garis" href="' . e(pmb_url('kelulusan', ['aksi' => 'skl'])) . '">' . pmb_ikon('unduh', 15) . ' Surat lulus (semua, PDF)</a>'
    . ($boleh ? '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['jenis' => 'keputusan'])) . '">' . pmb_ikon('impor', 15) . ' Impor keputusan</a>' : '');
?>
<div class="grid-stat">
  <div class="stat"><span class="ik"><?= pmb_ikon('grup', 22) ?></span><div><div class="label">Peserta seleksi</div><div class="nilai"><?= angka(count($semua)) ?></div></div></div>
  <div class="stat emas"><span class="ik"><?= pmb_ikon('jam', 22) ?></span><div><div class="label">Lengkap, belum diputuskan</div><div class="nilai"><?= angka($jmlSiap) ?></div></div></div>
  <div class="stat toska"><span class="ik"><?= pmb_ikon('topi', 22) ?></span><div><div class="label">Lulus</div><div class="nilai"><?= angka(count(array_filter($semua, static fn ($p) => in_array($p['status'], ['lulus', 'daftar_ulang'], true)))) ?></div></div></div>
  <div class="stat merah"><span class="ik"><?= pmb_ikon('silang', 22) ?></span><div><div class="label">Tidak lulus</div><div class="nilai"><?= angka(count(array_filter($semua, static fn ($p) => $p['status'] === 'tidak_lulus'))) ?></div></div></div>
</div>
<?php if ($rekap): ?><div class="kartu no-cetak"><div class="kartu-kepala"><h2><?= pmb_ikon('target', 18) ?> Kuota per program studi</h2></div><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Program studi</th><th class="tengah">Peserta</th><th class="tengah">Siap diputuskan</th><th class="tengah">Lulus / kuota</th><th>Keterisian</th><th class="tengah">Batas nilai</th></tr></thead><tbody>
<?php foreach ($rekap as $r): ?><tr><td><a href="<?= e(pmb_url('kelulusan', ['prodi' => $r['pr']['id']])) ?>"><?= e($r['pr']['nama']) ?></a></td><td class="tengah"><?= $r['peserta'] ?></td><td class="tengah"><?= $r['siap'] ?></td><td class="tengah"><b><?= $r['lulus'] ?></b> / <?= (int) $r['pr']['kuota'] ?: '∞' ?></td><td style="min-width:130px"><?= $r['pr']['kuota'] ? meter($r['lulus'] / $r['pr']['kuota'] * 100, 'hijau') : '-' ?></td><td class="tengah"><?= nilai_teks($r['pr']['nilai_min']) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<form method="get" class="saring">
  <input type="hidden" name="h" value="kelulusan">
  <div class="form-baris"><label class="fl">Prodi pilihan 1</label><select name="prodi" data-auto-kirim><?= opsi_prodi($fProdi, 'Semua prodi') ?></select></div>
  <div class="form-baris"><label class="fl">Tampilkan</label><select name="lihat" data-auto-kirim><?= opsi(['siap' => 'Siap diputuskan', 'belum' => 'Belum lengkap', 'lulus' => 'Lulus', 'cadangan' => 'Cadangan', 'tidak' => 'Tidak lulus'], $fLihat, 'Semua peserta') ?></select></div>
  <div class="form-baris" style="flex:1"><label class="fl">Saring cepat</label><input type="search" data-saring-tabel="#tabelHasil" placeholder="Nama / nomor"></div>
</form>
<?php if ($boleh && $jmlSiap): ?><form method="post" class="no-cetak" style="margin-bottom:12px" data-konfirmasi="Tetapkan keputusan sesuai saran sistem untuk semua peserta yang datanya lengkap dan belum diputuskan?" data-gaya="utama"><?= csrf_field() ?><input type="hidden" name="op" value="saran_semua"><input type="hidden" name="prodi" value="<?= $fProdi ?>"><button class="btn btn-utama" type="submit"><?= pmb_ikon('centang', 15) ?> Terapkan saran sistem untuk semua yang siap<?= $fProdi ? ' (prodi ini)' : '' ?></button></form><?php endif; ?>
<form method="post" class="kartu">
  <?= csrf_field() ?><input type="hidden" name="op" value="massal">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('topi', 18) ?> Peringkat &amp; keputusan</h2><p class="ket"><?= count($daftar) ?> peserta · diurut per prodi menurut nilai akhir</p></div>
    <div class="aksi no-cetak"><span class="kecil"><b data-jumlah-pilih="id_pilih[]">0</b> dipilih</span>
      <select name="tindakan" aria-label="Tindakan">
        <?php if ($boleh): ?><option value="saran">Tetapkan sesuai saran</option><option value="lulus">Tetapkan LULUS</option><option value="cadangan">Tetapkan cadangan</option><option value="tidak_lulus">Tetapkan tidak lulus</option><option value="batal">Batalkan keputusan</option><?php endif; ?>
        <option value="skl">Cetak surat hasil (PDF)</option>
        <?php if (boleh_ubah('siaran')): ?><option value="siaran">Umumkan lewat WhatsApp</option><?php endif; ?>
      </select>
      <button class="btn btn-utama btn-kecil" type="submit" data-butuh-pilihan data-konfirmasi="Jalankan tindakan untuk peserta terpilih?" data-gaya="utama">Jalankan</button></div></div>
  <?php if (!$daftar): ?><?= sel_kosong('Belum ada peserta seleksi', 'Peserta muncul setelah dijadwalkan atau dinilai.') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel" id="tabelHasil"><thead><tr><th class="kolom-no"><input type="checkbox" data-pilih-semua="id_pilih[]"></th><th>Rank</th><th>Peserta</th><th>Prodi pilihan</th><th class="tengah">Tulis</th><th class="tengah">Wawancara</th><th class="tengah">Akhir</th><?= $kesehatan ? '<th>Kesehatan</th>' : '' ?><th>Saran sistem</th><th>Keputusan</th><th class="no-cetak"></th></tr></thead><tbody>
  <?php $saranLabel = ['lulus' => ['Lulus', 'hijau'], 'cadangan' => ['Cadangan', 'emas'], 'tidak_lulus' => ['Tidak lulus', 'merah'], 'belum' => ['Belum lengkap', 'abu']];
  foreach ($daftar as $p): ?><tr>
    <td class="kolom-no"><input type="checkbox" name="id_pilih[]" value="<?= (int) $p['id'] ?>"></td><td class="tengah"><?= $p['peringkat'] ?? '-' ?></td>
    <td><a href="<?= e(pmb_url('pendaftar', ['aksi' => 'lihat', 'id' => $p['id']])) ?>"><b><?= e($p['nama']) ?></b></a><span class="sub"><?= e($p['no_daftar']) ?></span></td><td><?= e(prodi_nama($p['prodi_id'])) ?></td>
    <td class="tengah"><?= nilai_teks($p['tulis']) ?></td><td class="tengah"><?= nilai_teks($p['wawancara']) ?></td><td class="tengah"><b><?= nilai_teks($p['akhir']) ?></b></td>
    <?php if ($kesehatan): ?><td><?= lencana_dari(HASIL_KESEHATAN, (string) $p['kesehatan']) ?></td><?php endif; ?>
    <td><?= lencana(...$saranLabel[$p['saran']]) ?><span class="sub"><?= e($p['alasan']) ?></span></td>
    <td><?= $p['diputuskan'] || $p['status'] === 'daftar_ulang' ? lencana_dari(STATUS_PENDAFTAR, $p['status']) . ($p['prodi_lulus_id'] && (int) $p['prodi_lulus_id'] !== (int) $p['prodi_id'] ? '<span class="sub">' . e(prodi_nama($p['prodi_lulus_id'])) . '</span>' : '') : '<span class="lemah">belum</span>' ?></td>
    <td class="no-cetak"><div class="aksi-baris"><?php if ($boleh && $p['status'] !== 'daftar_ulang'): ?><button class="btn btn-hantu btn-ikon" type="button" title="Tetapkan" data-buka="tiraiPutus" data-reset data-judul="Keputusan · <?= e($p['nama']) ?>" data-isi='<?= e(json_encode(['id' => (int) $p['id'], 'status' => $p['diputuskan'] ? $p['status'] : ($p['saran'] === 'belum' ? 'lulus' : $p['saran']), 'prodi_lulus' => (int) ($p['prodi_lulus_id'] ?: $p['prodi_id']), 'catatan' => $p['catatan_keputusan']])) ?>'><?= pmb_ikon('ubah', 15) ?></button><?php endif; ?>
      <?php if ($p['diputuskan']): ?><a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('kelulusan', ['aksi' => 'skl', 'ids' => $p['id']])) ?>" title="Surat hasil (PDF)"><?= pmb_ikon('unduh', 15) ?></a><?php endif; ?></div></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</form>
<?php if ($boleh): ?><div class="tirai" id="tiraiPutus" hidden><div class="modal"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="satu"><input type="hidden" name="id" value="">
  <div class="modal-kepala"><h2>Keputusan</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi">
    <div class="form-baris"><label class="fl">Keputusan</label><select name="status"><option value="lulus">Lulus</option><option value="cadangan">Cadangan</option><option value="tidak_lulus">Tidak lulus</option><option value="batal">Batalkan keputusan</option></select></div>
    <div class="form-baris"><label class="fl">Diterima di program studi (boleh pilihan 2)</label><select name="prodi_lulus"><?= opsi_prodi(0) ?></select></div>
    <div class="form-baris mb0"><label class="fl">Catatan</label><textarea name="catatan" rows="2" maxlength="500"></textarea></div>
  </div>
  <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama">Simpan keputusan</button></div>
</form></div></div><?php endif;

<?php
/** Isian nilai tes tulis (juga dipakai halaman wawancara) dalam bentuk lembar isian. */
$periode = periode_pilih();
$boleh = boleh_ubah('tes');
$jenisNilai = $h === 'wawancara' ? 'wawancara' : 'tulis';
$komponen = komponen_aktif($jenisNilai);

if (adalah_post()) {
    wajib_ubah('tes');
    $jml = 0;
    $salah = [];
    $ids = array_map('intval', array_keys((array) ($_POST['baris'] ?? [])));
    $sah = $ids ? array_column(rows('SELECT id, nama FROM pmb_pendaftar WHERE periode_id = ? AND status <> \'daftar_ulang\' AND id IN (' . in_placeholder($ids) . ')', array_merge([$periode['id']], $ids)), 'nama', 'id') : [];
    $lama = nilai_pendaftar(array_keys($sah));
    foreach ((array) ($_POST['baris'] ?? []) as $pid => $isi) {
        $pid = (int) $pid;
        if (!isset($sah[$pid]) || !is_array($isi)) {
            continue;
        }
        $berubah = false;
        foreach ($komponen as $k) {
            $v = trim((string) ($isi['n'][$k['id']] ?? ''));
            $dulu = $lama[$pid][$k['id']] ?? null;
            if ($v === '') {
                if ($dulu !== null) {
                    simpan_nilai($pid, (int) $k['id'], null);
                    $berubah = true;
                }
                continue;
            }
            $v = str_replace(',', '.', $v);
            if (!is_numeric($v) || $v < 0 || $v > 100) {
                $salah[$sah[$pid]] = true;
                continue;
            }
            if ($dulu === null || abs($dulu - (float) $v) > 0.001) {
                simpan_nilai($pid, (int) $k['id'], (float) $v);
                $berubah = true;
            }
        }
        if ($jenisNilai === 'wawancara') {
            $w = ['pewawancara' => mb_substr(trim((string) ($isi['pewawancara'] ?? '')), 0, 150),
                'rekomendasi' => isset(REKOMENDASI_WAWANCARA[$isi['rekomendasi'] ?? '']) ? (string) ($isi['rekomendasi'] ?? '') : '',
                'catatan' => mb_substr(trim((string) ($isi['catatan'] ?? '')), 0, 1000)];
            $ada = row('SELECT * FROM pmb_wawancara WHERE pendaftar_id = ?', [$pid]);
            if ($ada ? ($ada['pewawancara'] !== $w['pewawancara'] || $ada['rekomendasi'] !== $w['rekomendasi'] || $ada['catatan'] !== $w['catatan']) : implode('', $w) !== '') {
                simpan_baris_tes('pmb_wawancara', $pid, $w + ['tanggal' => $ada['tanggal'] ?? date('Y-m-d')]);
                $berubah = true;
            }
        }
        if ($berubah) {
            tandai_proses_tes($pid);
            $jml++;
        }
    }
    pmb_catat('isi_' . $jenisNilai, 'nilai', 0, $jml . ' pendaftar');
    flash('ok', $jml . ' pendaftar diperbarui.');
    if ($salah) {
        flash('galat', 'Nilai harus angka 0–100, diperiksa lagi untuk: ' . implode(', ', array_slice(array_keys($salah), 0, 10)));
    }
    redirect(pmb_asal(pmb_url($h)));
}

$jadwalId = (int) get('jadwal');
$f = ['cari' => get('cari'), 'prodi' => (int) get('prodi') ?: ''];
$belum = get('belum') === '1';
[$w, $v] = saring_pendaftar($f, (int) $periode['id']);
if ($jadwalId) {
    $w .= ' AND p.id IN (SELECT pendaftar_id FROM pmb_peserta WHERE jadwal_id = ?)';
    $v[] = $jadwalId;
} else {
    $w .= " AND p.status IN ('daftar','verifikasi','tes','lulus','cadangan','tidak_lulus')";
}
if ($belum && $komponen) {
    $w .= ' AND (SELECT COUNT(*) FROM pmb_nilai n WHERE n.pendaftar_id = p.id AND n.komponen_id IN (' . implode(',', array_map('intval', array_column($komponen, 'id'))) . ')) < ' . count($komponen);
}
$total = (int) val("SELECT COUNT(*) FROM pmb_pendaftar p WHERE $w", $v);
[$off, $per, $hal, $jh] = pmb_paginasi($total, 40);
$daftar = rows("SELECT p.* FROM pmb_pendaftar p WHERE $w ORDER BY p.nama LIMIT $per OFFSET $off", $v);
$nilai = nilai_pendaftar(array_column($daftar, 'id'));
$waw = [];
if ($jenisNilai === 'wawancara' && $daftar) {
    $ids = array_column($daftar, 'id');
    $waw = array_column(rows('SELECT * FROM pmb_wawancara WHERE pendaftar_id IN (' . in_placeholder($ids) . ')', $ids), null, 'pendaftar_id');
}
$jadwal = array_column(rows("SELECT id, CONCAT(nama, ' · ', DATE_FORMAT(tanggal, '%d/%m/%Y')) AS l FROM pmb_jadwal WHERE periode_id = ? AND jenis = ? ORDER BY tanggal DESC", [$periode['id'], $jenisNilai]), 'l', 'id');
$subjudul = $jenisNilai === 'wawancara' ? 'Aspek penilaian, rekomendasi & catatan' : 'Nilai 0–100 per materi';
$aksiKepala = ($boleh ? '<a class="btn btn-utama" href="' . e(pmb_url('impor', ['jenis' => $h] + ($jadwalId ? ['jadwal' => $jadwalId] : []))) . '">' . pmb_ikon('impor', 15) . ' Impor Excel</a>'
    . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['templat' => $h] + ($jadwalId ? ['jadwal' => $jadwalId] : []))) . '">' . pmb_ikon('unduh', 15) . ' Templat isian</a>' : '')
    . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => $h])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor</a>'
    . (pmb_admin() ? '<a class="btn btn-garis" href="' . e(pmb_url('referensi', ['tab' => 'komponen'])) . '">' . pmb_ikon('atur', 15) . ' Materi &amp; bobot</a>' : '');
?>
<form method="get" class="saring">
  <input type="hidden" name="h" value="<?= e($h) ?>">
  <div class="form-baris"><label class="fl">Jadwal</label><select name="jadwal" data-auto-kirim><?= opsi($jadwal, $jadwalId ?: '', 'Semua pendaftar') ?></select></div>
  <div class="form-baris" style="flex:1"><label class="fl">Cari</label><input type="search" name="cari" value="<?= e($f['cari']) ?>" placeholder="Nama / nomor daftar"></div>
  <div class="form-baris"><label class="fl">Prodi</label><select name="prodi" data-auto-kirim><?= opsi_prodi((int) $f['prodi'], 'Semua prodi') ?></select></div>
  <div class="form-baris"><label class="fl">Tampilkan</label><select name="belum" data-auto-kirim><?= opsi(['0' => 'Semua', '1' => 'Belum lengkap'], $belum ? '1' : '0') ?></select></div>
  <button class="btn btn-garis" type="submit"><?= pmb_ikon('cari', 15) ?> Cari</button>
</form>
<?php if (!$komponen): ?><div class="notif notif-warn"><?= pmb_ikon('seru', 17) ?><div>Belum ada komponen <?= e(strtolower(JENIS_TES[$jenisNilai])) ?> yang aktif. Atur di Pengaturan → Referensi PMB → Komponen Tes.</div></div><?php return; endif; ?>
<form method="post" class="kartu">
  <?= csrf_field() ?>
  <div class="kartu-kepala"><div><h2><?= pmb_ikon($jenisNilai === 'wawancara' ? 'pesan' : 'ubah', 18) ?> Lembar isian <?= e(strtolower(JENIS_TES[$jenisNilai])) ?></h2><p class="ket"><?= angka($total) ?> peserta<?= $jadwalId ? ' pada jadwal terpilih' : '' ?></p></div>
    <?php if ($boleh && $daftar): ?><div class="aksi no-cetak"><button class="btn btn-utama btn-kecil" type="submit"><?= pmb_ikon('simpan', 14) ?> Simpan halaman ini</button></div><?php endif; ?></div>
  <?php if (!$daftar): ?><?= sel_kosong('Tidak ada peserta', 'Impor pendaftar atau buat jadwal tes terlebih dahulu.') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th>No. daftar</th><th>Nama</th><th>Prodi</th>
      <?php foreach ($komponen as $k): ?><th class="tengah"><?= e($k['nama']) ?><span class="sub"><?= nilai_teks($k['bobot']) ?>%</span></th><?php endforeach; ?>
      <th class="tengah">Nilai</th><?php if ($jenisNilai === 'wawancara'): ?><th>Rekomendasi</th><th>Pewawancara</th><th>Catatan</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($daftar as $p): $pid = (int) $p['id']; $kunci = !$boleh || $p['status'] === 'daftar_ulang'; $hit = nilai_berbobot($nilai[$pid] ?? [], $jenisNilai); ?>
      <tr><td><code><?= e($p['no_daftar']) ?></code></td><td><a href="<?= e(pmb_url('pendaftar', ['aksi' => 'lihat', 'id' => $pid])) ?>"><?= e($p['nama']) ?></a><?php if ($p['diputuskan']): ?><span class="sub"><?= lencana_dari(STATUS_PENDAFTAR, $p['status']) ?></span><?php endif; ?></td><td><?= e(prodi_nama($p['prodi_id'])) ?></td>
        <?php foreach ($komponen as $k): ?><td class="tengah"><input class="pmb-isian-nilai" type="text" inputmode="decimal" maxlength="6" name="baris[<?= $pid ?>][n][<?= (int) $k['id'] ?>]" value="<?= isset($nilai[$pid][$k['id']]) ? e(rtrim(rtrim(number_format($nilai[$pid][$k['id']], 2, '.', ''), '0'), '.')) : '' ?>" aria-label="<?= e($k['nama'] . ' ' . $p['nama']) ?>" <?= $kunci ? 'disabled' : '' ?>></td><?php endforeach; ?>
        <td class="tengah"><b><?= nilai_teks($hit) ?></b></td>
        <?php if ($jenisNilai === 'wawancara'): $x = $waw[$pid] ?? ['rekomendasi' => '', 'pewawancara' => '', 'catatan' => '']; ?>
          <td><select class="pmb-isian-pilih" name="baris[<?= $pid ?>][rekomendasi]" aria-label="Rekomendasi" <?= $kunci ? 'disabled' : '' ?>><?= opsi(REKOMENDASI_WAWANCARA, $x['rekomendasi']) ?></select></td>
          <td><input class="pmb-isian-teks" type="text" maxlength="150" name="baris[<?= $pid ?>][pewawancara]" value="<?= e($x['pewawancara']) ?>" aria-label="Pewawancara" <?= $kunci ? 'disabled' : '' ?>></td>
          <td><input class="pmb-isian-teks" type="text" maxlength="1000" name="baris[<?= $pid ?>][catatan]" value="<?= e($x['catatan']) ?>" aria-label="Catatan" <?= $kunci ? 'disabled' : '' ?>></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= nav_halaman($hal, $jh, $total) ?>
  <?php if ($boleh): ?><div class="pmb-aksi-form no-cetak" style="padding:0 16px 14px"><button class="btn btn-utama" type="submit"><?= pmb_ikon('simpan', 15) ?> Simpan halaman ini</button></div><?php endif; ?>
  <?php endif; ?>
</form>

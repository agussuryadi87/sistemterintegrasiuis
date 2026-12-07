<?php
// Penilaian satu pegawai untuk satu bulan. Dipanggil dari pages/evaluasi.php ($bln, $pegawaiId sudah diperiksa).
$pg = pegawai_get($pegawaiId);
$eb = evaluasi_bulan_get($pid, $pegawaiId, $bln);
$milikSendiri = $pegawaiId === $saya;
$final = $eb && $eb['status'] === 'final';
$tampilNilai = !$milikSendiri || $final;
$edit = $bolehNilai && !$final;
$cb = capaian_rentang_evaluasi($periode, $pegawaiId, $blnDari, $blnSampai, []);
$rb = ringkasan_kegiatan($pid, [$pegawaiId], $blnDari, $blnSampai)[$pegawaiId];
$tb = target_jam_kerja($blnDari, $blnSampai);
$nc = $final && $eb['nilai_capaian'] !== null ? (float) $eb['nilai_capaian'] : $cb['persen'];
$np = $eb ? nilai_perilaku($eb) : null;
$na = $final ? (float) $eb['nilai_akhir'] : nilai_akhir($nc, $np);
$pred = predikat_nilai($na);
$namaBln = $daftarBulan[$bln];
$subjudul = $pg['nama'] . ' · ' . $namaBln;
?>

<?php if ($penilai): ?>
  <p class="no-cetak"><a href="<?= e(url('evaluasi', ['bln' => $bln])) ?>"><?= ikon('kembali', 15) ?> Kembali ke daftar evaluasi <?= e($namaBln) ?></a></p>
<?php endif; ?>

<form method="get" class="saring no-cetak">
  <input type="hidden" name="h" value="evaluasi"><input type="hidden" name="p" value="<?= (int) $pegawaiId ?>"><input type="hidden" name="tw" value="<?= (int) $tw ?>">
  <div class="form-baris"><label class="fl" for="evBulanSaya">Evaluasi bulan</label><select id="evBulanSaya" name="bln" data-auto-kirim><?= $opsiBulan() ?></select></div>
</form>

<?php if ($milikSendiri && !$final): ?>
  <div class="notif notif-info"><?= ikon('info', 17) ?><div>Evaluasi bulan <?= e($namaBln) ?> belum difinalkan oleh atasan. Berikut capaian pencatatan sementara.</div></div>
<?php endif; ?>

<form method="post" <?= $edit ? 'data-hitung-nilai' : '' ?> data-capaian="<?= $nc ?? '' ?>" data-bobot-capaian="<?= BOBOT_CAPAIAN ?>" data-bobot-perilaku="<?= BOBOT_PERILAKU ?>">
  <?= csrf_field() ?>
  <div class="grid grid-21">
    <div>
      <div class="kartu">
        <div class="kartu-kepala">
          <div class="orang"><?= avatar($pg['nama'], 'besar') ?><div><b style="font-size:1rem"><?= e($pg['nama']) ?></b>
            <span><?= e($pg['jabatan'] ?: $pg['peran_nama']) ?> · <?= e($pg['unit_nama'] ?? '-') ?></span></div></div>
          <div class="aksi"><?= lencana($namaBln, 'ungu') ?>
            <?= $final ? lencana('Final', 'hijau') : ($eb ? lencana('Draft', 'emas') : lencana('Belum dinilai')) ?>
            <button class="btn btn-garis btn-kecil" type="button" data-cetak><?= ikon('cetak', 14) ?> Cetak</button></div>
        </div>
        <div class="kartu-kepala" style="background:#fafbf9"><div><h2><?= ikon('catatan', 18) ?> A. Capaian pencatatan kerja harian <?= e($namaBln) ?></h2>
          <p class="ket"><?= e(tanggal_id($blnDari)) ?> s.d. <?= e(tanggal_id($blnSampai)) ?> · bobot <?= angka(BOBOT_CAPAIAN * 100) ?>% dari nilai bulan ini</p></div></div>
        <div class="tabel-bungkus"><table class="tabel">
          <tbody>
            <tr><td>Jumlah kegiatan (terverifikasi)</td><td class="angka"><b><?= (int) $rb['total'] ?></b> (<?= (int) $rb['disetujui'] ?>)</td></tr>
            <tr><td>Hari kerja dengan kegiatan terverifikasi</td><td class="angka"><b><?= (int) $cb['hari_tercatat'] ?></b> dari <?= (int) $cb['hari_kerja'] ?> hari</td></tr>
            <tr><td>Jam kerja tercatat / target</td><td class="angka"><b><?= angka_ringkas((float) $rb['jam'], 1) ?></b> / <?= angka($tb['jam']) ?> jam</td></tr>
          </tbody>
          <tfoot><tr><td>Capaian pencatatan bulan ini</td><td class="angka"><?= $nc === null ? '-' : angka($nc, 1) . '%' . meter($nc) ?></td></tr></tfoot>
        </table></div>
      </div>

      <?php if ($tampilNilai): ?>
      <div class="kartu">
        <div class="kartu-kepala" style="background:#fafbf9"><div><h2><?= ikon('bintang', 18) ?> B. Perilaku kerja <?= e($namaBln) ?> (nilai BerAKHLAK)</h2>
          <p class="ket">Skala 1-5 · bobot <?= angka(BOBOT_PERILAKU * 100) ?>%</p></div></div>
        <div class="kartu-isi" style="padding-top:6px;padding-bottom:6px">
          <?php foreach (ASPEK_PERILAKU as $k => [$nama, $ket]): $nilai = (int) ($eb[$k] ?? 0); ?>
            <div class="aspek">
              <div><b><?= e($nama) ?></b><p><?= e($ket) ?></p></div>
              <div class="skala">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                  <label title="<?= e(SKALA_PERILAKU[$i]) ?>"><input type="radio" name="<?= $k ?>" value="<?= $i ?>" <?= $nilai === $i ? 'checked' : '' ?> <?= $edit ? '' : 'disabled' ?>><span><?= $i ?></span></label>
                <?php endfor; ?>
              </div>
            </div>
          <?php endforeach; ?>
          <div class="skala-ket"><?php foreach (SKALA_PERILAKU as $i => $l): ?><span class="sk-<?= $i ?>"><b><?= $i ?></b> <?= e($l) ?></span><?php endforeach; ?></div>
        </div>
      </div>

      <div class="kartu">
        <div class="kartu-kepala" style="background:#fafbf9"><h2><?= ikon('pesan', 18) ?> C. Catatan penilai</h2></div>
        <div class="kartu-isi">
          <div class="form-baris">
            <label class="fl" for="eKekuatan">Kekuatan / prestasi menonjol</label>
            <?php if ($edit): ?><textarea id="eKekuatan" name="kekuatan" rows="3" maxlength="4000"><?= e($eb['kekuatan'] ?? '') ?></textarea>
            <?php else: ?><p class="mb0"><?= nl2br(e($eb['kekuatan'] ?? '-') ?: '-') ?></p><?php endif; ?>
          </div>
          <div class="form-baris mb0">
            <label class="fl" for="ePerbaikan">Area perbaikan &amp; kebutuhan pengembangan</label>
            <?php if ($edit): ?><textarea id="ePerbaikan" name="perbaikan" rows="3" maxlength="4000"><?= e($eb['perbaikan'] ?? '') ?></textarea>
            <?php else: ?><p class="mb0"><?= nl2br(e($eb['perbaikan'] ?? '-') ?: '-') ?></p><?php endif; ?>
          </div>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <div>
      <div class="kartu" style="position:sticky;top:80px">
        <div class="kartu-kepala"><h2><?= ikon('rekap', 18) ?> Ringkasan nilai <?= e($namaBln) ?></h2></div>
        <div class="kartu-isi">
          <div class="skor-besar">
            <div class="angka-besar" data-out="akhir"><?= $tampilNilai && $na !== null ? angka($na, 2) : '-' ?></div>
            <div class="mt8"><span class="lc lc-<?= e($tampilNilai ? $pred['warna'] : 'abu') ?>" data-out="predikat"><?= e($tampilNilai ? $pred['label'] : 'Belum final') ?></span></div>
            <div class="ket">Nilai bulan <?= e($namaBln) ?></div>
          </div>
          <dl class="rinci mt16">
            <dt>Capaian pencatatan</dt><dd><?= $nc === null ? '-' : angka($nc, 2) ?></dd>
            <dt>Perilaku kerja</dt><dd data-out="perilaku"><?= $tampilNilai && $np !== null ? angka($np, 2) : '-' ?></dd>
            <dt>Penilai</dt><dd><?= e($eb['penilai_nama'] ?? '-') ?></dd>
            <?php if ($final): ?><dt>Difinalkan</dt><dd><?= e(tanggal_id(substr((string) $eb['difinalkan_pada'], 0, 10))) ?></dd><?php endif; ?>
          </dl>
          <div class="mt16 no-cetak" style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($edit): ?>
              <button class="btn btn-utama" type="submit" name="op" value="final" data-konfirmasi="Finalkan penilaian bulan <?= e($namaBln) ?>?" data-gaya="utama"><?= ikon('centang', 15) ?> Finalkan</button>
              <button class="btn btn-garis" type="submit" name="op" value="simpan" formnovalidate><?= ikon('simpan', 15) ?> Simpan draft</button>
            <?php elseif ($bolehNilai && $final): ?>
              <button class="btn btn-garis" type="submit" name="op" value="buka" formnovalidate><?= ikon('ulang', 15) ?> Buka kembali</button>
            <?php endif; ?>
          </div>
          <p class="kecil lemah mt8">Nilai resmi tetap per triwulan (TW<?= $tw ?>). Nilai bulanan dapat dipakai sebagai isian awal saat menilai triwulan.</p>
        </div>
      </div>
    </div>
  </div>
</form>

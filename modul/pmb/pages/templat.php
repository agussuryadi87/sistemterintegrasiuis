<?php
/** Templat surat, penandatangan, penomoran otomatis, dan gambar tanda tangan. */
$tab = get('tab', 'nomor');
$tabAda = ['nomor' => 'Penomoran', 'umum' => 'Kop & Penandatangan', 'sekolah' => 'Surat Sekolah', 'pemerintah' => 'Surat Pemerintah', 'industri' => 'Surat Industri', 'ttd' => 'Tanda Tangan'];
if (!isset($tabAda[$tab])) {
    $tab = 'nomor';
}
const TTD_BERKAS = ['ttd_kiri' => 'Tanda tangan kiri (Rektor)', 'stempel_kiri' => 'Stempel kiri (universitas)', 'ttd_kanan' => 'Tanda tangan kanan (Ketua Pelaksana)', 'stempel_kanan' => 'Stempel kanan (panitia)'];

if (get('aksi') === 'contoh') {
    $j = isset(JENIS_MITRA[$tab]) ? $tab : 'sekolah';
    $t = surat_templat($j);
    $s = ['jenis' => $j, 'nomor' => surat_nomor_berikut($j, date('Y-m-d')), 'tanggal' => date('Y-m-d'), 'perihal' => $t['perihal'], 'tujuan_sebutan' => $t['sebutan'],
        'tujuan_nama' => 'CONTOH ' . ($j === 'sekolah' ? 'SMK Negeri 1 Batam' : ($j === 'pemerintah' ? 'Dinas Pendidikan' : 'PT Contoh Industri')), 'tujuan_alamat' => '', 'status' => 'dibuat', 'urutan' => 0,
        'isi' => json_encode(surat_isi($j, $t['perihal'], '', periode_pilih()))];
    Pdf::kirim(surat_pdf([$s]), 'contoh-surat-' . $j . '.pdf', false);
}
if (get('aksi') === 'gambar' && isset(TTD_BERKAS[get('n')]) && ($f = surat_berkas_ttd(get('n')))) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . (str_ends_with($f, '.png') ? 'image/png' : 'image/jpeg'));
    readfile($f);
    exit;
}

if (adalah_post()) {
    wajib_ubah('atur');
    $op = post('op');
    $teks = static fn (string $k, int $n): string => mb_substr(trim(str_replace("\r", '', (string) ($_POST[$k] ?? ''))), 0, $n);
    if ($op === 'nomor') {
        $format = $teks('format', 80);
        if (!str_contains($format, '{nomor}') || !str_contains($format, '{tahun}')) {
            flash('galat', 'Format wajib memuat {nomor} dan {tahun}.');
            ke('templat', ['tab' => 'nomor']);
        }
        simpan_pengaturan('nomor_format', $format);
        simpan_pengaturan('nomor_digit', (string) max(1, min(6, (int) post('digit'))));
        simpan_pengaturan('nomor_gabung', post('gabung') === '1' ? '1' : '0');
        simpan_pengaturan('nomor_awal', (string) max(1, (int) post('awal')));
        foreach ((array) ($_POST['berikut'] ?? []) as $kunci => $v) {
            if (preg_match('/^surat(_(sekolah|pemerintah|industri))?$/', (string) $kunci) && (int) $v >= 1) {
                q('INSERT INTO pmb_nomor (kunci, tahun, terakhir) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE terakhir = VALUES(terakhir)', [$kunci, (int) date('Y'), (int) $v - 1]);
            }
        }
        flash('ok', 'Penomoran disimpan.');
    } elseif ($op === 'umum') {
        $d = [];
        foreach (surat_umum_bawaan() as $k => $_) {
            $d[$k] = $teks($k, in_array($k, ['narahubung', 'tembusan'], true) ? 1000 : 200);
        }
        simpan_pengaturan('surat_umum', json_encode($d, JSON_UNESCAPED_UNICODE));
        flash('ok', 'Kop dan penandatangan disimpan. Berlaku untuk surat yang dibuat setelah ini.');
    } elseif ($op === 'jenis' && isset(JENIS_MITRA[post('jenis')])) {
        $j = post('jenis');
        if (post('bawaan') === '1') {
            q('DELETE FROM pmb_pengaturan WHERE kunci = ?', ['surat_templat_' . $j]);
            pengaturan("\0segarkan");
            flash('ok', 'Templat dikembalikan ke bawaan.');
        } else {
            simpan_pengaturan('surat_templat_' . $j, json_encode(['perihal' => $teks('perihal', 200), 'sebutan' => $teks('sebutan', 120), 'salam' => $teks('salam', 200),
                'pembuka' => $teks('pembuka', 200), 'paragraf' => $teks('paragraf', 6000), 'salam_penutup' => $teks('salam_penutup', 200)], JSON_UNESCAPED_UNICODE));
            flash('ok', 'Templat surat disimpan.');
        }
    } elseif ($op === 'ttd') {
        simpan_pengaturan('ttd_otomatis', post('otomatis') === '1' ? '1' : '0');
        $dir = PMB_ROOT . '/uploads/ttd';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        foreach (TTD_BERKAS as $n => $label) {
            if (post('hapus_' . $n) === '1') {
                @unlink("$dir/$n.png");
                @unlink("$dir/$n.jpg");
            }
            $f = $_FILES[$n] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $info = $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) && $f['size'] <= 2 * 1024 * 1024 ? @getimagesize($f['tmp_name']) : false;
            $ext = $info ? [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'][$info[2]] ?? null : null;
            if (!$ext || $info[0] > 2000 || $info[1] > 2000) {
                flash('galat', "$label: gunakan PNG/JPG maksimal 2 MB dan 2000 piksel.");
                continue;
            }
            @unlink("$dir/$n.png");
            @unlink("$dir/$n.jpg");
            move_uploaded_file($f['tmp_name'], "$dir/$n.$ext");
            // pastikan gambar dapat ditempel ke PDF
            if (!(new Pdf())->gambar("$dir/$n.$ext", 0, 0, 10)) {
                @unlink("$dir/$n.$ext");
                flash('galat', "$label: format gambar tidak didukung. Simpan ulang sebagai PNG 8-bit atau JPG.");
            }
        }
        flash('ok', 'Pengaturan tanda tangan disimpan.');
    }
    pmb_catat('templat_surat', $op);
    ke('templat', ['tab' => $tab]);
}
$c = surat_cfg_nomor();
$u = surat_umum();
?>
<nav class="tab"><?php foreach ($tabAda as $k => $l): ?><a href="<?= e(pmb_url('templat', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'aktif' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></nav>
<?php if ($tab === 'nomor'): $kunciDaftar = $c['gabung'] ? ['surat' => 'Semua surat'] : ['surat_sekolah' => 'Surat sekolah', 'surat_pemerintah' => 'Surat pemerintah', 'surat_industri' => 'Surat industri']; ?>
<form method="post" class="kartu"><?= csrf_field() ?><input type="hidden" name="op" value="nomor">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('dokumen', 18) ?> Penomoran otomatis</h2><p class="ket">Bulan (romawi) &amp; tahun mengikuti tanggal surat; nomor urut mulai lagi tiap tahun</p></div></div>
  <div class="kartu-isi"><div class="form-grid">
    <div class="form-baris penuh"><label class="fl">Format nomor</label><input type="text" name="format" maxlength="80" value="<?= e($c['format']) ?>"><span class="kecil lemah">{nomor} nomor urut · {bulan} bulan romawi · {bulan_angka} · {tahun} · {jenis} (SKL/PEM/IND)</span></div>
    <div class="form-baris"><label class="fl">Jumlah digit nomor</label><input type="number" name="digit" min="1" max="6" value="<?= $c['digit'] ?>"></div>
    <div class="form-baris"><label class="fl">Nomor awal tiap tahun baru</label><input type="number" name="awal" min="1" value="<?= $c['awal'] ?>"></div>
    <div class="form-baris penuh"><label class="cek"><input type="checkbox" name="gabung" value="1" <?= $c['gabung'] ? 'checked' : '' ?>> <span>Satu urutan nomor untuk semua jenis surat (sekolah, pemerintah, industri)</span></label></div>
    <?php foreach ($kunciDaftar as $k => $l): $t = val('SELECT terakhir FROM pmb_nomor WHERE kunci = ? AND tahun = ?', [$k, (int) date('Y')]); ?>
      <div class="form-baris"><label class="fl">Nomor berikutnya <?= date('Y') ?> · <?= e($l) ?></label><input type="number" name="berikut[<?= e($k) ?>]" min="1" value="<?= $t === null ? $c['awal'] : (int) $t + 1 ?>"><span class="kecil lemah">Mis. isi 12 bila 001–011 sudah dipakai di luar sistem</span></div>
    <?php endforeach; ?>
  </div>
  <p>Contoh nomor berikutnya: <b><?= e(surat_nomor_berikut('sekolah', date('Y-m-d'))) ?></b></p>
  <button class="btn btn-utama" type="submit"><?= pmb_ikon('simpan', 15) ?> Simpan penomoran</button></div></form>
<?php elseif ($tab === 'umum'):
    $label = ['kop1' => 'Kop baris 1', 'kop2' => 'Kop baris 2', 'kop3' => 'Kop baris 3', 'kop_alamat' => 'Kop alamat', 'kop_kontak' => 'Kop kontak', 'kota' => 'Kota surat',
        'kiri_jabatan' => 'Jabatan penandatangan kiri', 'kiri_nama' => 'Nama kiri', 'kiri_nomor' => 'NIP/NUP kiri', 'kanan_jabatan' => 'Jabatan penandatangan kanan', 'kanan_nama' => 'Nama kanan', 'kanan_nomor' => 'NIP/NUP kanan',
        'narahubung' => 'Narahubung (satu per baris)', 'tembusan' => 'Tembusan (satu per baris)']; ?>
<form method="post" class="kartu"><?= csrf_field() ?><input type="hidden" name="op" value="umum">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('dokumen', 18) ?> Kop surat, penandatangan, narahubung &amp; tembusan</h2></div><div class="aksi"><a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('templat', ['tab' => 'sekolah', 'aksi' => 'contoh'])) ?>" target="_blank" rel="noopener"><?= pmb_ikon('mata', 14) ?> Contoh PDF</a></div></div>
  <div class="kartu-isi"><div class="form-grid">
    <?php foreach ($label as $k => $l): $panjang = in_array($k, ['kiri_jabatan', 'kanan_jabatan', 'narahubung', 'tembusan'], true); ?>
      <div class="form-baris<?= str_starts_with($k, 'kop') ? ' penuh' : '' ?>"><label class="fl"><?= e($l) ?></label><?php if ($panjang): ?><textarea name="<?= $k ?>" rows="3"><?= e($u[$k]) ?></textarea><?php else: ?><input type="text" name="<?= $k ?>" maxlength="200" value="<?= e($u[$k]) ?>"><?php endif; ?></div>
    <?php endforeach; ?>
  </div><button class="btn btn-utama" type="submit"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div></form>
<?php elseif (isset(JENIS_MITRA[$tab])): $t = surat_templat($tab); ?>
<form method="post" class="kartu"><?= csrf_field() ?><input type="hidden" name="op" value="jenis"><input type="hidden" name="jenis" value="<?= $tab ?>">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('surat', 18) ?> <?= e($tabAda[$tab]) ?></h2><p class="ket">{tahun_akademik}, {tujuan_nama}, {tujuan_sebutan} diisi otomatis</p></div><div class="aksi"><a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('templat', ['tab' => $tab, 'aksi' => 'contoh'])) ?>" target="_blank" rel="noopener"><?= pmb_ikon('mata', 14) ?> Contoh PDF</a></div></div>
  <div class="kartu-isi"><div class="form-grid">
    <div class="form-baris"><label class="fl">Perihal</label><input type="text" name="perihal" value="<?= e($t['perihal']) ?>"></div>
    <div class="form-baris"><label class="fl">Ditujukan kepada (sebutan)</label><input type="text" name="sebutan" value="<?= e($t['sebutan']) ?>"></div>
    <div class="form-baris penuh"><label class="fl">Salam pembuka</label><input type="text" name="salam" value="<?= e($t['salam']) ?>"></div>
    <div class="form-baris penuh"><label class="fl">Kalimat pembuka</label><input type="text" name="pembuka" value="<?= e($t['pembuka']) ?>"></div>
    <div class="form-baris penuh"><label class="fl">Isi (paragraf dipisah baris kosong)</label><textarea name="paragraf" rows="13"><?= e($t['paragraf']) ?></textarea></div>
    <div class="form-baris penuh"><label class="fl">Salam penutup</label><input type="text" name="salam_penutup" value="<?= e($t['salam_penutup']) ?>"></div>
  </div><div class="pmb-aksi-form"><button class="btn btn-garis" type="submit" name="bawaan" value="1" data-konfirmasi="Kembalikan templat ini ke teks bawaan?">Kembalikan bawaan</button><button class="btn btn-utama" type="submit"><?= pmb_ikon('simpan', 15) ?> Simpan templat</button></div></div></form>
<?php else: ?>
<form method="post" enctype="multipart/form-data" class="kartu"><?= csrf_field() ?><input type="hidden" name="op" value="ttd">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('ubah', 18) ?> Tanda tangan &amp; stempel</h2><p class="ket">PNG berlatar transparan paling rapi</p></div></div>
  <div class="kartu-isi">
    <div class="notif notif-warn"><?= pmb_ikon('seru', 17) ?><div>Tempel tanda tangan dan stempel otomatis <b>hanya bila pejabat yang bersangkutan mengizinkan</b>. Bila dimatikan, surat dicetak dengan ruang kosong untuk tanda tangan basah.</div></div>
    <label class="cek"><input type="checkbox" name="otomatis" value="1" <?= pengaturan('ttd_otomatis') === '1' ? 'checked' : '' ?>> <span>Tempel tanda tangan &amp; stempel otomatis pada surat baru</span></label>
    <div class="form-grid">
    <?php foreach (TTD_BERKAS as $n => $l): $f = surat_berkas_ttd($n); ?>
      <div class="form-baris"><label class="fl"><?= e($l) ?></label><input type="file" name="<?= $n ?>" accept="image/png,image/jpeg">
        <?php if ($f): ?><img src="<?= e(pmb_url('templat', ['aksi' => 'gambar', 'n' => $n])) ?>&amp;v=<?= filemtime($f) ?>" alt="<?= e($l) ?>" style="max-height:80px;margin-top:6px;border:1px dashed #ccd"><label class="cek"><input type="checkbox" name="hapus_<?= $n ?>" value="1"> <span>Hapus gambar ini</span></label><?php endif; ?></div>
    <?php endforeach; ?>
    </div><button class="btn btn-utama" type="submit"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div></form>
<?php endif;

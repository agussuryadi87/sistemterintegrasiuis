<?php
/** Pengaturan gateway WhatsApp (khusus administrator PMB). */
if (adalah_post()) {
    wajib_ubah('atur');
    if (post('op') === 'simpan') {
        $penyedia = isset(WA_PENYEDIA[post('penyedia')]) ? post('penyedia') : 'manual';
        $url = post('url');
        if ($penyedia !== 'manual' && !wa_url_sah($url)) {
            flash('galat', 'Alamat gateway harus diawali https://.');
            ke('wa');
        }
        simpan_pengaturan('wa_penyedia', $penyedia);
        simpan_pengaturan('wa_url', $url);
        simpan_pengaturan('wa_header', mb_substr(str_replace("\r", '', (string) ($_POST['header'] ?? '')), 0, 500));
        simpan_pengaturan('wa_format', in_array(post('format'), ['form', 'json', 'meta'], true) ? post('format') : 'form');
        simpan_pengaturan('wa_kolom_nomor', preg_replace('/[^A-Za-z0-9_]/', '', post('nomor')) ?: 'phone');
        simpan_pengaturan('wa_kolom_pesan', preg_replace('/[^A-Za-z0-9_]/', '', post('pesan')) ?: 'message');
        simpan_pengaturan('wa_kunci_sukses', preg_replace('/[^A-Za-z0-9_]/', '', post('sukses')));
        if (post('token') !== '') {
            simpan_pengaturan('wa_token', post('token'));
        }
        if (post('hapus_token') === '1') {
            simpan_pengaturan('wa_token', '');
        }
        simpan_pengaturan('wa_jeda', (string) max(2, min(120, (int) post('jeda'))));
        simpan_pengaturan('wa_batas_harian', (string) max(1, min(5000, (int) post('harian'))));
        pmb_catat('atur_wa', 'pengaturan', 0, $penyedia);
        flash('ok', 'Pengaturan gateway disimpan.');
    } elseif (post('op') === 'uji') {
        $hp = norm_hp(post('hp'));
        if ($hp === '') {
            flash('galat', 'Nomor uji tidak sah.');
        } else {
            [$ok, $ket] = wa_kirim($hp, 'Pesan uji dari SIM PMB Universitas Ibnu Sina, ' . date('d/m/Y H:i'));
            flash($ok ? 'ok' : 'galat', 'Uji ke ' . tampil_hp($hp) . ': ' . $ket);
        }
    }
    ke('wa');
}
$g = wa_gateway();
$subjudul = 'Pengiriman otomatis siaran';
?>
<div class="notif notif-info"><?= pmb_ikon('info', 17) ?><div>Gateway bersifat <b>opsional</b>. Tanpa gateway, siaran tetap bisa dikirim lewat WhatsApp Web. Untuk pengiriman otomatis, daftarkan nomor panitia pada penyedia pilihan, lalu tempel token di sini. Layanan tidak resmi berisiko nomor diblokir WhatsApp; WhatsApp Cloud API resmi mensyaratkan templat pesan yang disetujui untuk memulai percakapan. Cocokkan alamat dan nama kolom dengan dokumentasi penyedia.</div></div>
<div class="pmb-dua">
  <form method="post" class="kartu" id="formGateway">
    <?= csrf_field() ?><input type="hidden" name="op" value="simpan">
    <div class="kartu-kepala"><div><h2><?= pmb_ikon('atur', 18) ?> Gateway</h2><p class="ket"><?= wa_gateway_siap() ? 'Siap dipakai' : 'Belum aktif' ?></p></div></div>
    <div class="kartu-isi">
      <div class="form-baris"><label class="fl">Penyedia</label><select name="penyedia" id="penyedia"><?php foreach (WA_PENYEDIA as $k => $d): ?><option value="<?= $k ?>" <?= $g['penyedia'] === $k ? 'selected' : '' ?> data-isian="<?= e(json_encode(['url' => $d['url'] ?? '', 'header' => $d['header'] ?? '', 'format' => $d['format'] ?? 'form', 'nomor' => $d['nomor'] ?? 'phone', 'pesan' => $d['pesan'] ?? 'message', 'sukses' => $d['sukses'] ?? ''])) ?>"><?= e($d['label']) ?></option><?php endforeach; ?></select></div>
      <div class="form-baris"><label class="fl">Alamat API</label><input type="text" name="url" value="<?= e($g['url']) ?>" placeholder="https://…"></div>
      <div class="form-baris"><label class="fl">Header ({token} diganti token)</label><textarea name="header" rows="2"><?= e($g['header']) ?></textarea></div>
      <div class="form-grid">
        <div class="form-baris"><label class="fl">Format</label><select name="format"><?= opsi(['form' => 'Form', 'json' => 'JSON', 'meta' => 'JSON WhatsApp Cloud API'], $g['format']) ?></select></div>
        <div class="form-baris"><label class="fl">Kunci sukses pada balasan</label><input type="text" name="sukses" value="<?= e($g['sukses']) ?>" placeholder="mis. status"></div>
        <div class="form-baris"><label class="fl">Nama kolom nomor</label><input type="text" name="nomor" value="<?= e($g['nomor']) ?>"></div>
        <div class="form-baris"><label class="fl">Nama kolom pesan</label><input type="text" name="pesan" value="<?= e($g['pesan']) ?>"></div>
        <div class="form-baris"><label class="fl">Jeda antarpesan (detik)</label><input type="number" name="jeda" min="2" max="120" value="<?= $g['jeda'] ?>"></div>
        <div class="form-baris"><label class="fl">Batas pesan per hari</label><input type="number" name="harian" min="1" max="5000" value="<?= $g['harian'] ?>"></div>
      </div>
      <div class="form-baris"><label class="fl">Token / API key <?= $g['token'] !== '' ? '<span class="lemah">(tersimpan; kosongkan bila tidak diganti)</span>' : '' ?></label><input type="password" name="token" autocomplete="new-password" placeholder="<?= $g['token'] !== '' ? '••••••••' : '' ?>"></div>
      <?php if ($g['token'] !== ''): ?><label class="cek"><input type="checkbox" name="hapus_token" value="1"> <span>Hapus token tersimpan</span></label><?php endif; ?>
      <div class="pmb-aksi-form"><button class="btn btn-utama" type="submit"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
    </div>
  </form>
  <form method="post" class="kartu">
    <?= csrf_field() ?><input type="hidden" name="op" value="uji">
    <div class="kartu-kepala"><h2><?= pmb_ikon('kirim', 18) ?> Kirim pesan uji</h2></div>
    <div class="kartu-isi"><div class="form-baris"><label class="fl">Nomor WhatsApp Anda sendiri</label><input type="tel" name="hp" maxlength="20" placeholder="08…" required></div>
      <button class="btn btn-garis" type="submit" <?= wa_gateway_siap() ? '' : 'disabled' ?>>Kirim uji</button></div>
  </form>
</div>
<script src="<?= e(pmb_aset('js/gateway.js')) ?>"></script>

<?php
/** Siaran WhatsApp ke banyak pendaftar / peminat: manual berurutan (WhatsApp Web) atau otomatis lewat gateway. */
$aksi = get('aksi');
$id = (int) get('id');
$periode = periode_pilih();

if (adalah_post()) {
    wajib_ubah('siaran');
    $op = post('op');
    if ($op === 'buat') {
        $sasaran = post('sasaran') === 'peminat' ? 'peminat' : 'pendaftar';
        $f = (array) json_decode(post('saringan'), true);
        $isi = trim(str_replace("\r", '', (string) ($_POST['isi'] ?? '')));
        $judul = mb_substr(post('judul'), 0, 150) ?: 'Siaran ' . date('d/m/Y H:i');
        if (mb_strlen($isi) < 5 || mb_strlen($isi) > 3000) {
            flash('galat', 'Isi pesan 5 sampai 3000 karakter.');
            redirect(pmb_asal(pmb_url('siaran', ['aksi' => 'baru'])));
        }
        $penerima = wa_penerima($sasaran, $f, $periode);
        if (!$penerima) {
            flash('galat', 'Tidak ada penerima dengan nomor WhatsApp yang sah.');
            redirect(pmb_asal(pmb_url('siaran', ['aksi' => 'baru'])));
        }
        $mode = post('mode') === 'gateway' && wa_gateway_siap() ? 'gateway' : 'manual';
        db()->beginTransaction();
        $sid = insert('pmb_siaran', ['judul' => $judul, 'sasaran' => $sasaran, 'saringan' => json_encode($f), 'isi' => $isi, 'mode' => $mode, 'dibuat_oleh' => pid()]);
        foreach ($penerima as $p) {
            q('INSERT IGNORE INTO pmb_siaran_penerima (siaran_id, peminat_id, pendaftar_id, nama, hp, pesan) VALUES (?, ?, ?, ?, ?, ?)',
                [$sid, $p['peminat_id'], $p['pendaftar_id'], mb_substr($p['nama'], 0, 150), $p['hp'], wa_isi($isi, $p['data'])]);
        }
        db()->commit();
        unset($_SESSION['pmb_pilihan']);
        pmb_catat('buat_siaran', 'siaran', $sid, $judul . ' (' . count($penerima) . ')');
        flash('ok', 'Siaran dibuat untuk ' . count($penerima) . ' nomor.');
        ke('siaran', ['aksi' => 'lihat', 'id' => $sid]);
    }
    if ($op === 'templat_simpan') {
        $tid = (int) post('id');
        $d = ['nama' => mb_substr(post('nama'), 0, 100), 'isi' => mb_substr(trim(str_replace("\r", '', (string) ($_POST['isi'] ?? ''))), 0, 3000)];
        if ($d['nama'] !== '' && $d['isi'] !== '') {
            $tid ? update('pmb_wa_template', $d, 'id = ?', [$tid]) : insert('pmb_wa_template', $d);
            flash('ok', 'Templat pesan disimpan.');
        }
        ke('siaran', ['aksi' => 'templat']);
    }
    if ($op === 'templat_hapus') {
        q('DELETE FROM pmb_wa_template WHERE id = ?', [(int) post('id')]);
        flash('ok', 'Templat dihapus.');
        ke('siaran', ['aksi' => 'templat']);
    }
    $s = row('SELECT * FROM pmb_siaran WHERE id = ?', [(int) post('id')]);
    if (!$s) {
        ke('siaran');
    }
    if ($op === 'kirim') { // satu pesan per permintaan (dipanggil berulang oleh halaman)
        header('Content-Type: application/json; charset=utf-8');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $g = wa_gateway();
        $jawab = static function (string $pesan, bool $henti) use ($s, $g): void {
            echo json_encode(['pesan' => $pesan, 'henti' => $henti, 'jeda' => $g['jeda'], 'hitung' => siaran_hitung((int) $s['id'])]);
            exit;
        };
        if ($s['mode'] !== 'gateway' || !wa_gateway_siap()) {
            $jawab('Gateway belum diatur.', true);
        }
        if (wa_terkirim_hari_ini() >= $g['harian']) {
            update('pmb_siaran', ['status' => 'jeda'], 'id = ?', [$s['id']]);
            $jawab('Batas harian ' . $g['harian'] . ' pesan tercapai. Lanjutkan besok.', true);
        }
        if (time() - (int) pengaturan('wa_terakhir', '0') < $g['jeda'] - 1) {
            $jawab('Menunggu jeda antarpesan…', false);
        }
        $r = row("SELECT * FROM pmb_siaran_penerima WHERE siaran_id = ? AND status = 'antre' ORDER BY id LIMIT 1", [$s['id']]);
        if (!$r) {
            update('pmb_siaran', ['status' => 'selesai'], 'id = ?', [$s['id']]);
            $jawab('Semua pesan sudah diproses.', true);
        }
        // klaim dulu agar tidak terkirim dua kali bila halaman dibuka di dua tab
        if (q("UPDATE pmb_siaran_penerima SET status = 'dilewati', keterangan = 'sedang dikirim' WHERE id = ? AND status = 'antre'", [$r['id']])->rowCount() !== 1) {
            $jawab('…', false);
        }
        simpan_pengaturan('wa_terakhir', (string) time());
        if ($s['status'] !== 'berjalan') {
            update('pmb_siaran', ['status' => 'berjalan'], 'id = ?', [$s['id']]);
        }
        [$ok, $ket] = wa_kirim($r['hp'], $r['pesan']);
        siaran_tandai($r, $ok ? 'terkirim' : 'gagal', $ket);
        $jawab($r['nama'] . ': ' . $ket, false);
    }
    if ($op === 'tandai') {
        $r = row('SELECT * FROM pmb_siaran_penerima WHERE id = ? AND siaran_id = ?', [(int) post('penerima'), $s['id']]);
        if ($r && in_array(post('status'), ['terkirim', 'dilewati', 'gagal'], true)) {
            siaran_tandai($r, post('status'), post('status') === 'terkirim' ? 'Dikirim lewat WhatsApp Web' : '');
        }
        ke('siaran', ['aksi' => 'lihat', 'id' => $s['id']], 'kirim');
    }
    if ($op === 'ulang') {
        $n = q("UPDATE pmb_siaran_penerima SET status = 'antre', keterangan = '' WHERE siaran_id = ? AND status IN ('gagal','dilewati')", [$s['id']])->rowCount();
        update('pmb_siaran', ['status' => 'siap'], 'id = ?', [$s['id']]);
        flash('ok', "$n penerima masuk antrean lagi.");
    }
    if ($op === 'hapus') {
        q('DELETE FROM pmb_siaran WHERE id = ?', [$s['id']]);
        pmb_catat('hapus_siaran', 'siaran', (int) $s['id'], $s['judul']);
        flash('ok', 'Siaran dihapus. Riwayat kontak yang sudah tercatat tetap ada.');
        ke('siaran');
    }
    ke('siaran', ['aksi' => 'lihat', 'id' => $s['id']]);
}

$boleh = boleh_ubah('siaran');
$templat = rows('SELECT * FROM pmb_wa_template ORDER BY id');

if ($aksi === 'templat') {
    $subjudul = 'Templat pesan WhatsApp';
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('siaran')) . '">' . pmb_ikon('kiri', 15) . ' Siaran</a>'
        . ($boleh ? '<button class="btn btn-utama" type="button" data-buka="tiraiTpl" data-reset data-isi=\'{"id":""}\'>' . pmb_ikon('tambah', 15) . ' Templat baru</button>' : '');
    ?>
    <div class="pmb-grid-menu"><?php foreach ($templat as $t): ?><div class="kartu"><div class="kartu-kepala"><h2><?= e($t['nama']) ?></h2></div><div class="kartu-isi"><div class="pmb-wa-gelembung"><?= e($t['isi']) ?></div>
      <?php if ($boleh): ?><div class="pmb-tombol-baris"><button class="btn btn-garis btn-kecil" type="button" data-buka="tiraiTpl" data-isi='<?= e(json_encode(['id' => $t['id'], 'nama' => $t['nama'], 'isi' => $t['isi']])) ?>'><?= pmb_ikon('ubah', 14) ?> Ubah</button>
        <form method="post" data-konfirmasi="Hapus templat ini?"><?= csrf_field() ?><input type="hidden" name="op" value="templat_hapus"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-garis btn-kecil" type="submit"><?= pmb_ikon('hapus', 14) ?></button></form></div><?php endif; ?></div></div><?php endforeach; ?></div>
    <?php if ($boleh): ?><div class="tirai" id="tiraiTpl" hidden><div class="modal lebar"><form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="templat_simpan"><input type="hidden" name="id" value="">
      <div class="modal-kepala"><h2>Templat pesan</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
      <div class="modal-isi"><div class="form-baris"><label class="fl">Nama templat</label><input type="text" name="nama" maxlength="100" required></div>
        <div class="form-baris mb0"><label class="fl">Isi pesan</label><div class="pmb-variabel"><?php foreach (WA_VARIABEL as $k => $l): ?><button type="button" data-sisip="{<?= $k ?>}" data-ke="#isiTpl" title="<?= e($l) ?>">{<?= $k ?>}</button><?php endforeach; ?></div><textarea id="isiTpl" name="isi" rows="9" maxlength="3000" required></textarea></div></div>
      <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama">Simpan</button></div></form></div></div><?php endif;
    return;
}

if ($aksi === 'baru' && $boleh) {
    $sasaran = get('sasaran') === 'peminat' ? 'peminat' : 'pendaftar';
    $f = $sasaran === 'peminat'
        ? ['status' => get('status'), 'suhu' => get('suhu'), 'prodi' => (int) get('prodi') ?: '', 'mitra' => (int) get('mitra') ?: '', 'sumber' => get('sumber')]
        : ['status' => get('status'), 'prodi' => (int) get('prodi') ?: '', 'jalur' => get('jalur'), 'gelombang' => get('gelombang'), 'lunas' => get('lunas'), 'jadwal' => (int) get('jadwal') ?: ''];
    $pilihan = get('pilihan') && !empty($_SESSION['pmb_pilihan'][$sasaran]) ? $_SESSION['pmb_pilihan'][$sasaran] : [];
    if ($pilihan) {
        $f = ['ids' => $pilihan];
    }
    $f = array_filter($f, static fn ($x) => $x !== '');
    $penerima = wa_penerima($sasaran, $f, $periode);
    $contohData = $penerima[0]['data'] ?? wa_data_umum($periode) + ['nama' => 'Ahmad', 'prodi' => 'S1 Teknik Informatika'];
    $pil = static fn (string $kolom): array => array_column(rows("SELECT DISTINCT $kolom AS v FROM pmb_pendaftar WHERE periode_id = ? AND $kolom <> '' ORDER BY $kolom", [$periode['id']]), 'v', 'v');
    $jadwal = array_column(rows('SELECT id, CONCAT(nama, \' · \', DATE_FORMAT(tanggal, \'%d/%m\')) AS l FROM pmb_jadwal WHERE periode_id = ? ORDER BY tanggal DESC', [$periode['id']]), 'l', 'id');
    $subjudul = 'Siaran baru';
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('siaran')) . '">' . pmb_ikon('kiri', 15) . ' Daftar siaran</a>';
    ?>
    <form method="get" class="saring">
      <input type="hidden" name="h" value="siaran"><input type="hidden" name="aksi" value="baru">
      <div class="form-baris"><label class="fl">1. Kirim kepada</label><select name="sasaran" data-auto-kirim><?= opsi(['pendaftar' => 'Pendaftar', 'peminat' => 'Peminat'], $sasaran) ?></select></div>
      <?php if ($pilihan): ?><div class="form-baris"><label class="fl">Pilihan</label><span class="pmb-chip aktif"><?= count($pilihan) ?> data terpilih</span> <a class="pmb-chip" href="<?= e(pmb_url('siaran', ['aksi' => 'baru', 'sasaran' => $sasaran])) ?>">Ganti saringan</a></div>
      <?php else: ?>
        <?php if ($sasaran === 'pendaftar'): ?>
          <div class="form-baris"><label class="fl">Status</label><select name="status" data-auto-kirim><?= opsi(STATUS_PENDAFTAR, get('status'), 'Semua') ?></select></div>
          <div class="form-baris"><label class="fl">Prodi</label><select name="prodi" data-auto-kirim><?= opsi_prodi((int) get('prodi'), 'Semua prodi') ?></select></div>
          <div class="form-baris"><label class="fl">Jalur</label><select name="jalur" data-auto-kirim><?= opsi($pil('jalur'), get('jalur'), 'Semua') ?></select></div>
          <div class="form-baris"><label class="fl">Gelombang</label><select name="gelombang" data-auto-kirim><?= opsi($pil('gelombang'), get('gelombang'), 'Semua') ?></select></div>
          <div class="form-baris"><label class="fl">Pembayaran</label><select name="lunas" data-auto-kirim><?= opsi(['1' => 'Lunas', '0' => 'Belum'], get('lunas'), 'Semua') ?></select></div>
          <div class="form-baris"><label class="fl">Peserta jadwal tes</label><select name="jadwal" data-auto-kirim><?= opsi($jadwal, get('jadwal'), '-') ?></select></div>
        <?php else: ?>
          <div class="form-baris"><label class="fl">Status</label><select name="status" data-auto-kirim><?= opsi(['terbuka' => 'Masih perlu ditindaklanjuti'] + array_map(static fn ($d) => $d['label'], STATUS_PEMINAT), get('status'), 'Semua') ?></select></div>
          <div class="form-baris"><label class="fl">Suhu</label><select name="suhu" data-auto-kirim><?= opsi(SUHU_PEMINAT, get('suhu'), 'Semua') ?></select></div>
          <div class="form-baris"><label class="fl">Prodi</label><select name="prodi" data-auto-kirim><?= opsi_prodi((int) get('prodi'), 'Semua prodi') ?></select></div>
          <div class="form-baris"><label class="fl">Sumber</label><select name="sumber" data-auto-kirim><?= opsi(SUMBER_PEMINAT, get('sumber'), 'Semua') ?></select></div>
        <?php endif; ?>
      <?php endif; ?>
    </form>
    <form method="post" class="pmb-dua">
      <?= csrf_field() ?><input type="hidden" name="op" value="buat"><input type="hidden" name="sasaran" value="<?= $sasaran ?>"><input type="hidden" name="saringan" value="<?= e(json_encode($f)) ?>">
      <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('pesan', 18) ?> 2. Tulis pesan</h2><p class="ket"><b><?= angka(count($penerima)) ?></b> nomor unik akan menerima<?= $sasaran === 'peminat' ? ' (hanya yang bersedia dihubungi)' : '' ?></p></div></div>
        <div class="kartu-isi">
          <div class="form-baris"><label class="fl">Judul siaran (catatan internal)</label><input type="text" name="judul" maxlength="150" placeholder="Mis. Undangan tes gelombang 1"></div>
          <div class="form-baris"><label class="fl">Ambil dari templat</label><select id="pilihTemplat"><option value="">— tulis sendiri —</option><?php foreach ($templat as $t): ?><option value="<?= (int) $t['id'] ?>" data-isi="<?= e($t['isi']) ?>"><?= e($t['nama']) ?></option><?php endforeach; ?></select></div>
          <div class="pmb-variabel"><?php foreach (WA_VARIABEL as $k => $l): ?><button type="button" data-sisip="{<?= $k ?>}" data-ke="#isiPesan" title="<?= e($l) ?>">{<?= $k ?>}</button><?php endforeach; ?></div>
          <div class="form-baris"><textarea id="isiPesan" name="isi" rows="10" maxlength="3000" required><?= e($templat[0]['isi'] ?? '') ?></textarea></div>
          <div class="form-baris"><label class="fl">3. Cara kirim</label>
            <label class="cek"><input type="radio" name="mode" value="manual" checked> <span>Lewat WhatsApp Web, satu per satu (tanpa biaya, tanpa gateway)</span></label>
            <label class="cek"><input type="radio" name="mode" value="gateway" <?= wa_gateway_siap() ? '' : 'disabled' ?>> <span>Otomatis lewat gateway <?= wa_gateway_siap() ? '(' . e(WA_PENYEDIA[wa_gateway()['penyedia']]['label']) . ')' : '<span class="lemah">— belum diatur' . (pmb_admin() ? ', <a href="' . e(pmb_url('wa')) . '">atur di sini</a>' : '') . '</span>' ?></span></label></div>
          <div class="pmb-aksi-form"><button class="btn btn-utama" type="submit" <?= $penerima ? '' : 'disabled' ?>><?= pmb_ikon('kirim', 15) ?> Siapkan siaran (<?= angka(count($penerima)) ?>)</button></div>
        </div></div>
      <div>
        <div class="kartu"><div class="kartu-kepala"><h2>Pratinjau<?= $penerima ? ' untuk ' . e($penerima[0]['nama']) : '' ?></h2></div><div class="kartu-isi"><div class="pmb-wa-gelembung" id="contohPesan" data-contoh="<?= e(json_encode($contohData)) ?>"></div></div></div>
        <div class="kartu"><div class="kartu-kepala"><h2>Daftar penerima</h2></div>
          <?php if (!$penerima): ?><?= sel_kosong('Tidak ada penerima', 'Ubah saringan.') ?><?php else: ?><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Nama</th><th>Nomor</th></tr></thead><tbody>
          <?php foreach (array_slice($penerima, 0, 15) as $p): ?><tr><td><?= e($p['nama']) ?></td><td><?= e(tampil_hp($p['hp'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
          <?php if (count($penerima) > 15): ?><p class="kecil lemah" style="padding:0 16px 10px">dan <?= angka(count($penerima) - 15) ?> lainnya</p><?php endif; ?><?php endif; ?></div>
      </div>
    </form>
    <?php
    return;
}

if ($aksi === 'lihat') {
    $s = row('SELECT * FROM pmb_siaran WHERE id = ?', [$id]);
    if (!$s) {
        ke('siaran');
    }
    $h2 = siaran_hitung($id);
    $berikut = row("SELECT * FROM pmb_siaran_penerima WHERE siaran_id = ? AND status = 'antre' ORDER BY id LIMIT 1", [$id]);
    $st = in_array(get('st'), ['antre', 'terkirim', 'gagal', 'dilewati'], true) ? get('st') : '';
    $total = $st ? $h2[$st] : $h2['total'];
    [$off, $per, $hal, $jh] = pmb_paginasi($total, 50);
    $daftar = rows('SELECT * FROM pmb_siaran_penerima WHERE siaran_id = ?' . ($st ? ' AND status = ?' : '') . " ORDER BY id LIMIT $per OFFSET $off", $st ? [$id, $st] : [$id]);
    $subjudul = $s['judul'];
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('siaran')) . '">' . pmb_ikon('kiri', 15) . ' Daftar siaran</a>'
        . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'siaran', 'id' => $id])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor hasil</a>';
    $pct = static fn (int $n): float => $h2['total'] ? $n / $h2['total'] * 100 : 0;
    ?>
    <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('kirim', 18) ?> <?= e($s['judul']) ?></h2><p class="ket"><?= $s['mode'] === 'gateway' ? 'Otomatis lewat gateway' : 'Manual lewat WhatsApp Web' ?> · <?= e(tgl_indo($s['dibuat'], true)) ?> · <?= e(nama_pengguna((int) $s['dibuat_oleh'])) ?></p></div></div>
      <div class="kartu-isi">
        <div class="pmb-progres" data-progres><i class="hijau" style="width:<?= $pct($h2['terkirim']) ?>%"></i><i class="merah" style="width:<?= $pct($h2['gagal']) ?>%"></i><i class="abu" style="width:<?= $pct($h2['dilewati']) ?>%"></i></div>
        <p style="margin:8px 0 0"><b data-n="terkirim"><?= $h2['terkirim'] ?></b> terkirim · <b data-n="gagal"><?= $h2['gagal'] ?></b> gagal · <b data-n="dilewati"><?= $h2['dilewati'] ?></b> dilewati · <b data-n="antre"><?= $h2['antre'] ?></b> menunggu dari <?= $h2['total'] ?></p>
      </div></div>
    <div class="pmb-dua" id="kirim">
      <div class="kartu"><div class="kartu-kepala"><h2><?= $s['mode'] === 'gateway' ? 'Kirim otomatis' : 'Penerima berikutnya' ?></h2></div><div class="kartu-isi">
        <?php if (!$boleh): ?><p class="lemah">Hanya Seksi Follow-up / Pendaftaran yang dapat mengirim.</p>
        <?php elseif ($s['mode'] === 'gateway'): ?>
          <form method="post" id="formKirim" data-total="<?= $h2['total'] ?>"><?= csrf_field() ?><input type="hidden" name="op" value="kirim"><input type="hidden" name="id" value="<?= $id ?>"></form>
          <p class="kecil">Biarkan halaman ini terbuka selama pengiriman. Jeda <?= wa_gateway()['jeda'] ?> detik antarpesan, batas <?= wa_gateway()['harian'] ?> pesan per hari (terkirim hari ini: <?= wa_terkirim_hari_ini() ?>).</p>
          <div class="pmb-tombol-baris"><button type="button" class="btn btn-utama" id="mulaiKirim" <?= $h2['antre'] && wa_gateway_siap() ? '' : 'disabled' ?>><?= pmb_ikon('putar', 15) ?> Mulai kirim</button><button type="button" class="btn btn-garis" id="jedaKirim" disabled><?= pmb_ikon('jeda', 15) ?> Jeda</button></div>
          <ul class="pmb-riwayat" id="logKirim" style="margin-top:12px"></ul>
        <?php elseif ($berikut): ?>
          <div class="pmb-kirim-kartu"><b><?= e($berikut['nama']) ?></b> · <?= e(tampil_hp($berikut['hp'])) ?><div class="pmb-wa-gelembung" style="margin:10px 0"><?= e($berikut['pesan']) ?></div>
            <div class="pmb-tombol-baris">
              <a class="btn btn-utama" href="<?= e(wa_tautan($berikut['hp'], $berikut['pesan'])) ?>" target="whatsapp_pmb" rel="noopener"><?= pmb_ikon('pesan', 15) ?> 1. Buka WhatsApp</a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="tandai"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="penerima" value="<?= (int) $berikut['id'] ?>"><button class="btn btn-garis" type="submit" name="status" value="terkirim"><?= pmb_ikon('centang', 15) ?> 2. Sudah terkirim, lanjut</button></form>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="tandai"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="penerima" value="<?= (int) $berikut['id'] ?>"><button class="btn btn-hantu" type="submit" name="status" value="dilewati">Lewati</button></form>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="tandai"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="penerima" value="<?= (int) $berikut['id'] ?>"><button class="btn btn-hantu" type="submit" name="status" value="gagal">Nomor tidak aktif</button></form>
            </div></div>
        <?php else: ?><?= sel_kosong('Semua penerima sudah diproses') ?><?php endif; ?>
        <?php if ($boleh): ?><div class="pmb-tombol-baris" style="margin-top:14px">
          <?php if ($h2['gagal'] + $h2['dilewati']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="ulang"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-garis btn-kecil" type="submit"><?= pmb_ikon('ulang', 14) ?> Antrekan lagi yang gagal/dilewati</button></form><?php endif; ?>
          <form method="post" data-konfirmasi="Hapus siaran ini beserta daftar penerimanya?"><?= csrf_field() ?><input type="hidden" name="op" value="hapus"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-hantu btn-kecil" type="submit"><?= pmb_ikon('hapus', 14) ?> Hapus siaran</button></form>
        </div><?php endif; ?>
      </div></div>
      <div class="kartu"><div class="kartu-kepala"><h2>Isi pesan</h2></div><div class="kartu-isi"><div class="pmb-wa-gelembung"><?= e($s['isi']) ?></div></div></div>
    </div>
    <div class="pmb-deret no-cetak"><?php foreach (['' => 'Semua', 'antre' => 'Menunggu', 'terkirim' => 'Terkirim', 'gagal' => 'Gagal', 'dilewati' => 'Dilewati'] as $k => $l): ?><a class="pmb-chip<?= $st === $k ? ' aktif' : '' ?>" href="<?= e(pmb_url('siaran', ['aksi' => 'lihat', 'id' => $id, 'st' => $k])) ?>"><?= $l ?> <b><?= $k ? $h2[$k] : $h2['total'] ?></b></a><?php endforeach; ?></div>
    <div class="kartu"><div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Nama</th><th>Nomor</th><th>Status</th><th>Waktu</th><th>Keterangan</th></tr></thead><tbody>
      <?php foreach ($daftar as $p): ?><tr><td><?= e($p['nama']) ?></td><td><?= e(tampil_hp($p['hp'])) ?></td><td><?= lencana(['antre' => 'Menunggu', 'terkirim' => 'Terkirim', 'gagal' => 'Gagal', 'dilewati' => 'Dilewati'][$p['status']], ['antre' => 'abu', 'terkirim' => 'hijau', 'gagal' => 'merah', 'dilewati' => 'emas'][$p['status']]) ?></td><td><?= $p['waktu'] ? e(tgl_indo($p['waktu'], true)) : '-' ?></td><td><?= e($p['keterangan']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?= nav_halaman($hal, $jh, $total) ?></div>
    <?php if ($s['mode'] === 'gateway'): ?><script src="<?= e(pmb_aset('js/siaran.js')) ?>"></script><?php endif;
    return;
}

$daftar = rows("SELECT s.*, (SELECT COUNT(*) FROM pmb_siaran_penerima p WHERE p.siaran_id = s.id) AS total,
        (SELECT COUNT(*) FROM pmb_siaran_penerima p WHERE p.siaran_id = s.id AND p.status = 'terkirim') AS terkirim,
        (SELECT COUNT(*) FROM pmb_siaran_penerima p WHERE p.siaran_id = s.id AND p.status = 'gagal') AS gagal
      FROM pmb_siaran s ORDER BY s.id DESC LIMIT 100");
$subjudul = 'Kirim pesan ke banyak nomor sekaligus';
$aksiKepala = ($boleh ? '<a class="btn btn-utama" href="' . e(pmb_url('siaran', ['aksi' => 'baru'])) . '">' . pmb_ikon('tambah', 15) . ' Siaran baru</a>' : '')
    . '<a class="btn btn-garis" href="' . e(pmb_url('siaran', ['aksi' => 'templat'])) . '">' . pmb_ikon('dokumen', 15) . ' Templat pesan</a>'
    . (pmb_admin() ? '<a class="btn btn-garis" href="' . e(pmb_url('wa')) . '">' . pmb_ikon('atur', 15) . ' Gateway</a>' : '');
?>
<div class="notif notif-info"><?= pmb_ikon('info', 17) ?><div><?= wa_gateway_siap() ? 'Gateway <b>' . e(WA_PENYEDIA[wa_gateway()['penyedia']]['label']) . '</b> aktif — pesan dapat terkirim otomatis.' : 'Tanpa gateway, siaran dikirim lewat <b>WhatsApp Web</b>: sistem menyiapkan pesan tiap penerima, Anda cukup menekan kirim satu per satu.' ?> Kirim hanya kepada orang yang bersedia dihubungi dan hindari pesan beruntun agar nomor tidak diblokir WhatsApp.</div></div>
<div class="kartu">
  <div class="kartu-kepala"><h2><?= pmb_ikon('kirim', 18) ?> Riwayat siaran</h2></div>
  <?php if (!$daftar): ?><?= sel_kosong('Belum ada siaran', 'Klik "Siaran baru", atau pilih pendaftar/peminat lalu "Kirim siaran WhatsApp".') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Siaran</th><th>Sasaran</th><th>Cara</th><th class="tengah">Penerima</th><th class="tengah">Terkirim</th><th class="tengah">Gagal</th><th>Kemajuan</th></tr></thead><tbody>
  <?php foreach ($daftar as $s): ?><tr><td><a href="<?= e(pmb_url('siaran', ['aksi' => 'lihat', 'id' => $s['id']])) ?>"><b><?= e($s['judul']) ?></b></a><span class="sub"><?= e(tgl_indo($s['dibuat'], true)) ?></span></td>
    <td><?= $s['sasaran'] === 'peminat' ? 'Peminat' : 'Pendaftar' ?></td><td><?= $s['mode'] === 'gateway' ? 'Gateway' : 'WhatsApp Web' ?></td><td class="tengah"><?= angka($s['total']) ?></td><td class="tengah"><?= angka($s['terkirim']) ?></td><td class="tengah"><?= angka($s['gagal']) ?></td>
    <td style="min-width:140px"><?= meter($s['total'] ? $s['terkirim'] / $s['total'] * 100 : 0, 'hijau') ?><span class="sub"><?= persen($s['terkirim'], $s['total'], 0) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

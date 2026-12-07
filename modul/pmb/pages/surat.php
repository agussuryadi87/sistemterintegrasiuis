<?php
/** Surat permohonan sosialisasi: buat satuan/massal, nomor otomatis, unduh PDF, pantau tindak lanjut. */
$aksi = get('aksi');
$id = (int) get('id');
$periode = periode_pilih();

if ($aksi === 'pdf') {
    $ids = $id ? [$id] : explode(',', get('ids'));
    $daftar = surat_ambil(array_slice($ids, 0, 300));
    if (!$daftar) {
        flash('galat', 'Surat tidak ditemukan.');
        ke('surat');
    }
    $nama = count($daftar) === 1 ? surat_nama_berkas($daftar[0]) : 'Surat-Sosialisasi-PMB-' . count($daftar) . '-surat-' . date('Ymd') . '.pdf';
    Pdf::kirim(surat_pdf($daftar), $nama, get('lihat') !== '1');
}

$mitraSemua = rows('SELECT id, jenis, nama, sebutan, alamat, kota FROM pmb_mitra WHERE aktif = 1 ORDER BY jenis, nama');

if (adalah_post()) {
    wajib_ubah('promosi');
    $op = post('op');
    if ($op === 'buat') {
        $jenis = isset(JENIS_MITRA[post('jenis')]) ? post('jenis') : 'sekolah';
        $nama = mb_substr(post('tujuan_nama'), 0, 190);
        $tanggal = post('tanggal');
        if ($nama === '' || !tanggal_sah($tanggal)) {
            flash('galat', 'Nama sekolah/instansi dan tanggal surat wajib diisi.');
            ke('surat', ['aksi' => 'buat']);
        }
        $alamat = mb_substr(post('tujuan_alamat'), 0, 300);
        $sebutan = mb_substr(post('tujuan_sebutan'), 0, 120) ?: surat_templat($jenis)['sebutan'];
        $mitraId = (int) post('mitra_id') ?: null;
        if (!$mitraId) {
            $mitraId = (int) val('SELECT id FROM pmb_mitra WHERE jenis = ? AND nama = ?', [$jenis, $nama], 0) ?: null;
        }
        if (!$mitraId && post('simpan_mitra') === '1') {
            $mitraId = insert('pmb_mitra', ['jenis' => $jenis, 'nama' => $nama, 'sebutan' => $sebutan, 'alamat' => $alamat, 'kota' => '', 'dibuat_oleh' => pid()]);
        }
        $sid = surat_buat(['jenis' => $jenis, 'mitra_id' => $mitraId, 'periode_id' => $periode['id'], 'tanggal' => $tanggal,
            'perihal' => mb_substr(post('perihal'), 0, 200) ?: surat_templat($jenis)['perihal'], 'lampiran' => mb_substr(post('lampiran'), 0, 100),
            'tujuan_sebutan' => $sebutan, 'tujuan_nama' => $nama, 'tujuan_alamat' => $alamat,
            'jadwal_kunjungan' => tanggal_sah(post('jadwal_kunjungan')) ? post('jadwal_kunjungan') : null, 'petugas' => mb_substr(post('petugas'), 0, 190)]);
        if (post('buat_tautan') === '1') {
            tautan_buat($nama, $mitraId, $sid, (int) $periode['id']);
        }
        flash('ok', 'Surat ' . val('SELECT nomor FROM pmb_surat WHERE id = ?', [$sid]) . ' dibuat. PDF diunduh otomatis.');
        ke('surat', ['aksi' => 'lihat', 'id' => $sid, 'baru' => 1]);
    }
    if ($op === 'massal') {
        $jenis = isset(JENIS_MITRA[post('jenis')]) ? post('jenis') : 'sekolah';
        $tanggal = post('tanggal');
        $pilih = array_slice(array_values(array_filter(array_map('intval', (array) ($_POST['mitra'] ?? [])))), 0, 200);
        if (!$pilih || !tanggal_sah($tanggal)) {
            flash('galat', 'Pilih minimal satu tujuan dan isi tanggal surat.');
            ke('surat', ['aksi' => 'massal', 'jenis' => $jenis]);
        }
        $t = surat_templat($jenis);
        $hasil = [];
        foreach (rows('SELECT * FROM pmb_mitra WHERE jenis = ? AND id IN (' . in_placeholder($pilih) . ') ORDER BY nama', array_merge([$jenis], $pilih)) as $m) {
            $sid = surat_buat(['jenis' => $jenis, 'mitra_id' => $m['id'], 'periode_id' => $periode['id'], 'tanggal' => $tanggal, 'perihal' => $t['perihal'],
                'lampiran' => mb_substr(post('lampiran'), 0, 100), 'tujuan_sebutan' => $m['sebutan'] ?: $t['sebutan'], 'tujuan_nama' => $m['nama'],
                'tujuan_alamat' => trim($m['alamat'] . ($m['kota'] !== '' && stripos($m['alamat'], $m['kota']) === false ? ($m['alamat'] !== '' ? ', ' : '') . $m['kota'] : '')),
                'jadwal_kunjungan' => null, 'petugas' => mb_substr(post('petugas'), 0, 190)]);
            if (post('buat_tautan') === '1') {
                tautan_buat($m['nama'], (int) $m['id'], $sid, (int) $periode['id']);
            }
            $hasil[] = $sid;
        }
        flash('ok', count($hasil) . ' surat dibuat. Seluruhnya diunduh dalam satu berkas PDF.');
        ke('surat', ['baru' => implode(',', $hasil)]);
    }
    $s = row('SELECT * FROM pmb_surat WHERE id = ?', [(int) post('id')]);
    if (!$s) {
        ke('surat');
    }
    if ($op === 'status') {
        $st = isset(STATUS_SURAT[post('status')]) ? post('status') : $s['status'];
        update('pmb_surat', ['status' => $st, 'jadwal_kunjungan' => tanggal_sah(post('jadwal_kunjungan')) ? post('jadwal_kunjungan') : null,
            'petugas' => mb_substr(post('petugas'), 0, 190), 'jumlah_hadir' => post('jumlah_hadir') !== '' ? max(0, (int) post('jumlah_hadir')) : null,
            'hasil' => mb_substr(post('hasil'), 0, 1000)], 'id = ?', [$s['id']]);
        pmb_catat('status_surat', 'surat', (int) $s['id'], $st);
        flash('ok', 'Perkembangan surat disimpan.');
    } elseif ($op === 'ubah') {
        $tanggal = tanggal_sah(post('tanggal')) ? post('tanggal') : $s['tanggal'];
        if (substr($tanggal, 0, 4) !== (string) $s['tahun']) {
            flash('galat', 'Tahun surat tidak boleh diubah karena nomor urut berlaku per tahun. Buat surat baru bila tahunnya berbeda.');
            ke('surat', ['aksi' => 'lihat', 'id' => $s['id']]);
        }
        $isi = (array) json_decode((string) $s['isi'], true);
        $isi['perihal'] = mb_substr(post('perihal'), 0, 200) ?: $s['perihal'];
        $isi['lampiran'] = mb_substr(post('lampiran'), 0, 100);
        $isi['paragraf'] = mb_substr(str_replace("\r", '', (string) ($_POST['paragraf'] ?? '')), 0, 6000);
        $nomor = substr($tanggal, 5, 2) !== substr($s['tanggal'], 5, 2) ? surat_format_nomor((int) $s['urutan'], $s['jenis'], $tanggal) : $s['nomor'];
        update('pmb_surat', ['tanggal' => $tanggal, 'nomor' => $nomor, 'perihal' => $isi['perihal'], 'tujuan_sebutan' => mb_substr(post('tujuan_sebutan'), 0, 120),
            'tujuan_nama' => mb_substr(post('tujuan_nama'), 0, 190) ?: $s['tujuan_nama'], 'tujuan_alamat' => mb_substr(post('tujuan_alamat'), 0, 300),
            'isi' => json_encode($isi, JSON_UNESCAPED_UNICODE)], 'id = ?', [$s['id']]);
        pmb_catat('ubah_surat', 'surat', (int) $s['id'], $nomor);
        flash('ok', 'Surat diperbarui' . ($nomor !== $s['nomor'] ? '; nomor menyesuaikan bulan menjadi ' . $nomor : '') . '.');
    } elseif ($op === 'tautan') {
        if (!val('SELECT 1 FROM pmb_tautan WHERE surat_id = ?', [$s['id']])) {
            tautan_buat($s['tujuan_nama'], $s['mitra_id'] ? (int) $s['mitra_id'] : null, (int) $s['id'], $s['periode_id'] ? (int) $s['periode_id'] : null);
        }
        flash('ok', 'Link biodata siswa dibuat.');
    } elseif ($op === 'hapus') {
        $kunci = surat_kunci_urut($s['jenis']);
        $terakhir = (int) val('SELECT terakhir FROM pmb_nomor WHERE kunci = ? AND tahun = ?', [$kunci, $s['tahun']], 0);
        if (!pmb_admin() && $terakhir !== (int) $s['urutan']) {
            flash('galat', 'Hanya surat bernomor terakhir yang dapat dihapus. Surat lain gunakan status "Dibatalkan".');
            ke('surat', ['aksi' => 'lihat', 'id' => $s['id']]);
        }
        q('DELETE FROM pmb_surat WHERE id = ?', [$s['id']]);
        if ($terakhir === (int) $s['urutan']) {
            q('UPDATE pmb_nomor SET terakhir = terakhir - 1 WHERE kunci = ? AND tahun = ?', [$kunci, $s['tahun']]);
        }
        pmb_catat('hapus_surat', 'surat', (int) $s['id'], $s['nomor']);
        flash('ok', 'Surat ' . $s['nomor'] . ' dihapus.');
        ke('surat');
    }
    ke('surat', ['aksi' => 'lihat', 'id' => $s['id']]);
}

$boleh = boleh_ubah('promosi');

if ($aksi === 'buat' && $boleh) {
    $pilihMitra = row('SELECT * FROM pmb_mitra WHERE id = ?', [(int) get('mitra')]);
    $jenis = $pilihMitra['jenis'] ?? (isset(JENIS_MITRA[get('jenis')]) ? get('jenis') : 'sekolah');
    $t = surat_templat($jenis);
    $subjudul = 'Isi tujuan saja — nomor, bulan, dan tahun diisi otomatis';
    ?>
    <form method="post" class="kartu pmb-form-surat">
      <?= csrf_field() ?><input type="hidden" name="op" value="buat">
      <div class="kartu-kepala"><div><h2><?= pmb_ikon('surat', 18) ?> Surat permohonan sosialisasi baru</h2>
        <p class="ket">Nomor berikutnya: <b><?= e(surat_nomor_berikut($jenis, date('Y-m-d'))) ?></b></p></div></div>
      <div class="kartu-isi">
        <div class="pmb-pilih" role="radiogroup" aria-label="Jenis surat">
          <?php foreach (JENIS_MITRA as $k => $d): $tk = surat_templat($k); ?>
            <label><input type="radio" name="jenis" value="<?= $k ?>" data-sebutan="<?= e($tk['sebutan']) ?>" data-perihal="<?= e($tk['perihal']) ?>" <?= $k === $jenis ? 'checked' : '' ?>><span><b><?= e($d['label']) ?></b><small>Kepada <?= e($tk['sebutan']) ?></small></span></label>
          <?php endforeach; ?>
        </div>
        <div class="form-baris"><label class="fl" for="sMitra">Pilih dari data (opsional)</label>
          <select id="sMitra" name="mitra_id" data-isi-bila>
            <option value="">— Tujuan baru, ketik di bawah —</option>
            <?php $grup = ''; foreach ($mitraSemua as $m): if ($m['jenis'] !== $grup): ?><?= $grup !== '' ? '</optgroup>' : '' ?><optgroup label="<?= e(JENIS_MITRA[$m['jenis']]['label']) ?>"><?php $grup = $m['jenis']; endif; ?>
              <option value="<?= (int) $m['id'] ?>" <?= ($pilihMitra['id'] ?? 0) == $m['id'] ? 'selected' : '' ?> data-isian="<?= e(json_encode(['jenis' => $m['jenis'], 'tujuan_nama' => $m['nama'], 'tujuan_alamat' => $m['alamat'], 'tujuan_sebutan' => $m['sebutan'] ?: surat_templat($m['jenis'])['sebutan']])) ?>"><?= e($m['nama'] . ($m['kota'] ? ' — ' . $m['kota'] : '')) ?></option>
            <?php endforeach; ?><?= $grup !== '' ? '</optgroup>' : '' ?>
          </select></div>
        <div class="form-grid">
          <div class="form-baris"><label class="fl" for="sNama">Nama sekolah / instansi <span class="wajib">*</span></label>
            <input type="text" id="sNama" name="tujuan_nama" maxlength="190" required value="<?= e($pilihMitra['nama'] ?? '') ?>" placeholder="Contoh: SMKN 1 Batam" autofocus></div>
          <div class="form-baris"><label class="fl" for="sAlamat">Alamat <span class="lemah">(kosongkan = “Tempat”)</span></label>
            <input type="text" id="sAlamat" name="tujuan_alamat" maxlength="300" value="<?= e($pilihMitra['alamat'] ?? '') ?>" placeholder="Jalan, kecamatan, kota"></div>
          <div class="form-baris"><label class="fl" for="sSebutan">Ditujukan kepada</label>
            <input type="text" id="sSebutan" name="tujuan_sebutan" maxlength="120" value="<?= e(($pilihMitra['sebutan'] ?? '') ?: $t['sebutan']) ?>"></div>
          <div class="form-baris"><label class="fl" for="sTgl">Tanggal surat</label><input type="date" id="sTgl" name="tanggal" required value="<?= date('Y-m-d') ?>"></div>
          <div class="form-baris"><label class="fl" for="sPerihal">Perihal</label><input type="text" id="sPerihal" name="perihal" maxlength="200" value="<?= e($t['perihal']) ?>"></div>
          <div class="form-baris"><label class="fl" for="sLamp">Lampiran</label><input type="text" id="sLamp" name="lampiran" maxlength="100" placeholder="Kosongkan bila tidak ada"></div>
          <div class="form-baris"><label class="fl" for="sJadwal">Rencana kunjungan</label><input type="date" id="sJadwal" name="jadwal_kunjungan"></div>
          <div class="form-baris"><label class="fl" for="sPetugas">Petugas sosialisasi</label><input type="text" id="sPetugas" name="petugas" maxlength="190" value="<?= e(pengguna()['nama']) ?>"></div>
        </div>
        <label class="cek"><input type="checkbox" name="simpan_mitra" value="1" checked> <span>Simpan tujuan baru ke data Sekolah &amp; Instansi</span></label>
        <label class="cek"><input type="checkbox" name="buat_tautan" value="1" checked> <span>Buat link &amp; QR biodata siswa untuk tujuan ini</span></label>
        <div class="pmb-aksi-form"><a class="btn btn-garis" href="<?= e(pmb_url('surat')) ?>">Batal</a>
          <button class="btn btn-utama" type="submit"><?= pmb_ikon('unduh', 16) ?> Buat surat &amp; unduh PDF</button></div>
      </div>
    </form>
    <?php
    return;
}

if ($aksi === 'massal' && $boleh) {
    $jenis = isset(JENIS_MITRA[get('jenis')]) ? get('jenis') : 'sekolah';
    $kota = get('kota');
    $belum = get('belum', '1') === '1';
    $par = [$periode['id'], $jenis];
    $syarat = '';
    if ($kota !== '') {
        $syarat .= ' AND m.kota = ?';
        $par[] = $kota;
    }
    $daftar = rows("SELECT m.*, (SELECT COUNT(*) FROM pmb_surat s WHERE s.mitra_id = m.id AND s.periode_id = ? AND s.status <> 'batal') AS surat
                      FROM pmb_mitra m WHERE m.aktif = 1 AND m.jenis = ? $syarat ORDER BY m.kota, m.nama", $par);
    if ($belum) {
        $daftar = array_values(array_filter($daftar, static fn ($m) => !$m['surat']));
    }
    $kotaAda = array_column(rows("SELECT DISTINCT kota FROM pmb_mitra WHERE jenis = ? AND kota <> '' ORDER BY kota", [$jenis]), 'kota');
    $subjudul = 'Satu klik membuat surat bernomor urut untuk banyak tujuan';
    ?>
    <form method="get" class="saring">
      <input type="hidden" name="h" value="surat"><input type="hidden" name="aksi" value="massal">
      <div class="form-baris"><label class="fl">Jenis</label><select name="jenis" data-auto-kirim><?php foreach (JENIS_MITRA as $k => $d): ?><option value="<?= $k ?>" <?= $k === $jenis ? 'selected' : '' ?>><?= e($d['label']) ?></option><?php endforeach; ?></select></div>
      <div class="form-baris"><label class="fl">Kota</label><select name="kota" data-auto-kirim><?= opsi(array_combine($kotaAda, $kotaAda), $kota, 'Semua kota') ?></select></div>
      <div class="form-baris"><label class="fl">Tampilkan</label><select name="belum" data-auto-kirim><?= opsi(['1' => 'Belum disurati periode ini', '0' => 'Semua'], $belum ? '1' : '0') ?></select></div>
    </form>
    <form method="post" class="kartu" data-konfirmasi="Buat surat bernomor urut untuk semua tujuan yang dipilih?" data-gaya="utama">
      <?= csrf_field() ?><input type="hidden" name="op" value="massal"><input type="hidden" name="jenis" value="<?= e($jenis) ?>">
      <div class="kartu-kepala"><div><h2><?= pmb_ikon('surat', 18) ?> Buat surat massal · <?= e(JENIS_MITRA[$jenis]['label']) ?></h2><p class="ket">Dipilih <b data-jumlah-pilih="mitra[]">0</b> dari <?= count($daftar) ?> tujuan · nomor berikutnya <?= e(surat_nomor_berikut($jenis, date('Y-m-d'))) ?></p></div>
        <div class="aksi"><a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('impor', ['jenis' => 'mitra'])) ?>"><?= pmb_ikon('impor', 14) ?> Impor daftar tujuan</a></div></div>
      <div class="kartu-isi">
        <div class="form-grid">
          <div class="form-baris"><label class="fl">Tanggal surat</label><input type="date" name="tanggal" required value="<?= date('Y-m-d') ?>"></div>
          <div class="form-baris"><label class="fl">Petugas sosialisasi</label><input type="text" name="petugas" maxlength="190" value="<?= e(pengguna()['nama']) ?>"></div>
          <div class="form-baris"><label class="fl">Lampiran</label><input type="text" name="lampiran" maxlength="100"></div>
          <div class="form-baris"><label class="fl">&nbsp;</label><label class="cek"><input type="checkbox" name="buat_tautan" value="1" checked> <span>Buat link biodata tiap tujuan</span></label></div>
        </div>
        <?php if (!$daftar): ?><?= sel_kosong('Tidak ada tujuan', 'Tambahkan data sekolah/instansi atau ubah saringan.') ?><?php else: ?>
        <input type="search" class="pmb-cari-cepat" data-saring-tabel="#tabelMassal" placeholder="Saring nama / alamat…">
        <div class="tabel-bungkus"><table class="tabel" id="tabelMassal">
          <thead><tr><th class="kolom-no"><input type="checkbox" data-pilih-semua="mitra[]" aria-label="Pilih semua"></th><th>Nama</th><th>Alamat</th><th>Kota</th><th class="tengah">Surat periode ini</th></tr></thead>
          <tbody><?php foreach ($daftar as $m): ?><tr>
            <td class="kolom-no"><input type="checkbox" name="mitra[]" value="<?= (int) $m['id'] ?>"></td>
            <td><b><?= e($m['nama']) ?></b><span class="sub"><?= e($m['kategori']) ?></span></td><td><?= e($m['alamat'] ?: '-') ?></td><td><?= e($m['kota'] ?: '-') ?></td>
            <td class="tengah"><?= (int) $m['surat'] ?: '-' ?></td></tr><?php endforeach; ?></tbody></table></div>
        <div class="pmb-aksi-form"><a class="btn btn-garis" href="<?= e(pmb_url('surat')) ?>">Batal</a>
          <button class="btn btn-utama" type="submit" data-butuh-pilihan><?= pmb_ikon('unduh', 16) ?> Buat &amp; unduh semua surat</button></div>
        <?php endif; ?>
      </div>
    </form>
    <?php
    return;
}

if ($aksi === 'lihat') {
    $s = row('SELECT s.*, m.nama AS mitra FROM pmb_surat s LEFT JOIN pmb_mitra m ON m.id = s.mitra_id WHERE s.id = ?', [$id]);
    if (!$s) {
        flash('galat', 'Surat tidak ditemukan.');
        ke('surat');
    }
    $isi = (array) json_decode((string) $s['isi'], true);
    $tautan = row('SELECT t.*, (SELECT COUNT(*) FROM pmb_peminat p WHERE p.tautan_id = t.id) AS jml FROM pmb_tautan t WHERE t.surat_id = ? ORDER BY t.id LIMIT 1', [$id]);
    $subjudul = $s['nomor'] . ' · ' . $s['tujuan_nama'];
    $urlPdf = pmb_url('surat', ['aksi' => 'pdf', 'id' => $id]);
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('surat')) . '">' . pmb_ikon('kiri', 15) . ' Daftar surat</a>'
        . '<a class="btn btn-utama" href="' . e($urlPdf) . '"' . (get('baru') ? ' data-unduh-otomatis' : '') . '>' . pmb_ikon('unduh', 15) . ' Unduh PDF</a>'
        . ($boleh ? '<button class="btn btn-garis" type="button" data-buka="tiraiUbahSurat">' . pmb_ikon('ubah', 15) . ' Ubah surat</button>' : '')
        . ($boleh ? '<a class="btn btn-garis" href="' . e(pmb_url('surat', ['aksi' => 'buat'])) . '">' . pmb_ikon('tambah', 15) . ' Surat baru</a>' : '');
    ?>
    <div class="pmb-dua">
      <div>
        <div class="kartu">
          <div class="kartu-kepala"><div><h2><?= pmb_ikon('surat', 18) ?> <?= e($s['nomor']) ?></h2><p class="ket"><?= e(tgl_indo($s['tanggal'])) ?> · dibuat <?= e(nama_pengguna((int) $s['dibuat_oleh'])) ?></p></div>
            <div><?= lencana_dari(JENIS_MITRA, $s['jenis']) ?> <?= lencana_dari(STATUS_SURAT, $s['status']) ?></div></div>
          <div class="kartu-isi"><dl class="rinci">
            <dt>Tujuan</dt><dd><?= e($s['tujuan_sebutan']) ?><br><b><?= e($s['tujuan_nama']) ?></b><br><?= e($s['tujuan_alamat'] ?: 'Tempat') ?></dd>
            <dt>Perihal</dt><dd><?= e($s['perihal']) ?></dd>
            <?php if ($s['mitra_id']): ?><dt>Data tujuan</dt><dd><a href="<?= e(pmb_url('mitra', ['aksi' => 'lihat', 'id' => $s['mitra_id']])) ?>"><?= e($s['mitra']) ?></a></dd><?php endif; ?>
          </dl></div>
        </div>
        <div class="kartu">
          <div class="kartu-kepala"><div><h2><?= pmb_ikon('target', 18) ?> Tindak lanjut surat</h2></div></div>
          <div class="kartu-isi"><form method="post">
            <?= csrf_field() ?><input type="hidden" name="op" value="status"><input type="hidden" name="id" value="<?= $id ?>">
            <div class="form-grid">
              <div class="form-baris"><label class="fl">Status</label><select name="status"<?= $boleh ? '' : ' disabled' ?>><?= opsi(STATUS_SURAT, $s['status']) ?></select></div>
              <div class="form-baris"><label class="fl">Jadwal kunjungan</label><input type="date" name="jadwal_kunjungan" value="<?= e((string) $s['jadwal_kunjungan']) ?>"></div>
              <div class="form-baris"><label class="fl">Petugas</label><input type="text" name="petugas" maxlength="190" value="<?= e($s['petugas']) ?>"></div>
              <div class="form-baris"><label class="fl">Siswa/peserta hadir</label><input type="number" name="jumlah_hadir" min="0" value="<?= e((string) $s['jumlah_hadir']) ?>"></div>
              <div class="form-baris penuh"><label class="fl">Hasil / catatan kunjungan</label><textarea name="hasil" rows="2" maxlength="1000"><?= e($s['hasil']) ?></textarea></div>
            </div>
            <?php if ($boleh): ?><button class="btn btn-utama btn-kecil" type="submit"><?= pmb_ikon('simpan', 14) ?> Simpan perkembangan</button><?php endif; ?>
          </form></div>
        </div>
        <div class="kartu">
          <div class="kartu-kepala"><div><h2><?= pmb_ikon('qr', 18) ?> Link biodata siswa</h2><p class="ket">Dibagikan saat sosialisasi agar siswa mengisi nomor HP &amp; email</p></div></div>
          <div class="kartu-isi">
            <?php if ($tautan): $u = pmb_url_publik('biodata', ['k' => $tautan['kode']]); ?>
              <div class="pmb-link"><input type="text" readonly id="linkBiodata" value="<?= e($u) ?>"><button type="button" class="btn btn-garis btn-kecil" data-salin="#linkBiodata"><?= pmb_ikon('salin', 14) ?> Salin</button></div>
              <p class="lemah kecil"><?= (int) $tautan['jml'] ?> siswa sudah mengisi · dibuka <?= (int) $tautan['dibuka'] ?> kali</p>
              <a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('tautan', ['aksi' => 'poster', 'id' => $tautan['id']])) ?>" target="_blank" rel="noopener"><?= pmb_ikon('qr', 14) ?> Poster QR</a>
              <a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('peminat', ['tautan' => $tautan['id']])) ?>">Lihat isian</a>
            <?php elseif ($boleh): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="tautan"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-utama btn-kecil" type="submit"><?= pmb_ikon('tautan', 14) ?> Buat link biodata</button></form>
            <?php else: ?><p class="lemah">Belum dibuat.</p><?php endif; ?>
          </div>
        </div>
        <?php if ($boleh): ?>
        <form method="post" data-konfirmasi="Hapus surat <?= e($s['nomor']) ?>? Untuk surat yang sudah dikirim, lebih baik ubah statusnya menjadi Dibatalkan."><?= csrf_field() ?><input type="hidden" name="op" value="hapus"><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btn-garis btn-kecil" type="submit"><?= pmb_ikon('hapus', 14) ?> Hapus surat</button></form>
        <?php endif; ?>
      </div>
      <div class="kartu pmb-pratinjau"><div class="kartu-kepala"><h2>Pratinjau</h2><a class="btn btn-garis btn-kecil" href="<?= e($urlPdf . '&lihat=1') ?>" target="_blank" rel="noopener"><?= pmb_ikon('mata', 14) ?> Buka</a></div>
        <iframe src="<?= e($urlPdf . '&lihat=1') ?>#toolbar=0&view=FitH" title="Pratinjau surat"></iframe></div>
    </div>

    <div class="tirai" id="tiraiUbahSurat" hidden><div class="modal lebar"><form method="post">
      <?= csrf_field() ?><input type="hidden" name="op" value="ubah"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-kepala"><h2>Ubah isi surat</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
      <div class="modal-isi">
        <div class="form-grid">
          <div class="form-baris"><label class="fl">Ditujukan kepada</label><input type="text" name="tujuan_sebutan" value="<?= e($s['tujuan_sebutan']) ?>" maxlength="120"></div>
          <div class="form-baris"><label class="fl">Nama sekolah / instansi</label><input type="text" name="tujuan_nama" value="<?= e($s['tujuan_nama']) ?>" maxlength="190" required></div>
          <div class="form-baris penuh"><label class="fl">Alamat</label><input type="text" name="tujuan_alamat" value="<?= e($s['tujuan_alamat']) ?>" maxlength="300"></div>
          <div class="form-baris"><label class="fl">Tanggal</label><input type="date" name="tanggal" value="<?= e($s['tanggal']) ?>"></div>
          <div class="form-baris"><label class="fl">Lampiran</label><input type="text" name="lampiran" value="<?= e($isi['lampiran'] ?? '') ?>" maxlength="100"></div>
          <div class="form-baris penuh"><label class="fl">Perihal</label><input type="text" name="perihal" value="<?= e($s['perihal']) ?>" maxlength="200"></div>
          <div class="form-baris penuh"><label class="fl">Isi surat <span class="lemah">(paragraf dipisah baris kosong; {tahun_akademik} diisi otomatis)</span></label><textarea name="paragraf" rows="11" maxlength="6000"><?= e($isi['paragraf'] ?? '') ?></textarea></div>
        </div>
      </div>
      <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
    </form></div></div>
    <?php
    return;
}

// ---------- daftar surat ----------
$fJenis = isset(JENIS_MITRA[get('jenis')]) ? get('jenis') : '';
$fStatus = isset(STATUS_SURAT[get('status')]) ? get('status') : '';
$cari = get('cari');
$syarat = ['(s.periode_id = ? OR s.periode_id IS NULL)'];
$par = [$periode['id']];
if ($fJenis) {
    $syarat[] = 's.jenis = ?';
    $par[] = $fJenis;
}
if ($fStatus) {
    $syarat[] = 's.status = ?';
    $par[] = $fStatus;
}
if ($cari !== '') {
    $syarat[] = '(s.tujuan_nama LIKE ? OR s.nomor LIKE ? OR s.petugas LIKE ?)';
    array_push($par, "%$cari%", "%$cari%", "%$cari%");
}
$where = implode(' AND ', $syarat);
$total = (int) val("SELECT COUNT(*) FROM pmb_surat s WHERE $where", $par);
[$off, $per, $hal, $jh] = pmb_paginasi($total, 50);
$daftar = rows("SELECT s.*, (SELECT COUNT(*) FROM pmb_peminat p JOIN pmb_tautan t ON t.id = p.tautan_id WHERE t.surat_id = s.id) AS biodata
                  FROM pmb_surat s WHERE $where ORDER BY s.tahun DESC, s.urutan DESC, s.id DESC LIMIT $per OFFSET $off", $par);
$rekap = array_column(rows('SELECT status, COUNT(*) AS n FROM pmb_surat WHERE periode_id = ? GROUP BY status', [$periode['id']]), 'n', 'status');
$baru = array_values(array_filter(array_map('intval', explode(',', get('baru')))));
if ($boleh) {
    $aksiKepala = '<a class="btn btn-utama" href="' . e(pmb_url('surat', ['aksi' => 'buat'])) . '">' . pmb_ikon('tambah', 15) . ' Buat surat</a>'
        . '<a class="btn btn-garis" href="' . e(pmb_url('surat', ['aksi' => 'massal'])) . '">' . pmb_ikon('grup', 15) . ' Surat massal</a>';
}
$aksiKepala .= '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'surat'])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor register (Excel)</a>';
if ($baru) {
    $aksiKepala .= '<a class="btn btn-garis" data-unduh-otomatis href="' . e(pmb_url('surat', ['aksi' => 'pdf', 'ids' => implode(',', $baru)])) . '">' . pmb_ikon('unduh', 15) . ' Unduh ' . count($baru) . ' surat baru</a>';
}
?>
<div class="grid-stat">
  <div class="stat"><span class="ik"><?= pmb_ikon('surat', 22) ?></span><div><div class="label">Surat periode ini</div><div class="nilai"><?= angka(array_sum($rekap)) ?></div></div></div>
  <div class="stat biru"><span class="ik"><?= pmb_ikon('kirim', 22) ?></span><div><div class="label">Dikirim / disetujui</div><div class="nilai"><?= angka(($rekap['dikirim'] ?? 0) + ($rekap['disetujui'] ?? 0)) ?></div></div></div>
  <div class="stat toska"><span class="ik"><?= pmb_ikon('centang', 22) ?></span><div><div class="label">Kunjungan terlaksana</div><div class="nilai"><?= angka($rekap['terlaksana'] ?? 0) ?></div></div></div>
  <div class="stat emas"><span class="ik"><?= pmb_ikon('grup', 22) ?></span><div><div class="label">Biodata dari link surat</div><div class="nilai"><?= angka(val('SELECT COUNT(*) FROM pmb_peminat p JOIN pmb_tautan t ON t.id = p.tautan_id WHERE t.surat_id IS NOT NULL AND t.periode_id = ?', [$periode['id']], 0)) ?></div></div></div>
</div>
<form method="get" class="saring">
  <input type="hidden" name="h" value="surat">
  <div class="form-baris" style="flex:1"><label class="fl">Cari</label><input type="search" name="cari" value="<?= e($cari) ?>" placeholder="Nama tujuan, nomor surat, atau petugas"></div>
  <div class="form-baris"><label class="fl">Jenis</label><select name="jenis" data-auto-kirim><?= opsi(JENIS_MITRA, $fJenis, 'Semua jenis') ?></select></div>
  <div class="form-baris"><label class="fl">Status</label><select name="status" data-auto-kirim><?= opsi(STATUS_SURAT, $fStatus, 'Semua status') ?></select></div>
  <button class="btn btn-garis" type="submit"><?= pmb_ikon('cari', 15) ?> Cari</button>
</form>
<div class="kartu">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('surat', 18) ?> Register surat sosialisasi</h2><p class="ket">PMB <?= e($periode['nama']) ?></p></div></div>
  <?php if (!$daftar): ?><?= sel_kosong('Belum ada surat', 'Klik "Buat surat" — cukup isi nama sekolah/instansi.') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th>Nomor</th><th>Tanggal</th><th>Jenis</th><th>Tujuan</th><th>Kunjungan</th><th class="tengah">Biodata</th><th>Status</th><th class="kolom-aksi no-cetak">Aksi</th></tr></thead>
    <tbody><?php foreach ($daftar as $s): ?>
      <tr<?= in_array((int) $s['id'], $baru, true) ? ' class="pmb-baris-baru"' : '' ?>>
        <td class="nowrap"><a href="<?= e(pmb_url('surat', ['aksi' => 'lihat', 'id' => $s['id']])) ?>"><b><?= e($s['nomor']) ?></b></a></td>
        <td class="nowrap"><?= e(tanggal_pendek($s['tanggal'])) ?></td><td><?= lencana_dari(JENIS_MITRA, $s['jenis']) ?></td>
        <td><b><?= e($s['tujuan_nama']) ?></b><span class="sub"><?= e($s['tujuan_alamat'] ?: $s['tujuan_sebutan']) ?></span></td>
        <td><?= $s['jadwal_kunjungan'] ? e(tanggal_pendek($s['jadwal_kunjungan'])) : '-' ?><span class="sub"><?= e($s['petugas']) ?></span></td>
        <td class="tengah"><?= (int) $s['biodata'] ?: '-' ?></td><td><?= lencana_dari(STATUS_SURAT, $s['status']) ?></td>
        <td class="no-cetak"><div class="aksi-baris">
          <a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('surat', ['aksi' => 'pdf', 'id' => $s['id']])) ?>" title="Unduh PDF"><?= pmb_ikon('unduh', 15) ?></a>
          <a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('surat', ['aksi' => 'lihat', 'id' => $s['id']])) ?>" title="Buka"><?= pmb_ikon('mata', 15) ?></a>
        </div></td>
      </tr><?php endforeach; ?></tbody>
  </table></div>
  <?= nav_halaman($hal, $jh, $total) ?>
  <?php endif; ?>
</div>

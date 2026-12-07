<?php
/** Halaman Profil: data diri, ganti kata sandi SSO, sesi aktif, dan akses modul. */

$p = pengguna();

if (adalah_post()) {
    csrf_cek();
    $aksi = post('aksi');

    if ($aksi === 'data') {
        $email = post('email');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('galat', 'Format email tidak sah.');
        } else {
            $lama = row('SELECT nip, email FROM core_pengguna WHERE id = ?', [pid()]) ?? [];
            update('core_pengguna', [
                'email'   => mb_substr($email, 0, 190),
                'telepon' => mb_substr(preg_replace('/[^0-9+ -]/', '', post('telepon')), 0, 30),
                'nip'     => mb_substr(post('nip'), 0, 40),
                'nidn'    => mb_substr(post('nidn'), 0, 30),
            ], 'id = ?', [pid()]);
            $kini = ['nip' => mb_substr(post('nip'), 0, 40), 'email' => mb_substr($email, 0, 190)];
            sinkron_identitas(pid(), array_filter($kini, static fn($v, $k) => $v !== (string) ($lama[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
            catat('ubah_profil', 'pengguna', pid());
            flash('ok', 'Data profil disimpan.');
        }
    } elseif ($aksi === 'sandi') {
        $lama = (string) ($_POST['sandi_lama'] ?? '');
        $baru = (string) ($_POST['sandi_baru'] ?? '');
        $hash = (string) val('SELECT password_hash FROM core_pengguna WHERE id = ?', [pid()]);
        if (!password_verify($lama, $hash)) {
            flash('galat', 'Kata sandi lama tidak sesuai.');
        } elseif ($baru !== (string) ($_POST['sandi_ulang'] ?? '')) {
            flash('galat', 'Ulangan kata sandi baru tidak sama.');
        } elseif (($pesan = cek_sandi($baru, $p['username'])) !== '') {
            flash('galat', $pesan);
        } else {
            // berlaku di portal & akun modul tertaut; sesi di perangkat lain dicabut
            sso_ganti_sandi_sendiri(pid(), $baru, sesi_id());
            catat('ganti_sandi', 'pengguna', pid());
            flash('ok', 'Kata sandi berhasil diganti. Sesi di perangkat lain telah diakhiri.');
        }
    } elseif ($aksi === 'cabut_sesi') {
        q('UPDATE core_sesi SET dicabut = NOW() WHERE pengguna_id = ? AND id <> ? AND dicabut IS NULL', [pid(), sesi_id()]);
        flash('ok', 'Semua sesi di perangkat lain telah diakhiri.');
    }
    redirect(url('profil'));
}

$akses = rows('SELECT m.nama, m.warna, m.kode, a.peran_label, a.aktif FROM core_akses_modul a
                 JOIN core_modul m ON m.id = a.modul_id WHERE a.pengguna_id = ? ORDER BY m.urut', [pid()]);
$sesi = rows('SELECT * FROM core_sesi WHERE pengguna_id = ? AND dicabut IS NULL
                AND aktif_terakhir > NOW() - INTERVAL ' . BATAS_DIAM_DETIK . ' SECOND ORDER BY aktif_terakhir DESC', [pid()]);
$unitJalur = [];
for ($id = $p['unit_id']; $id; ) {
    $u = row('SELECT id, induk_id, nama FROM core_unit WHERE id = ?', [$id]);
    if (!$u) {
        break;
    }
    array_unshift($unitJalur, $u['nama']);
    $id = $u['induk_id'];
}
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Profil</div>
    <h1>Halaman Profil</h1>
    <p>Identitas tunggal Anda untuk seluruh modul Sistem Informasi Terintegrasi.</p>
  </div>
</div>

<div class="dua-kolom-lebar">
  <div>
    <section class="kotak">
      <div class="kartu-sapa" style="box-shadow:none;border:0;padding:0;margin-bottom:16px">
        <div class="avatar"><?= e(inisial($p['nama'])) ?></div>
        <div class="sapa-teks">
          <b><?= e($p['nama']) ?></b>
          <span><?= e($p['jabatan'] ?: '-') ?></span>
          <span class="lemah">Username: <b><?= e($p['username']) ?></b> · <?= e(JENIS_PENGGUNA[$p['jenis']] ?? $p['jenis']) ?>
            <?= superadmin() ? ' · <span class="label label-emas">Superadmin</span>' : '' ?></span>
          <?php if ($unitJalur): ?><span class="lemah"><?= ikon('unit', 13) ?> <?= e(implode(' › ', $unitJalur)) ?></span><?php endif; ?>
        </div>
      </div>

      <h2>Data Kontak</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="data">
        <div class="kisi-form">
          <label class="medan"><span>Email</span><input type="email" name="email" value="<?= e($p['email']) ?>" maxlength="190"></label>
          <label class="medan"><span>Telepon / WhatsApp</span><input type="text" name="telepon" value="<?= e($p['telepon']) ?>" maxlength="30"></label>
          <label class="medan"><span>NIP / NIK Pegawai</span><input type="text" name="nip" value="<?= e($p['nip']) ?>" maxlength="40"></label>
          <label class="medan"><span>NIDN / NUPTK (dosen)</span><input type="text" name="nidn" value="<?= e($p['nidn']) ?>" maxlength="30"></label>
        </div>
        <p class="lemah" style="margin-top:0">Nama, jabatan, dan unit dikelola administrator agar konsisten di semua modul.</p>
        <button class="tombol" type="submit"><?= ikon('centang', 16) ?> Simpan</button>
      </form>
    </section>
  </div>

  <div>
    <section class="kotak">
      <h2>Akses Modul</h2>
      <?php if (!$akses): ?><p class="lemah">Belum ada akses modul.</p><?php endif; ?>
      <ul class="daftar-akses">
        <?php foreach ($akses as $a): ?>
          <li><span class="titik" style="background:<?= e($a['warna']) ?>"></span>
            <b><?= e($a['nama']) ?></b>
            <span class="lemah"><?= e($a['peran_label']) ?><?= (int) $a['aktif'] ? '' : ' · nonaktif' ?></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="lemah" style="margin-bottom:0">Hak rinci (menu & data yang boleh dilihat) tetap diatur di dalam masing-masing modul.</p>
    </section>
    <section class="kotak" id="sandi">
      <h2>Ganti Kata Sandi</h2>
      <p class="lemah" style="margin-top:-6px">Kata sandi ini dipakai untuk masuk ke portal dan seluruh modul.</p>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="sandi">
        <div class="kisi-form">
          <label class="medan penuh"><span>Kata sandi lama</span><input type="password" name="sandi_lama" required autocomplete="current-password"></label>
          <label class="medan"><span>Kata sandi baru</span><input type="password" name="sandi_baru" required minlength="<?= SANDI_MIN ?>" autocomplete="new-password"></label>
          <label class="medan"><span>Ulangi kata sandi baru</span><input type="password" name="sandi_ulang" required minlength="<?= SANDI_MIN ?>" autocomplete="new-password"></label>
        </div>
        <p class="lemah" style="margin-top:0">Minimal <?= SANDI_MIN ?> karakter, memuat huruf dan angka.</p>
        <button class="tombol" type="submit"><?= ikon('kunci', 16) ?> Ganti Kata Sandi</button>
      </form>
    </section>
  </div>
</div>

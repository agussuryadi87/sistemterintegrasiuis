<?php

$u        = user();
$subjudul = $u['nama'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = $_POST['op'] ?? '';

    if ($op === 'ganti_sandi') {
        $lama   = $_POST['lama'] ?? '';
        $baru   = $_POST['baru'] ?? '';
        $ulang  = $_POST['ulang'] ?? '';
        require_once APP_ROOT . '/../../core/sinkron.php';
        $akunPortal = sso_akun_modul('sirkat', (int) $u['id']);
        $simpan = $akunPortal ? row('SELECT password_hash FROM core_pengguna WHERE id = ?', [$akunPortal['id']])
            : row('SELECT password_hash FROM sirkat_pengguna WHERE id = ?', [$u['id']]);

        if (!$simpan || !password_verify($lama, $simpan['password_hash'])) {
            flash('Kata sandi lama tidak sesuai.', 'galat');
        } elseif (mb_strlen($baru) < 8 || !preg_match('/[A-Za-z]/', $baru) || !preg_match('/\d/', $baru)) {
            flash('Kata sandi baru minimal 8 karakter dan memuat huruf serta angka.', 'galat');
        } elseif ($baru === DEFAULT_PASSWORD || strcasecmp($baru, (string) ($u['username'] ?? '')) === 0
                  || preg_match('/^(password|12345678|123456789|qwertyui|admin123)/i', $baru)) {
            flash('Kata sandi terlalu mudah ditebak. Gunakan kombinasi huruf, angka, dan simbol.', 'galat');
        } elseif ($baru !== $ulang) {
            flash('Konfirmasi kata sandi tidak sama.', 'galat');
        } else {
            if ($akunPortal) { // sandi untuk masuk adalah sandi portal; salinan modul ikut disamakan
                sso_ganti_sandi_sendiri((int) $akunPortal['id'], $baru, (int) ($_SESSION['uis_sesi'] ?? 0));
            } else {
                update('sirkat_pengguna', ['password_hash' => password_hash($baru, PASSWORD_DEFAULT), 'sandi_bawaan' => 0], 'id = ?', [$u['id']]);
            }
            catat_log('ganti_sandi', 'pengguna', (int) $u['id']);
            flash('Kata sandi berhasil diganti.');
        }
        redirect(base_url('index.php?h=profil'));
    }

    if ($op === 'simpan_profil') {
        $baruProfil = [
            'nama'  => mb_substr(trim($_POST['nama'] ?? ''), 0, 190) ?: $u['nama'],
            'email' => mb_substr(trim($_POST['email'] ?? ''), 0, 190),
        ];
        if ($baruProfil['email'] !== '' && !filter_var($baruProfil['email'], FILTER_VALIDATE_EMAIL)) {
            flash('Format surel tidak sah.', 'galat');
            redirect(base_url('index.php?h=profil'));
        }
        $lamaProfil = row('SELECT nama, email FROM sirkat_pengguna WHERE id = ?', [$u['id']]) ?? [];
        update('sirkat_pengguna', $baruProfil, 'id = ?', [$u['id']]);
        // identitas yang baru diubah diteruskan ke akun portal dan modul lain yang tertaut
        require_once APP_ROOT . '/../../core/sinkron.php';
        sso_teruskan_dari_modul('sirkat', (int) $u['id'], $lamaProfil, $baruProfil, true, false);
        $_SESSION['user']['nama']  = $baruProfil['nama'];
        $_SESSION['user']['email'] = $baruProfil['email'];
        flash('Profil berhasil diperbarui.');
        redirect(base_url('index.php?h=profil'));
    }
}

$unit = $u['unit_id'] ? unit_get((int) $u['unit_id']) : null;
?>

<div style="display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(330px,1fr))">

  <div class="kartu">
    <div class="kartu-kepala"><h2>Identitas Akun</h2></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="simpan_profil">
      <div class="kartu-isi">
        <div class="form-baris">
          <label class="fl">Nama pengguna</label>
          <input type="text" class="isi-auto" value="<?= e($u['username']) ?>" readonly>
        </div>
        <div class="form-baris">
          <label class="fl">Nama lengkap</label>
          <input type="text" name="nama" value="<?= e($u['nama']) ?>" required>
        </div>
        <div class="form-baris">
          <label class="fl">Surel</label>
          <input type="email" name="email" value="<?= e($u['email'] ?? '') ?>">
        </div>
        <div class="form-baris">
          <label class="fl">Peran</label>
          <input type="text" class="isi-auto" value="<?= e(ROLES[$u['role']] ?? $u['role']) ?>" readonly>
        </div>
        <div class="form-baris">
          <label class="fl">Unit perencana</label>
          <input type="text" class="isi-auto" value="<?= e($unit['nama'] ?? 'Lintas unit') ?>" readonly>
        </div>
      </div>
      <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
        <button class="btn btn-utama" type="submit">Simpan Profil</button>
      </div>
    </form>
  </div>

  <div class="kartu" style="align-self:start">
    <div class="kartu-kepala"><h2>Ganti Kata Sandi</h2></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="ganti_sandi">
      <div class="kartu-isi">
        <div class="form-baris">
          <label class="fl">Kata sandi lama <span class="wajib">*</span></label>
          <input type="password" name="lama" required autocomplete="current-password">
        </div>
        <div class="form-baris">
          <label class="fl">Kata sandi baru <span class="wajib">*</span></label>
          <input type="password" name="baru" required minlength="8" autocomplete="new-password">
          <p class="bantuan">Minimal 8 karakter, memuat huruf dan angka. Berlaku untuk masuk portal dan semua modul.</p>
        </div>
        <div class="form-baris">
          <label class="fl">Ulangi kata sandi baru <span class="wajib">*</span></label>
          <input type="password" name="ulang" required minlength="8" autocomplete="new-password">
        </div>
        <?php if (!empty($u['login_terakhir'])): ?>
          <p class="bantuan">Masuk terakhir: <?= e(date('d/m/Y H:i', strtotime($u['login_terakhir']))) ?>.</p>
        <?php endif; ?>
      </div>
      <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
        <button class="btn btn-utama" type="submit">Ganti Kata Sandi</button>
      </div>
    </form>
  </div>

</div>

<?php if ($unit): ?>
<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Penugasan Indikator Renop Unit Anda</h2>
      <p class="ket"><?= e($unit['nama']) ?></p>
    </div>
  </div>
  <div class="kartu-isi rapat">
    <table class="tabel padat">
      <thead><tr><th style="width:130px">Kode</th><th>Indikator</th>
                 <th style="min-width:150px">Target</th><th class="ctr">Prioritas</th></tr></thead>
      <tbody>
      <?php
      $milik = array_filter(indikator_unit((int) $u['unit_id']), fn($i) => $i['prioritas'] !== 'Non-Renop');
      foreach ($milik as $i): ?>
        <tr>
          <td><b><?= e($i['kode']) ?></b></td>
          <td class="kecil"><?= e($i['indikator']) ?></td>
          <td class="kecil"><?= e($i['target']) ?></td>
          <td class="ctr"><span class="lc <?= kelas_prioritas($i['prioritas']) ?>"><?= e($i['prioritas']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$milik): ?>
        <tr><td colspan="4" class="kosong">Tidak ada indikator Renop yang ditugaskan ke unit ini.
            Unit tetap dapat mengusulkan kegiatan melalui 10 slot Non-Renop.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

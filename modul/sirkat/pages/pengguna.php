<?php

require_once __DIR__ . '/../lib/penanda-tangan.php';
require_once __DIR__ . '/../../../core/sinkron.php'; // akun & sandi untuk masuk ada di portal

$tab      = $_GET['tab'] ?? 'pengguna';
$subjudul = 'Administrasi sistem';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = $_POST['op'] ?? '';

    if ($op === 'simpan_pengguna') {
        $id       = (int) ($_POST['id'] ?? 0);
        $username = strtolower(trim($_POST['username'] ?? ''));
        $nama     = trim($_POST['nama'] ?? '');
        $role     = $_POST['role'] ?? 'unit';
        $unitId   = (int) ($_POST['unit_id'] ?? 0) ?: null;
        $sandi    = $_POST['password'] ?? '';

        if ($username === '' || $nama === '') {
            flash('Nama pengguna dan nama lengkap wajib diisi.', 'galat');
            redirect(base_url('index.php?h=pengguna'));
        }
        if (!isset(ROLES[$role])) {
            $role = 'unit';
        }
        if (in_array($role, ['unit', 'pejabat'], true) && !$unitId) {
            flash('Peran ' . e(ROLES[$role]) . ' harus terhubung ke satu unit perencana.', 'galat');
            redirect(base_url('index.php?h=pengguna'));
        }

        $bentrok = (int) val(
            'SELECT COUNT(*) FROM sirkat_pengguna WHERE username = ? AND id <> ?', [$username, $id], 0
        );
        if ($bentrok || ($id === 0 && sso_username_ada($username))) {
            flash('Nama pengguna <b>' . e($username) . '</b> sudah dipakai.', 'galat');
            redirect(base_url('index.php?h=pengguna'));
        }
        if ($sandi !== '' && (mb_strlen($sandi) < 8 || !preg_match('/[A-Za-z]/', $sandi) || !preg_match('/\d/', $sandi))) {
            flash('Kata sandi minimal 8 karakter dan memuat huruf serta angka.', 'galat');
            redirect(base_url('index.php?h=pengguna' . ($id ? '&sunting=' . $id : '')));
        }
        if ($id === (int) user()['id'] && (!isset($_POST['aktif']) || $role !== user()['role'])) {
            flash('Anda tidak dapat menonaktifkan atau mengubah peran akun sendiri.', 'galat');
            redirect(base_url('index.php?h=pengguna&sunting=' . $id));
        }

        $data = [
            'username' => $username,
            'nama'     => $nama,
            'jabatan'  => trim($_POST['jabatan'] ?? ''),
            'email'    => trim($_POST['email'] ?? ''),
            'unit_id'  => $unitId,
            'role'     => $role,
            'aktif'    => isset($_POST['aktif']) ? 1 : 0,
        ];

        if ($id > 0) {
            $lama = row('SELECT username, nama, jabatan, email, aktif, role FROM sirkat_pengguna WHERE id = ?', [$id]);
            if (!$lama) {
                flash('Akun tidak ditemukan.', 'galat');
                redirect(base_url('index.php?h=pengguna'));
            }
            if ($sandi !== '') {
                if (!sso_boleh_ubah_sandi_modul('sirkat', $id, true) || sso_setel_sandi_modul('sirkat', $id, $sandi) === null) {
                    flash('Kata sandi akun ini hanya dapat diubah dari portal.', 'galat');
                    redirect(base_url('index.php?h=pengguna&sunting=' . $id));
                }
                $data['password_hash'] = password_hash($sandi, PASSWORD_DEFAULT);
                $data['sandi_bawaan']  = 1;
            }
            update('sirkat_pengguna', $data, 'id = ?', [$id]);
            $peringatan = sso_teruskan_dari_modul('sirkat', $id, $lama, $data, $id === (int) user()['id'], true,
                $lama['role'] !== $role ? (ROLES[$role] ?? $role) : null);
            if ($peringatan !== '') {
                flash(e($peringatan), 'warn');
            }
            catat_log('ubah_pengguna', 'pengguna', $id, $username);
            flash('Akun <b>' . e($username) . '</b> berhasil diperbarui.' . ($sandi !== '' ? ' Kata sandi baru berlaku untuk masuk portal dan wajib diganti saat masuk.' : ''));
        } else {
            $awal = $sandi !== '' ? $sandi : sandi_acak();
            $data['password_hash'] = password_hash($awal, PASSWORD_DEFAULT);
            $data['sandi_bawaan']  = 1;
            $id = insert('sirkat_pengguna', $data);
            if (sso_setel_sandi_modul('sirkat', (int) $id, $awal) === null) {
                flash('Akun portal gagal dibuat, pengguna ini belum bisa masuk. Periksa menu Pengguna &amp; Akses Modul di portal.', 'galat');
            }
            catat_log('tambah_pengguna', 'pengguna', $id, $username);
            flash('Akun <b>' . e($username) . '</b> dibuat'
                . ($sandi === '' ? ' dengan kata sandi sementara (hanya ditampilkan sekali): <code>' . e($awal) . '</code>' : '') . '. Wajib diganti saat masuk pertama kali.');
        }
        redirect(base_url('index.php?h=pengguna'));
    }

    if ($op === 'hapus_pengguna') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id === (int) user()['id']) {
            flash('Anda tidak dapat menghapus akun sendiri.', 'galat');
        } else {
            q('DELETE FROM sirkat_pengguna WHERE id = ?', [$id]);
            sso_lepas_akun_modul('sirkat', $id);
            catat_log('hapus_pengguna', 'pengguna', $id);
            flash('Akun telah dihapus.');
        }
        redirect(base_url('index.php?h=pengguna'));
    }

    if ($op === 'simpan_periode') {
        $id     = (int) ($_POST['id'] ?? 0);
        $tahun  = (int) ($_POST['tahun'] ?? 0);
        $ambang = (float) str_replace(',', '.', $_POST['ambang'] ?? '10') / 100;

        if ($tahun < 2000 || $tahun > 2100) {
            flash('Tahun akhir periode tidak sah.', 'galat');
            redirect(base_url('index.php?h=pengguna&tab=periode'));
        }
        $data = [
            'tahun'           => $tahun,
            'nama'            => '',
            'status'          => $_POST['status'] ?? 'aktif',
            'ambang_nonrenop' => max(0, min(1, $ambang)),
            'mulai'           => ($tahun - 1) . '-09-01',
            'selesai'         => $tahun . '-08-31',
            'keterangan'      => 'Tahun akademik berjalan September ' . ($tahun - 1)
                                . ' sampai Agustus ' . $tahun . '.',
        ];
        $data['nama'] = trim($_POST['nama'] ?? '') ?: label_periode($data, true);
        if ($data['status'] === 'aktif') {
            q('UPDATE sirkat_periode SET status = "tutup" WHERE status = "aktif"');
        }
        if ($id > 0) {
            update('sirkat_periode', $data, 'id = ?', [$id]);
            flash('Periode ' . e(label_periode($data)) . ' diperbarui.');
        } else {
            if (val('SELECT id FROM sirkat_periode WHERE tahun = ?', [$tahun])) {
                flash('Periode ' . e(label_periode($data)) . ' sudah ada.', 'galat');
                redirect(base_url('index.php?h=pengguna&tab=periode'));
            }
            insert('sirkat_periode', $data);
            flash('Periode ' . e(label_periode($data)) . ' dibuat.');
        }
        require_once APP_ROOT . '/../../core/induk.php';
        induk_periode_selaraskan(); // periode RKAT terhubung ke data induk tahun anggaran
        catat_log('simpan_periode', 'periode', $id);
        redirect(base_url('index.php?h=pengguna&tab=periode'));
    }

    if ($op === 'ubah_unit') {
        $id = (int) ($_POST['id'] ?? 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        update('sirkat_unit', ['aktif' => $aktif], 'id = ?', [$id]);
        catat_log($aktif ? 'aktifkan_unit' : 'nonaktifkan_unit', 'unit', $id);
        flash('Status unit diperbarui.');
        redirect(base_url('index.php?h=pengguna&tab=unit'));
    }

    if ($op === 'simpan_penanda') {
        $tetap = is_array($_POST['tetap'] ?? null) ? $_POST['tetap'] : [];
        $unit  = is_array($_POST['unit'] ?? null) ? $_POST['unit'] : [];
        if (simpan_penanda_tangan($tetap, $unit)) {
            catat_log('simpan_penanda_tangan', 'penanda_tangan', 0);
            flash('Nama penanda tangan tersimpan dan langsung dipakai pada cetak PDF.');
        } else {
            flash('Nama penanda tangan tidak dapat disimpan. Pastikan folder <code>data</code> dapat ditulis.', 'galat');
        }
        redirect(base_url('index.php?h=pengguna&tab=ttd'));
    }

    if ($op === 'kunci_unit') {
        $id    = (int) ($_POST['id'] ?? 0);
        $kunci = ($_POST['kunci'] ?? '') === '1';
        $unit  = unit_get($id);
        if (!$unit) {
            flash('Unit tidak ditemukan.', 'galat');
        } elseif (!atur_kunci_unit($id, $kunci)) {
            flash('Status kunci tidak dapat disimpan. Pastikan folder <code>data</code> dapat ditulis.', 'galat');
        } else {
            catat_log($kunci ? 'kunci_unit' : 'buka_kunci_unit', 'unit', $id, $unit['nama']);
            flash('Unit <b>' . e($unit['nama']) . '</b> '
                . ($kunci ? 'dikunci. Pengguna unit tidak dapat lagi mengubah Program Kerja dan Rincian Anggaran.'
                          : 'dibuka kembali. Pengguna unit dapat mengubah data lagi.'));
        }
        redirect(base_url('index.php?h=pengguna&tab=unit'));
    }

    if ($op === 'kunci_semua') {
        $kunci  = ($_POST['kunci'] ?? '') === '1';
        $jumlah = 0;
        foreach (rows('SELECT id FROM sirkat_unit WHERE aktif = 1') as $u) {
            if (unit_terkunci((int) $u['id']) !== $kunci && atur_kunci_unit((int) $u['id'], $kunci)) {
                $jumlah++;
            }
        }
        catat_log($kunci ? 'kunci_semua_unit' : 'buka_kunci_semua_unit', 'unit', 0, $jumlah . ' unit');
        flash($jumlah . ' unit ' . ($kunci ? 'dikunci.' : 'dibuka kembali.'));
        redirect(base_url('index.php?h=pengguna&tab=unit'));
    }

    if ($op === 'simpan_unit') {
        $id    = (int) ($_POST['id'] ?? 0);
        $hasil = simpan_unit($id, $_POST);
        if (!$hasil['ok']) {
            flash($hasil['pesan'], 'galat');
            $_SESSION['isian_unit'] = array_intersect_key($_POST,
                array_flip(['nama', 'jenis', 'induk', 'peran_renop', 'buat_akun']));
            redirect(base_url('index.php?h=pengguna&tab=unit' . ($id ? '&sunting=' . $id : '')));
        }
        flash($hasil['pesan']);

        if ($id === 0 && !empty($_POST['buat_akun'])) {
            $_SESSION['akun_baru'] = [
                'unit' => unit_get($hasil['id'])['nama'] ?? '',
                'akun' => buat_akun_unit($hasil['id']),
            ];
        }
        redirect(base_url('index.php?h=pengguna&tab=unit'));
    }

    if ($op === 'hapus_unit') {
        $id   = (int) ($_POST['id'] ?? 0);
        $unit = unit_get($id);
        if (!$unit) {
            flash('Unit tidak ditemukan.', 'galat');
        } elseif (($alasan = alasan_tolak_hapus_unit($id)) !== null) {
            flash('Unit <b>' . e($unit['nama']) . '</b> tidak dapat dihapus: ' . e($alasan), 'galat');
        } else {
            q('DELETE FROM sirkat_unit WHERE id = ?', [$id]);
            q("DELETE FROM int_peta_unit WHERE modul_kode = 'sirkat' AND unit_modul_id = ?", [$id]);
            catat_log('hapus_unit', 'unit', $id, $unit['nama']);
            flash('Unit <b>' . e($unit['nama']) . '</b> dihapus.');
        }
        redirect(base_url('index.php?h=pengguna&tab=unit'));
    }
}

$sunting = isset($_GET['sunting']) ? row('SELECT * FROM sirkat_pengguna WHERE id = ?', [(int) $_GET['sunting']]) : null;
?>

<div class="kartu">
  <div class="kartu-kepala">
    <div class="aksi" style="margin-left:0">
      <?php foreach (['pengguna' => 'Pengguna', 'unit' => 'Unit Perencana',
                      'periode' => 'Periode RKAT', 'ttd' => 'Penanda Tangan',
                      'log' => 'Jejak Aktivitas'] as $k => $lbl): ?>
        <a class="btn <?= $tab === $k ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
           href="<?= e(base_url('index.php?h=pengguna&tab=' . $k)) ?>"><?= e($lbl) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php if ($tab === 'pengguna'): ?>
<?php
  $cari  = trim($_GET['q'] ?? '');
  $sql   = 'SELECT p.*, u.nama AS unit_nama FROM sirkat_pengguna p LEFT JOIN sirkat_unit u ON u.id = p.unit_id WHERE 1';
  $par   = [];
  if ($cari !== '') {
      $sql .= ' AND (p.username LIKE ? OR p.nama LIKE ? OR u.nama LIKE ?)';
      $s = '%' . $cari . '%';
      array_push($par, $s, $s, $s);
  }
  $daftar = rows($sql . ' ORDER BY FIELD(p.role,"admin","pimpinan","pejabat","unit"), p.username LIMIT 300', $par);
?>

<div class="daftar-akun">
  <div class="kartu">
    <div class="kartu-kepala">
      <div>
        <h2>Daftar Pengguna</h2>
        <p class="ket"><?= count($daftar) ?> akun ditampilkan.</p>
      </div>
      <div class="aksi">
        <form method="get" style="display:flex;gap:6px">
          <input type="hidden" name="h" value="pengguna">
          <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari akun…" style="width:190px;font-size:.82rem">
          <button class="btn btn-garis btn-kecil" type="submit"><?= ikon('cari', 14) ?> Cari</button>
        </form>
        <a class="btn btn-cetak btn-kecil" target="_blank"
           href="<?= e(base_url('export/akun-pdf.php')) ?>"
           title="Daftar nama pengguna dan kata sandi untuk dibagikan">
          <?= ikon('cetak', 15) ?> Cetak akun &amp; sandi
        </a>
      </div>
    </div>
    <div class="kartu-isi rapat">
      <div class="tabel-bungkus" style="max-height:640px;overflow-y:auto">
        <table class="tabel padat">
          <thead>
            <tr><th class="ctr" style="width:44px">No</th>
                <th>Nama pengguna</th><th>Nama</th><th>Unit</th>
                <th class="ctr">Peran</th><th class="ctr">Aktif</th><th></th></tr>
          </thead>
          <tbody>
          <?php $no = 0; foreach ($daftar as $p): $no++; ?>
            <tr>
              <td class="ctr lemah"><?= $no ?></td>
              <td><code><?= e($p['username']) ?></code></td>
              <td class="kecil"><?= e($p['nama']) ?></td>
              <td class="kecil lemah"><?= e($p['unit_nama'] ?: '—') ?></td>
              <td class="ctr"><span class="lc lc-<?= $p['role'] === 'admin' ? 'hijau'
                    : ($p['role'] === 'pimpinan' ? 'ungu' : ($p['role'] === 'pejabat' ? 'biru' : 'abu')) ?>">
                <?= e(ucfirst($p['role'])) ?></span></td>
              <td class="ctr"><?= $p['aktif'] ? ikon('centang', 15) : '<span class="lemah">–</span>' ?></td>
              <td class="nowrap">
                <a class="btn btn-garis btn-kecil"
                   href="<?= e(base_url('index.php?h=pengguna&sunting=' . $p['id'])) ?>">Ubah</a>
                <?php if ((int) $p['id'] !== (int) user()['id']): ?>
                  <form method="post" style="display:inline" onsubmit="return confirm('Hapus akun ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="op" value="hapus_pengguna">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button class="btn btn-bahaya btn-kecil" type="submit">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="kartu" style="align-self:start">
    <div class="kartu-kepala"><h2><?= $sunting ? 'Sunting Akun' : 'Tambah Akun' ?></h2></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="simpan_pengguna">
      <input type="hidden" name="id" value="<?= (int) ($sunting['id'] ?? 0) ?>">
      <div class="kartu-isi">
        <div class="form-baris">
          <label class="fl">Nama pengguna <span class="wajib">*</span></label>
          <input type="text" name="username" required value="<?= e($sunting['username'] ?? '') ?>">
        </div>
        <div class="form-baris">
          <label class="fl">Nama lengkap <span class="wajib">*</span></label>
          <input type="text" name="nama" required value="<?= e($sunting['nama'] ?? '') ?>">
        </div>
        <div class="form-baris">
          <label class="fl">Jabatan</label>
          <input type="text" name="jabatan" value="<?= e($sunting['jabatan'] ?? '') ?>">
        </div>
        <div class="form-baris">
          <label class="fl">Surel</label>
          <input type="email" name="email" value="<?= e($sunting['email'] ?? '') ?>">
        </div>
        <div class="form-baris">
          <label class="fl">Peran <span class="wajib">*</span></label>
          <select name="role" required>
            <?php foreach (ROLES as $k => $lbl): ?>
              <option value="<?= e($k) ?>" <?= ($sunting['role'] ?? 'unit') === $k ? 'selected' : '' ?>>
                <?= e($lbl) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-baris">
          <label class="fl">Unit perencana</label>
                    <select name="unit_id">
            <option value="">Tanpa unit (admin / pimpinan)</option>
            <?php foreach (unit_per_induk(false) as $namaInduk => $anggota): ?>
              <optgroup label="<?= e($namaInduk) ?>">
                <?php foreach ($anggota as $un): ?>
                  <option value="<?= (int) $un['id'] ?>"
                          <?= (int) ($sunting['unit_id'] ?? 0) === (int) $un['id'] ? 'selected' : '' ?>>
                    <?= e($un['nama']) ?><?= $un['aktif'] ? '' : ' (nonaktif)' ?>
                  </option>
                <?php endforeach; ?>
              </optgroup>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-baris">
          <label class="fl">Kata sandi</label>
          <input type="password" name="password" autocomplete="new-password"
                 placeholder="<?= $sunting ? 'kosongkan bila tidak diubah' : 'kosongkan untuk dibuatkan acak' ?>" minlength="8">
          <p class="bantuan">Berlaku untuk masuk portal; pemilik akun wajib menggantinya saat masuk.</p>
        </div>
        <label class="kecil" style="display:flex;gap:8px;align-items:center">
          <input type="checkbox" name="aktif" value="1" style="width:auto"
                 <?= ($sunting === null || $sunting['aktif']) ? 'checked' : '' ?>>
          Akun aktif dan dapat masuk
        </label>
      </div>
      <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
        <?php if ($sunting): ?>
          <a class="btn btn-garis" href="<?= e(base_url('index.php?h=pengguna')) ?>">Batal</a>
        <?php endif; ?>
        <button class="btn btn-utama" type="submit">Simpan</button>
      </div>
    </form>
  </div>
</div>

<?php elseif ($tab === 'unit'): ?>
<?php
  $suntingU = isset($_GET['sunting']) ? unit_get((int) $_GET['sunting']) : null;

  $isian = $_SESSION['isian_unit'] ?? null;
  unset($_SESSION['isian_unit']);
  $nilaiU = static fn(string $k) => $isian[$k] ?? ($suntingU[$k] ?? '');

  $akunBaru = $_SESSION['akun_baru'] ?? null;
  unset($_SESSION['akun_baru']);

  $kunciUnit    = daftar_kunci_unit();
  $pilihanPic   = unit_pilihan_pic();
  $pilihanJenis = unit_pilihan_jenis();
  $pilihanInduk = unit_pilihan_induk();

  $daftarUnit = rows(
      'SELECT u.*,
              (SELECT COUNT(*) FROM sirkat_ref_indikator ri
                WHERE ri.pic = COALESCE(NULLIF(u.peran_renop, ""), u.nama)) AS jml_ind,
              (SELECT COUNT(*) FROM sirkat_pengguna p WHERE p.unit_id = u.id) AS jml_akun,
              (SELECT COUNT(*) FROM sirkat_rkat_program pr JOIN sirkat_rkat r ON r.id = pr.rkat_id
                WHERE r.unit_id = u.id) AS jml_program
         FROM sirkat_unit u
        ORDER BY (u.induk IS NULL OR u.induk = ""), u.induk, u.nama');
?>

<?php if ($akunBaru && $akunBaru['akun']): ?>
  <div class="kartu" style="border-color:var(--hijau-500, #2e7d5b)">
    <div class="kartu-kepala">
      <div>
        <h2>Akun baru untuk <?= e($akunBaru['unit']) ?></h2>
        <p class="ket"><b>Catat sekarang.</b> Kata sandi ini hanya ditampilkan sekali; sistem
           menyimpan bentuk acaknya saja dan tidak dapat menampilkannya lagi.</p>
      </div>
    </div>
    <div class="kartu-isi tabel-bungkus" style="padding:14px 16px">
      <table class="tabel ramping">
        <thead><tr><th>Peran</th><th>Nama pengguna</th><th>Kata sandi</th></tr></thead>
        <tbody>
        <?php foreach ($akunBaru['akun'] as $a): ?>
          <tr>
            <td><?= e(ROLES[$a['peran']] ?? $a['peran']) ?></td>
            <td><code><?= e($a['username']) ?></code></td>
            <td><code><?= e($a['sandi']) ?></code></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="bantuan mb0" style="margin-top:10px">
        Pejabat penanggung jawab dapat mengisi sekaligus mengajukan dokumen; operator hanya
        mengisi. Sarankan pemiliknya mengganti sandi lewat menu <b>Profil Saya</b>.
      </p>
    </div>
  </div>
<?php endif; ?>

<div style="display:grid;gap:18px;grid-template-columns:minmax(0,1fr) 380px;align-items:start">
<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Unit Perencana</h2>
      <p class="ket"><?= count($daftarUnit) ?> unit, dikelompokkan menurut fakultas/lembaga.
        <?= count($kunciUnit) ?> unit sedang dikunci.</p>
    </div>
    <div class="aksi">
      <form method="post" style="display:inline"
            onsubmit="return confirm('Kunci SEMUA unit aktif? Pengguna unit tidak dapat lagi mengubah Program Kerja dan Rincian Anggaran. Hanya admin yang tetap bisa.')">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="kunci_semua">
        <input type="hidden" name="kunci" value="1">
        <button class="btn btn-garis btn-kecil" type="submit">Kunci semua unit</button>
      </form>
      <form method="post" style="display:inline"
            onsubmit="return confirm('Buka kunci semua unit?')">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="kunci_semua">
        <input type="hidden" name="kunci" value="0">
        <button class="btn btn-garis btn-kecil" type="submit">Buka semua</button>
      </form>
    </div>
  </div>
  <div class="kartu-isi rapat tabel-bungkus" style="max-height:720px;overflow-y:auto">
    <table class="tabel padat">
      <thead><tr><th>Unit perencana</th><th>Fakultas / lembaga</th><th>Jenis</th>
                 <th class="num">Indikator</th><th class="num">Akun</th><th class="ctr">Aktif</th>
                 <th class="ctr">Kunci</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($daftarUnit as $un): ?>
        <tr<?= $suntingU && (int) $suntingU['id'] === (int) $un['id'] ? ' style="background:var(--hijau-50, #eef6f1)"' : '' ?>>
          <td>
            <b><?= e($un['nama']) ?></b>
            <?php if (trim((string) $un['peran_renop']) !== ''): ?>
              <span class="kecil lemah" style="display:block">
                PIC di Renop: <?= e($un['peran_renop']) ?>
              </span>
            <?php endif; ?>
          </td>
          <td class="kecil lemah"><?= e($un['induk'] ?: '—') ?></td>
          <td class="kecil lemah"><?= e($un['jenis']) ?></td>
          <td class="num"><?= (int) $un['jml_ind'] ?></td>
          <td class="num">
            <?php if ((int) $un['jml_akun'] > 0): ?>
              <a href="<?= e(base_url('index.php?h=pengguna&q=' . rawurlencode($un['nama']))) ?>"
                 title="Lihat akun unit ini"><?= (int) $un['jml_akun'] ?></a>
            <?php else: ?>0<?php endif; ?>
          </td>
          <td class="ctr"><?= $un['aktif'] ? ikon('centang', 15) : '<span class="lemah">–</span>' ?></td>
          <?php $terkunci = isset($kunciUnit[(int) $un['id']]); ?>
          <td class="ctr nowrap">
            <form method="post" style="display:inline"
                  <?= $terkunci ? '' : 'onsubmit="return confirm(\'Kunci unit ini? Pengguna unit tidak dapat lagi mengubah Program Kerja dan Rincian Anggaran. Hanya admin yang tetap bisa.\')"' ?>>
              <?= csrf_field() ?>
              <input type="hidden" name="op" value="kunci_unit">
              <input type="hidden" name="id" value="<?= (int) $un['id'] ?>">
              <input type="hidden" name="kunci" value="<?= $terkunci ? '0' : '1' ?>">
              <?php if ($terkunci): ?>
                <button class="btn btn-bahaya btn-kecil" type="submit"
                        title="Dikunci oleh <?= e($kunciUnit[(int) $un['id']]['oleh'] ?? '') ?> pada <?= e($kunciUnit[(int) $un['id']]['waktu'] ?? '') ?>. Klik untuk membuka."><?= ikon('gembok', 13) ?> Terkunci</button>
              <?php else: ?>
                <button class="btn btn-garis btn-kecil" type="submit" title="Kunci unit ini">Kunci</button>
              <?php endif; ?>
            </form>
          </td>
          <td class="nowrap">
            <a class="btn btn-garis btn-kecil"
               href="<?= e(base_url('index.php?h=pengguna&tab=unit&sunting=' . (int) $un['id'])) ?>">Ubah</a>
            <form method="post" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="op" value="ubah_unit">
              <input type="hidden" name="id" value="<?= (int) $un['id'] ?>">
              <?php if ($un['aktif']): ?>
                <button class="btn btn-garis btn-kecil" type="submit"
                        onclick="return confirm('Nonaktifkan unit ini? Unit tidak lagi muncul pada pemilih unit dan rekap, tetapi datanya tetap tersimpan.')">Nonaktifkan</button>
              <?php else: ?>
                <input type="hidden" name="aktif" value="1">
                <button class="btn btn-garis btn-kecil" type="submit">Aktifkan</button>
              <?php endif; ?>
            </form>
                        <?php if ((int) $un['jml_program'] === 0 && (int) $un['jml_akun'] === 0): ?>
              <form method="post" style="display:inline"
                    onsubmit="return confirm('Hapus permanen unit <?= e(addslashes($un['nama'])) ?>? Unit ini belum memiliki program maupun akun.')">
                <?= csrf_field() ?>
                <input type="hidden" name="op" value="hapus_unit">
                <input type="hidden" name="id" value="<?= (int) $un['id'] ?>">
                <button class="btn btn-bahaya btn-kecil" type="submit">Hapus</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="kartu" style="position:sticky;top:12px">
  <div class="kartu-kepala"><h2><?= $suntingU ? 'Ubah Unit Perencana' : 'Tambah Unit Perencana' ?></h2></div>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="simpan_unit">
    <input type="hidden" name="id" value="<?= (int) ($suntingU['id'] ?? 0) ?>">
    <div class="kartu-isi">
      <div class="form-baris">
        <label class="fl" for="unNama">Nama unit <span class="wajib">*</span></label>
        <input type="text" id="unNama" name="nama" required maxlength="190"
               placeholder="mis. Wakil Dekan I FIKes" value="<?= e($nilaiU('nama')) ?>">
        <?php if ($suntingU): ?>
          <div class="kecil lemah" style="margin-top:4px">
            Nama ini juga dipakai untuk mencocokkan baris Berita Acara dan nama penanda
            tangan. Ubah hanya bila memang keliru tulis.
          </div>
        <?php endif; ?>
      </div>

      <div class="form-baris">
        <label class="fl" for="unInduk">Fakultas / lembaga</label>
        <input type="text" id="unInduk" name="induk" maxlength="120" list="daftarInduk"
               placeholder="Pilih atau ketik nama baru" value="<?= e($nilaiU('induk')) ?>">
        <datalist id="daftarInduk">
          <?php foreach ($pilihanInduk as $ind): ?><option value="<?= e($ind) ?>"></option><?php endforeach; ?>
        </datalist>
        <div class="kecil lemah" style="margin-top:4px">
          Menentukan kelompok unit pada Beranda, Rekap Universitas, dan Berita Acara.
          Pilih dari daftar supaya tulisannya sama persis.
        </div>
      </div>

      <div class="form-baris">
        <label class="fl" for="unJenis">Jenis unit</label>
        <select id="unJenis" name="jenis">
          <?php $jenisKini = $nilaiU('jenis') ?: 'Fakultas'; ?>
          <?php foreach ($pilihanJenis as $j): ?>
            <option value="<?= e($j) ?>" <?= $jenisKini === $j ? 'selected' : '' ?>><?= e($j) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-baris">
        <label class="fl" for="unPeran">PIC di Renop</label>
        <select id="unPeran" name="peran_renop">
          <?php $peranKini = (string) $nilaiU('peran_renop'); ?>
          <option value="">— Sama dengan nama unit —</option>
          <?php if ($peranKini !== '' && !isset($pilihanPic[$peranKini])): ?>
            <option value="<?= e($peranKini) ?>" selected><?= e($peranKini) ?> (0 indikator)</option>
          <?php endif; ?>
          <?php foreach ($pilihanPic as $pic => $n): ?>
            <option value="<?= e($pic) ?>" <?= $peranKini === $pic ? 'selected' : '' ?>>
              <?= e($pic) ?> (<?= $n ?> indikator)
            </option>
          <?php endforeach; ?>
        </select>
        <div class="kecil lemah" style="margin-top:4px">
          Menentukan indikator Renop yang dapat dipilih unit pada lembar Program Kerja.
          Contoh: unit "Wakil Dekan I FIKes" memakai PIC <b>Wakil Dekan I</b>.
          Slot Non-Renop (NR.01–NR.10) selalu tersedia untuk semua unit.
        </div>
      </div>

      <?php if (!$suntingU): ?>
        <label class="kecil" style="display:flex;gap:8px;align-items:flex-start">
          <input type="checkbox" name="buat_akun" value="1" style="width:auto;margin-top:3px"
                 <?= ($isian === null || !empty($isian['buat_akun'])) ? 'checked' : '' ?>>
          <span>Buatkan sekaligus akun <b>pejabat</b> dan <b>operator</b> dengan kata sandi
                acak. Nama penggunanya mengikuti nama unit, misalnya
                <code>wakil.dekan.i.fikes</code> dan <code>op.wakil.dekan.i.fikes</code>.</span>
        </label>
      <?php endif; ?>
    </div>
    <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
      <?php if ($suntingU): ?>
        <a class="btn btn-garis" href="<?= e(base_url('index.php?h=pengguna&tab=unit')) ?>">Batal</a>
      <?php endif; ?>
      <button class="btn btn-utama" type="submit"><?= ikon('simpan', 15) ?> Simpan</button>
    </div>
  </form>
</div>
</div>

<?php elseif ($tab === 'periode'): ?>
<?php
require_once APP_ROOT . '/../../core/induk.php';
induk_periode_selaraskan();
$suntingP = isset($_GET['p']) ? row('SELECT * FROM sirkat_periode WHERE id = ?', [(int) $_GET['p']]) : null; ?>
<div style="display:grid;gap:18px;grid-template-columns:minmax(0,1fr) 360px">
  <div class="kartu">
    <div class="kartu-kepala"><h2>Periode RKAT</h2></div>
    <div class="kartu-isi rapat">
      <table class="tabel">
        <thead><tr><th>Tahun</th><th>Nama</th><th class="ctr">Status</th>
                   <th class="num">Ambang Non-Renop</th><th class="num">Unit menyusun</th><th></th></tr></thead>
        <tbody>
        <?php foreach (periode_semua() as $pr): ?>
          <tr>
            <td><b><?= (int) $pr['tahun'] ?></b></td>
            <td class="kecil"><?= e($pr['nama']) ?>
              <div class="kecil lemah"><?= e($pr['keterangan']) ?></div>
              <div class="kecil lemah"><?= e(induk_periode_keterangan('sirkat', $pr)) ?></div></td>
            <td class="ctr"><span class="lc lc-<?= $pr['status'] === 'aktif' ? 'hijau' : 'abu' ?>">
              <?= e(ucfirst($pr['status'])) ?></span></td>
            <td class="num"><?= persen((float) $pr['ambang_nonrenop'], 0) ?></td>
            <td class="num"><?= (int) val('SELECT COUNT(*) FROM sirkat_rkat WHERE periode_id = ?', [$pr['id']], 0) ?></td>
            <td><a class="btn btn-garis btn-kecil"
                   href="<?= e(base_url('index.php?h=pengguna&tab=periode&p=' . $pr['id'])) ?>">Ubah</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="kartu" style="align-self:start">
    <div class="kartu-kepala"><h2><?= $suntingP ? 'Sunting Periode' : 'Tambah Periode' ?></h2></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="simpan_periode">
      <input type="hidden" name="id" value="<?= (int) ($suntingP['id'] ?? 0) ?>">
      <div class="kartu-isi">
        <?php
          $tahunMedan = (int) ($suntingP['tahun'] ?? (DEFAULT_TAHUN + 1));
          $contohNama = label_periode(['tahun' => $tahunMedan], true);
        ?>
        <div class="form-baris">
          <label class="fl">Tahun akhir periode <span class="wajib">*</span></label>
          <input type="number" name="tahun" required min="2000" max="2100"
                 value="<?= e($tahunMedan) ?>">
          <div class="kecil lemah" style="margin-top:4px">
            Isi <?= e($tahunMedan) ?> untuk <?= e(label_periode(['tahun' => $tahunMedan])) ?>.
            Periode berjalan September <?= e($tahunMedan - 1) ?> sampai Agustus <?= e($tahunMedan) ?>.
          </div>
        </div>
        <div class="form-baris">
          <label class="fl">Nama periode</label>
          <input type="text" name="nama" value="<?= e($suntingP['nama'] ?? '') ?>"
                 placeholder="<?= e($contohNama) ?>">
          <div class="kecil lemah" style="margin-top:4px">
            Kosongkan untuk memakai sebutan bawaan <?= e($contohNama) ?>.
          </div>
        </div>
        <div class="form-baris">
          <label class="fl">Ambang porsi Non-Renop (%)</label>
          <input type="number" name="ambang" step="0.1" min="0" max="100"
                 value="<?= e($suntingP ? round((float) $suntingP['ambang_nonrenop'] * 100, 1) : 10) ?>">
        </div>
        <div class="form-baris">
          <label class="fl">Status</label>
          <select name="status">
            <?php foreach (['aktif' => 'Aktif (unit dapat menyusun)', 'tutup' => 'Tutup',
                            'arsip' => 'Arsip'] as $k => $lbl): ?>
              <option value="<?= e($k) ?>" <?= ($suntingP['status'] ?? 'aktif') === $k ? 'selected' : '' ?>>
                <?= e($lbl) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
        <?php if ($suntingP): ?>
          <a class="btn btn-garis" href="<?= e(base_url('index.php?h=pengguna&tab=periode')) ?>">Batal</a>
        <?php endif; ?>
        <button class="btn btn-utama" type="submit">Simpan</button>
      </div>
    </form>
  </div>
</div>

<?php elseif ($tab === 'ttd'): ?>
<?php
  $dataTtd  = data_penanda_tangan();
  $unitTtd  = rows('SELECT id, nama, induk FROM sirkat_unit WHERE aktif = 1 ORDER BY (induk IS NULL OR induk = ""), induk, nama');
?>
<form method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="op" value="simpan_penanda">

  <div class="kartu">
    <div class="kartu-kepala">
      <div>
        <h2>Pejabat Tetap</h2>
        <p class="ket">Muncul pada cetak PDF RKAT, Rekap Program, dan Pemeriksaan Komite. Kosongkan nama untuk kembali ke isian bawaan.</p>
      </div>
    </div>
    <div class="kartu-isi rapat tabel-bungkus">
      <table class="tabel padat">
        <thead><tr><th>Jabatan</th><th>Nama lengkap dan gelar</th><th style="width:240px">NIP / NUP</th></tr></thead>
        <tbody>
        <?php foreach (LABEL_PENANDA_TETAP as $kunci => $label):
            $nilai = $dataTtd['tetap'][$kunci] ?? PENANDA_TANGAN[$kunci]; ?>
          <tr>
            <td class="kecil"><b><?= e($label) ?></b></td>
            <td><input type="text" name="tetap[<?= e($kunci) ?>][nama]" maxlength="150" value="<?= e(trim($nilai['nama'])) ?>"
                       placeholder="Nama belum diisi"></td>
            <td><input type="text" name="tetap[<?= e($kunci) ?>][nomor]" maxlength="60" value="<?= e($nilai['nomor']) ?>"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="kartu">
    <div class="kartu-kepala">
      <div>
        <h2>Pejabat Penanggung Jawab per Unit</h2>
        <p class="ket">Nama di kolom tanda tangan kanan pada cetak PDF RKAT tiap unit. Bila kosong, cetak menampilkan titik-titik.
          Tulisan abu-abu adalah isian bawaan sistem.</p>
      </div>
    </div>
    <div class="kartu-isi rapat tabel-bungkus" style="max-height:640px;overflow-y:auto">
      <table class="tabel padat">
        <thead><tr><th>Unit perencana</th><th>Nama lengkap dan gelar</th><th style="width:240px">NIP / NUP</th></tr></thead>
        <tbody>
        <?php foreach ($unitTtd as $un):
            $simpanan = $dataTtd['unit'][(int) $un['id']] ?? null;
            $bawaan   = penanda_tangan(penanda_tangan_unit($un['nama'])); ?>
          <tr>
            <td class="kecil"><b><?= e($un['nama']) ?></b>
              <?php if (trim((string) $un['induk']) !== ''): ?>
                <span class="lemah" style="display:block"><?= e($un['induk']) ?></span>
              <?php endif; ?></td>
            <td><input type="text" name="unit[<?= (int) $un['id'] ?>][nama]" maxlength="150"
                       value="<?= e($simpanan['nama'] ?? '') ?>"
                       placeholder="<?= e($bawaan['nama'] ?? 'Nama belum diisi') ?>"></td>
            <td><input type="text" name="unit[<?= (int) $un['id'] ?>][nomor]" maxlength="60"
                       value="<?= e($simpanan['nomor'] ?? '') ?>"
                       placeholder="<?= e($bawaan['nomor'] ?? '') ?>"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
      <button class="btn btn-utama" type="submit"><?= ikon('simpan', 15) ?> Simpan Penanda Tangan</button>
    </div>
  </div>
</form>

<?php else: ?>
<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Jejak Aktivitas</h2>
    </div>
  </div>
  <div class="kartu-isi rapat">
    <div class="tabel-bungkus" style="max-height:640px;overflow-y:auto">
      <table class="tabel padat">
        <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Objek</th><th>Keterangan</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach (rows(
            'SELECT l.*, p.username FROM sirkat_log_aktivitas l
               LEFT JOIN sirkat_pengguna p ON p.id = l.pengguna_id
              ORDER BY l.id DESC LIMIT 300') as $l): ?>
          <tr>
            <td class="kecil nowrap"><?= e(date('d/m/Y H:i', strtotime($l['waktu']))) ?></td>
            <td class="kecil"><code><?= e($l['username'] ?: '—') ?></code></td>
            <td class="kecil"><?= e($l['aksi']) ?></td>
            <td class="kecil lemah"><?= e($l['objek']) ?><?= $l['objek_id'] ? ' #' . (int) $l['objek_id'] : '' ?></td>
            <td class="kecil"><?= e($l['keterangan']) ?></td>
            <td class="kecil lemah"><?= e($l['ip']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<?php
/**
 * Administrasi pengguna SSO + pemetaan akses ke akun lokal tiap modul.
 *   ?h=pengguna              daftar
 *   ?h=pengguna&id=N         ubah pengguna + kelola akses modul
 *   ?h=pengguna&id=baru      tambah pengguna
 */

$id = get('id');
$modulTerpasang = rows("SELECT * FROM core_modul WHERE status = 'aktif' AND path <> '' ORDER BY urut");

if (adalah_post()) {
    csrf_cek();
    $aksi = post('aksi');
    $pid = (int) post('pengguna_id');

    if ($aksi === 'sinkron') {
        $kode = post('modul');
        $r = sinkron_modul($kode, post('akun_id') !== '' ? (int) post('akun_id') : null);
        catat('sinkron_akun', 'modul', 0, $kode . ': ' . $r['dibuat'] . ' dibuat, ' . $r['ditautkan'] . ' ditautkan');
        flash($r['dibuat'] + $r['ditautkan'] > 0 ? 'ok' : 'info',
              $r['dibuat'] + $r['ditautkan'] > 0
                ? 'Sinkron ' . $kode . ': ' . $r['dibuat'] . ' akun SSO dibuat, ' . $r['ditautkan'] . ' ditautkan ke akun yang sudah ada.'
                : 'Tidak ada akun yang perlu disinkronkan.');
        redirect(url('pengguna'));
    }

    if ($aksi === 'simpan') {
        $data = [
            'nama'       => mb_substr(post('nama'), 0, 190),
            'username'   => mb_substr(post('username'), 0, 60),
            'jabatan'    => mb_substr(post('jabatan'), 0, 190),
            'nip'        => mb_substr(post('nip'), 0, 40),
            'email'      => mb_substr(post('email'), 0, 190),
            'unit_id'    => (int) post('unit_id') ?: null,
            'jenis'      => array_key_exists(post('jenis'), JENIS_PENGGUNA) ? post('jenis') : 'tendik',
            'aktif'      => post('aktif') === '1' ? 1 : 0,
            'superadmin' => post('superadmin') === '1' ? 1 : 0,
        ];
        $galat = '';
        if ($data['nama'] === '' || !preg_match('/^[A-Za-z0-9._@ &-]{3,60}$/', $data['username'])) {
            $galat = 'Nama wajib diisi; username 3–60 karakter (huruf, angka, titik, garis).';
        } elseif ((int) val('SELECT COUNT(*) FROM core_pengguna WHERE username = ? AND id <> ?', [$data['username'], $pid]) > 0) {
            $galat = 'Username sudah dipakai.';
        } elseif ($pid === pid() && (!$data['superadmin'] || !$data['aktif'])) {
            $galat = 'Anda tidak dapat mencabut status superadmin / menonaktifkan akun sendiri.';
        }
        if ($galat) {
            flash('galat', $galat);
            redirect(url('pengguna', ['id' => $pid ?: 'baru']));
        }
        if ($pid) {
            $lama = row('SELECT nama, jabatan, nip, email, username FROM core_pengguna WHERE id = ?', [$pid]) ?? [];
            update('core_pengguna', $data, 'id = ?', [$pid]);
            // identitas yang baru diubah diteruskan ke akun tiap modul
            sinkron_identitas($pid, array_filter(array_intersect_key($data, $lama), static fn($v, $k) => (string) $v !== (string) $lama[$k], ARRAY_FILTER_USE_BOTH));
            if (!$data['aktif']) {
                q('UPDATE core_sesi SET dicabut = NOW() WHERE pengguna_id = ? AND dicabut IS NULL', [$pid]);
            }
            catat('ubah_pengguna', 'pengguna', $pid, $data['username']);
            flash('ok', 'Data pengguna disimpan.');
        } else {
            $data['password_hash'] = password_hash(SANDI_BAWAAN, PASSWORD_DEFAULT);
            $data['sandi_bawaan'] = 1;
            $pid = insert('core_pengguna', $data);
            catat('tambah_pengguna', 'pengguna', $pid, $data['username']);
            flash('ok', 'Pengguna dibuat dengan kata sandi bawaan. Minta pengguna segera menggantinya.');
        }
        redirect(url('pengguna', ['id' => $pid]));
    }

    if ($aksi === 'samakan' && $pid) {
        $inti = row('SELECT nama, nip, email FROM core_pengguna WHERE id = ?', [$pid]) ?? [];
        // hanya kolom yang terisi di portal, agar data di modul tidak terhapus oleh kolom kosong
        $gagal = sinkron_identitas($pid, array_filter($inti, static fn ($v) => trim((string) $v) !== ''));
        catat('samakan_identitas', 'pengguna', $pid);
        flash($gagal ? 'galat' : 'ok', $gagal
            ? 'Sebagian data tidak dapat disamakan: ' . implode(', ', $gagal) . '.'
            : 'Nama, NIP, dan surel di semua modul yang tertaut kini sama dengan data portal.');
        redirect(url('pengguna', ['id' => $pid]));
    }

    if ($aksi === 'reset_sandi' && $pid) {
        update('core_pengguna', ['password_hash' => password_hash(SANDI_BAWAAN, PASSWORD_DEFAULT), 'sandi_bawaan' => 1], 'id = ?', [$pid]);
        sso_tandai_sandi($pid, 1);
        q('UPDATE core_sesi SET dicabut = NOW() WHERE pengguna_id = ? AND dicabut IS NULL', [$pid]);
        catat('reset_sandi', 'pengguna', $pid);
        flash('ok', 'Kata sandi disetel ulang ke kata sandi bawaan dan semua sesinya diakhiri.');
        redirect(url('pengguna', ['id' => $pid]));
    }

    if ($aksi === 'akses' && $pid) {
        $modulId = (int) post('modul_id');
        $m = row('SELECT * FROM core_modul WHERE id = ?', [$modulId]);
        $akun = (int) post('akun_modul_id') ?: null;
        $modulKit = $m && !isset(AKUN_MODUL[$m['kode']]);
        $peranKode = $modulKit ? (array_key_exists(post('peran_kode'), PERAN_KIT) ? post('peran_kode') : 'pembaca') : null;
        if ($modulKit) {
            $akun = $pid; // modul berbasis kit memakai id akun SSO langsung
        }
        if (!$m) {
            redirect(url('pengguna', ['id' => $pid]));
        }
        if (post('hapus') === '1') {
            q('DELETE FROM core_akses_modul WHERE pengguna_id = ? AND modul_id = ?', [$pid, $modulId]);
            catat('cabut_akses', 'modul', $modulId, 'pengguna ' . $pid);
            flash('ok', 'Akses ' . $m['nama'] . ' dicabut.');
            redirect(url('pengguna', ['id' => $pid]));
        }
        $dipakai = $akun ? val('SELECT p.nama FROM core_akses_modul a JOIN core_pengguna p ON p.id = a.pengguna_id
                                 WHERE a.modul_id = ? AND a.akun_modul_id = ? AND a.pengguna_id <> ?', [$modulId, $akun, $pid]) : null;
        if ($dipakai) {
            flash('galat', 'Akun modul itu sudah dipetakan ke pengguna lain: ' . $dipakai . '.');
            redirect(url('pengguna', ['id' => $pid]));
        }
        q('INSERT INTO core_akses_modul (pengguna_id, modul_id, akun_modul_id, peran_label, peran_kode, aktif) VALUES (?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE akun_modul_id = VALUES(akun_modul_id), peran_label = VALUES(peran_label), peran_kode = VALUES(peran_kode), aktif = VALUES(aktif)',
          [$pid, $modulId, $akun, $modulKit ? (explode(' — ', PERAN_KIT[$peranKode])[0]) : mb_substr(post('peran_label'), 0, 100), $peranKode, post('aktif') === '1' ? 1 : 0]);
        catat('atur_akses', 'modul', $modulId, 'pengguna ' . $pid . ' -> akun ' . ($akun ?? '-'));
        flash('ok', 'Akses ' . $m['nama'] . ' disimpan.');
        redirect(url('pengguna', ['id' => $pid]));
    }
}

$daftarUnit = rows('SELECT u.id, u.nama, i.nama AS induk FROM core_unit u LEFT JOIN core_unit i ON i.id = u.induk_id
                     WHERE u.aktif = 1 ORDER BY COALESCE(i.urut, 0), i.nama, u.urut, u.nama');

/* ===================== FORM UBAH / TAMBAH ===================== */
if ($id !== '') {
    $u = $id === 'baru'
        ? ['id' => 0, 'nama' => '', 'username' => '', 'jabatan' => '', 'nip' => '', 'email' => '', 'unit_id' => null,
           'jenis' => 'tendik', 'aktif' => 1, 'superadmin' => 0, 'asal_data' => '', 'login_terakhir' => null, 'sandi_bawaan' => 1]
        : row('SELECT * FROM core_pengguna WHERE id = ?', [(int) $id]);
    if (!$u) {
        flash('galat', 'Pengguna tidak ditemukan.');
        redirect(url('pengguna'));
    }
    $aksesAda = [];
    foreach (rows('SELECT * FROM core_akses_modul WHERE pengguna_id = ?', [$u['id']]) as $a) {
        $aksesAda[(int) $a['modul_id']] = $a;
    }
    // identitas di akun modul yang berbeda dari data portal (kolom portal yang terisi saja)
    $beda = [];
    foreach ($modulTerpasang as $m) {
        $cfgS = sinkron_konfigurasi()[$m['kode']] ?? null;
        $a = $aksesAda[(int) $m['id']] ?? null;
        if (!$cfgS || !$a || !$a['akun_modul_id']) {
            continue;
        }
        $punyaNip = $m['kode'] !== 'sirkat';
        $lokal = row('SELECT nama, ' . ($punyaNip ? 'nip' : "'' AS nip") . ', email FROM ' . $cfgS['tabel'] . ' WHERE id = ?', [$a['akun_modul_id']]);
        foreach (['nama' => 'Nama', 'nip' => 'NIP', 'email' => 'Surel'] as $kolom => $label) {
            if (!$lokal || ($kolom === 'nip' && !$punyaNip) || trim((string) $u[$kolom]) === '') {
                continue;
            }
            if (trim((string) $lokal[$kolom]) !== trim((string) $u[$kolom])) {
                $beda[] = [$m['nama'], $label, (string) $u[$kolom], (string) $lokal[$kolom]];
            }
        }
    }
    ?>
    <div class="judul-halaman">
      <div>
        <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / <a href="<?= e(url('pengguna')) ?>">Pengguna</a> / <?= $u['id'] ? e($u['username']) : 'Baru' ?></div>
        <h1><?= $u['id'] ? e($u['nama']) : 'Tambah Pengguna' ?></h1>
        <?php if ($u['id']): ?><p>Asal data migrasi: <code><?= e($u['asal_data'] ?: '-') ?></code> · masuk terakhir <?= e(tgl_indo($u['login_terakhir'], true)) ?></p><?php endif; ?>
      </div>
    </div>

    <div class="dua-kolom-lebar">
      <section class="kotak">
        <h2>Identitas SSO</h2>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="pengguna_id" value="<?= (int) $u['id'] ?>">
          <div class="kisi-form">
            <label class="medan penuh"><span>Nama lengkap & gelar</span><input type="text" name="nama" value="<?= e($u['nama']) ?>" required maxlength="190"></label>
            <label class="medan"><span>Username</span><input type="text" name="username" value="<?= e($u['username']) ?>" required maxlength="60"></label>
            <label class="medan"><span>Jenis</span>
              <select name="jenis"><?php foreach (JENIS_PENGGUNA as $k => $v): ?><option value="<?= e($k) ?>" <?= $u['jenis'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
            <label class="medan penuh"><span>Jabatan</span><input type="text" name="jabatan" value="<?= e($u['jabatan']) ?>" maxlength="190"></label>
            <label class="medan penuh"><span>Unit kerja</span>
              <select name="unit_id"><option value="">— tanpa unit —</option>
                <?php foreach ($daftarUnit as $du): ?><option value="<?= (int) $du['id'] ?>" <?= (int) $u['unit_id'] === (int) $du['id'] ? 'selected' : '' ?>><?= e(($du['induk'] ? $du['induk'] . ' › ' : '') . $du['nama']) ?></option><?php endforeach; ?>
              </select></label>
            <label class="medan"><span>NIP</span><input type="text" name="nip" value="<?= e($u['nip']) ?>" maxlength="40"></label>
            <label class="medan"><span>Email</span><input type="email" name="email" value="<?= e($u['email']) ?>" maxlength="190"></label>
          </div>
          <label class="cek"><input type="checkbox" name="aktif" value="1" <?= (int) $u['aktif'] ? 'checked' : '' ?>> Akun aktif</label>
          <label class="cek"><input type="checkbox" name="superadmin" value="1" <?= (int) $u['superadmin'] ? 'checked' : '' ?>> Superadmin portal (mengelola pengguna, unit, modul, integrasi)</label>
          <button class="tombol" type="submit"><?= ikon('centang', 16) ?> Simpan</button>
        </form>
        <?php if ($u['id']): ?>
          <form method="post" style="margin-top:14px" data-konfirmasi="Setel ulang kata sandi pengguna ini ke kata sandi bawaan?">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="reset_sandi"><input type="hidden" name="pengguna_id" value="<?= (int) $u['id'] ?>">
            <button class="tombol tombol-garis tombol-kecil" type="submit"><?= ikon('kunci', 14) ?> Setel ulang kata sandi</button>
          </form>
        <?php endif; ?>
        <?php if ($beda): ?>
          <h2 style="margin-top:22px">Data di modul yang berbeda</h2>
          <p class="lemah" style="margin-top:-6px">Bila data portal sudah benar, samakan ke semua modul. Bila yang benar data di modul, ubah dulu isian di atas lalu Simpan.</p>
          <div class="tabel-wadah">
            <table class="tabel">
              <thead><tr><th>Modul</th><th>Data</th><th>Di portal</th><th>Di modul</th></tr></thead>
              <tbody>
              <?php foreach ($beda as [$bm, $bk, $bp, $bl]): ?>
                <tr><td><?= e($bm) ?></td><td><?= e($bk) ?></td><td><?= e($bp) ?></td><td><?= $bl === '' ? '<span class="lemah">(kosong)</span>' : e($bl) ?></td></tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <form method="post" style="margin-top:10px" data-konfirmasi="Ganti nama, NIP, dan surel di semua modul yang tertaut dengan data portal?">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="samakan"><input type="hidden" name="pengguna_id" value="<?= (int) $u['id'] ?>">
            <button class="tombol tombol-garis tombol-kecil" type="submit"><?= ikon('tautan', 14) ?> Samakan ke semua modul</button>
          </form>
        <?php endif; ?>
      </section>

      <?php if ($u['id']): ?>
      <section class="kotak">
        <h2>Akses Modul</h2>
        <p class="lemah" style="margin-top:-6px">Petakan identitas SSO ke <b>akun lokal</b> di tiap modul. Hak rinci mengikuti peran akun lokal tersebut.</p>
        <?php foreach ($modulTerpasang as $m):
            $a = $aksesAda[(int) $m['id']] ?? null;
            $cfg = AKUN_MODUL[$m['kode']] ?? null;
            $akunList = $cfg ? rows('SELECT t.id, ' . $cfg['label'] . ' AS label FROM ' . $cfg['tabel'] . ' t WHERE t.aktif = 1 ORDER BY t.nama') : [];
        ?>
          <details class="lipat" <?= $a ? 'open' : '' ?>>
            <summary><span><span class="titik" style="display:inline-block;background:<?= e($m['warna']) ?>"></span> <?= e($m['nama']) ?></span>
              <?= $a ? ((int) $a['aktif'] ? '<span class="label label-hijau">Aktif</span>' : '<span class="label">Nonaktif</span>') : '<span class="label">Belum ada</span>' ?></summary>
            <div>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="akses"><input type="hidden" name="pengguna_id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="modul_id" value="<?= (int) $m['id'] ?>">
                <?php if (!$cfg): ?>
                <label class="medan"><span>Peran di <?= e($m['nama']) ?></span>
                  <select name="peran_kode"><?php foreach (PERAN_KIT as $kp => $lp): ?><option value="<?= e($kp) ?>" <?= ($a['peran_kode'] ?? 'pembaca') === $kp ? 'selected' : '' ?>><?= e($lp) ?></option><?php endforeach; ?></select></label>
                <?php else: ?>
                <label class="medan"><span>Akun lokal di <?= e($m['nama']) ?></span>
                  <select name="akun_modul_id" required><option value="">— pilih akun —</option>
                    <?php foreach ($akunList as $ak): ?><option value="<?= (int) $ak['id'] ?>" <?= $a && (int) $a['akun_modul_id'] === (int) $ak['id'] ? 'selected' : '' ?>><?= e($ak['label']) ?></option><?php endforeach; ?>
                  </select></label>
                <?php endif; ?>
                <?php if ($cfg): ?><label class="medan"><span>Label peran (tampilan)</span><input type="text" name="peran_label" value="<?= e($a['peran_label'] ?? '') ?>" maxlength="100" placeholder="mis. Kepala Bidang"></label><?php endif; ?>
                <label class="cek"><input type="checkbox" name="aktif" value="1" <?= !$a || (int) $a['aktif'] ? 'checked' : '' ?>> Izinkan masuk</label>
                <div class="bilah-alat" style="margin:0">
                  <button class="tombol tombol-kecil" type="submit">Simpan akses</button>
                  <?php if ($a): ?><button class="tombol tombol-garis tombol-kecil" type="submit" name="hapus" value="1" formnovalidate>Cabut akses</button><?php endif; ?>
                </div>
              </form>
              <p class="lemah" style="margin:10px 0 0;font-size:12px">Modul lama: akun lokal dipetakan di sini. Modul baru: cukup pilih peran.</p>
            </div>
          </details>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>
    </div>
    <?php
    return;
}

/* ===================== DAFTAR ===================== */
$cari = get('cari');
$unitF = (int) get('unit');
$modulF = get('modul');
$where = ['1=1'];
$param = [];
if ($cari !== '') {
    $where[] = '(p.nama LIKE ? OR p.username LIKE ? OR p.jabatan LIKE ?)';
    array_push($param, "%$cari%", "%$cari%", "%$cari%");
}
if ($unitF) {
    $where[] = 'p.unit_id = ?';
    $param[] = $unitF;
}
if ($modulF !== '') {
    $where[] = 'EXISTS (SELECT 1 FROM core_akses_modul a JOIN core_modul m ON m.id = a.modul_id WHERE a.pengguna_id = p.id AND m.kode = ?)';
    $param[] = $modulF;
}
$w = implode(' AND ', $where);
$total = (int) val("SELECT COUNT(*) FROM core_pengguna p WHERE $w", $param);
[$offset, $batas, $hal, $jumlahHal] = paginasi($total, 30);
$daftar = rows("SELECT p.*, u.nama AS unit_nama,
                       (SELECT GROUP_CONCAT(m.singkatan ORDER BY m.urut SEPARATOR ',') FROM core_akses_modul a
                          JOIN core_modul m ON m.id = a.modul_id WHERE a.pengguna_id = p.id AND a.aktif = 1) AS modul
                  FROM core_pengguna p LEFT JOIN core_unit u ON u.id = p.unit_id
                 WHERE $w ORDER BY p.aktif DESC, p.nama LIMIT $batas OFFSET $offset", $param);
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Pengguna</div>
    <h1>Pengguna & Akses Modul</h1>
    <p>Satu identitas per orang / akun unit, dipetakan ke akun lokal di setiap modul.</p>
  </div>
  <a class="tombol" href="<?= e(url('pengguna', ['id' => 'baru'])) ?>"><?= ikon('tambah', 16) ?> Tambah Pengguna</a>
</div>

<?php foreach (array_keys(sinkron_konfigurasi()) as $kodeSk):
    $belum = sinkron_akun_belum($kodeSk);
    if (!$belum) { continue; } ?>
  <div class="notif notif-peringatan" style="margin-bottom:14px;flex-wrap:wrap"><?= ikon('info', 17) ?>
    <div style="flex:1;min-width:240px"><b><?= count($belum) ?> akun di modul <?= e($kodeSk) ?> belum punya akun SSO</b> — mereka belum bisa masuk lewat portal:
      <?= e(implode(', ', array_map(static fn ($a) => $a['nama'], array_slice($belum, 0, 5)))) ?><?= count($belum) > 5 ? ', …' : '' ?>.</div>
    <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="sinkron"><input type="hidden" name="modul" value="<?= e($kodeSk) ?>">
      <button class="tombol tombol-kecil" type="submit"><?= ikon('tautan', 14) ?> Sinkronkan sekarang</button></form>
  </div>
<?php endforeach; ?>

<div class="bilah-alat">
  <form method="get">
    <input type="hidden" name="h" value="pengguna">
    <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama, username, jabatan…">
    <select name="unit" data-kirim-otomatis><option value="">Semua unit</option>
      <?php foreach ($daftarUnit as $du): ?><option value="<?= (int) $du['id'] ?>" <?= $unitF === (int) $du['id'] ? 'selected' : '' ?>><?= e($du['nama']) ?></option><?php endforeach; ?></select>
    <select name="modul" data-kirim-otomatis><option value="">Semua modul</option>
      <?php foreach ($modulTerpasang as $m): ?><option value="<?= e($m['kode']) ?>" <?= $modulF === $m['kode'] ? 'selected' : '' ?>><?= e($m['nama']) ?></option><?php endforeach; ?></select>
    <button class="tombol tombol-garis" type="submit"><?= ikon('cari', 15) ?> Cari</button>
  </form>
  <span class="lemah"><?= angka($total) ?> akun</span>
</div>

<div class="kotak tabel-wadah" style="padding:0">
  <table class="tabel">
    <thead><tr><th>Nama</th><th>Username</th><th>Unit</th><th>Modul</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($daftar as $r): ?>
      <tr>
        <td><b><?= e($r['nama']) ?></b><br><span class="lemah"><?= e($r['jabatan'] ?: JENIS_PENGGUNA[$r['jenis']] ?? '') ?></span></td>
        <td><code><?= e($r['username']) ?></code></td>
        <td><?= e($r['unit_nama'] ?: '-') ?></td>
        <td><?php foreach (array_filter(explode(',', (string) $r['modul'])) as $s): ?><span class="label label-biru"><?= e($s) ?></span><?php endforeach; ?></td>
        <td><?= (int) $r['aktif'] ? '<span class="label label-hijau">Aktif</span>' : '<span class="label">Nonaktif</span>' ?>
            <?= (int) $r['superadmin'] ? '<span class="label label-emas">Superadmin</span>' : '' ?>
            <?= (int) $r['sandi_bawaan'] ? '<span class="label label-merah">Sandi bawaan</span>' : '' ?></td>
        <td class="aksi"><a class="tombol tombol-garis tombol-kecil" href="<?= e(url('pengguna', ['id' => $r['id']])) ?>"><?= ikon('ubah', 14) ?> Kelola</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$daftar): ?><tr><td colspan="6" class="lemah" style="text-align:center;padding:30px">Tidak ada data.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?= tautan_halaman($hal, $jumlahHal, 'pengguna', array_filter(['cari' => $cari, 'unit' => $unitF ?: null, 'modul' => $modulF])) ?>

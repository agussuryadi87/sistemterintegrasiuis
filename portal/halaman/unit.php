<?php
/**
 * Struktur Unit Kerja (master tunggal core_unit) + pemetaan unit tiap modul (int_peta_unit).
 *   ?h=unit                 pohon unit
 *   ?h=unit&id=N|baru       ubah / tambah unit
 *   ?h=unit&tab=peta        pemetaan unit modul → unit inti
 */

/** Sumber unit tiap modul: kode modul => [tabel, kolom label]. Tambahkan saat modul baru dipasang. */
const UNIT_MODUL = [
    'kinerja' => ['tabel' => 'kinerja_unit', 'label' => 'nama'],
    'sirkat'  => ['tabel' => 'sirkat_unit',  'label' => 'nama'],
    'bauk'    => ['tabel' => 'bauk_unit',    'label' => 'nama'],
];

if (adalah_post()) {
    csrf_cek();
    $aksi = post('aksi');

    if ($aksi === 'simpan') {
        $uid = (int) post('id');
        $data = [
            'induk_id'  => (int) post('induk_id') ?: null,
            'kode'      => strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9-]/', '', post('kode')), 0, 30)),
            'nama'      => mb_substr(post('nama'), 0, 190),
            'singkatan' => mb_substr(post('singkatan'), 0, 40),
            'jenis'     => array_key_exists(post('jenis'), JENIS_UNIT) ? post('jenis') : 'unit',
            'urut'      => (int) post('urut'),
            'aktif'     => post('aktif') === '1' ? 1 : 0,
        ];
        $galat = '';
        if ($data['kode'] === '' || $data['nama'] === '') {
            $galat = 'Kode dan nama unit wajib diisi.';
        } elseif ((int) val('SELECT COUNT(*) FROM core_unit WHERE kode = ? AND id <> ?', [$data['kode'], $uid]) > 0) {
            $galat = 'Kode unit sudah dipakai.';
        } elseif ($uid && $data['induk_id']) {
            // Cegah siklus: induk tidak boleh unit itu sendiri atau turunannya
            for ($cek = $data['induk_id']; $cek; $cek = (int) val('SELECT induk_id FROM core_unit WHERE id = ?', [$cek], 0)) {
                if ($cek === $uid) {
                    $galat = 'Induk tidak boleh unit itu sendiri atau turunannya.';
                    break;
                }
            }
        }
        if ($galat) {
            flash('galat', $galat);
            redirect(url('unit', ['id' => $uid ?: 'baru']));
        }
        $ikut = 0;
        if ($uid) {
            $namaLama = (string) val('SELECT nama FROM core_unit WHERE id = ?', [$uid], '');
            update('core_unit', $data, 'id = ?', [$uid]);
            $ikut = induk_unit_ganti_nama($uid, $namaLama, $data['nama']);
        } else {
            $uid = insert('core_unit', $data);
        }
        catat('simpan_unit', 'unit', $uid, $data['kode']);
        flash('ok', 'Unit ' . $data['nama'] . ' disimpan.' . ($ikut ? ' Nama ' . $ikut . ' unit di SIM Kinerja/BAUK ikut diperbarui.' : ''));
        redirect(url('unit'));
    }

    if ($aksi === 'peta') {
        $kode = post('modul');
        if (isset(UNIT_MODUL[$kode])) {
            foreach ((array) ($_POST['peta'] ?? []) as $unitModul => $inti) {
                $unitModul = (int) $unitModul;
                $inti = (int) $inti;
                if ($inti > 0) {
                    q('INSERT INTO int_peta_unit (modul_kode, unit_modul_id, core_unit_id) VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE core_unit_id = VALUES(core_unit_id)', [$kode, $unitModul, $inti]);
                } else {
                    q('DELETE FROM int_peta_unit WHERE modul_kode = ? AND unit_modul_id = ?', [$kode, $unitModul]);
                }
            }
            catat('peta_unit', 'modul', 0, $kode);
            flash('ok', 'Pemetaan unit ' . $kode . ' disimpan.');
        }
        redirect(url('unit', ['tab' => 'peta']));
    }
}

$semua = rows('SELECT u.*,
                (SELECT COUNT(*) FROM core_pengguna p WHERE p.unit_id = u.id AND p.aktif = 1) AS jml_pengguna,
                (SELECT GROUP_CONCAT(DISTINCT modul_kode) FROM int_peta_unit pu WHERE pu.core_unit_id = u.id) AS modul
               FROM core_unit u ORDER BY u.urut, u.nama');
$anak = [];
foreach ($semua as $u) {
    $anak[(int) $u['induk_id']][] = $u;
}
$opsiUnit = static function (?int $pilih, int $kecuali = 0) use ($anak): string {
    $s = '';
    $jalan = static function (int $induk, int $dalam) use (&$jalan, &$s, $anak, $pilih, $kecuali): void {
        foreach ($anak[$induk] ?? [] as $u) {
            if ((int) $u['id'] === $kecuali) {
                continue;
            }
            $s .= '<option value="' . (int) $u['id'] . '"' . ((int) $u['id'] === (int) $pilih ? ' selected' : '') . '>'
                . str_repeat('— ', $dalam) . e($u['nama']) . '</option>';
            $jalan((int) $u['id'], $dalam + 1);
        }
    };
    $jalan(0, 0);
    return $s;
};

$tab = get('tab', 'pohon');
$id = get('id');
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Unit Kerja</div>
    <h1>Struktur Unit Kerja</h1>
    <p>Master unit tunggal universitas. Setiap modul memetakan unitnya ke sini agar data antarbidang dapat disatukan.</p>
  </div>
  <div class="bilah-alat" style="margin:0">
    <a class="tombol <?= $tab === 'pohon' && $id === '' ? '' : 'tombol-garis' ?>" href="<?= e(url('unit')) ?>"><?= ikon('unit', 15) ?> Pohon Unit</a>
    <a class="tombol <?= $tab === 'peta' ? '' : 'tombol-garis' ?>" href="<?= e(url('unit', ['tab' => 'peta'])) ?>"><?= ikon('tautan', 15) ?> Pemetaan Modul</a>
  </div>
</div>

<?php if ($id !== ''):
    $u = $id === 'baru' ? ['id' => 0, 'induk_id' => (int) get('induk') ?: 1, 'kode' => '', 'nama' => '', 'singkatan' => '', 'jenis' => 'bidang', 'urut' => 0, 'aktif' => 1]
                        : row('SELECT * FROM core_unit WHERE id = ?', [(int) $id]);
    if (!$u) { redirect(url('unit')); }
?>
  <section class="kotak" style="max-width:720px">
    <h2><?= $u['id'] ? 'Ubah Unit' : 'Tambah Unit' ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
      <div class="kisi-form">
        <label class="medan penuh"><span>Nama unit</span><input type="text" name="nama" value="<?= e($u['nama']) ?>" required maxlength="190"></label>
        <label class="medan"><span>Kode (unik)</span><input type="text" name="kode" value="<?= e($u['kode']) ?>" required maxlength="30" placeholder="mis. BAUK-KEU"></label>
        <label class="medan"><span>Singkatan</span><input type="text" name="singkatan" value="<?= e($u['singkatan']) ?>" maxlength="40"></label>
        <label class="medan"><span>Jenis</span><select name="jenis"><?php foreach (JENIS_UNIT as $k => $v): ?><option value="<?= e($k) ?>" <?= $u['jenis'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="medan"><span>Urutan</span><input type="number" name="urut" value="<?= (int) $u['urut'] ?>"></label>
        <label class="medan penuh"><span>Induk</span><select name="induk_id"><option value="">— tingkat teratas —</option><?= $opsiUnit((int) $u['induk_id'], (int) $u['id']) ?></select></label>
      </div>
      <label class="cek"><input type="checkbox" name="aktif" value="1" <?= (int) $u['aktif'] ? 'checked' : '' ?>> Aktif</label>
      <div class="bilah-alat" style="margin:0">
        <button class="tombol" type="submit"><?= ikon('centang', 16) ?> Simpan</button>
        <a class="tombol tombol-garis" href="<?= e(url('unit')) ?>">Batal</a>
      </div>
    </form>
  </section>

<?php elseif ($tab === 'peta'): ?>
  <div class="notif notif-info" style="margin-bottom:16px"><?= ikon('info', 17) ?>
    <div>Unit di setiap modul (mis. "Bidang Keuangan" di SIM Kinerja dan "Kabid Keuangan (BAUK)" di SIRKAT) dipetakan ke <b>satu unit inti</b>.
      Pemetaan inilah yang membuat laporan integrasi bisa menggabungkan pegawai, kinerja, dan program RKAT per unit.</div></div>
  <div class="dua-kolom">
    <?php foreach (UNIT_MODUL as $kode => $cfg):
        $m = row('SELECT * FROM core_modul WHERE kode = ?', [$kode]);
        $unitModul = rows('SELECT t.id, t.' . $cfg['label'] . ' AS nama, p.core_unit_id FROM ' . $cfg['tabel'] . ' t
                            LEFT JOIN int_peta_unit p ON p.modul_kode = ? AND p.unit_modul_id = t.id ORDER BY t.id', [$kode]);
    ?>
      <section class="kotak">
        <h2><?= e($m['nama'] ?? $kode) ?> <span class="lemah">(<?= count($unitModul) ?> unit)</span></h2>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="peta"><input type="hidden" name="modul" value="<?= e($kode) ?>">
          <div class="tabel-wadah" style="max-height:540px;overflow:auto">
            <table class="tabel">
              <thead><tr><th>Unit di modul</th><th>Unit inti</th></tr></thead>
              <tbody>
              <?php foreach ($unitModul as $um): ?>
                <tr><td><?= e($um['nama']) ?><?= $um['core_unit_id'] ? '' : ' <span class="label label-merah">belum</span>' ?></td>
                  <td><select name="peta[<?= (int) $um['id'] ?>]"><option value="0">— belum dipetakan —</option><?= $opsiUnit((int) $um['core_unit_id']) ?></select></td></tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <button class="tombol" type="submit" style="margin-top:12px">Simpan pemetaan</button>
        </form>
      </section>
    <?php endforeach; ?>
  </div>

<?php else: ?>
  <div class="bilah-alat">
    <input type="text" placeholder="Saring unit…" data-saring="#pohonUnit">
    <a class="tombol" href="<?= e(url('unit', ['id' => 'baru'])) ?>"><?= ikon('tambah', 16) ?> Tambah Unit</a>
    <span class="lemah"><?= count($semua) ?> unit</span>
  </div>
  <section class="kotak" id="pohonUnit">
    <?php
    $cetak = static function (int $induk) use (&$cetak, $anak): void {
        if (empty($anak[$induk])) {
            return;
        }
        echo '<ul class="pohon">';
        foreach ($anak[$induk] as $u) {
            echo '<li data-cari><div class="simpul">'
               . '<span class="kode">' . e($u['kode']) . '</span>'
               . '<span class="nama"><b>' . e($u['nama']) . '</b> <span class="lemah">· ' . e(JENIS_UNIT[$u['jenis']] ?? $u['jenis']) . '</span>'
               . ((int) $u['aktif'] ? '' : ' <span class="label">nonaktif</span>') . '</span>';
            foreach (array_filter(explode(',', (string) $u['modul'])) as $mk) {
                echo '<span class="label label-biru">' . e($mk) . '</span>';
            }
            echo '<span class="lemah" title="Pengguna SSO di unit ini">' . (int) $u['jml_pengguna'] . ' akun</span>'
               . '<a class="tombol tombol-garis tombol-kecil" href="' . e(url('unit', ['id' => $u['id']])) . '">' . ikon('ubah', 13) . '</a>'
               . '<a class="tombol tombol-garis tombol-kecil" title="Tambah sub-unit" href="' . e(url('unit', ['id' => 'baru', 'induk' => $u['id']])) . '">' . ikon('tambah', 13) . '</a>'
               . '</div>';
            $cetak((int) $u['id']);
            echo '</li>';
        }
        echo '</ul>';
    };
    $cetak(0);
    ?>
  </section>
<?php endif; ?>

<?php
// Formulir publik pelaporan kerusakan sarana & prasarana (tanpa masuk), beserta halaman pantau status.
$masuk = user();
$token = (string) ($_GET['t'] ?? '');
$selesai = null;
$galat = [];
$isian = [];
$jenisAwal = ($_GET['jenis'] ?? '') === 'prasarana' ? 'prasarana' : 'sarana';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $isian = $_POST;
    $nama = mb_substr(trim(post('nama')), 0, 100);
    $unit = mb_substr(trim(post('unit')), 0, 45);
    $kontak = mb_substr(trim(post('kontak')), 0, 60);
    $jenis = post('jenis') === 'prasarana' ? 'prasarana' : 'sarana';
    $lokasi = mb_substr(trim(post('lokasi')), 0, 200);
    $barang = mb_substr(trim(post('nama_barang')), 0, 100);
    $bagian = in_array(post('bagian'), ASET_BAGIAN_PRASARANA, true) ? post('bagian') : '';
    $judul = mb_substr(trim(post('judul')), 0, 200);
    $uraian = mb_substr(trim(post_teks('uraian')), 0, 4000);
    $ruangId = (int) post('ruang_id');
    if ($ruangId && !val('SELECT COUNT(*) FROM bauk_aset_ruang WHERE id = ? AND aktif = 1', [$ruangId], 0)) {
        $ruangId = 0;
    }

    if (post('situs') !== '') {
        $galat[] = 'Laporan tidak dapat diproses.';
    }
    if ($nama === '') {
        $galat[] = 'Nama pelapor wajib diisi.';
    }
    if ($unit === '') {
        $galat[] = 'Unit / bagian wajib diisi.';
    }
    if (!preg_match('/^[0-9+()\-\s.@a-zA-Z_]{5,60}$/', $kontak)) {
        $galat[] = 'Nomor HP / WhatsApp atau email wajib diisi dengan benar.';
    }
    if (!$ruangId && $lokasi === '') {
        $galat[] = 'Pilih ruangan atau tuliskan lokasinya.';
    }
    if ($jenis === 'sarana' && $barang === '') {
        $galat[] = 'Nama barang / peralatan yang rusak wajib diisi.';
    }
    if ($jenis === 'prasarana' && $bagian === '') {
        $galat[] = 'Pilih bagian bangunan / fasilitas yang rusak.';
    }
    if ($judul === '') {
        $galat[] = 'Ringkasan kerusakan wajib diisi.';
    }
    // foto: paling banyak 3, tiap berkas paling besar 8 MB, harus benar-benar gambar
    $jmlFoto = 0;
    if (isset($_FILES['foto'])) {
        foreach (rapat_normalisasi_berkas($_FILES['foto']) as $b) {
            if (($b['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $jmlFoto++;
            if ($b['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($b['tmp_name'] ?? '')) {
                $galat[] = 'Satu foto gagal diunggah. Pastikan ukurannya paling besar 8 MB.';
            } elseif (isset(($cek = validasi_foto($b['tmp_name'], (int) $b['size'], 8388608))['galat'])) {
                $galat[] = $cek['galat'];
            }
        }
        if ($jmlFoto > 3) {
            $galat[] = 'Foto paling banyak 3 berkas.';
        }
    }
    if (!$galat && !aset_publik_boleh_kirim(ip_pengunjung() . '|rusak', 10)) {
        $galat[] = 'Terlalu banyak laporan dari perangkat ini. Silakan coba lagi sekitar 1 jam lagi.';
    }
    $galat = array_values(array_unique($galat));

    if (!$galat) {
        $id = insert('bauk_aset_kerusakan', [
            'nomor'         => aset_nomor_kerusakan($jenis),
            'jenis'         => $jenis,
            'ruang_id'      => $ruangId ?: null,
            'barang_id'     => null,
            // sarana: nama barang menurut pelapor (petugas dapat menautkannya ke inventaris)
            'bagian'        => $jenis === 'sarana' ? $barang : $bagian,
            'judul'         => $judul,
            'uraian'        => trim(($lokasi !== '' ? 'Lokasi: ' . $lokasi . "\n" : '') . $uraian),
            'tingkat'       => array_key_exists(post('tingkat'), ASET_TINGKAT) ? post('tingkat') : 'ringan',
            'status'        => 'dilaporkan',
            'tanggal_lapor' => date('Y-m-d'),
            'pelapor'       => mb_substr($nama . ' · ' . $unit, 0, 150),
            'tindak_lanjut' => '',
            'dibuat_oleh'   => $masuk ? uid() : null,
        ]);
        $tokenBaru = bin2hex(random_bytes(16));
        aset_publik_ubah(ASET_LAPOR_BERKAS, static function (array &$d) use ($id, $nama, $unit, $kontak, $lokasi, $barang, $tokenBaru): void {
            $d[(string) $id] = ['nama' => $nama, 'unit' => $unit, 'kontak' => $kontak, 'lokasi' => $lokasi, 'barang' => $barang,
                'waktu' => date('Y-m-d H:i:s'), 'token' => $tokenBaru];
        });
        if ($jmlFoto) {
            aset_simpan_foto($_FILES['foto'], 'kerusakan_id', $id, 'Foto dari pelapor');
        }
        catat_log('lapor_publik_aset_rusak', 'aset_kerusakan', $id, $judul . ' oleh ' . $nama);
        redirect(base_url('index.php?h=lapor_rusak&t=' . $tokenBaru . '&baru=1'));
    }
}

if ($token !== '' && preg_match('/^[a-f0-9]{32}$/', $token)) {
    foreach (aset_publik_baca(ASET_LAPOR_BERKAS) as $kid => $info) {
        if (is_array($info) && hash_equals((string) ($info['token'] ?? ''), $token)) {
            $selesai = row('SELECT k.*, r.nama AS ruang_nama, b.nama AS barang_nama FROM bauk_aset_kerusakan k
                              LEFT JOIN bauk_aset_ruang r ON r.id = k.ruang_id LEFT JOIN bauk_aset_barang b ON b.id = k.barang_id
                             WHERE k.id = ?', [(int) $kid]);
            $info_lapor = $info;
            break;
        }
    }
}

$v = static function (string $k, string $bawaan = '') use ($isian): string {
    return isset($isian[$k]) && is_string($isian[$k]) ? $isian[$k] : $bawaan;
};
$jenisKini = $v('jenis', $jenisAwal);
$aset = static function (string $jalur): string {
    return base_url($jalur) . '?v=' . (is_file(APP_ROOT . '/' . $jalur) ? filemtime(APP_ROOT . '/' . $jalur) : APP_VER);
};
?>
<!DOCTYPE html>
<html lang="id" class="tema-kantor">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Lapor Kerusakan Sarana dan Prasarana · <?= APP_UNIT_PENDEK ?></title>
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e($aset('assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e($aset('assets/css/tema-kantor.css')) ?>">
</head>
<body class="publik">
  <header class="publik-merek">
    <img src="<?= e(base_url('assets/img/logo-uis.png')) ?>" alt="Logo <?= APP_INST ?>">
    <div><b><?= APP_INST ?></b><span><?= APP_UNIT ?></span></div>
  </header>

  <main class="publik-isi">
    <?php if ($selesai): $st = ASET_STATUS_RUSAK[$selesai['status']] ?? ['label' => $selesai['status'], 'warna' => 'abu']; ?>
      <section class="publik-kartu">
        <?php if (!empty($_GET['baru'])): ?>
          <div class="notif notif-ok"><?= ikon('centang', 17) ?><div><b>Laporan terkirim.</b> Simpan atau tandai halaman ini untuk memantau penanganannya.</div></div>
        <?php endif; ?>
        <h1>Status laporan kerusakan</h1>
        <p class="sub">Nomor <code><?= e($selesai['nomor']) ?></code> · dilaporkan <?= e(tanggal_id($selesai['tanggal_lapor'])) ?></p>
        <div class="publik-status"><span>Status saat ini</span><?= lencana($st['label'], $st['warna']) ?></div>
        <div class="info-aset">
          <div><span>Jenis</span><b><?= $selesai['jenis'] === 'sarana' ? 'Sarana (barang / peralatan)' : 'Prasarana (bangunan / fasilitas)' ?></b></div>
          <div><span><?= $selesai['jenis'] === 'sarana' ? 'Barang' : 'Bagian' ?></span><b><?= e(($selesai['barang_nama'] ?: $selesai['bagian']) ?: ($info_lapor['barang'] ?? '-')) ?></b></div>
          <div><span>Lokasi</span><b><?= e(trim(($selesai['ruang_nama'] ?? '') . ' ' . ($info_lapor['lokasi'] ?? '')) ?: '-') ?></b></div>
          <div><span>Kerusakan</span><b><?= e($selesai['judul']) ?></b></div>
          <div><span>Pelapor</span><b><?= e($selesai['pelapor'] ?: '-') ?></b></div>
          <?php if ($selesai['tanggal_selesai']): ?><div><span>Tanggal selesai</span><b><?= e(tanggal_id($selesai['tanggal_selesai'])) ?></b></div><?php endif; ?>
        </div>
        <?php if (trim((string) $selesai['tindak_lanjut']) !== ''): ?><h3>Tindak lanjut dari Bidang Sarana dan Prasarana</h3><p><?= nl2br(e($selesai['tindak_lanjut'])) ?></p><?php endif; ?>
        <div class="publik-kaki-aksi">
          <a class="btn btn-garis" href="<?= e(base_url('index.php?h=lapor_rusak')) ?>"><?= ikon('tambah', 15) ?> Laporkan kerusakan lain</a>
        </div>
      </section>
    <?php else: ?>
      <section class="publik-kartu">
        <h1>Formulir Pelaporan Kerusakan</h1>
        <p class="sub">Bidang Sarana dan Prasarana <?= APP_UNIT_PENDEK ?>. Laporkan kerusakan barang, ruangan, atau fasilitas kampus; petugas akan memeriksa dan menindaklanjutinya.</p>
        <?php if ($token !== ''): ?>
          <div class="notif notif-warn"><?= ikon('seru', 17) ?><div>Tautan status tidak ditemukan. Silakan periksa kembali tautan yang Anda simpan.</div></div>
        <?php endif; ?>
        <?php if ($galat): ?>
          <div class="notif notif-galat"><?= ikon('silang', 17) ?><div><?= implode('<br>', array_map('e', $galat)) ?></div></div>
        <?php endif; ?>
        <form method="post" action="<?= e(base_url('index.php?h=lapor_rusak')) ?>" enctype="multipart/form-data" autocomplete="on" id="formLapor">
          <?= csrf_field() ?>
          <div class="publik-jebak" aria-hidden="true"><label>Situs <input type="text" name="situs" tabindex="-1" autocomplete="off"></label></div>

          <h2>1. Data pelapor</h2>
          <div class="form-grid">
            <div class="form-baris"><label class="fl" for="lNama">Nama lengkap <span class="wajib">*</span></label>
              <input type="text" id="lNama" name="nama" maxlength="100" required value="<?= e($v('nama', (string) ($masuk['nama'] ?? ''))) ?>"></div>
            <div class="form-baris"><label class="fl" for="lUnit">Unit / bagian / prodi <span class="wajib">*</span></label>
              <input type="text" id="lUnit" name="unit" maxlength="45" required value="<?= e($v('unit')) ?>" placeholder="Contoh: Prodi Akuntansi"></div>
            <div class="form-baris"><label class="fl" for="lKontak">No. HP / WhatsApp / email <span class="wajib">*</span></label>
              <input type="text" id="lKontak" name="kontak" maxlength="60" required value="<?= e($v('kontak')) ?>" placeholder="Untuk dihubungi petugas"></div>
          </div>

          <h2>2. Yang rusak</h2>
          <div class="pilih-lapor" role="radiogroup" aria-label="Jenis kerusakan">
            <label><input type="radio" name="jenis" value="sarana" <?= $jenisKini === 'sarana' ? 'checked' : '' ?>>
              <span><b>Sarana</b><small>Barang &amp; peralatan: AC, proyektor, komputer, kursi, meja</small></span></label>
            <label><input type="radio" name="jenis" value="prasarana" <?= $jenisKini === 'prasarana' ? 'checked' : '' ?>>
              <span><b>Prasarana</b><small>Bangunan &amp; fasilitas: atap, dinding, listrik, air, jaringan</small></span></label>
          </div>
          <div class="form-baris" data-lapor="sarana"><label class="fl" for="lBarang">Nama barang / peralatan <span class="wajib">*</span></label>
            <input type="text" id="lBarang" name="nama_barang" maxlength="100" value="<?= e($v('nama_barang')) ?>" placeholder="Contoh: AC split di dinding belakang"></div>
          <div class="form-baris" data-lapor="prasarana"><label class="fl" for="lBagian">Bagian yang rusak <span class="wajib">*</span></label>
            <select id="lBagian" name="bagian"><option value="">— Pilih bagian —</option><?= pilihan(array_combine(ASET_BAGIAN_PRASARANA, ASET_BAGIAN_PRASARANA), $v('bagian')) ?></select></div>
          <div class="form-grid">
            <div class="form-baris"><label class="fl" for="lRuang">Ruangan</label>
              <select id="lRuang" name="ruang_id"><?= opsi_ruang((int) $v('ruang_id', '0'), '— Pilih ruangan —') ?></select></div>
            <div class="form-baris"><label class="fl" for="lLokasi">Lokasi lain / keterangan lokasi</label>
              <input type="text" id="lLokasi" name="lokasi" maxlength="200" value="<?= e($v('lokasi')) ?>" placeholder="Isi bila ruangan tidak ada di daftar"></div>
          </div>

          <h2>3. Kerusakan</h2>
          <div class="form-baris"><label class="fl" for="lJudul">Ringkasan kerusakan <span class="wajib">*</span></label>
            <input type="text" id="lJudul" name="judul" maxlength="200" required value="<?= e($v('judul')) ?>" placeholder="Contoh: AC tidak dingin dan meneteskan air"></div>
          <div class="form-baris"><label class="fl" for="lUraian">Uraian / kronologi</label>
            <textarea id="lUraian" name="uraian" rows="4" maxlength="4000" placeholder="Sejak kapan, apa yang terjadi, apakah mengganggu kegiatan"><?= e($v('uraian')) ?></textarea></div>
          <div class="form-grid">
            <div class="form-baris"><label class="fl" for="lTingkat">Tingkat kerusakan</label>
              <select id="lTingkat" name="tingkat">
                <option value="ringan" <?= $v('tingkat', 'ringan') === 'ringan' ? 'selected' : '' ?>>Ringan — masih dapat dipakai</option>
                <option value="sedang" <?= $v('tingkat') === 'sedang' ? 'selected' : '' ?>>Sedang — mengganggu kegiatan</option>
                <option value="berat" <?= $v('tingkat') === 'berat' ? 'selected' : '' ?>>Berat — tidak bisa dipakai / berbahaya</option>
              </select></div>
            <div class="form-baris"><label class="fl" for="lFoto">Foto kerusakan (paling banyak 3, @8 MB)</label>
              <input type="file" id="lFoto" name="foto[]" accept="image/jpeg,image/png,image/webp" multiple></div>
          </div>
          <button class="btn btn-utama btn-masuk" type="submit"><?= ikon('kirim', 16) ?> Kirim laporan</button>
        </form>
        <script nonce="<?= csp_nonce() ?>">
          (function () {
            var f = document.getElementById('formLapor');
            function atur() {
              var j = f.querySelector('[name=jenis]:checked').value;
              f.querySelectorAll('[data-lapor]').forEach(function (b) {
                var ya = b.getAttribute('data-lapor') === j;
                b.hidden = !ya;
                b.querySelectorAll('input,select').forEach(function (i) { i.disabled = !ya; i.required = ya; });
              });
            }
            f.querySelectorAll('[name=jenis]').forEach(function (r) { r.addEventListener('change', atur); });
            atur();
          })();
        </script>
      </section>
    <?php endif; ?>
    <p class="publik-catatan">&copy; <?= date('Y') ?> Bidang Sarana dan Prasarana <?= APP_UNIT_PENDEK ?> · <?= APP_INST_PENDEK ?></p>
  </main>
</body>
</html>

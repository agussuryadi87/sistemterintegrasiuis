<?php
/** Formulir publik biodata siswa / calon mahasiswa, dibuka lewat link atau QR dari Seksi Promosi. */

$kode = get('k');
$t = preg_match('/^[A-Za-z0-9]{6,16}$/', $kode)
    ? row('SELECT t.*, m.nama AS mitra, m.jenis AS jenis_mitra FROM pmb_tautan t LEFT JOIN pmb_mitra m ON m.id = t.mitra_id WHERE t.kode = ?', [$kode])
    : null;
$buka = $t && $t['aktif'] && (!$t['berlaku_sampai'] || $t['berlaku_sampai'] >= date('Y-m-d'));

if (!$buka) {
    pmb_halaman_publik('Link tidak tersedia', '<section class="publik-kartu"><h1>Link tidak tersedia</h1><p class="sub">Link pengisian biodata ini tidak ditemukan atau sudah ditutup.</p>'
        . '<p>Silakan mendaftar langsung di <a href="' . e(pmb_info('situs')) . '">' . e(pmb_info('situs')) . '</a> atau hubungi Panitia PMB lewat WhatsApp.</p>'
        . '<a class="btn btn-utama" href="' . e(wa_tautan(norm_hp(pmb_info('kontak_pmb')), 'Halo Panitia PMB UIS, saya ingin bertanya tentang pendaftaran.')) . '">' . pmb_ikon('pesan', 16) . ' Hubungi Panitia PMB</a></section>');
    return;
}

/** Batas kiriman per alamat IP untuk tiap link (longgar karena satu sekolah bisa memakai satu jaringan). */
function biodata_boleh(string $kunci, int $maks = 300): bool
{
    $dir = PMB_ROOT . '/uploads';
    $f = @fopen($dir . '/batas-biodata.json', 'c+');
    if (!$f || !flock($f, LOCK_EX)) {
        return true;
    }
    $d = json_decode((string) stream_get_contents($f), true) ?: [];
    $kini = time();
    foreach ($d as $k => $w) {
        $d[$k] = array_values(array_filter((array) $w, static fn ($x) => $x > $kini - 3600));
        if (!$d[$k]) {
            unset($d[$k]);
        }
    }
    $boleh = count($d[$kunci] ?? []) < $maks;
    if ($boleh) {
        $d[$kunci][] = $kini;
        ftruncate($f, 0);
        rewind($f);
        fwrite($f, json_encode($d));
    }
    flock($f, LOCK_UN);
    fclose($f);
    return $boleh;
}

$galat = [];
$isian = [];
if (adalah_post()) {
    csrf_cek();
    $isian = $_POST;
    $nama = mb_substr(preg_replace('/\s+/u', ' ', post('nama')), 0, 150);
    $hp = norm_hp(post('hp'));
    $email = mb_strtolower(mb_substr(post('email'), 0, 150));
    $asal = $t['mitra'] ?: mb_substr(post('asal'), 0, 190);
    $jurusan = mb_substr(post('jurusan'), 0, 100);
    if (post('situs') !== '') {
        $galat[] = 'Isian tidak dapat diproses.';
    }
    if (mb_strlen($nama) < 3) {
        $galat[] = 'Nama lengkap wajib diisi.';
    }
    if ($hp === '') {
        $galat[] = 'Nomor HP / WhatsApp tidak sah. Contoh: 081234567890.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $galat[] = 'Alamat email tidak sah.';
    }
    if ($jurusan === '') {
        $galat[] = 'Jurusan di sekolah wajib diisi.';
    }
    if ($asal === '') {
        $galat[] = 'Asal sekolah / instansi wajib diisi.';
    }
    if (post('setuju') !== '1') {
        $galat[] = 'Centang persetujuan agar Panitia PMB boleh menghubungimu.';
    }
    if (!$galat && !biodata_boleh(hash('sha256', ip_pengunjung() . '|' . $t['id']))) {
        $galat[] = 'Terlalu banyak isian dari jaringan ini. Coba lagi beberapa saat lagi.';
    }
    if (!$galat) {
        $periode = (int) ($t['periode_id'] ?: (periode_aktif()['id'] ?? 0));
        $data = [
            'nama' => $nama, 'hp' => $hp, 'email' => $email, 'asal' => $asal, 'jurusan_asal' => $jurusan, 'kelas' => mb_substr(post('kelas'), 0, 30),
            'prodi_id' => isset(prodi_peta()[(int) post('prodi_id')]) ? (int) post('prodi_id') : null,
            'tahun_masuk' => preg_match('/^20\d{2}$/', post('tahun_masuk')) ? (int) post('tahun_masuk') : null, 'setuju' => 1,
        ];
        // nomor yang sama pada periode yang sama dianggap orang yang sama: diperbarui, bukan digandakan
        $lama = row('SELECT * FROM pmb_peminat WHERE hp = ? AND periode_id = ?', [$hp, $periode]);
        if ($lama) {
            $isiBaru = array_filter($data, static fn ($v) => $v !== null && $v !== '');
            // Formulir publik: data yang sudah ditangani petugas (atau berasal dari sumber lain) tidak ditimpa,
            // hanya kolom yang masih kosong yang dilengkapi, agar nomor HP orang lain tidak dapat dipakai mengubah datanya.
            if (!($lama['sumber'] === 'tautan' && $lama['status'] === 'baru' && (int) $lama['jumlah_kontak'] === 0)) {
                $isiBaru = array_filter($isiBaru, static fn ($v, $k) => $k === 'setuju' || (string) ($lama[$k] ?? '') === '', ARRAY_FILTER_USE_BOTH);
            }
            if ($isiBaru) {
                update('pmb_peminat', $isiBaru, 'id = ?', [$lama['id']]);
            }
        } else {
            $pid = insert('pmb_peminat', $data + ['periode_id' => $periode, 'mitra_id' => $t['mitra_id'], 'sumber' => 'tautan', 'tautan_id' => $t['id'],
                'tindak_lanjut' => date('Y-m-d', strtotime('+1 day'))]);
            $pd = row('SELECT id FROM pmb_pendaftar WHERE periode_id = ? AND peminat_id IS NULL AND (hp = ? OR email = ?) LIMIT 1', [$periode, $hp, $email]);
            if ($pd) {
                update('pmb_peminat', ['pendaftar_id' => $pd['id'], 'status' => 'mendaftar', 'tindak_lanjut' => null], 'id = ?', [$pid]);
                update('pmb_pendaftar', ['peminat_id' => $pid], 'id = ?', [$pd['id']]);
            }
        }
        $_SESSION['biodata_ok'] = $nama;
        redirect(pmb_url('biodata', ['k' => $kode, 'selesai' => 1]));
    }
}

if (get('selesai') && !empty($_SESSION['biodata_ok'])) {
    $isi = '<section class="publik-kartu pmb-selesai"><div class="pmb-centang">' . pmb_ikon('centang', 40) . '</div>'
        . '<h1>Terima kasih, ' . e($_SESSION['biodata_ok']) . '!</h1><p class="sub">Datamu sudah kami terima. Tim PMB Universitas Ibnu Sina akan menghubungimu lewat WhatsApp.</p>'
        . '<div class="pmb-aksi-publik"><a class="btn btn-utama" href="' . e(pmb_info('link_daftar')) . '" rel="noopener">' . pmb_ikon('topi', 16) . ' Daftar online sekarang</a>'
        . '<a class="btn btn-garis" href="' . e(wa_tautan(norm_hp(pmb_info('kontak_pmb')), 'Halo Panitia PMB UIS, saya ' . $_SESSION['biodata_ok'] . ' ingin bertanya tentang pendaftaran.')) . '" rel="noopener">' . pmb_ikon('pesan', 16) . ' Tanya via WhatsApp</a>'
        . '<a class="btn btn-hantu" href="' . e(pmb_url('biodata', ['k' => $kode])) . '">Isi untuk teman lain</a></div></section>';
    pmb_halaman_publik('Terima kasih', $isi);
    return;
}

if (!adalah_post() && empty($_SESSION['dibuka_' . $t['id']])) {
    q('UPDATE pmb_tautan SET dibuka = dibuka + 1 WHERE id = ?', [$t['id']]);
    $_SESSION['dibuka_' . $t['id']] = 1;
}
$v = static fn (string $k, string $b = ''): string => isset($isian[$k]) && is_string($isian[$k]) ? $isian[$k] : $b;
$tahun = (int) date('Y');
ob_start();
?>
<section class="publik-kartu">
  <h1>Isi Biodata Peminat</h1>
  <p class="sub"><?= $t['mitra'] ? 'Sosialisasi PMB Universitas Ibnu Sina di <b>' . e($t['mitra']) . '</b>' : e($t['nama']) ?>. Cukup 1 menit.</p>
  <?php if ($galat): ?><div class="notif notif-galat"><?= pmb_ikon('silang', 17) ?><div><?= implode('<br>', array_map('e', $galat)) ?></div></div><?php endif; ?>
  <form method="post" action="<?= e(pmb_url('biodata', ['k' => $kode])) ?>" autocomplete="on">
    <?= csrf_field() ?>
    <div class="publik-jebak" aria-hidden="true"><label>Situs <input type="text" name="situs" tabindex="-1" autocomplete="off"></label></div>
    <div class="form-baris"><label class="fl" for="bNama">Nama lengkap <span class="wajib">*</span></label><input type="text" id="bNama" name="nama" maxlength="150" required autocomplete="name" value="<?= e($v('nama')) ?>"></div>
    <div class="form-grid">
      <div class="form-baris"><label class="fl" for="bHp">Nomor HP / WhatsApp <span class="wajib">*</span></label><input type="tel" id="bHp" name="hp" maxlength="20" required inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx" value="<?= e($v('hp')) ?>"></div>
      <div class="form-baris"><label class="fl" for="bEmail">Email <span class="wajib">*</span></label><input type="email" id="bEmail" name="email" maxlength="150" required autocomplete="email" placeholder="nama@gmail.com" value="<?= e($v('email')) ?>"></div>
      <?php if (!$t['mitra']): ?><div class="form-baris"><label class="fl" for="bAsal">Asal sekolah / instansi <span class="wajib">*</span></label><input type="text" id="bAsal" name="asal" maxlength="190" required value="<?= e($v('asal')) ?>"></div><?php endif; ?>
      <div class="form-baris"><label class="fl" for="bJurusan">Jurusan di sekolah <span class="wajib">*</span></label><input type="text" id="bJurusan" name="jurusan" maxlength="100" required list="daftarJurusan" placeholder="Mis. IPA, IPS, TKJ, Akuntansi" value="<?= e($v('jurusan')) ?>">
        <datalist id="daftarJurusan"><?php foreach (['IPA', 'IPS', 'Bahasa', 'Agama', 'Teknik Komputer dan Jaringan', 'Rekayasa Perangkat Lunak', 'Multimedia', 'Akuntansi', 'Administrasi Perkantoran', 'Teknik Mesin', 'Teknik Elektronika', 'Teknik Pengelasan', 'Keperawatan', 'Farmasi', 'Perhotelan'] as $j): ?><option value="<?= e($j) ?>"><?php endforeach; ?></datalist></div>
      <div class="form-baris"><label class="fl" for="bKelas">Kelas</label><input type="text" id="bKelas" name="kelas" maxlength="30" placeholder="Mis. XII" value="<?= e($v('kelas')) ?>"></div>
      <div class="form-baris"><label class="fl" for="bProdi">Program studi yang diminati</label><select id="bProdi" name="prodi_id"><?= opsi_prodi((int) $v('prodi_id'), '— Belum tahu —') ?></select></div>
      <div class="form-baris"><label class="fl" for="bTahun">Rencana masuk kuliah</label><select id="bTahun" name="tahun_masuk"><?php foreach ([$tahun, $tahun + 1, $tahun + 2] as $th): ?><option <?= $v('tahun_masuk', (string) ($tahun + 1)) == $th ? 'selected' : '' ?>><?= $th ?></option><?php endforeach; ?></select></div>
    </div>
    <label class="cek pmb-setuju"><input type="checkbox" name="setuju" value="1" required <?= $v('setuju') === '1' ? 'checked' : '' ?>> <span>Saya bersedia dihubungi Panitia PMB Universitas Ibnu Sina lewat WhatsApp, telepon, atau email tentang penerimaan mahasiswa baru. Data saya hanya dipakai untuk keperluan tersebut.</span></label>
    <button class="btn btn-utama btn-masuk" type="submit"><?= pmb_ikon('kirim', 16) ?> Kirim biodata</button>
  </form>
</section>
<?php
pmb_halaman_publik('Isi Biodata Peminat', (string) ob_get_clean());

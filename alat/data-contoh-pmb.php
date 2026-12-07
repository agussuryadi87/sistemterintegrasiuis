<?php
/**
 * Data CONTOH modul PMB: dua data di tiap menu, untuk mencoba tampilan dan alur.
 * Nomor HP contoh berawalan 0800 (bukan nomor WhatsApp) dan email @example.com; siaran dibuat tanpa dikirim.
 *
 *   php alat/data-contoh-pmb.php          isi data contoh
 *   php alat/data-contoh-pmb.php --hapus  hapus hanya data yang dibuat skrip ini
 */

if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}
require __DIR__ . '/../modul/pmb/config.php';
foreach (['bantu', 'xlsx', 'pdf', 'surat', 'impor', 'wa', 'tes'] as $pustaka) {
    require PMB_ROOT . "/lib/$pustaka.php";
}
ini_set('display_errors', '1');

const KUNCI_CONTOH = 'data_contoh';
const TABEL_CONTOH = ['siaran' => 'pmb_siaran', 'jadwal' => 'pmb_jadwal', 'peminat' => 'pmb_peminat', 'pendaftar' => 'pmb_pendaftar',
    'impor' => 'pmb_impor', 'tautan' => 'pmb_tautan', 'surat' => 'pmb_surat', 'mitra' => 'pmb_mitra'];

$tanda = json_decode(pengaturan(KUNCI_CONTOH), true);

if (in_array('--hapus', $argv, true)) {
    if (!is_array($tanda)) {
        exit("Tidak ada data contoh yang tercatat.\n");
    }
    $tautan = $tanda['tautan'] ?? [];
    $peminat = $tanda['peminat'] ?? [];
    $lain = 0;
    if ($tautan) {
        $syarat = 'tautan_id IN (' . in_placeholder($tautan) . ')' . ($peminat ? ' AND id NOT IN (' . in_placeholder($peminat) . ')' : '');
        $lain = (int) val("SELECT COUNT(*) FROM pmb_peminat WHERE $syarat", array_merge($tautan, $peminat));
    }
    // urutan TABEL_CONTOH: anak dulu; nilai, wawancara, kesehatan, kontak, dan peserta ikut terhapus lewat relasi
    foreach (TABEL_CONTOH as $k => $tabel) {
        $ids = $tanda[$k] ?? [];
        if ($ids) {
            echo str_pad($tabel, 16), q("DELETE FROM $tabel WHERE id IN (" . in_placeholder($ids) . ')', $ids)->rowCount(), " dihapus\n";
        }
    }
    // penomoran kembali seperti semula, kecuali sudah ada surat lain pada tahun itu
    foreach ($tanda['nomor'] ?? [] as $n) {
        if (val('SELECT 1 FROM pmb_surat WHERE tahun = ? LIMIT 1', [$n['tahun']])) {
            echo "Penomoran {$n['tahun']} dibiarkan karena ada surat selain data contoh.\n";
        } elseif ($n['sebelum'] === null) {
            q('DELETE FROM pmb_nomor WHERE kunci = ? AND tahun = ?', [$n['kunci'], $n['tahun']]);
            echo "Penomoran {$n['tahun']} kembali ke awal.\n";
        } else {
            q('UPDATE pmb_nomor SET terakhir = ? WHERE kunci = ? AND tahun = ?', [$n['sebelum'], $n['kunci'], $n['tahun']]);
            echo "Penomoran {$n['tahun']} dikembalikan.\n";
        }
    }
    q('DELETE FROM pmb_pengaturan WHERE kunci = ?', [KUNCI_CONTOH]);
    if ($lain) {
        echo "Catatan: $lain peminat lain pernah mengisi lewat link contoh; periksa di Data Peminat.\n";
    }
    exit("Data contoh dihapus.\n");
}

if (is_array($tanda)) {
    exit("Data contoh sudah terisi. Hapus dulu dengan --hapus.\n");
}
$periode = periode_aktif() ?? exit("Belum ada periode PMB.\n");
$idPeriode = (int) $periode['id'];
$prodi = static function (string $kode): int {
    return (int) (val('SELECT id FROM pmb_prodi WHERE kode = ?', [$kode]) ?: exit("Prodi $kode tidak ada.\n"));
};
$hariIni = date('Y-m-d');
$geser = static fn (int $hari): string => date('Y-m-d', strtotime("$hari days"));
$tahun = (int) date('Y');

$tanda = array_fill_keys(array_keys(TABEL_CONTOH), []);
$tanda['nomor'] = [];
foreach (array_unique(array_map('surat_kunci_urut', array_keys(JENIS_MITRA))) as $kunci) {
    $t = val('SELECT terakhir FROM pmb_nomor WHERE kunci = ? AND tahun = ?', [$kunci, $tahun]);
    $tanda['nomor'][] = ['kunci' => $kunci, 'tahun' => $tahun, 'sebelum' => $t === null ? null : (int) $t];
}
$catatId = static function (string $k, int $id) use (&$tanda): int {
    $tanda[$k][] = $id;
    simpan_pengaturan(KUNCI_CONTOH, json_encode($tanda));
    return $id;
};
simpan_pengaturan(KUNCI_CONTOH, json_encode($tanda));

/* ---------- Seksi Promosi: tujuan, surat, link biodata ---------- */
$tujuan = [
    // jenis, nama, kategori, sebutan, alamat, kecamatan, status surat, tanggal kunjungan, hadir, hasil
    ['sekolah', 'SMK Contoh Negeri 1 Batam', 'SMK', 'Kepala Sekolah', 'Jl. Contoh Pendidikan No. 1, Batu Aji', 'Batu Aji', 'terlaksana', $hariIni, 120, 'Contoh: sosialisasi berjalan lancar di aula sekolah.'],
    ['sekolah', 'SMA Contoh Negeri 2 Batam', 'SMA', 'Kepala Sekolah', 'Jl. Contoh Pelajar No. 2, Sekupang', 'Sekupang', 'disetujui', $geser(7), null, ''],
    ['pemerintah', 'Dinas Contoh Pendidikan Kota Batam', 'Dinas', 'Kepala Dinas', 'Jl. Contoh Pemerintahan No. 3, Batam Kota', 'Batam Kota', 'dikirim', null, null, ''],
    ['pemerintah', 'Kantor Kecamatan Contoh', 'Kecamatan', 'Camat', 'Jl. Contoh Pelayanan No. 4, Bengkong', 'Bengkong', 'dibuat', null, null, ''],
    ['industri', 'PT Contoh Industri Satu', 'Perusahaan', 'Pimpinan Perusahaan', 'Kawasan Industri Contoh Blok A No. 5, Batu Ampar', 'Batu Ampar', 'dikirim', null, null, ''],
    ['industri', 'PT Contoh Industri Dua', 'Perusahaan', 'Pimpinan Perusahaan', 'Kawasan Industri Contoh Blok B No. 6, Muka Kuning', 'Sei Beduk', 'dibuat', null, null, ''],
];
$sekolah = [];
foreach ($tujuan as [$jenis, $nama, $kategori, $sebutan, $alamat, $kecamatan, $status, $kunjungan, $hadir, $hasil]) {
    $mid = $catatId('mitra', insert('pmb_mitra', ['jenis' => $jenis, 'nama' => $nama, 'kategori' => $kategori, 'sebutan' => $sebutan,
        'alamat' => $alamat, 'kecamatan' => $kecamatan, 'kota' => 'Batam', 'catatan' => 'Data contoh', 'dibuat_oleh' => pid()]));
    $sid = $catatId('surat', surat_buat(['jenis' => $jenis, 'mitra_id' => $mid, 'periode_id' => $idPeriode, 'tanggal' => $hariIni,
        'perihal' => surat_templat($jenis)['perihal'], 'lampiran' => '', 'tujuan_sebutan' => $sebutan, 'tujuan_nama' => $nama,
        'tujuan_alamat' => "$alamat, Batam", 'jadwal_kunjungan' => $kunjungan, 'petugas' => 'Tim Promosi (contoh)']));
    update('pmb_surat', ['status' => $status, 'jumlah_hadir' => $hadir, 'hasil' => $hasil], 'id = ?', [$sid]);
    if ($jenis === 'sekolah') {
        $tid = $catatId('tautan', tautan_buat($nama, $mid, $sid, $idPeriode));
        $sekolah[] = ['mitra' => $mid, 'tautan' => $tid, 'nama' => $nama];
    }
}

/* ---------- Peminat dari link biodata, lalu satu kali kontak untuk yang pertama ---------- */
$isianPeminat = [
    ['Contoh Siswa Satu', '080000000001', 'contoh.satu@example.com', 'Teknik Komputer dan Jaringan', '55201'],
    ['Contoh Siswa Dua', '080000000002', 'contoh.dua@example.com', 'IPA', '13251'],
];
$peminat = [];
foreach ($isianPeminat as $i => [$nama, $hp, $email, $jurusan, $kode]) {
    $peminat[] = $catatId('peminat', insert('pmb_peminat', ['periode_id' => $idPeriode, 'nama' => $nama, 'hp' => norm_hp($hp), 'email' => $email,
        'asal' => $sekolah[$i]['nama'], 'mitra_id' => $sekolah[$i]['mitra'], 'jurusan_asal' => $jurusan, 'kelas' => 'XII', 'prodi_id' => $prodi($kode),
        'tahun_masuk' => (int) substr($periode['tahun_akademik'], 0, 4), 'sumber' => 'tautan', 'tautan_id' => $sekolah[$i]['tautan'],
        'setuju' => 1, 'tindak_lanjut' => $geser(1)]));
}
catat_kontak($peminat[0], null, 'whatsapp', 'pesan_terkirim', 'Contoh: mengirim sapaan dan informasi pendaftaran.', 'dihubungi', $hariIni, 'panas');

/* ---------- Seksi Pendaftaran: dua baris lewat mesin impor ---------- */
$baris = [
    ['no_daftar' => 'CONTOH-001', 'nama' => 'Contoh Siswa Satu', 'jk' => 'L', 'tempat_lahir' => 'Batam', 'tgl_lahir' => '2008-05-14',
        'hp' => '080000000001', 'email' => 'contoh.satu@example.com', 'alamat' => 'Jl. Contoh Warga No. 7', 'kota' => 'Batam',
        'asal_sekolah' => $sekolah[0]['nama'], 'jurusan_asal' => 'Teknik Komputer dan Jaringan', 'tahun_lulus' => '2026', 'jalur' => 'Mandiri',
        'gelombang' => 'Gelombang 1', 'sistem_kuliah' => 'Reguler A', 'jenjang' => 'S1', 'prodi' => 'S1 Teknik Informatika', 'prodi2' => 'S1 Sistem Informasi',
        'tgl_daftar' => $geser(-8), 'lunas' => 'Lunas', 'nominal' => '300000'],
    ['no_daftar' => 'CONTOH-002', 'nama' => 'Contoh Pendaftar Dua', 'jk' => 'P', 'tempat_lahir' => 'Batam', 'tgl_lahir' => '2008-09-02',
        'hp' => '080000000003', 'email' => 'contoh.pendaftar@example.com', 'alamat' => 'Jl. Contoh Warga No. 8', 'kota' => 'Batam',
        'asal_sekolah' => $sekolah[1]['nama'], 'jurusan_asal' => 'IPA', 'tahun_lulus' => '2026', 'jalur' => 'Prestasi-A',
        'gelombang' => 'Gelombang 1', 'sistem_kuliah' => 'Reguler A', 'jenjang' => 'S1', 'prodi' => 'S1 Kesehatan dan Keselamatan Kerja', 'prodi2' => '',
        'tgl_daftar' => $geser(-6), 'lunas' => 'Lunas', 'nominal' => '300000'],
];
$imporId = $catatId('impor', insert('pmb_impor', ['jenis' => 'pendaftar', 'berkas' => 'contoh-data-sevima.xlsx', 'periode_id' => $idPeriode, 'baris' => count($baris), 'oleh' => pid()]));
$ktx = ['periode' => $idPeriode, 'impor_id' => $imporId, 'cocok' => 0, 'peringatan' => [], 'sumber' => 'impor', 'setuju' => 0, 'jenis_mitra' => 'sekolah'];
$pendaftar = [];
foreach ($baris as $d) {
    $asli = [];
    foreach ($d as $k => $v) {
        $asli[impor_skema('pendaftar')['kolom'][$k]['label']] = $v;
    }
    [$hasil, $pesan] = impor_baris('pendaftar', $d, $asli, $ktx);
    if ($hasil !== 'baru') {
        exit("Baris {$d['no_daftar']} tidak masuk: $pesan. Jalankan --hapus untuk membersihkan.\n");
    }
    $pendaftar[] = $catatId('pendaftar', (int) val('SELECT id FROM pmb_pendaftar WHERE periode_id = ? AND no_daftar = ?', [$idPeriode, $d['no_daftar']]));
}
update('pmb_impor', ['baru' => count($pendaftar), 'catatan' => json_encode(['cocok' => $ktx['cocok'], 'peringatan' => array_keys($ktx['peringatan']), 'galat' => []])], 'id = ?', [$imporId]);
catat_kontak($peminat[1], null, 'telepon', 'terhubung', 'Contoh: tertarik, minta rincian biaya kuliah.', 'tertarik', $hariIni, 'panas');

/* ---------- Seksi Tes: jadwal, nilai, wawancara, kesehatan, keputusan ---------- */
$jadwal = [
    ['tulis', 'Tes Tulis Gelombang 1 (contoh)', $geser(-2), '09:00', '11:00', 'Laboratorium Komputer (contoh)'],
    ['wawancara', 'Wawancara Gelombang 1 (contoh)', $geser(-1), '13:00', '15:00', 'Ruang Rapat (contoh)'],
];
foreach ($jadwal as [$jenis, $nama, $tanggal, $mulai, $selesai, $lokasi]) {
    $jid = $catatId('jadwal', insert('pmb_jadwal', ['periode_id' => $idPeriode, 'jenis' => $jenis, 'nama' => $nama, 'tanggal' => $tanggal,
        'jam_mulai' => $mulai, 'jam_selesai' => $selesai, 'lokasi' => $lokasi, 'penguji' => 'Tim Seksi Tes (contoh)', 'kuota' => 40]));
    foreach ($pendaftar as $x) {
        insert('pmb_peserta', ['jadwal_id' => $jid, 'pendaftar_id' => $x, 'hadir' => 1]);
    }
}
$nilai = [
    ['tulis' => [82, 75, 80], 'wawancara' => [85, 80, 78, 90], 'rek' => 'disarankan', 'fisik' => [170, 62, '120/80', 'Normal'], 'putusan' => 'lulus'],
    ['tulis' => [68, 70, 72], 'wawancara' => [70, 72, 68, 75], 'rek' => 'dipertimbangkan', 'fisik' => [158, 50, '110/70', 'Minus 1'], 'putusan' => 'cadangan'],
];
foreach ($pendaftar as $i => $x) {
    $n = $nilai[$i];
    foreach (['tulis', 'wawancara'] as $jenis) {
        foreach (komponen_aktif($jenis) as $u => $k) {
            simpan_nilai($x, (int) $k['id'], (float) ($n[$jenis][$u] ?? 75));
        }
    }
    simpan_baris_tes('pmb_wawancara', $x, ['pewawancara' => 'Pewawancara Contoh', 'rekomendasi' => $n['rek'], 'catatan' => 'Data contoh', 'tanggal' => $geser(-1)]);
    [$tinggi, $berat, $tensi, $mata] = $n['fisik'];
    simpan_baris_tes('pmb_kesehatan', $x, ['tinggi' => $tinggi, 'berat' => $berat, 'tensi' => $tensi, 'buta_warna' => 'tidak', 'penglihatan' => $mata,
        'riwayat' => '-', 'hasil' => 'memenuhi', 'catatan' => 'Data contoh', 'pemeriksa' => 'Pemeriksa Contoh', 'tanggal' => $geser(-1)]);
    tandai_proses_tes($x);
    putuskan($x, $n['putusan'], (int) val('SELECT prodi_id FROM pmb_pendaftar WHERE id = ?', [$x]), 'Keputusan contoh');
}

/* ---------- Siaran WhatsApp: disiapkan saja, tidak dikirim ---------- */
$templat = rows('SELECT * FROM pmb_wa_template ORDER BY id LIMIT 2');
$siaran = [['Contoh: sapaan peminat baru', 'peminat', $peminat], ['Contoh: ajakan melengkapi pendaftaran', 'pendaftar', $pendaftar]];
foreach ($siaran as $i => [$judul, $sasaran, $ids]) {
    $isi = (string) ($templat[$i]['isi'] ?? 'Halo {nama}, salam dari Panitia PMB UIS.');
    $f = ['ids' => $ids];
    $sid = $catatId('siaran', insert('pmb_siaran', ['judul' => $judul, 'sasaran' => $sasaran, 'saringan' => json_encode($f), 'isi' => $isi, 'mode' => 'manual', 'dibuat_oleh' => pid()]));
    foreach (wa_penerima($sasaran, $f, $periode) as $p) {
        insert('pmb_siaran_penerima', ['siaran_id' => $sid, 'peminat_id' => $p['peminat_id'], 'pendaftar_id' => $p['pendaftar_id'],
            'nama' => mb_substr($p['nama'], 0, 150), 'hp' => $p['hp'], 'pesan' => wa_isi($isi, $p['data'])]);
    }
}

foreach (TABEL_CONTOH as $k => $tabel) {
    echo str_pad($tabel, 16), count($tanda[$k]), "\n";
}
echo "Nomor surat: ", implode(', ', array_column(rows('SELECT nomor FROM pmb_surat WHERE id IN (' . in_placeholder($tanda['surat']) . ') ORDER BY urutan', $tanda['surat']), 'nomor')), "\n";
echo "Data contoh terisi. Hapus dengan: php alat/data-contoh-pmb.php --hapus\n";

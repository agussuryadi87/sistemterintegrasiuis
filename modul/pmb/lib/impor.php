<?php
/**
 * Mesin impor & ekspor Excel. Alur impor: unggah → petakan kolom (ditebak otomatis, diingat) → proses.
 * Format apa pun dari Sevima dapat diterima karena kolom dipetakan, dan seluruh kolom asli disimpan.
 */

function impor_skema(string $jenis): ?array
{
    static $s = null;
    if ($s === null) {
        $no = ['label' => 'No. Pendaftaran', 'wajib' => true, 'alias' => ['nopendaftaran', 'nodaftar', 'nomorpendaftaran', 'nopendaftar', 'idpendaftar', 'idpendaftaran', 'noreg', 'noregistrasi', 'nomorregistrasi', 'nomordaftar', 'pendaftarid', 'kodependaftar', 'nopeserta']];
        $nama = ['label' => 'Nama Lengkap', 'wajib' => true, 'alias' => ['namalengkap', 'nama', 'namapendaftar', 'namacalonmahasiswa', 'namapeserta', 'namasiswa']];
        $hp = ['label' => 'No. HP / WhatsApp', 'alias' => ['nohp', 'hp', 'nowa', 'whatsapp', 'nowhatsapp', 'nomorwhatsapp', 'nomorhp', 'telepon', 'notelepon', 'notelp', 'handphone', 'nohandphone', 'phone', 'nomorponsel', 'ponsel']];
        $email = ['label' => 'Email', 'alias' => ['email', 'surel', 'alamatemail', 'emailpendaftar']];
        $prodi = ['label' => 'Program Studi Pilihan 1', 'alias' => ['programstudipilihan1', 'prodipilihan1', 'pilihan1', 'programstudi', 'prodi', 'jurusanpilihan1', 'prodi1', 'programstudi1', 'namaprodi', 'prodidipilih', 'pilihanprodi', 'pilihanprodi1', 'prodiminat', 'programstudiminat']];
        $s = [
            'pendaftar' => [
                'judul' => 'Data Pendaftar (Sevima)', 'seksi' => 'pendaftar', 'periode' => true,
                'kolom' => [
                    'no_daftar' => $no, 'nama' => $nama,
                    'nik' => ['label' => 'NIK', 'alias' => ['nik', 'noktp', 'nomorinduk kependudukan', 'nomorktp']],
                    'jk' => ['label' => 'Jenis Kelamin', 'alias' => ['jeniskelamin', 'jk', 'gender', 'kelamin']],
                    'tempat_lahir' => ['label' => 'Tempat Lahir', 'alias' => ['tempatlahir', 'kotalahir']],
                    'tgl_lahir' => ['label' => 'Tanggal Lahir', 'alias' => ['tanggallahir', 'tgllahir']],
                    'hp' => $hp, 'email' => $email,
                    'alamat' => ['label' => 'Alamat', 'alias' => ['alamat', 'alamatlengkap', 'jalan', 'alamatrumah']],
                    'kota' => ['label' => 'Kota / Kabupaten', 'alias' => ['kota', 'kabupaten', 'kotakabupaten', 'kabupatenkota', 'namakota']],
                    'asal_sekolah' => ['label' => 'Asal Sekolah / Instansi', 'alias' => ['asalsekolah', 'namasekolah', 'sekolahasal', 'asalsekolahpt', 'asalinstansi', 'asalpt', 'sekolah']],
                    'jurusan_asal' => ['label' => 'Jurusan di Sekolah', 'alias' => ['jurusansekolah', 'jurusanasal', 'jurusan', 'jurusansma']],
                    'tahun_lulus' => ['label' => 'Tahun Lulus', 'alias' => ['tahunlulus', 'thnlulus', 'tahunijazah']],
                    'jalur' => ['label' => 'Jalur Pendaftaran', 'alias' => ['jalurpendaftaran', 'jalur', 'jalurseleksi', 'jalurmasuk', 'namajalur']],
                    'gelombang' => ['label' => 'Gelombang', 'alias' => ['gelombang', 'namagelombang', 'gelombangpendaftaran']],
                    'sistem_kuliah' => ['label' => 'Sistem Kuliah', 'alias' => ['sistemkuliah', 'kelas', 'programkuliah', 'jeniskelas', 'waktukuliah']],
                    'jenjang' => ['label' => 'Jenjang', 'alias' => ['jenjang', 'jenjangpendidikan', 'strata']],
                    'prodi' => $prodi,
                    'prodi2' => ['label' => 'Program Studi Pilihan 2', 'alias' => ['programstudipilihan2', 'prodipilihan2', 'pilihan2', 'prodi2', 'programstudi2', 'pilihanprodi2']],
                    'tgl_daftar' => ['label' => 'Tanggal Daftar', 'alias' => ['tanggaldaftar', 'tgldaftar', 'tanggalpendaftaran', 'tglpendaftaran', 'waktudaftar', 'tanggalregistrasi']],
                    'lunas' => ['label' => 'Status Pembayaran', 'alias' => ['statuspembayaran', 'statusbayar', 'pembayaran', 'lunas', 'statuslunas', 'bayarformulir']],
                    'nominal' => ['label' => 'Nominal Bayar', 'alias' => ['nominal', 'jumlahbayar', 'biayaformulir', 'nominalbayar', 'total bayar']],
                    'status' => ['label' => 'Status Pendaftar', 'alias' => ['status', 'statuspendaftar', 'statuskelulusan', 'statusseleksi', 'hasilseleksi', 'statuslulus']],
                    'nim' => ['label' => 'NIM', 'alias' => ['nim', 'npm', 'nomorindukmahasiswa']],
                ],
                'contoh' => ['2026001001', 'Ahmad Fauzan', '2171xxxxxxxxxxxx', 'L', 'Batam', '2008-05-14', '081234567890', 'ahmad.contoh@gmail.com', 'Jl. Contoh No. 1', 'Batam', 'SMK Negeri 1 Batam', 'Teknik Komputer', '2026', 'Mandiri', 'Gelombang 1', 'Reguler A', 'S1', 'S1 Teknik Informatika', 'S1 Sistem Informasi', '2026-02-10', 'Lunas', '300000', '', ''],
            ],
            'peminat' => [
                'judul' => 'Data Peminat', 'seksi' => 'followup', 'periode' => true,
                'kolom' => [
                    'nama' => $nama, 'hp' => $hp, 'email' => $email,
                    'asal' => ['label' => 'Asal Sekolah / Instansi', 'alias' => ['asalsekolah', 'asalsekolahatauinstansi', 'asalinstansi', 'sekolah', 'instansi', 'asal']],
                    'jurusan_asal' => ['label' => 'Jurusan', 'alias' => ['jurusan', 'jurusansekolah', 'jurusanasal']],
                    'kelas' => ['label' => 'Kelas', 'alias' => ['kelas', 'tingkat']],
                    'prodi' => $prodi,
                    'tahun_masuk' => ['label' => 'Rencana Tahun Masuk', 'alias' => ['tahunmasuk', 'rencanatahunmasuk', 'rencanatahunmasukkuliah']],
                    'catatan' => ['label' => 'Catatan', 'alias' => ['catatan', 'keterangan']],
                ],
                'contoh' => ['Siti Aisyah', '081298765432', 'siti.contoh@gmail.com', 'SMA Negeri 1 Batam', 'IPA', 'XII', 'S1 Manajemen', '2027', 'Dari pameran'],
            ],
            'mitra' => [
                'judul' => 'Sekolah, Pemerintah & Industri', 'seksi' => 'promosi', 'periode' => false,
                'kolom' => [
                    'jenis' => ['label' => 'Jenis (Sekolah/Pemerintah/Industri)', 'alias' => ['jenis', 'jenismitra', 'kelompok']],
                    'nama' => ['label' => 'Nama Sekolah / Instansi', 'wajib' => true, 'alias' => ['nama', 'namasekolah', 'namainstansi', 'namaperusahaan', 'sekolah', 'instansi', 'perusahaan']],
                    'kategori' => ['label' => 'Kategori (SMA/SMK/MA/Dinas/PT)', 'alias' => ['kategori', 'bentuk', 'bentukpendidikan', 'tipe']],
                    'sebutan' => ['label' => 'Sebutan Pimpinan', 'alias' => ['sebutan', 'jabatanpimpinan']],
                    'nama_pimpinan' => ['label' => 'Nama Pimpinan', 'alias' => ['namapimpinan', 'kepalasekolah', 'namakepalasekolah', 'pimpinan']],
                    'alamat' => ['label' => 'Alamat', 'alias' => ['alamat', 'alamatsekolah', 'alamatjalan']],
                    'kecamatan' => ['label' => 'Kecamatan', 'alias' => ['kecamatan']],
                    'kota' => ['label' => 'Kota', 'alias' => ['kota', 'kabupatenkota', 'kabupaten']],
                    'kontak_nama' => ['label' => 'Narahubung', 'alias' => ['narahubung', 'kontak', 'namakontak', 'pic']],
                    'kontak_hp' => ['label' => 'HP Narahubung', 'alias' => ['hpnarahubung', 'nohp', 'hp', 'telepon', 'notelp', 'hpkontak']],
                    'kontak_email' => $email,
                    'catatan' => ['label' => 'Catatan', 'alias' => ['catatan', 'keterangan']],
                ],
                'contoh' => ['Sekolah', 'SMK Negeri 1 Batam', 'SMK', 'Kepala Sekolah', '', 'Jl. Prof. Dr. Hamka, Batu Aji', 'Batu Aji', 'Batam', '', '', '', ''],
            ],
            'nilai' => ['judul' => 'Nilai Tes Tulis', 'seksi' => 'tes', 'periode' => true, 'kolom' => ['no_daftar' => $no, 'nama' => ['label' => 'Nama (pengecek)', 'alias' => $nama['alias']]], 'komponen' => 'tulis'],
            'wawancara' => [
                'judul' => 'Hasil Wawancara', 'seksi' => 'tes', 'periode' => true, 'komponen' => 'wawancara',
                'kolom' => ['no_daftar' => $no, 'nama' => ['label' => 'Nama (pengecek)', 'alias' => $nama['alias']],
                    'pewawancara' => ['label' => 'Pewawancara', 'alias' => ['pewawancara', 'interviewer', 'penguji']],
                    'rekomendasi' => ['label' => 'Rekomendasi', 'alias' => ['rekomendasi', 'saran']],
                    'catatan' => ['label' => 'Catatan', 'alias' => ['catatan', 'keterangan']],
                    'tanggal' => ['label' => 'Tanggal Wawancara', 'alias' => ['tanggal', 'tanggalwawancara', 'tgl']]],
            ],
            'kesehatan' => [
                'judul' => 'Hasil Tes Kesehatan', 'seksi' => 'tes', 'periode' => true,
                'kolom' => ['no_daftar' => $no, 'nama' => ['label' => 'Nama (pengecek)', 'alias' => $nama['alias']],
                    'tinggi' => ['label' => 'Tinggi (cm)', 'alias' => ['tinggi', 'tinggibadan', 'tb', 'tinggicm']],
                    'berat' => ['label' => 'Berat (kg)', 'alias' => ['berat', 'beratbadan', 'bb', 'beratkg']],
                    'tensi' => ['label' => 'Tekanan Darah', 'alias' => ['tekanandarah', 'tensi', 'td']],
                    'buta_warna' => ['label' => 'Buta Warna (Tidak/Parsial/Total)', 'alias' => ['butawarna', 'tesbutawarna']],
                    'penglihatan' => ['label' => 'Penglihatan', 'alias' => ['penglihatan', 'visus', 'mata']],
                    'riwayat' => ['label' => 'Riwayat Penyakit', 'alias' => ['riwayatpenyakit', 'riwayat']],
                    'hasil' => ['label' => 'Hasil (Memenuhi/Catatan/Tidak)', 'alias' => ['hasil', 'kesimpulan', 'hasilkesehatan', 'statuskesehatan']],
                    'catatan' => ['label' => 'Catatan', 'alias' => ['catatan', 'keterangan']],
                    'pemeriksa' => ['label' => 'Pemeriksa', 'alias' => ['pemeriksa', 'dokter', 'petugas']],
                    'tanggal' => ['label' => 'Tanggal Periksa', 'alias' => ['tanggal', 'tanggalperiksa', 'tgl']]],
            ],
            'keputusan' => [
                'judul' => 'Keputusan Kelulusan', 'seksi' => 'tes', 'periode' => true,
                'kolom' => ['no_daftar' => $no, 'nama' => ['label' => 'Nama (pengecek)', 'alias' => $nama['alias']],
                    'status' => ['label' => 'Keputusan (Lulus/Cadangan/Tidak Lulus)', 'wajib' => true, 'alias' => ['keputusan', 'status', 'statuskelulusan', 'hasil', 'hasilseleksi']],
                    'prodi' => ['label' => 'Lulus di Program Studi', 'alias' => ['lulusprodi', 'prodilulus', 'programstudilulus', 'prodiditerima', 'luluspilihan', 'programstudi', 'prodi']],
                    'catatan' => ['label' => 'Catatan', 'alias' => ['catatan', 'keterangan']]],
            ],
        ];
    }
    $d = $s[$jenis] ?? null;
    if ($d && isset($d['komponen'])) { // kolom nilai mengikuti komponen tes yang aktif
        $sisip = [];
        foreach (komponen_aktif($d['komponen']) as $k) {
            $sisip['k' . $k['id']] = ['label' => $k['nama'], 'alias' => [xlsx_teks_banding($k['nama'])]];
        }
        $d['kolom'] = array_slice($d['kolom'], 0, 2, true) + $sisip + array_slice($d['kolom'], 2, null, true);
    }
    return $d;
}

/* ---------------- membaca berkas ---------------- */

function impor_baca_unggahan(array $berkas): array
{
    $kode = $berkas['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($kode === UPLOAD_ERR_NO_FILE) {
        return ['galat' => 'Pilih berkas Excel (.xlsx) atau CSV terlebih dahulu.'];
    }
    if ($kode !== UPLOAD_ERR_OK || !is_uploaded_file($berkas['tmp_name'] ?? '')) {
        return ['galat' => 'Berkas gagal diunggah' . ($kode === UPLOAD_ERR_INI_SIZE ? ' (terlalu besar).' : '.')];
    }
    if ((int) $berkas['size'] > 15 * 1024 * 1024) {
        return ['galat' => 'Ukuran berkas maksimal 15 MB.'];
    }
    $ext = strtolower(pathinfo((string) $berkas['name'], PATHINFO_EXTENSION));
    $awal = (string) file_get_contents($berkas['tmp_name'], false, null, 0, 512);
    $data = null;
    if (str_starts_with($awal, 'PK') && in_array($ext, ['xlsx', 'xls'], true)) {
        $data = xlsx_baca($berkas['tmp_name']);
    } elseif ($ext === 'csv') {
        $data = xlsx_baca_csv($berkas['tmp_name']);
    } elseif ($ext === 'xls' && str_starts_with(ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $awal)), '<')) {
        $data = impor_baca_html($berkas['tmp_name']); // sebagian sistem mengekspor tabel HTML berakhiran .xls
    } elseif ($ext === 'xls') {
        return ['galat' => 'Format .xls lama belum dapat dibaca. Buka di Excel lalu Simpan Sebagai "Excel Workbook (.xlsx)".'];
    } else {
        return ['galat' => 'Format berkas harus .xlsx, .xls (ekspor web), atau .csv.'];
    }
    if (!$data) {
        return ['galat' => 'Isi berkas tidak dapat dibaca. Pastikan berkas tidak rusak atau terkunci kata sandi.'];
    }
    return ['data' => $data];
}

function impor_baca_html(string $berkas): ?array
{
    $dom = new DOMDocument();
    if (!@$dom->loadHTML('<?xml encoding="UTF-8">' . file_get_contents($berkas), LIBXML_NONET)) {
        return null;
    }
    $terbaik = null;
    foreach ($dom->getElementsByTagName('table') as $t) {
        if (!$terbaik || $t->getElementsByTagName('tr')->length > $terbaik->getElementsByTagName('tr')->length) {
            $terbaik = $t;
        }
    }
    if (!$terbaik) {
        return null;
    }
    $hasil = [];
    $n = 0;
    foreach ($terbaik->getElementsByTagName('tr') as $tr) {
        $n++;
        $k = 0;
        foreach ($tr->childNodes as $sel) {
            if (in_array($sel->nodeName, ['td', 'th'], true)) {
                $hasil[$n][xlsx_kolom(++$k)] = trim(preg_replace('/\s+/u', ' ', $sel->textContent));
            }
        }
    }
    return $hasil ?: null;
}

/** Baris kepala = baris (dalam 20 pertama) yang paling banyak cocok dengan alias kolom. */
function impor_cari_kepala(array $data, array $skema): int
{
    $semua = [];
    foreach ($skema['kolom'] as $k) {
        $semua = array_merge($semua, array_map('xlsx_teks_banding', $k['alias'] ?? []), [xlsx_teks_banding($k['label'])]);
    }
    $terbaik = [array_key_first($data), 0];
    $n = 0;
    foreach ($data as $r => $sel) {
        $skor = 0;
        foreach ($sel as $v) {
            $skor += in_array(xlsx_teks_banding((string) $v), $semua, true) ? 1 : 0;
        }
        if ($skor > $terbaik[1]) {
            $terbaik = [$r, $skor];
        }
        if (++$n >= 20) {
            break;
        }
    }
    return (int) $terbaik[0];
}

/** Tebak kolom sumber untuk tiap isian; pemetaan terakhir yang disimpan didahulukan. */
function impor_tebak_peta(string $jenis, array $skema, array $kepala): array
{
    $ingat = (array) json_decode(pengaturan('peta_impor_' . $jenis), true);
    $banding = array_map(static fn ($v) => xlsx_teks_banding((string) $v), $kepala);
    $peta = [];
    $dipakai = [];
    foreach ($skema['kolom'] as $kunci => $k) {
        $calon = array_merge(isset($ingat[$kunci]) ? [$ingat[$kunci]] : [], [xlsx_teks_banding($k['label'])], array_map('xlsx_teks_banding', $k['alias'] ?? []));
        foreach ($calon as $c) {
            foreach ($banding as $kol => $b) {
                if ($b !== '' && $b === $c && !isset($dipakai[$kol])) {
                    $peta[$kunci] = $kol;
                    $dipakai[$kol] = true;
                    break 2;
                }
            }
        }
    }
    return $peta;
}

function impor_folder(): string
{
    $d = PMB_ROOT . '/uploads/impor';
    if (!is_dir($d)) {
        mkdir($d, 0775, true);
    }
    foreach (glob($d . '/*.json') ?: [] as $f) {
        if (filemtime($f) < time() - 86400) {
            @unlink($f);
        }
    }
    return $d;
}

function impor_simpan_sementara(array $isi): string
{
    $token = bin2hex(random_bytes(16));
    file_put_contents(impor_folder() . "/$token.json", json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    return $token;
}

function impor_ambil_sementara(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }
    $f = impor_folder() . "/$token.json";
    $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($d) && (int) $d['oleh'] === pid() ? $d : null;
}

/* ---------------- penerjemah nilai ---------------- */

function cocok_prodi(string $teks, string $jenjang = ''): ?int
{
    $teks = trim($teks);
    if ($teks === '') {
        return null;
    }
    foreach (prodi_semua(false) as $p) {
        if ($teks === $p['kode']) {
            return (int) $p['id'];
        }
    }
    if (preg_match('/\b(D3|D4|S1|S2|S3)\b/i', $teks, $m)) {
        $jenjang = strtoupper($m[1]);
    } elseif (preg_match('/magister/i', $teks)) {
        $jenjang = 'S2';
    }
    $jenjang = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $jenjang));
    $bersih = static function (string $s): string {
        $s = mb_strtolower($s);
        $s = preg_replace('/\b(program studi|prodi|d3|d4|s1|s2|s3|diploma( tiga)?|sarjana|magister|strata \d)\b/u', ' ', $s);
        $s = str_replace(['k3', '&'], ['kesehatan dan keselamatan kerja', 'dan'], $s);
        return preg_replace('/[^a-z]/', '', $s);
    };
    $cari = $bersih($teks);
    $calon = [];
    foreach (prodi_semua(false) as $p) {
        if ($bersih($p['nama']) === $cari && $cari !== '') {
            $calon[] = $p;
        }
    }
    foreach ($calon as $p) {
        if ($p['jenjang'] === $jenjang) {
            return (int) $p['id'];
        }
    }
    if (!$jenjang && $calon) {
        foreach ($calon as $p) {
            if ($p['jenjang'] === 'S1') {
                return (int) $p['id'];
            }
        }
    }
    return $calon && !$jenjang ? (int) $calon[0]['id'] : null;
}

function terjemah_jk(string $s): string
{
    $s = mb_strtolower(trim($s));
    return preg_match('/^(l|lk|laki.*|pria|male|m)$/', $s) ? 'L' : (preg_match('/^(p|pr|perempuan|wanita|female|f)$/', $s) ? 'P' : '');
}

function terjemah_lunas(string $s): ?int
{
    $s = mb_strtolower(trim($s));
    if ($s === '') {
        return null;
    }
    if (preg_match('/belum|tidak|unpaid|pending|^0$/', $s)) {
        return 0;
    }
    return preg_match('/lunas|sudah|paid|^ya$|^1$|bayar/', $s) ? 1 : null;
}

function terjemah_status(string $s): ?string
{
    $s = mb_strtolower(trim($s));
    if ($s === '') {
        return null;
    }
    return match (true) {
        (bool) preg_match('/daftar ulang|registrasi ulang|her.?registrasi|sudah registrasi/', $s) => 'daftar_ulang',
        (bool) preg_match('/tidak (lulus|diterima)|gagal|ditolak/', $s) => 'tidak_lulus',
        str_contains($s, 'cadangan') || str_contains($s, 'waiting') => 'cadangan',
        (bool) preg_match('/lulus|diterima/', $s) => 'lulus',
        (bool) preg_match('/mundur|batal/', $s) => 'mundur',
        (bool) preg_match('/tes|seleksi|ujian/', $s) => 'tes',
        (bool) preg_match('/verifikasi|lengkap|valid/', $s) => 'verifikasi',
        (bool) preg_match('/daftar|baru|aktif/', $s) => 'daftar',
        default => null,
    };
}

function terjemah_buta_warna(string $s): string
{
    $s = mb_strtolower(trim($s));
    return $s === '' ? '' : (str_contains($s, 'parsial') || str_contains($s, 'sebagian') ? 'parsial'
        : (preg_match('/^(tidak|tdk|normal|negatif|-|0|no)\b/', $s) ? 'tidak' : (preg_match('/total|^(ya|positif|1|yes)\b/', $s) ? 'total' : '')));
}

function terjemah_kesehatan(string $s): string
{
    $s = mb_strtolower(trim($s));
    return $s === '' ? '' : (preg_match('/tidak (memenuhi|layak|lulus)|^tidak$|tms/', $s) ? 'tidak_memenuhi'
        : (str_contains($s, 'catatan') ? 'catatan' : (preg_match('/memenuhi|layak|lulus|sehat|baik|^ya$|ms$/', $s) ? 'memenuhi' : '')));
}

function terjemah_rekomendasi(string $s): string
{
    $s = mb_strtolower(trim($s));
    return $s === '' ? '' : (str_contains($s, 'tidak') ? 'tidak_disarankan' : (str_contains($s, 'sangat') ? 'sangat_disarankan'
        : (str_contains($s, 'pertimbang') ? 'dipertimbangkan' : (preg_match('/saran|rekomen|ya/', $s) ? 'disarankan' : ''))));
}

/** Hubungkan peminat dengan pendaftar yang nomor HP / email-nya sama (peminat → Mendaftar). */
function cocokkan_peminat(int $pendaftarId, string $hp, string $email): int
{
    if ($hp === '' && $email === '') {
        return 0;
    }
    $syarat = [];
    $p = [];
    if ($hp !== '') {
        $syarat[] = 'hp = ?';
        $p[] = $hp;
    }
    if ($email !== '') {
        $syarat[] = 'email = ?';
        $p[] = $email;
    }
    $ids = array_column(rows('SELECT id FROM pmb_peminat WHERE pendaftar_id IS NULL AND (' . implode(' OR ', $syarat) . ')', $p), 'id');
    if ($ids) {
        q("UPDATE pmb_peminat SET pendaftar_id = ?, status = 'mendaftar', tindak_lanjut = NULL WHERE id IN (" . in_placeholder($ids) . ')', array_merge([$pendaftarId], $ids));
        q('UPDATE pmb_pendaftar SET peminat_id = ? WHERE id = ? AND peminat_id IS NULL', [$ids[0], $pendaftarId]);
    }
    return count($ids);
}

/* ---------------- memproses baris ---------------- */

/** @return array{0:string,1:string} [baru|perbarui|lewati, pesan] */
function impor_baris(string $jenis, array $d, array $asli, array &$ktx): array
{
    $periode = (int) $ktx['periode'];
    $isi = static fn (string $k): string => trim((string) ($d[$k] ?? ''));
    $potong = static fn (string $k, int $n): string => mb_substr($isi($k), 0, $n);
    $hanyaTerisi = static fn (array $x): array => array_filter($x, static fn ($v) => $v !== null && $v !== '');

    if ($jenis === 'pendaftar') {
        $no = $potong('no_daftar', 40);
        $nama = $potong('nama', 150);
        if ($no === '' || $nama === '') {
            return ['lewati', 'No. pendaftaran atau nama kosong'];
        }
        $hp = norm_hp($isi('hp'));
        $email = mb_strtolower($potong('email', 150));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        $prodi = cocok_prodi($isi('prodi'), $isi('jenjang'));
        $jenjang = $isi('jenjang') !== '' ? strtoupper($potong('jenjang', 10)) : (string) (prodi_peta()[$prodi]['jenjang'] ?? '');
        $nik = preg_replace('/\D/', '', preg_match('/E\+/i', $isi('nik')) ? sprintf('%.0f', (float) $isi('nik')) : $isi('nik'));
        $status = terjemah_status($isi('status'));
        if ($isi('nim') !== '' && $status === null) {
            $status = 'daftar_ulang';
        }
        $baru = [
            'nama' => $nama, 'nik' => mb_substr($nik, 0, 20), 'jk' => terjemah_jk($isi('jk')), 'tempat_lahir' => $potong('tempat_lahir', 80),
            'tgl_lahir' => baca_tanggal($isi('tgl_lahir')), 'hp' => $hp, 'email' => $email, 'alamat' => $potong('alamat', 300), 'kota' => $potong('kota', 80),
            'asal_sekolah' => $potong('asal_sekolah', 190), 'jurusan_asal' => $potong('jurusan_asal', 100),
            'tahun_lulus' => preg_match('/(19|20)\d{2}/', $isi('tahun_lulus'), $m) ? (int) $m[0] : null,
            'jalur' => $potong('jalur', 100), 'gelombang' => $potong('gelombang', 60), 'sistem_kuliah' => $potong('sistem_kuliah', 60), 'jenjang' => $jenjang,
            'prodi_id' => $prodi, 'prodi2_id' => cocok_prodi($isi('prodi2'), $isi('jenjang')), 'prodi_teks' => $potong('prodi', 150),
            'tgl_daftar' => baca_tanggal($isi('tgl_daftar')), 'nim' => $potong('nim', 20),
            'nominal' => $isi('nominal') !== '' ? (int) max(0, xlsx_angka($isi('nominal')) ?? 0) : null,
        ];
        $lunas = terjemah_lunas($isi('lunas'));
        if ($isi('prodi') !== '' && !$prodi) {
            $ktx['peringatan']['Prodi tidak dikenali: ' . $potong('prodi', 60)] = true;
        }
        $lama = row('SELECT id, status, diputuskan, hp, email FROM pmb_pendaftar WHERE periode_id = ? AND no_daftar = ?', [$periode, $no]);
        $json = json_encode($asli, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($lama) {
            $ubah = $hanyaTerisi($baru) + ['data_asli' => $json];
            if ($lunas !== null) {
                $ubah['lunas'] = $lunas;
            }
            // keputusan resmi yang dibuat di sistem tidak ditimpa data impor (kecuali daftar ulang / mundur)
            if ($status !== null && (!$lama['diputuskan'] || in_array($status, ['daftar_ulang', 'mundur'], true))) {
                $maju = ['daftar' => 1, 'verifikasi' => 2, 'tes' => 3, 'cadangan' => 4, 'tidak_lulus' => 4, 'lulus' => 4, 'daftar_ulang' => 5, 'mundur' => 6];
                if ($maju[$status] >= $maju[$lama['status']]) {
                    $ubah['status'] = $status;
                }
            }
            update('pmb_pendaftar', $ubah, 'id = ?', [$lama['id']]);
            cocokkan_peminat((int) $lama['id'], $hp ?: $lama['hp'], $email ?: $lama['email']);
            return ['perbarui', ''];
        }
        $id = insert('pmb_pendaftar', ['periode_id' => $periode, 'no_daftar' => $no, 'status' => $status ?? 'daftar', 'lunas' => $lunas ?? 0,
            'impor_id' => $ktx['impor_id'], 'data_asli' => $json] + $baru);
        $ktx['cocok'] += cocokkan_peminat($id, $hp, $email) ? 1 : 0;
        return ['baru', ''];
    }

    if ($jenis === 'peminat') {
        $nama = $potong('nama', 150);
        $hp = norm_hp($isi('hp'));
        $email = mb_strtolower($potong('email', 150));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        if ($nama === '' || ($hp === '' && $email === '')) {
            return ['lewati', 'Nama kosong, atau nomor HP/email tidak sah'];
        }
        $baru = ['asal' => $potong('asal', 190), 'jurusan_asal' => $potong('jurusan_asal', 100), 'kelas' => $potong('kelas', 30),
            'prodi_id' => cocok_prodi($isi('prodi')), 'tahun_masuk' => preg_match('/20\d{2}/', $isi('tahun_masuk'), $m) ? (int) $m[0] : null,
            'catatan' => $potong('catatan', 1000)];
        $lama = row('SELECT * FROM pmb_peminat WHERE (periode_id = ? OR periode_id IS NULL) AND ((? <> \'\' AND hp = ?) OR (? <> \'\' AND email = ?)) LIMIT 1',
            [$periode, $hp, $hp, $email, $email]);
        if ($lama) {
            $ubah = [];
            foreach (['hp' => $hp, 'email' => $email] + $baru as $k => $v) {
                if (($v !== null && $v !== '') && ($lama[$k] === null || $lama[$k] === '')) {
                    $ubah[$k] = $v;
                }
            }
            if ($ubah) {
                update('pmb_peminat', $ubah, 'id = ?', [$lama['id']]);
                return ['perbarui', ''];
            }
            return ['lewati', 'Sudah ada (HP/email sama)'];
        }
        $id = insert('pmb_peminat', ['periode_id' => $periode, 'nama' => $nama, 'hp' => $hp, 'email' => $email, 'sumber' => $ktx['sumber'] ?: 'impor',
            'impor_id' => $ktx['impor_id'], 'setuju' => $ktx['setuju']] + $baru);
        $pd = row('SELECT id FROM pmb_pendaftar WHERE periode_id = ? AND peminat_id IS NULL AND ((? <> \'\' AND hp = ?) OR (? <> \'\' AND email = ?)) LIMIT 1',
            [$periode, $hp, $hp, $email, $email]);
        if ($pd) {
            update('pmb_peminat', ['pendaftar_id' => $pd['id'], 'status' => 'mendaftar'], 'id = ?', [$id]);
            update('pmb_pendaftar', ['peminat_id' => $id], 'id = ?', [$pd['id']]);
            $ktx['cocok']++;
        }
        return ['baru', ''];
    }

    if ($jenis === 'mitra') {
        $nama = $potong('nama', 190);
        if ($nama === '') {
            return ['lewati', 'Nama kosong'];
        }
        $j = mb_strtolower($isi('jenis'));
        $j = str_contains($j, 'pemerintah') || str_contains($j, 'dinas') ? 'pemerintah' : (preg_match('/industri|perusahaan|swasta|pt\b/', $j) ? 'industri' : ($j === '' ? $ktx['jenis_mitra'] : 'sekolah'));
        $data = ['kategori' => $potong('kategori', 40), 'sebutan' => $potong('sebutan', 120), 'nama_pimpinan' => $potong('nama_pimpinan', 150),
            'alamat' => $potong('alamat', 300), 'kecamatan' => $potong('kecamatan', 80), 'kota' => $potong('kota', 80), 'kontak_nama' => $potong('kontak_nama', 120),
            'kontak_hp' => norm_hp($isi('kontak_hp')), 'kontak_email' => $potong('kontak_email', 150), 'catatan' => $potong('catatan', 500)];
        $lama = row('SELECT id FROM pmb_mitra WHERE jenis = ? AND nama = ? AND (kota = ? OR kota = \'\' OR ? = \'\')', [$j, $nama, $data['kota'], $data['kota']]);
        if ($lama) {
            $ubah = $hanyaTerisi($data);
            if ($ubah) {
                update('pmb_mitra', $ubah, 'id = ?', [$lama['id']]);
            }
            return ['perbarui', ''];
        }
        insert('pmb_mitra', ['jenis' => $j, 'nama' => $nama, 'dibuat_oleh' => pid()] + $data);
        return ['baru', ''];
    }

    // nilai, wawancara, kesehatan, keputusan: pendaftar dicari menurut nomor pendaftaran
    $no = $isi('no_daftar');
    $p = $no !== '' ? row('SELECT id, nama, status, prodi_id FROM pmb_pendaftar WHERE periode_id = ? AND no_daftar = ?', [$periode, $no]) : null;
    if (!$p) {
        return ['lewati', 'No. pendaftaran ' . ($no ?: '(kosong)') . ' tidak ditemukan pada periode ini'];
    }
    $id = (int) $p['id'];
    if ($jenis === 'nilai' || $jenis === 'wawancara') {
        $ada = false;
        foreach (komponen_aktif($jenis === 'nilai' ? 'tulis' : 'wawancara') as $k) {
            $v = $isi('k' . $k['id']);
            if ($v === '') {
                continue;
            }
            $n = (float) str_replace(',', '.', $v);
            if (!is_numeric(str_replace(',', '.', $v)) || $n < 0 || $n > 100) {
                return ['lewati', "Nilai {$k['nama']} tidak sah: $v (0–100)"];
            }
            simpan_nilai($id, (int) $k['id'], $n);
            $ada = true;
        }
        if ($jenis === 'wawancara') {
            $w = $hanyaTerisi(['pewawancara' => $potong('pewawancara', 150), 'rekomendasi' => terjemah_rekomendasi($isi('rekomendasi')),
                'catatan' => $potong('catatan', 1000), 'tanggal' => baca_tanggal($isi('tanggal'))]);
            if ($w || $ada) {
                simpan_baris_tes('pmb_wawancara', $id, $w);
                $ada = true;
            }
        }
        if (!$ada) {
            return ['lewati', 'Tidak ada nilai pada baris ini'];
        }
        tandai_proses_tes($id);
        return ['perbarui', ''];
    }
    if ($jenis === 'kesehatan') {
        $angka = static fn (string $v): ?float => is_numeric(str_replace(',', '.', $v)) ? (float) str_replace(',', '.', $v) : null;
        $d2 = $hanyaTerisi(['tinggi' => $angka($isi('tinggi')), 'berat' => $angka($isi('berat')), 'tensi' => $potong('tensi', 15),
            'buta_warna' => terjemah_buta_warna($isi('buta_warna')), 'penglihatan' => $potong('penglihatan', 100), 'riwayat' => $potong('riwayat', 500),
            'hasil' => terjemah_kesehatan($isi('hasil')), 'catatan' => $potong('catatan', 500), 'pemeriksa' => $potong('pemeriksa', 150), 'tanggal' => baca_tanggal($isi('tanggal'))]);
        if (!$d2) {
            return ['lewati', 'Baris tidak berisi hasil pemeriksaan'];
        }
        simpan_baris_tes('pmb_kesehatan', $id, $d2);
        tandai_proses_tes($id);
        return ['perbarui', ''];
    }
    if ($jenis === 'keputusan') {
        $st = terjemah_status($isi('status'));
        if (!in_array($st, ['lulus', 'cadangan', 'tidak_lulus'], true)) {
            return ['lewati', 'Keputusan tidak dikenali: ' . $isi('status')];
        }
        $pl = $st === 'tidak_lulus' ? null : (cocok_prodi($isi('prodi')) ?: ($p['prodi_id'] ?: null));
        putuskan($id, $st, $pl ? (int) $pl : null, $potong('catatan', 500));
        return ['perbarui', ''];
    }
    return ['lewati', 'Jenis impor tidak dikenal'];
}

/* ---------------- ekspor ---------------- */

/** Lembar Excel berjudul dengan kepala tabel; angka ditulis sebagai angka, teks sebagai teks. */
function ekspor_lembar(string $nama, string $judul, array $kepala, array $baris, array $lebar = [], string $sub = ''): array
{
    $n = max(1, count($kepala));
    $akhir = xlsx_kolom($n);
    $isi = [
        [0 => ['v' => $judul, 's' => XLSX_GAYA_JUDUL]],
        [0 => ['v' => $sub !== '' ? $sub : 'Diekspor ' . tgl_indo(date('Y-m-d')) . ' ' . date('H:i') . ' · ' . PMB_PANITIA . ' UIS', 's' => XLSX_GAYA_SUBJUDUL]],
        [],
        array_map(static fn ($k) => ['v' => $k, 's' => XLSX_GAYA_KEPALA], array_values($kepala)),
    ];
    foreach ($baris as $b) {
        $isi[] = array_map(static fn ($v) => is_array($v) ? $v : ['v' => $v, 's' => XLSX_GAYA_TEKS], array_values($b));
    }
    $l = [];
    foreach (array_values($kepala) as $i => $k) {
        $l[xlsx_kolom($i + 1)] = $lebar[$i] ?? max(11, min(38, mb_strlen($k) + 6));
    }
    return ['nama' => $nama, 'baris' => $isi, 'lebar' => $l, 'gabung' => $n > 1 ? ['A1:' . $akhir . '1', 'A2:' . $akhir . '2'] : [], 'bekukan' => 4, 'lanskap' => $n > 6,
        'grid' => [3, 3 + count($baris), $n]];
}

/** Syarat SQL daftar pendaftar (dipakai halaman, ekspor, dan siaran). Alias tabel: p. */
function saring_pendaftar(array $f, int $periodeId): array
{
    $s = ['p.periode_id = ?'];
    $v = [$periodeId];
    if (($f['cari'] ?? '') !== '') {
        $c = '%' . $f['cari'] . '%';
        $hp = norm_hp($f['cari']);
        $s[] = '(p.nama LIKE ? OR p.no_daftar LIKE ? OR p.email LIKE ? OR p.asal_sekolah LIKE ? OR p.hp LIKE ?)';
        array_push($v, $c, $c, $c, $c, $hp !== '' ? "%$hp%" : $c);
    }
    foreach (['status' => 'p.status', 'jalur' => 'p.jalur', 'gelombang' => 'p.gelombang', 'asal_sekolah' => 'p.asal_sekolah'] as $k => $kolom) {
        if (($f[$k] ?? '') !== '') {
            $s[] = "$kolom = ?";
            $v[] = $f[$k];
        }
    }
    if (!empty($f['prodi'])) {
        $s[] = '(p.prodi_id = ? OR p.prodi_lulus_id = ?)';
        array_push($v, (int) $f['prodi'], (int) $f['prodi']);
    }
    if (($f['lunas'] ?? '') !== '') {
        $s[] = 'p.lunas = ?';
        $v[] = (int) $f['lunas'];
    }
    if (!empty($f['ids'])) {
        $s[] = 'p.id IN (' . in_placeholder($f['ids']) . ')';
        $v = array_merge($v, array_map('intval', $f['ids']));
    }
    return [implode(' AND ', $s), $v];
}

/** Syarat SQL daftar peminat. Alias tabel: m. */
function saring_peminat(array $f, int $periodeId): array
{
    $s = ['(m.periode_id = ? OR m.periode_id IS NULL)'];
    $v = [$periodeId];
    if (($f['cari'] ?? '') !== '') {
        $c = '%' . $f['cari'] . '%';
        $hp = norm_hp($f['cari']);
        $s[] = '(m.nama LIKE ? OR m.email LIKE ? OR m.asal LIKE ? OR m.hp LIKE ?)';
        array_push($v, $c, $c, $c, $hp !== '' ? "%$hp%" : $c);
    }
    if (($f['status'] ?? '') === 'terbuka') {
        $s[] = "m.status IN ('baru','dihubungi','tertarik','ragu')";
    } elseif (($f['status'] ?? '') !== '') {
        $s[] = 'm.status = ?';
        $v[] = $f['status'];
    }
    foreach (['suhu' => 'm.suhu', 'sumber' => 'm.sumber'] as $k => $kolom) {
        if (($f[$k] ?? '') !== '') {
            $s[] = "$kolom = ?";
            $v[] = $f[$k];
        }
    }
    foreach (['prodi' => 'm.prodi_id', 'mitra' => 'm.mitra_id', 'tautan' => 'm.tautan_id'] as $k => $kolom) {
        if (!empty($f[$k])) {
            $s[] = "$kolom = ?";
            $v[] = (int) $f[$k];
        }
    }
    if (($f['petugas'] ?? '') === 'kosong') {
        $s[] = 'm.petugas_id IS NULL';
    } elseif (!empty($f['petugas'])) {
        $s[] = 'm.petugas_id = ?';
        $v[] = (int) $f['petugas'];
    }
    if (!empty($f['ids'])) {
        $s[] = 'm.id IN (' . in_placeholder($f['ids']) . ')';
        $v = array_merge($v, array_map('intval', $f['ids']));
    }
    return [implode(' AND ', $s), $v];
}

/** Templat impor: baris kepala persis seperti yang dikenali sistem, ditambah contoh. */
function impor_templat(string $jenis, array $isian = []): array
{
    $s = impor_skema($jenis);
    $kepala = array_values(array_map(static fn ($k) => $k['label'], $s['kolom']));
    $contoh = $isian ?: (isset($s['contoh']) ? [$s['contoh']] : []);
    $lembar = ekspor_lembar('Data', 'Templat Impor ' . $s['judul'], $kepala, $contoh, array_fill(0, count($kepala), 20),
        'Isi mulai baris 5. Hapus baris contoh sebelum diimpor. Kolom boleh dikosongkan bila tidak ada.');
    return [$lembar];
}

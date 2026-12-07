<?php
/** Fungsi bantu & kamus nilai modul PMB. */

const JENIS_MITRA = [
    'sekolah'    => ['label' => 'Sekolah',    'warna' => 'biru',  'sebutan' => 'Kepala Sekolah'],
    'pemerintah' => ['label' => 'Pemerintah', 'warna' => 'hijau', 'sebutan' => 'Kepala Dinas'],
    'industri'   => ['label' => 'Industri',   'warna' => 'emas',  'sebutan' => 'Pimpinan Perusahaan'],
];

const STATUS_SURAT = [
    'dibuat'     => ['label' => 'Dibuat',      'warna' => 'abu'],
    'dikirim'    => ['label' => 'Dikirim',     'warna' => 'biru'],
    'disetujui'  => ['label' => 'Disetujui',   'warna' => 'ungu'],
    'terlaksana' => ['label' => 'Terlaksana',  'warna' => 'hijau'],
    'ditolak'    => ['label' => 'Ditolak',     'warna' => 'merah'],
    'batal'      => ['label' => 'Dibatalkan',  'warna' => 'merah'],
];

const STATUS_PEMINAT = [
    'baru'           => ['label' => 'Baru',            'warna' => 'biru'],
    'dihubungi'      => ['label' => 'Sudah dihubungi', 'warna' => 'ungu'],
    'tertarik'       => ['label' => 'Tertarik',        'warna' => 'emas'],
    'ragu'           => ['label' => 'Masih ragu',      'warna' => 'abu'],
    'mendaftar'      => ['label' => 'Mendaftar',       'warna' => 'hijau'],
    'tidak_berminat' => ['label' => 'Tidak berminat',  'warna' => 'merah'],
    'tidak_valid'    => ['label' => 'Kontak tidak valid', 'warna' => 'merah'],
];
/** Status yang masih perlu ditindaklanjuti. */
const STATUS_PEMINAT_TERBUKA = ['baru', 'dihubungi', 'tertarik', 'ragu'];

const SUHU_PEMINAT = [
    'panas'  => ['label' => 'Panas',  'warna' => 'merah'],
    'hangat' => ['label' => 'Hangat', 'warna' => 'emas'],
    'dingin' => ['label' => 'Dingin', 'warna' => 'biru'],
];

const SUMBER_PEMINAT = [
    'tautan' => 'Link biodata sekolah/instansi', 'website' => 'Website PMB', 'impor' => 'Impor Excel',
    'pameran' => 'Pameran / expo', 'media_sosial' => 'Media sosial', 'rekomendasi' => 'Rekomendasi alumni/teman',
    'walk_in' => 'Datang langsung', 'manual' => 'Input manual', 'lainnya' => 'Lainnya',
];

const STATUS_PENDAFTAR = [
    'daftar'       => ['label' => 'Mendaftar',     'warna' => 'biru'],
    'verifikasi'   => ['label' => 'Berkas lengkap', 'warna' => 'ungu'],
    'tes'          => ['label' => 'Proses seleksi', 'warna' => 'emas'],
    'lulus'        => ['label' => 'Lulus',         'warna' => 'hijau'],
    'cadangan'     => ['label' => 'Cadangan',      'warna' => 'emas'],
    'tidak_lulus'  => ['label' => 'Tidak lulus',   'warna' => 'merah'],
    'daftar_ulang' => ['label' => 'Daftar ulang',  'warna' => 'hijau'],
    'mundur'       => ['label' => 'Mengundurkan diri', 'warna' => 'abu'],
];

const HASIL_KESEHATAN = [
    ''               => ['label' => 'Belum diperiksa',     'warna' => 'abu'],
    'memenuhi'       => ['label' => 'Memenuhi syarat',     'warna' => 'hijau'],
    'catatan'        => ['label' => 'Memenuhi, dengan catatan', 'warna' => 'emas'],
    'tidak_memenuhi' => ['label' => 'Tidak memenuhi',      'warna' => 'merah'],
];

const BUTA_WARNA = ['' => '-', 'tidak' => 'Tidak buta warna', 'parsial' => 'Buta warna parsial', 'total' => 'Buta warna total'];

const REKOMENDASI_WAWANCARA = [
    ''                  => '-',
    'sangat_disarankan' => 'Sangat disarankan',
    'disarankan'        => 'Disarankan',
    'dipertimbangkan'   => 'Dipertimbangkan',
    'tidak_disarankan'  => 'Tidak disarankan',
];

const JENIS_TES = ['tulis' => 'Tes Tulis', 'wawancara' => 'Wawancara', 'kesehatan' => 'Tes Kesehatan'];

function pmb_url(string $h = 'beranda', array $p = []): string
{
    $p = array_filter(['h' => $h === 'beranda' ? null : $h] + $p, static fn ($v) => $v !== null && $v !== '');
    return base_url('modul/pmb/index.php' . ($p ? '?' . http_build_query($p) : ''));
}

function pmb_aset(string $jalur): string
{
    $berkas = PMB_ROOT . '/assets/' . $jalur;
    return base_url('modul/pmb/assets/' . $jalur) . (is_file($berkas) ? '?v=' . filemtime($berkas) : '');
}

function ke(string $h = 'beranda', array $p = [], string $jangkar = ''): void
{
    redirect(pmb_url($h, $p) . ($jangkar !== '' ? '#' . $jangkar : ''));
}

/** Syarat SQL peminat yang harus dihubungi hari ini: tanggalnya tiba, atau masih baru dan belum dijadwalkan. */
function sql_peminat_jatuh(string $alias = ''): string
{
    $a = $alias !== '' ? $alias . '.' : '';
    return "({$a}tindak_lanjut <= CURDATE() OR ({$a}status = 'baru' AND {$a}tindak_lanjut IS NULL))";
}

/** Alamat halaman asal formulir (hanya bila masih di modul PMB), selain itu alamat cadangan. */
function pmb_asal(string $cadangan): string
{
    $r = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    if (isset($r['path']) && $r['path'] === parse_url(base_url('modul/pmb/index.php'), PHP_URL_PATH)) {
        return $r['path'] . (isset($r['query']) ? '?' . $r['query'] : '');
    }
    return $cadangan;
}

/** Alamat lengkap untuk link publik (dipakai di HP siswa). Bisa diganti di Pengaturan. */
function pmb_url_publik(string $h, array $p = []): string
{
    $dasar = rtrim(pengaturan('alamat_publik'), '/');
    if ($dasar !== '') {
        return $dasar . '/modul/pmb/index.php?' . http_build_query(['h' => $h] + $p);
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $host)) {
        $host = 'localhost';
    }
    return (pakai_https() ? 'https' : 'http') . '://' . $host . pmb_url($h, $p);
}

function pengaturan(string $kunci, string $bawaan = ''): string
{
    static $cache = null;
    if ($cache === null || $kunci === "\0segarkan") {
        $cache = array_column(rows('SELECT kunci, nilai FROM pmb_pengaturan'), 'nilai', 'kunci');
    }
    return (string) ($cache[$kunci] ?? $bawaan);
}

function simpan_pengaturan(string $kunci, string $nilai): void
{
    q('INSERT INTO pmb_pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)', [$kunci, $nilai]);
    pengaturan("\0segarkan");
}

/** Informasi umum panitia (bawaan dari pmb.uis.ac.id, dapat diubah di Pengaturan). */
function pmb_info(string $kunci): string
{
    $bawaan = [
        'kontak_pmb'  => '082170078887',
        'link_daftar' => 'https://pmb.uis.ac.id/formulir?step=1',
        'situs'       => 'https://pmb.uis.ac.id',
        'kota'        => 'Batam',
    ];
    return pengaturan($kunci, $bawaan[$kunci] ?? '');
}

function periode_semua(): array
{
    static $d = null;
    return $d ??= rows('SELECT * FROM pmb_periode ORDER BY tahun_akademik DESC, semester DESC');
}

function periode_aktif(): ?array
{
    foreach (periode_semua() as $p) {
        if ($p['aktif']) {
            return $p;
        }
    }
    return periode_semua()[0] ?? null;
}

/** Periode yang sedang dilihat pengguna (pilihan di kepala halaman). */
function periode_pilih(): array
{
    $id = (int) ($_SESSION['pmb_periode'] ?? 0);
    foreach (periode_semua() as $p) {
        if ((int) $p['id'] === $id) {
            return $p;
        }
    }
    return periode_aktif() ?? ['id' => 0, 'nama' => '-', 'tahun_akademik' => date('Y') . '/' . (date('Y') + 1)];
}

function pid_periode(): int
{
    return (int) periode_pilih()['id'];
}

function prodi_semua(bool $aktifSaja = true): array
{
    static $d = [];
    return $d[(int) $aktifSaja] ??= rows('SELECT * FROM pmb_prodi ' . ($aktifSaja ? 'WHERE aktif = 1 ' : '') . 'ORDER BY urut, nama');
}

function prodi_peta(): array
{
    return array_column(prodi_semua(false), null, 'id');
}

function prodi_nama($id, string $kosong = '-'): string
{
    return (string) (prodi_peta()[(int) $id]['nama'] ?? $kosong);
}

function opsi_prodi($pilih = 0, string $kosong = '— Pilih program studi —'): string
{
    $s = '<option value="">' . e($kosong) . '</option>';
    $kini = null;
    foreach (prodi_semua() as $p) {
        if ($p['fakultas'] !== $kini) {
            $s .= ($kini !== null ? '</optgroup>' : '') . '<optgroup label="' . e($p['fakultas'] ?: 'Lainnya') . '">';
            $kini = $p['fakultas'];
        }
        $s .= '<option value="' . (int) $p['id'] . '"' . ((int) $pilih === (int) $p['id'] ? ' selected' : '') . '>' . e($p['nama']) . '</option>';
    }
    return $s . ($kini !== null ? '</optgroup>' : '');
}

/** <option> dari [nilai => label] atau [nilai => ['label'=>..]]. */
function opsi(array $daftar, $pilih = '', ?string $kosong = null): string
{
    $s = $kosong !== null ? '<option value="">' . e($kosong) . '</option>' : '';
    foreach ($daftar as $k => $v) {
        $s .= '<option value="' . e($k) . '"' . ((string) $pilih === (string) $k ? ' selected' : '') . '>' . e(is_array($v) ? $v['label'] : $v) . '</option>';
    }
    return $s;
}

function lencana(string $label, string $warna = 'abu'): string
{
    return '<span class="lc lc-' . e($warna) . '">' . e($label) . '</span>';
}

function lencana_dari(array $peta, ?string $kunci): string
{
    $d = $peta[(string) $kunci] ?? ['label' => (string) $kunci ?: '-', 'warna' => 'abu'];
    return lencana($d['label'], $d['warna']);
}

function tanggal_pendek(?string $t): string
{
    if (!$t || str_starts_with($t, '0000')) {
        return '-';
    }
    $u = strtotime($t);
    return date('j', $u) . ' ' . mb_substr(NAMA_BULAN[(int) date('n', $u)], 0, 3) . ' ' . date('Y', $u);
}

function tanggal_sah(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

/** Nomor HP Indonesia menjadi format internasional 62xxxxxxxx, atau '' bila tidak sah. */
function norm_hp($s): string
{
    $s = trim((string) $s);
    if (preg_match('/^\d+(\.\d+)?E\+?\d+$/i', $s)) {
        $s = sprintf('%.0f', (float) $s);
    }
    $s = preg_replace('/\.0$/', '', $s);
    // ambil nomor pertama bila diisi lebih dari satu (mis. "0812.. / 0813..")
    $s = preg_split('~[/;,]|\batau\b~', $s)[0] ?? '';
    $d = preg_replace('/\D+/', '', $s);
    if ($d === '') {
        return '';
    }
    if (str_starts_with($d, '620')) {
        $d = '62' . substr($d, 3);
    } elseif (str_starts_with($d, '0')) {
        $d = '62' . substr($d, 1);
    } elseif (str_starts_with($d, '8')) {
        $d = '62' . $d;
    }
    return preg_match('/^62\d{8,13}$/', $d) ? $d : '';
}

function tampil_hp(string $hp): string
{
    return str_starts_with($hp, '62') ? '0' . substr($hp, 2) : $hp;
}

function wa_tautan(string $hp, string $pesan = ''): string
{
    return 'https://wa.me/' . preg_replace('/\D/', '', $hp) . ($pesan !== '' ? '?text=' . rawurlencode($pesan) : '');
}

/** Tanggal dari berbagai format Excel/teks menjadi Y-m-d, atau null. */
function baca_tanggal($s): ?string
{
    $s = trim((string) $s);
    if ($s === '' || $s === '-') {
        return null;
    }
    if (preg_match('/^\d{5}(\.\d+)?$/', $s)) { // nomor seri Excel
        $n = (int) $s;
        return $n > 10000 && $n < 80000 ? gmdate('Y-m-d', ($n - 25569) * 86400) : null;
    }
    if (preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})~', $s, $m)) {
        [$y, $b, $h] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('~^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})~', $s, $m)) {
        [$h, $b, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('~^(\d{1,2})[\s-]+([A-Za-z]+)[\s-]+(\d{4})~', $s, $m)) {
        $nama = mb_strtolower(mb_substr($m[2], 0, 3));
        $peta = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'aug' => 8,
            'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];
        if (!isset($peta[$nama])) {
            return null;
        }
        [$h, $b, $y] = [(int) $m[1], $peta[$nama], (int) $m[3]];
    } else {
        return null;
    }
    return checkdate($b, $h, $y) && $y > 1900 && $y < 2200 ? sprintf('%04d-%02d-%02d', $y, $b, $h) : null;
}

function avatar(string $nama, string $kelas = ''): string
{
    $warna = ['#1f5fbf', '#2e7d5b', '#8a5a00', '#6d4bb5', '#0f6a6a', '#8a4a32', '#44546a'];
    return '<span class="avatar ' . e($kelas) . '" style="background:' . $warna[abs(crc32($nama)) % count($warna)] . '">' . e(inisial($nama)) . '</span>';
}

function sel_kosong(string $judul, string $ket = '', string $aksi = ''): string
{
    return '<div class="kosong">' . pmb_ikon('kosong', 40) . '<b>' . e($judul) . '</b>' . ($ket !== '' ? '<p>' . e($ket) . '</p>' : '') . $aksi . '</div>';
}

function meter(float $persen, string $warna = 'biru'): string
{
    return '<div class="meter meter-' . e($warna) . '"><span style="width:' . round(max(0, min(100, $persen)), 1) . '%"></span></div>';
}

function persen($bagian, $total, int $desimal = 1): string
{
    return $total ? number_format($bagian / $total * 100, $desimal, ',', '.') . '%' : '-';
}

function nilai_teks($n): string
{
    return $n === null || $n === '' ? '-' : rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
}

/** Paginasi: [offset, per, halaman, jumlahHalaman]. */
function pmb_paginasi(int $total, int $per = 50): array
{
    $jh = max(1, (int) ceil($total / $per));
    $h = min(max(1, (int) get('hal', '1')), $jh);
    return [($h - 1) * $per, $per, $h, $jh];
}

function nav_halaman(int $hal, int $jh, int $total): string
{
    if ($jh <= 1) {
        return '<div class="pmb-kaki-tabel no-cetak"><span>' . angka($total) . ' data</span></div>';
    }
    $q = $_GET;
    $taut = static function (int $h) use ($q): string {
        $q['hal'] = $h;
        return '?' . http_build_query($q);
    };
    $s = '<div class="pmb-kaki-tabel no-cetak"><span>' . angka($total) . ' data · halaman ' . $hal . ' dari ' . $jh . '</span><span class="pmb-halaman">';
    $s .= $hal > 1 ? '<a class="btn btn-garis btn-kecil" href="' . e($taut($hal - 1)) . '">‹ Sebelumnya</a>' : '';
    $s .= $hal < $jh ? '<a class="btn btn-garis btn-kecil" href="' . e($taut($hal + 1)) . '">Berikutnya ›</a>' : '';
    return $s . '</span></div>';
}

/** Daftar petugas PMB (untuk penugasan follow-up dsb.). */
function petugas_daftar(string $seksi = ''): array
{
    $syarat = $seksi !== '' && preg_match('/^(promosi|pendaftaran|followup|tes)$/', $seksi) ? " AND (t.$seksi = 1 OR t.admin = 1)" : '';
    return rows("SELECT p.id, p.nama FROM pmb_petugas t JOIN core_pengguna p ON p.id = t.pengguna_id AND p.aktif = 1
                  WHERE t.aktif = 1 $syarat ORDER BY p.nama");
}

function nama_pengguna(?int $id): string
{
    static $c = [];
    if (!$id) {
        return '-';
    }
    return $c[$id] ??= (string) val('SELECT nama FROM core_pengguna WHERE id = ?', [$id], '-');
}

function pmb_catat(string $aksi, string $objek = '', int $id = 0, string $ket = ''): void
{
    catat($aksi, $objek, $id, $ket, 'pmb');
}

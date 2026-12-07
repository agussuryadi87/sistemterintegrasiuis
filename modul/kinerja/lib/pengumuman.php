<?php

const PENGUMUMAN_PERAN = ['admin', 'rektor', 'warek1', 'warek2', 'warek3', 'kabiro', 'dekan', 'wadek1', 'wadek2', 'kaprodi', 'kabid'];

// Sasaran menurut peran (mengikuti menu Pengguna). Sasaran menurut unit induk: kunci "unit-{id}".
const PENGUMUMAN_SASARAN = [
    'semua'    => 'Semua pengguna',
    'pimpinan' => 'Semua pimpinan (Rektor s.d. Kabid)',
    'rektorat' => 'Rektor & Wakil Rektor',
    'kabiro'   => 'Kepala Biro',
    'dekan'    => 'Dekan & Wakil Dekan',
    'kaprodi'  => 'Ka. Prodi & Sekretaris Prodi',
    'kabid'    => 'Kepala Bidang',
    'staf'     => 'Staf',
    'cs'       => 'Petugas CS',
];

const PENGUMUMAN_KELOMPOK_PERAN = [
    'rektorat' => ['rektor', 'warek1', 'warek2', 'warek3'],
    'kabiro'   => ['kabiro'],
    'dekan'    => ['dekan', 'wadek1', 'wadek2'],
    'kaprodi'  => ['kaprodi', 'sekprodi'],
    'kabid'    => ['kabid'],
    'staf'     => ['staf'],
    'cs'       => ['cs'],
];

/** Unit induk sebagai sasaran: ['unit-{id}' => nama unit]. */
function pengumuman_sasaran_unit(): array
{
    static $hasil = null;
    if ($hasil === null) {
        $hasil = [];
        foreach (rows('SELECT id, nama FROM kinerja_unit WHERE induk_id IS NULL AND aktif = 1 ORDER BY urut, nama') as $u) {
            $hasil['unit-' . $u['id']] = $u['nama'];
        }
    }
    return $hasil;
}

function pengumuman_sasaran_sah(string $kunci): bool
{
    return isset(PENGUMUMAN_SASARAN[$kunci]) || isset(pengumuman_sasaran_unit()[$kunci]);
}

function pengumuman_label(string $kunci): string
{
    return PENGUMUMAN_SASARAN[$kunci] ?? pengumuman_sasaran_unit()[$kunci] ?? 'Semua pengguna';
}

/** Isi <select> "Ditujukan kepada": menurut peran, lalu menurut unit induk. */
function pengumuman_opsi(string $terpilih = 'semua'): string
{
    $opsi = static function (array $daftar) use ($terpilih): string {
        $h = '';
        foreach ($daftar as $k => $label) {
            $h .= '<option value="' . e($k) . '"' . ($k === $terpilih ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        return $h;
    };
    return '<optgroup label="Menurut peran">' . $opsi(PENGUMUMAN_SASARAN) . '</optgroup>'
        . '<optgroup label="Menurut unit induk">' . $opsi(pengumuman_sasaran_unit()) . '</optgroup>';
}

function boleh_umumkan(): bool
{
    return in_array((string) (user()['peran_kode'] ?? ''), PENGUMUMAN_PERAN, true);
}

function pengumuman_semua(): array
{
    $d = umum_baca('pengumuman.json');
    $daftar = array_values(array_filter((array) ($d['daftar'] ?? []), 'is_array'));
    usort($daftar, static function (array $a, array $b): int {
        return [(int) !empty($b['penting']), (string) $b['waktu']] <=> [(int) !empty($a['penting']), (string) $a['waktu']];
    });
    return $daftar;
}

function pengumuman_untuk_saya(array $p): bool
{
    $kode = (string) (user()['peran_kode'] ?? '');
    if (!empty($p['sampai']) && $p['sampai'] < date('Y-m-d')) {
        return false;
    }
    $sasaran = (string) ($p['sasaran'] ?? 'semua');
    if ($sasaran === 'semua' || (int) ($p['oleh']['id'] ?? 0) === uid() || $kode === 'admin') {
        return true;
    }
    if (preg_match('/^unit-(\d+)$/', $sasaran, $m)) {
        $unit = unit_turunan((int) $m[1]);
        if (in_array((int) (user()['unit_id'] ?? 0), $unit, true) || $kode === 'rektor') {
            return true;
        }
        $rangkap = rows('SELECT unit_id FROM kinerja_unit_tambahan WHERE pengguna_id = ?', [uid()]);
        return (bool) array_intersect(array_map('intval', array_column($rangkap, 'unit_id')), $unit);
    }
    if ($sasaran === 'pimpinan') {
        return in_array($kode, PENGUMUMAN_PERAN, true);
    }
    if (in_array($kode, PENGUMUMAN_KELOMPOK_PERAN[$sasaran] ?? [], true)) {
        return true;
    }
    // pimpinan tetap melihat pengumuman yang ditujukan kepada staf dan petugas CS
    return in_array($sasaran, ['staf', 'cs'], true) && in_array($kode, PENGUMUMAN_PERAN, true);
}

function pengumuman_saya(): array
{
    return array_values(array_filter(pengumuman_semua(), 'pengumuman_untuk_saya'));
}

function pengumuman_dilihat(int $pid): string
{
    return (string) (umum_baca('pengumuman-dilihat.json')[(string) $pid] ?? '');
}

function pengumuman_tandai_dilihat(int $pid): void
{
    umum_ubah('pengumuman-dilihat.json', static function (array &$d) use ($pid): void {
        $d[(string) $pid] = date('Y-m-d H:i:s');
    });
}

function pengumuman_notifikasi(int $pid): array
{
    $batas = pengumuman_dilihat($pid);
    $hasil = [];
    $awal = date('Y-m-d H:i:s', strtotime('-30 days'));
    foreach (pengumuman_saya() as $p) {
        if (count($hasil) >= 5) {
            break;
        }
        if ((string) $p['waktu'] < $awal && empty($p['penting'])) {
            continue;
        }
        $hasil[] = [
            'id'     => 'pg-' . $p['id'],
            'judul'  => (!empty($p['penting']) ? 'PENTING · ' : '') . $p['judul'],
            'waktu'  => tanggal_pendek(substr($p['waktu'], 0, 10)) . ' · ' . substr($p['waktu'], 11, 5),
            'tempat' => 'dari ' . ($p['oleh']['nama'] ?? '-'),
            'baru'   => (int) ($p['oleh']['id'] ?? 0) !== $pid && (string) $p['waktu'] > $batas,
            'url'    => url('pengumuman') . '#pg-' . $p['id'],
            'jenis'  => 'pengumuman',
        ];
    }
    return $hasil;
}

function notifikasi_lonceng(int $pid): array
{
    $notif = ['baru' => 0, 'daftar' => []];
    try {
        $notif = rapat_notifikasi($pid);
    } catch (Throwable $e) {
    }
    $tambahan = [];
    try {
        $tambahan = pengumuman_notifikasi($pid);
    } catch (Throwable $e) {
    }
    try {
        $tambahan = array_merge(program_notifikasi($pid), $tambahan); // pekerjaan yang dibagikan paling atas
    } catch (Throwable $e) {
    }
    try {
        $tambahan = array_merge(program_pengingat_lonceng(), $tambahan); // pengingat jadwal di paling atas
    } catch (Throwable $e) {
    }
    if ($tambahan) {
        $notif['daftar'] = array_merge($tambahan, $notif['daftar']);
        $notif['baru'] += count(array_filter($tambahan, static function ($n) { return $n['baru']; }));
    }
    return $notif;
}

/** Penyimpanan JSON ringan untuk pengumuman & penanda dilihat (berkas di uploads/umum, dikunci saat menulis). */
function umum_baca(string $nama): array
{
    $berkas = APP_ROOT . '/uploads/umum/' . $nama;
    $isi = is_file($berkas) ? json_decode((string) @file_get_contents($berkas), true) : null;
    return is_array($isi) ? $isi : [];
}

function umum_ubah(string $nama, callable $ubah)
{
    $dir = APP_ROOT . '/uploads/umum';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return null;
    }
    $kunci = @fopen($dir . '/.kunci', 'c');
    if (!$kunci || !flock($kunci, LOCK_EX)) {
        return null;
    }
    $data = umum_baca($nama);
    $hasil = $ubah($data);
    $berkas = $dir . '/' . $nama;
    $sementara = $berkas . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = @file_put_contents($sementara, json_encode((object) $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
    if ($ok && !@rename($sementara, $berkas)) {
        @unlink($berkas);
        $ok = @rename($sementara, $berkas);
    }
    if (!$ok) {
        @unlink($sementara);
    }
    flock($kunci, LOCK_UN);
    fclose($kunci);
    return $ok ? $hasil : null;
}

/* Kompatibilitas: kartu kontrol CS kini ada di modul BAUK; di SIM Kinerja kegiatan CS memakai formulir standar. */
function cs_pengguna(): bool { return false; }
function cs_ruang_tugas(): array { return []; }
function cs_harian_semua(): array { return []; }
function cs_harian_simpan(int $id, ?array $d): void {}
function cs_ringkas_uraian(string $ruang, array $centang, string $catatan): string { return trim($ruang . ' ' . $catatan); }

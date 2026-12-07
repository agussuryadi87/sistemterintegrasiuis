<?php
/**
 * MODUL-KIT — mesin modul berbasis definisi untuk Sistem Terintegrasi UIS.
 *
 * Sebuah modul cukup berisi:
 *   modul/<kode>/index.php        →  require '../../core/kit/mesin.php'; kit_jalankan(__DIR__);
 *   modul/<kode>/definisi.php     →  entitas (tabel + field), dasbor, laporan, halaman khusus, menu, peran
 *   modul/<kode>/database/skema.sql
 * Mesin menyediakan: login SSO, hak akses per peran, CRUD (daftar/cari/saring/ekspor/anak), dasbor, laporan SQL,
 * tata letak bertema SIM Kinerja. Lihat docs/PANDUAN-MODUL-BARU.md.
 *
 * Rute:  ?h=beranda | e&k=<entitas>[&aksi=baru|ubah&id=] | l&k=<laporan> | p&k=<halaman> | keluar
 */

$kitRaiz = dirname(__DIR__, 2);
require_once $kitRaiz . '/config/database.php';
require_once $kitRaiz . '/config/app.php';
require_once $kitRaiz . '/core/db.php';
require_once $kitRaiz . '/core/helpers.php';
require_once $kitRaiz . '/core/auth.php';
require_once $kitRaiz . '/core/ikon.php';
require_once $kitRaiz . '/core/jembatan-modul.php';
require_once __DIR__ . '/entitas.php';
require_once __DIR__ . '/tampilan.php';
unset($kitRaiz);

/** Definisi & konteks modul yang sedang berjalan. */
function K(): array
{
    return $GLOBALS['KIT'];
}

function kit_url(array $p = []): string
{
    $p = array_filter($p, static fn ($v) => $v !== null && $v !== '');
    return base_url('modul/' . K()['kode'] . '/index.php') . ($p ? '?' . http_build_query($p) : '');
}

/** Peran pengguna di modul ini ('admin' bagi superadmin; 'pembaca' bila belum diatur). */
function kit_peran(): string
{
    if (superadmin()) {
        return 'admin';
    }
    $p = (string) (K()['akses']['peran_kode'] ?? '');
    return isset(K()['def']['peran'][$p]) ? $p : 'pembaca';
}

/** Daftar id core_unit dalam lingkup operator (null = semua unit). */
function kit_lingkup_unit(): ?array
{
    static $hasil = false;
    if ($hasil !== false) {
        return $hasil;
    }
    if (kit_peran() !== 'operator') {
        return $hasil = null;
    }
    $unit = (int) (pengguna()['unit_id'] ?? 0);
    if (!$unit) {
        return $hasil = [];
    }
    $induk = array_column(rows('SELECT id, induk_id FROM core_unit WHERE aktif = 1'), 'induk_id', 'id');
    $ids = [$unit];
    for ($i = 0; $i < count($ids); $i++) {
        foreach ($induk as $id => $ind) {
            if ((int) $ind === $ids[$i] && !in_array((int) $id, $ids, true)) {
                $ids[] = (int) $id;
            }
        }
    }
    return $hasil = $ids;
}

function kit_jalankan(string $dir): void
{
    $def = require $dir . '/definisi.php';
    $kode = (string) $def['kode'];
    define('UIS_MODUL', $kode);
    $GLOBALS['KIT'] = ['kode' => $kode, 'dir' => $dir, 'def' => $def, 'akses' => null];
    kirim_header_aman();

    // Sesi modul sendiri (cookie berbeda dari portal & modul lain)
    session_set_cookie_params(['lifetime' => 0, 'httponly' => true, 'samesite' => 'Lax', 'secure' => pakai_https()]);
    session_name('UIST_' . strtoupper($kode));
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
    $_GET = array_filter($_GET, 'is_string');

    uis_jembatan_sesi(
        static function (int $akunId): void {
            $_SESSION['pid'] = $akunId; // akun_modul_id = id core_pengguna untuk modul berbasis kit
        },
        static fn (): bool => isset($_SESSION['pid']),
        static function (): void {
            $_SESSION = [];
        }
    );
    if (!empty($_SESSION['uis_sesi']) && empty($_SESSION['sesi'])) {
        $_SESSION['sesi'] = (int) $_SESSION['uis_sesi'];
    }

    $h = get('h', 'beranda');
    if ($h === 'keluar' && adalah_post()) {
        csrf_cek();
        keluar();
        uis_portal_keluar();
    }
    if (!pengguna()) {
        uis_portal_masuk();
    }
    $akses = row("SELECT a.* FROM core_akses_modul a JOIN core_modul m ON m.id = a.modul_id
                   WHERE a.pengguna_id = ? AND m.kode = ? AND a.aktif = 1", [pid(), $kode]);
    if (!$akses && !superadmin()) {
        kit_halaman_galat(403, 'Akses ditolak', 'Anda belum memiliki akses ke modul ini. Hubungi administrator.');
    }
    $GLOBALS['KIT']['akses'] = $akses ?: [];

    $k = get('k');
    switch ($h) {
        case 'e':
            kit_rute_entitas($k);
            break;
        case 'l':
            kit_rute_laporan($k);
            break;
        case 'p':
            kit_rute_halaman($k);
            break;
        default:
            kit_dasbor();
    }
}

/** Halaman galat sederhana dalam tata letak modul. */
function kit_halaman_galat(int $kode, string $judul, string $pesan): void
{
    http_response_code($kode);
    kit_layout($judul, '<div class="kosong"><h2>' . e($judul) . '</h2><p>' . e($pesan) . '</p>'
        . '<a class="tombol" href="' . e(uis_portal_url('index.php')) . '">Kembali ke Daftar Modul</a></div>', 'galat');
    exit;
}

function kit_rute_halaman(string $k): void
{
    $hal = K()['def']['halaman'][$k] ?? null;
    $berkas = $hal ? K()['dir'] . '/' . $hal['file'] : '';
    if (!$hal || !is_file($berkas) || !kit_boleh_peran($hal['peran'] ?? null)) {
        kit_halaman_galat(404, 'Halaman tidak ditemukan', 'Halaman yang diminta tidak tersedia atau di luar hak akses Anda.');
    }
    ob_start();
    require $berkas;
    kit_layout($hal['judul'], (string) ob_get_clean(), 'p:' . $k);
}

/** Apakah peran saat ini termasuk daftar yang diizinkan (null = semua)? */
function kit_boleh_peran(?array $daftar): bool
{
    return $daftar === null || in_array(kit_peran(), $daftar, true);
}

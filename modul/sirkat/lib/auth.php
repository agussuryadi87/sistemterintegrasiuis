<?php

function proxy_tepercaya(): bool
{
    $r = $_SERVER['REMOTE_ADDR'] ?? '';
    return $r !== '' && filter_var($r, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

function dari_internet(): bool
{
    if (((int) ($_SERVER['SERVER_PORT'] ?? 80)) === PORT_INTERNET) {
        return true;
    }
    if (!proxy_tepercaya()) {
        return ($_SERVER['REMOTE_ADDR'] ?? '') !== '';
    }
    return !empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_X_FORWARDED_FOR']);
}

function pakai_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function ip_pengunjung(): string
{
    $langsung = $_SERVER['REMOTE_ADDR'] ?? '';
    $ip = proxy_tepercaya() ? ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $langsung) : $langsung;
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : $langsung;
}

const LAMA_INGAT = 604800;

function mulai_sesi(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $ingat = !empty($_COOKIE['UIST_SIRKAT_INGAT']);
    if ($ingat) {
        ini_set('session.gc_maxlifetime', (string) LAMA_INGAT);
    }

    session_set_cookie_params([
        'lifetime' => $ingat ? LAMA_INGAT : 0,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => pakai_https(),
    ]);
    session_name('UIST_SIRKAT');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_start();

    // Sistem Terintegrasi UIS: login hanya melalui portal (SSO)
    uis_jembatan_sesi(
        static function (int $akunId): void {
            $u = row('SELECT p.*, un.nama AS unit_nama FROM sirkat_pengguna p
                        LEFT JOIN sirkat_unit un ON un.id = p.unit_id
                       WHERE p.id = ? AND p.aktif = 1', [$akunId]);
            if (!$u) {
                return;
            }
            unset($u['password_hash']);
            $_SESSION['user'] = $u;
            q('UPDATE sirkat_pengguna SET login_terakhir = NOW() WHERE id = ?', [$akunId]);
            catat_log('login', 'pengguna', $akunId, 'Masuk melalui portal (SSO)');
        },
        static fn (): bool => isset($_SESSION['user']),
        static function (): void {
            $_SESSION = [];
        }
    );
}

function ingat_saya(bool $aktif): void
{
    $opsi = [
        'expires'  => $aktif ? time() + LAMA_INGAT : time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => pakai_https(),
    ];
    setcookie('UIST_SIRKAT_INGAT', $aktif ? '1' : '', $opsi);

    if ($aktif) {
        setcookie(session_name(), session_id(), $opsi);
    }
}

function user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function sudah_masuk(): bool
{
    return user() !== null;
}

function peran(): string
{
    return user()['role'] ?? '';
}

function unit_id(): ?int
{
    $u = user();
    return $u && $u['unit_id'] ? (int) $u['unit_id'] : null;
}

function can(string $aksi): bool
{
    $izin = [
        'admin'    => ['lihat_rkat', 'lihat_semua_unit', 'isi_rkat', 'ajukan', 'verifikasi',
                       'periksa_komite', 'kelola_pengguna'],
        'pimpinan' => ['lihat_rkat', 'lihat_semua_unit', 'verifikasi', 'periksa_komite'],
        'pejabat'  => ['lihat_rkat', 'isi_rkat', 'ajukan'],
        'unit'     => ['lihat_rkat', 'isi_rkat'],
    ];
    return in_array($aksi, $izin[peran()] ?? [], true);
}

function wajib_masuk(): void
{
    if (!sudah_masuk()) {
        $_SESSION['tujuan'] = $_SERVER['REQUEST_URI'] ?? base_url('index.php');
        uis_portal_masuk();
    }
}

function wajib_bisa(string $aksi): void
{
    wajib_masuk();
    if (!can($aksi)) {
        http_response_code(403);
        exit('<p style="font-family:Segoe UI,sans-serif;padding:40px">Anda tidak memiliki hak akses untuk halaman ini.</p>');
    }
}

const HALAMAN_PILIH_UNIT = ['rkat', 'ringkasan', 'rab', 'monev', 'periksa'];

function unit_ada(int $id): bool
{
    static $ingat = [];
    if ($id <= 0) {
        return false;
    }
    return $ingat[$id] ??= val('SELECT id FROM sirkat_unit WHERE id = ?', [$id]) !== null;
}

function unit_aktif(): ?int
{
    if (can('lihat_semua_unit')) {
        $dariAlamat = isset($_GET['unit'])
            && in_array($_GET['h'] ?? 'dashboard', HALAMAN_PILIH_UNIT, true);
        $minta = $dariAlamat ? (int) $_GET['unit'] : (int) ($_SESSION['unit_pilih'] ?? 0);

        if (unit_ada($minta)) {
            $_SESSION['unit_pilih'] = $minta;
            return $minta;
        }
        $sesi = (int) ($_SESSION['unit_pilih'] ?? 0);
        if (unit_ada($sesi)) {
            return $sesi;
        }
        unset($_SESSION['unit_pilih']);
        $milik = unit_id();
        return $milik !== null && unit_ada($milik) ? $milik : null;
    }

    $milik = unit_id();
    return $milik !== null && unit_ada($milik) ? $milik : null;
}

function jeda_percobaan(): ?int
{
    $gagal = (int) val(
        "SELECT COUNT(*) FROM sirkat_log_aktivitas
          WHERE aksi = 'login_gagal' AND ip = ?
            AND waktu > DATE_SUB(NOW(), INTERVAL ? MINUTE)",
        [ip_pengunjung(), JEDA_MASUK_MENIT], 0
    );
    if ($gagal < MAKS_GAGAL_MASUK) {
        return null;
    }
    $terakhir = val(
        "SELECT UNIX_TIMESTAMP(MAX(waktu)) FROM sirkat_log_aktivitas
          WHERE aksi = 'login_gagal' AND ip = ?",
        [ip_pengunjung()], 0
    );
    $sisa = (JEDA_MASUK_MENIT * 60) - (time() - (int) $terakhir);
    return $sisa > 0 ? $sisa : null;
}

function akun_terkunci(string $username): bool
{
    $gagal = (int) val(
        "SELECT COUNT(*) FROM sirkat_log_aktivitas
          WHERE aksi = 'login_gagal' AND keterangan = ?
            AND waktu > DATE_SUB(NOW(), INTERVAL ? MINUTE)",
        [mb_substr($username, 0, 60), JEDA_MASUK_MENIT], 0
    );
    return $gagal >= MAKS_GAGAL_MASUK * 2;
}

function login(string $username, string $password): string
{
    if (jeda_percobaan() !== null || akun_terkunci($username)) {
        return 'terhambat';
    }

    $u = row(
        'SELECT p.*, un.nama AS unit_nama
           FROM sirkat_pengguna p
           LEFT JOIN sirkat_unit un ON un.id = p.unit_id
          WHERE p.username = ? AND p.aktif = 1',
        [$username]
    );

    if (!$u) {
        static $palsu = null;
        $palsu ??= password_hash('sirkat-palsu', PASSWORD_DEFAULT);
        password_verify($password, $palsu);
    }

    if (!$u || !password_verify($password, $u['password_hash'])) {
        catat_log('login_gagal', 'pengguna', 0, mb_substr($username, 0, 60));
        return 'salah';
    }

    $jagaBawaan = !defined('TOLAK_SANDI_BAWAAN_DARI_INTERNET')
               || TOLAK_SANDI_BAWAAN_DARI_INTERNET === true;

    $masihBawaan = (int) ($u['sandi_bawaan'] ?? 0) === 1
                || $password === DEFAULT_PASSWORD;

    if ($jagaBawaan && $masihBawaan && dari_internet()) {
        catat_log('tolak_sandi_bawaan', 'pengguna', (int) $u['id'], $username);
        return 'sandi_bawaan';
    }

    if ((int) ($u['sandi_bawaan'] ?? 0) === 1 && $password !== DEFAULT_PASSWORD) {
        q('UPDATE sirkat_pengguna SET sandi_bawaan = 0 WHERE id = ?', [$u['id']]);
    }
    session_regenerate_id(true);
    unset($u['password_hash']);
    $_SESSION['user'] = $u;
    q('UPDATE sirkat_pengguna SET login_terakhir = NOW() WHERE id = ?', [$u['id']]);
    q("DELETE FROM sirkat_log_aktivitas WHERE aksi = 'login_gagal' AND (ip = ? OR keterangan = ?)",
      [ip_pengunjung(), mb_substr($username, 0, 60)]);
    catat_log('login', 'pengguna', (int) $u['id'],
              dari_internet() ? 'Masuk dari internet' : 'Masuk dari jaringan lokal');
    return 'ok';
}

function logout(): void
{
    if (sudah_masuk()) {
        catat_log('logout', 'pengguna', (int) user()['id'], 'Keluar dari sistem');
    }
    ingat_saya(false);
    $_SESSION = [];
    session_destroy();
}

function catat_log(string $aksi, string $objek = '', int $objekId = 0, string $ket = ''): void
{
    try {
        insert('sirkat_log_aktivitas', [
            'pengguna_id' => user()['id'] ?? null,
            'aksi'        => $aksi,
            'objek'       => $objek,
            'objek_id'    => $objekId ?: null,
            'keterangan'  => mb_substr($ket, 0, 500),
            'ip'          => ip_pengunjung(),
        ]);
    } catch (Throwable $e) {
    }
}

<?php
/**
 * Autentikasi portal (identitas tunggal untuk seluruh modul).
 *
 * Sesi PHP portal hanya menyimpan id pengguna + id core_sesi. Kebenaran ada di tabel core_sesi,
 * sehingga "Keluar" di mana pun mencabut sesi di portal dan di semua modul sekaligus.
 */

function mulai_sesi(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    session_set_cookie_params(['lifetime' => 0, 'httponly' => true, 'samesite' => 'Lax', 'secure' => pakai_https()]);
    session_name('UIST_PORTAL');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) BATAS_DIAM_DETIK);
    session_start();
}

/** Pengguna yang sedang masuk (atau null). Memvalidasi core_sesi setiap permintaan. */
function pengguna(bool $segarkan = false): ?array
{
    static $p = false;
    if ($segarkan) {
        $p = false;
    }
    if ($p !== false) {
        return $p;
    }
    $pid = (int) ($_SESSION['pid'] ?? 0);
    $sid = (int) ($_SESSION['sesi'] ?? 0);
    if ($pid <= 0 || $sid <= 0) {
        return $p = null;
    }
    $p = row(
        'SELECT p.id, p.username, p.nama, p.nip, p.nidn, p.jabatan, p.email, p.telepon, p.foto, p.unit_id, p.jenis,
                p.superadmin, p.sandi_bawaan, p.login_terakhir, u.nama AS unit_nama, u.kode AS unit_kode, s.aktif_terakhir
           FROM core_pengguna p
           JOIN core_sesi s ON s.id = ? AND s.pengguna_id = p.id AND s.dicabut IS NULL
                           AND s.aktif_terakhir > (NOW() - INTERVAL ' . BATAS_DIAM_DETIK . ' SECOND)
           LEFT JOIN core_unit u ON u.id = p.unit_id
          WHERE p.id = ? AND p.aktif = 1',
        [$sid, $pid]
    );
    if (!$p) {
        $_SESSION = [];
        return $p = null;
    }
    if (strtotime((string) $p['aktif_terakhir']) < time() - 60) {
        q('UPDATE core_sesi SET aktif_terakhir = NOW() WHERE id = ?', [$sid]);
    }
    return $p;
}

function pid(): int
{
    return (int) (pengguna()['id'] ?? 0);
}

function sesi_id(): int
{
    return (int) ($_SESSION['sesi'] ?? 0);
}

function superadmin(): bool
{
    return (int) (pengguna()['superadmin'] ?? 0) === 1;
}

function wajib_masuk(): void
{
    if (!pengguna()) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $_SESSION['tujuan'] = $_SERVER['REQUEST_URI'] ?? '';
        }
        redirect(url('masuk'));
    }
}

function tolak_akses(string $pesan): void
{
    http_response_code(403);
    $judul = 'Akses ditolak';
    $h = 'tolak';
    $isi = '<div class="kosong"><h2>Akses ditolak</h2><p>' . e($pesan) . '</p>'
         . '<a class="tombol" href="' . e(url()) . '">Kembali ke Daftar Modul</a></div>';
    require UIS_ROOT . '/portal/tampilan/layout.php';
    exit;
}

function wajib_admin(): void
{
    wajib_masuk();
    if (!superadmin()) {
        tolak_akses('Halaman ini hanya untuk administrator sistem.');
    }
}

/** Sisa menit hambatan bila terlalu banyak gagal masuk, atau null. */
function jeda_percobaan(string $username): ?int
{
    $sejak = date('Y-m-d H:i:s', time() - JEDA_MASUK_MENIT * 60);
    // hitungan per akun dimulai ulang setelah berhasil masuk; catatan gagal tetap disimpan sebagai jejak audit
    $perUser = (int) val("SELECT COUNT(*) FROM core_log WHERE aksi = 'login_gagal' AND keterangan = ? AND waktu > ?
                            AND id > COALESCE((SELECT MAX(l.id) FROM core_log l JOIN core_pengguna p ON p.id = l.pengguna_id
                                                WHERE l.aksi = 'login' AND p.username = ?), 0)",
                         [mb_substr($username, 0, 60), $sejak, $username], 0);
    $perIp = (int) val("SELECT COUNT(*) FROM core_log WHERE aksi = 'login_gagal' AND ip = ? AND waktu > ?",
                       [ip_pengunjung(), $sejak], 0);
    if ($perUser < MAKS_GAGAL_MASUK && $perIp < MAKS_GAGAL_MASUK_IP) {
        return null;
    }
    return JEDA_MASUK_MENIT;
}

/** @return string 'ok' | 'salah' | 'terhambat' */
function masuk(string $username, string $sandi): string
{
    $username = trim($username);
    if (jeda_percobaan($username) !== null) {
        return 'terhambat';
    }
    $u = row('SELECT id, password_hash FROM core_pengguna WHERE username = ? AND aktif = 1', [$username]);
    if (!$u || !password_verify($sandi, $u['password_hash'])) {
        if (!$u) {
            password_verify($sandi, '$2y$10$Qeek5ngOKqX7PuThEH56ROHXagX7VU2gy7ffjwKLJA.8T1HVNWvc.'); // samakan waktu respons
        }
        catat('login_gagal', 'pengguna', 0, mb_substr($username, 0, 60));
        return 'salah';
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE core_pengguna SET password_hash = ? WHERE id = ?', [password_hash($sandi, PASSWORD_DEFAULT), $u['id']]);
    }
    session_regenerate_id(true);
    $_SESSION = [];
    $sid = insert('core_sesi', [
        'pengguna_id' => $u['id'],
        'ip'          => ip_pengunjung(),
        'agen'        => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ]);
    $_SESSION['pid'] = (int) $u['id'];
    $_SESSION['sesi'] = $sid;
    pengguna(true);
    q('UPDATE core_pengguna SET login_terakhir = NOW(), sandi_bawaan = IF(?, 1, sandi_bawaan) WHERE id = ?',
      [$sandi === SANDI_BAWAAN ? 1 : 0, $u['id']]);
    catat('login', 'pengguna', (int) $u['id'], 'Masuk ke portal');
    return 'ok';
}

function keluar(): void
{
    if (sesi_id() > 0) {
        q('UPDATE core_sesi SET dicabut = NOW() WHERE id = ? AND dicabut IS NULL', [sesi_id()]);
        if (pid()) {
            catat('logout', 'pengguna', pid(), 'Keluar dari sistem');
        }
    }
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_cek(): void
{
    if (!hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(419);
        flash('galat', 'Sesi formulir kedaluwarsa. Silakan ulangi.');
        // hanya kembali ke halaman asal bila memang halaman di server ini (hindari pengalihan ke situs lain)
        $asal = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $hostAsal = (string) parse_url($asal, PHP_URL_HOST);
        $hostKini = (string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        redirect($hostAsal !== '' && strcasecmp($hostAsal, $hostKini) === 0 ? $asal : url());
    }
}

function catat(string $aksi, string $objek = '', int $objekId = 0, string $ket = '', string $modul = 'portal'): void
{
    try {
        insert('core_log', [
            'pengguna_id' => pid() ?: null,
            'modul'       => $modul,
            'aksi'        => $aksi,
            'objek'       => $objek,
            'objek_id'    => $objekId ?: null,
            'keterangan'  => mb_substr($ket, 0, 500),
            'ip'          => ip_pengunjung(),
        ]);
    } catch (Throwable $e) {
        error_log('catat log gagal: ' . $e->getMessage());
    }
}

/** Validasi kekuatan sandi; kembalikan pesan galat atau ''. */
function cek_sandi(string $sandi, string $username = ''): string
{
    if (mb_strlen($sandi) < SANDI_MIN) {
        return 'Kata sandi minimal ' . SANDI_MIN . ' karakter.';
    }
    if (!preg_match('/[A-Za-z]/', $sandi) || !preg_match('/\d/', $sandi)) {
        return 'Kata sandi harus memuat huruf dan angka.';
    }
    if ($sandi === SANDI_BAWAAN || ($username !== '' && stripos($sandi, $username) !== false)) {
        return 'Kata sandi terlalu mudah ditebak.';
    }
    return '';
}

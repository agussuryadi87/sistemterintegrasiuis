<?php
/**
 * JEMBATAN MODUL ⇄ PORTAL (Single Sign-On)
 *
 * Dimuat oleh config.php setiap modul. Modul TIDAK lagi punya halaman login sendiri:
 *   1. Pengguna masuk di portal (core_pengguna) → portal membuat core_sesi.
 *   2. Saat kartu modul diklik, portal menerbitkan tiket sekali pakai (core_sso_tiket, 60 detik)
 *      lalu mengarahkan ke modul dengan ?uis_tiket=...
 *   3. Modul menukar tiket → mendapat id akun lokal modul (core_akses_modul.akun_modul_id)
 *      → modul membuat sesinya sendiri seperti login biasa.
 *   4. Setiap permintaan modul memeriksa core_sesi; bila sudah dicabut (Keluar di portal / di modul
 *      mana pun) atau kedaluwarsa, sesi modul ikut berakhir → logout tunggal.
 *
 * Fungsi di sini memakai helper db modul (q/row/val) yang API-nya seragam di semua modul.
 * Modul baru cukup: (a) require berkas ini dari config.php, (b) define UIS_MODUL,
 * (c) memanggil uis_jembatan_sesi() di akhir fungsi mulai_sesi(), dan
 * (d) mengarahkan wajib_masuk()/login/logout ke uis_portal_masuk()/uis_portal_keluar().
 */

const UIS_TIKET_PARAM = 'uis_tiket';
const UIS_PERPANJANG_DETIK = 60; // jeda minimal memperbarui aktif_terakhir core_sesi
const UIS_BATAS_DIAM_DETIK = 7200;

/** URL portal (folder induk /modul), dihitung dari DOCUMENT_ROOT agar tetap benar di subfolder. */
function uis_portal_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $base = '';
        $doc = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $root = realpath(__DIR__ . '/..');
        if ($doc !== false && $root !== false) {
            $doc = rtrim(str_replace('\\', '/', $doc), '/');
            $root = rtrim(str_replace('\\', '/', $root), '/');
            if ($doc !== '' && stripos($root, $doc) === 0) {
                $base = substr($root, strlen($doc));
            }
        }
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

/** Arahkan ke portal untuk masuk / meminta tiket modul ini, lalu kembali ke halaman semula. */
function uis_portal_masuk(): void
{
    $kembali = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? (string) ($_SERVER['REQUEST_URI'] ?? '') : '';
    $url = uis_portal_url('index.php?h=buka&modul=' . rawurlencode(UIS_MODUL)
        . ($kembali !== '' ? '&kembali=' . rawurlencode($kembali) : ''));
    header('Location: ' . $url, true, 302);
    exit;
}

/**
 * Keluar dari SELURUH sistem (portal + semua modul). Dipanggil setelah modul memeriksa token POST:
 * sesi inti langsung dicabut di sini, sehingga portal tidak perlu menerima "keluar" lewat tautan biasa.
 */
function uis_portal_keluar(): void
{
    $sesi = (int) ($GLOBALS['uis_sesi_kini'] ?? $_SESSION['uis_sesi'] ?? 0);
    if ($sesi > 0) {
        q('UPDATE core_sesi SET dicabut = NOW() WHERE id = ? AND dicabut IS NULL', [$sesi]);
    }
    header('Location: ' . uis_portal_url('index.php?h=masuk&pesan=keluar'), true, 302);
    exit;
}

/** Tukar tiket sekali pakai → ['akun' => id akun modul, 'sesi' => id core_sesi] atau null. */
function uis_tukar_tiket(string $tiket): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{40,100}$/', $tiket)) {
        return null;
    }
    $hash = hash('sha256', $tiket);
    $pakai = q('UPDATE core_sso_tiket SET dipakai = NOW()
                 WHERE tiket_hash = ? AND dipakai IS NULL AND kedaluwarsa > NOW()', [$hash]);
    if ($pakai->rowCount() !== 1) {
        return null;
    }
    $r = row(
        'SELECT a.akun_modul_id AS akun, t.sesi_id AS sesi
           FROM core_sso_tiket t
           JOIN core_modul m        ON m.id = t.modul_id AND m.kode = ? AND m.status = \'aktif\'
           JOIN core_pengguna p     ON p.id = t.pengguna_id AND p.aktif = 1
           JOIN core_sesi s         ON s.id = t.sesi_id AND s.dicabut IS NULL
           JOIN core_akses_modul a  ON a.pengguna_id = p.id AND a.modul_id = m.id AND a.aktif = 1
          WHERE t.tiket_hash = ? AND a.akun_modul_id IS NOT NULL',
        [UIS_MODUL, $hash]
    );
    return $r ? ['akun' => (int) $r['akun'], 'sesi' => (int) $r['sesi']] : null;
}

/** Apakah sesi portal masih hidup? Sekalian memperpanjang aktivitasnya (paling sering tiap 60 detik). */
function uis_sesi_hidup(int $sesiId): bool
{
    $hidup = (int) val(
        'SELECT COUNT(*) FROM core_sesi WHERE id = ? AND dicabut IS NULL
            AND aktif_terakhir > (NOW() - INTERVAL ' . UIS_BATAS_DIAM_DETIK . ' SECOND)',
        [$sesiId],
        0
    ) === 1;
    if ($hidup && time() - (int) ($_SESSION['uis_cek'] ?? 0) >= UIS_PERPANJANG_DETIK) {
        q('UPDATE core_sesi SET aktif_terakhir = NOW() WHERE id = ?', [$sesiId]);
        $_SESSION['uis_cek'] = time();
    }
    return $hidup;
}

/**
 * Dipanggil di akhir mulai_sesi() modul.
 *
 * @param callable $masuk      function(int $akunModulId): void  — buat sesi login modul
 * @param callable $sudahMasuk function(): bool                  — apakah sesi modul sudah login
 * @param callable $bersihkan  function(): void                  — kosongkan sesi login modul
 */
function uis_jembatan_sesi(callable $masuk, callable $sudahMasuk, callable $bersihkan): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $tiket = $_GET[UIS_TIKET_PARAM] ?? null;
    if (is_string($tiket) && $tiket !== '') {
        $hasil = uis_tukar_tiket($tiket);
        if (!$hasil) {
            $bersihkan();
            header('Location: ' . uis_portal_url('index.php?pesan=tiket'), true, 302);
            exit;
        }
        $bersihkan();
        session_regenerate_id(true);
        $masuk($hasil['akun']);
        $_SESSION['uis_sesi'] = $hasil['sesi'];
        $_SESSION['uis_cek'] = time();

        // Buang parameter tiket dari alamat agar tidak tersimpan di riwayat peramban
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $bersih = preg_replace('/([?&])' . UIS_TIKET_PARAM . '=[^&]*(&|$)/', '$1', $uri);
        header('Location: ' . rtrim($bersih, '?&'), true, 302);
        exit;
    }

    if ($sudahMasuk()) {
        $sesi = (int) ($_SESSION['uis_sesi'] ?? 0);
        $GLOBALS['uis_sesi_kini'] = $sesi; // tetap tersedia setelah modul mengosongkan sesinya saat keluar
        if ($sesi <= 0) {
            $bersihkan(); // sesi lama sebelum integrasi / bukan dari portal
            return;
        }
        if (!uis_sesi_hidup($sesi)) {
            $bersihkan();
        }
    }
}

/** Potongan HTML tombol kembali ke portal (dipakai di layout modul). */
function uis_tombol_portal(string $kelas = ''): string
{
    return '<a href="' . htmlspecialchars(uis_portal_url('index.php'), ENT_QUOTES, 'UTF-8') . '" class="' . $kelas
        . '" title="Kembali ke Daftar Modul" style="display:inline-flex;align-items:center;gap:6px;text-decoration:none">'
        . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">'
        . '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/>'
        . '<rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>'
        . '<span>Portal</span></a>';
}

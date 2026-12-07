<?php
/**
 * Konfigurasi modul PMB (Penerimaan Mahasiswa Baru).
 * Memakai inti portal: database bersama, identitas SSO (core_pengguna), dan jembatan sesi.
 */

$akarUis = dirname(__DIR__, 2);
require_once $akarUis . '/config/database.php';
require_once $akarUis . '/config/app.php';
require_once $akarUis . '/core/db.php';
require_once $akarUis . '/core/helpers.php';
require_once $akarUis . '/core/auth.php';
require_once $akarUis . '/core/ikon.php';
require_once $akarUis . '/core/jembatan-modul.php';
unset($akarUis);

define('UIS_MODUL', 'pmb');
define('PMB_ROOT', __DIR__);
define('PMB_NAMA', 'SIM PMB');
define('PMB_PANITIA', 'Panitia Penerimaan Mahasiswa Baru');
define('PMB_VERSI', '1.0.0');

if (!APP_DEBUG) {
    ini_set('error_log', PMB_ROOT . '/logs/galat.log');
}

/** Sesi modul sendiri (cookie terpisah), disambungkan ke sesi portal. */
function pmb_mulai_sesi(): void
{
    session_set_cookie_params(['lifetime' => 0, 'httponly' => true, 'samesite' => 'Lax', 'secure' => pakai_https()]);
    session_name('UIST_PMB');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
    uis_jembatan_sesi(
        static function (int $akunId): void {
            $_SESSION['pid'] = $akunId; // modul PMB memakai akun SSO langsung (id core_pengguna)
        },
        static fn (): bool => isset($_SESSION['pid']),
        static function (): void {
            $_SESSION = [];
        }
    );
    if (!empty($_SESSION['uis_sesi'])) {
        $_SESSION['sesi'] = (int) $_SESSION['uis_sesi'];
    }
}

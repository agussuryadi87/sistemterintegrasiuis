<?php
/**
 * Akun masuk portal (SSO) untuk pengguna SIM Kinerja.
 *
 * Orang masuk lewat portal (core_pengguna), bukan lewat modul. Karena itu "tambah pengguna", "setel ulang
 * kata sandi", dan "cetak kartu akun" di menu Pengguna harus berlaku pada akun portal.
 */
require_once __DIR__ . '/../../../core/sinkron.php';

/** Akun portal yang tertaut ke pengguna modul ini: id, username, superadmin, lain (jumlah akses modul lain). */
function sso_akun(int $penggunaId): ?array
{
    return row(
        "SELECT c.id, c.username, c.superadmin,
                (SELECT COUNT(*) FROM core_akses_modul x WHERE x.pengguna_id = c.id AND x.modul_id <> m.id AND x.aktif = 1) AS lain
           FROM core_akses_modul a
           JOIN core_modul m ON m.id = a.modul_id AND m.kode = 'kinerja'
           JOIN core_pengguna c ON c.id = a.pengguna_id
          WHERE a.akun_modul_id = ?",
        [$penggunaId]
    ) ?: null;
}

/**
 * Bolehkah pelaku mengganti kata sandi portal akun ini? Kata sandi portal berlaku di SEMUA modul, jadi:
 * akun superadmin portal tidak pernah diubah dari modul, dan akun yang juga membuka modul lain
 * hanya boleh diubah oleh Administrator SIM Kinerja.
 */
function sso_boleh_ubah_sandi(int $penggunaId): bool
{
    $a = sso_akun($penggunaId);
    if (!$a) {
        return true; // belum punya akun portal: akan dibuatkan
    }
    if ((int) $a['superadmin'] === 1) {
        return false;
    }
    return (int) $a['lain'] === 0 || (string) (user()['peran_kode'] ?? '') === 'admin';
}

/**
 * Setelah data pengguna diubah di SIM Kinerja: samakan akun portal & modul lain yang tertaut.
 * @return string pesan peringatan bila ada yang tidak dapat disamakan, atau ''.
 */
function sso_teruskan_perubahan(int $penggunaId, array $lama, array $baru): string
{
    $a = sso_akun($penggunaId);
    if (!$a) {
        return '';
    }
    $ubah = [];
    foreach (['nama', 'jabatan', 'nip', 'email', 'username'] as $kolom) {
        if (array_key_exists($kolom, $baru) && (string) $baru[$kolom] !== (string) ($lama[$kolom] ?? '')) {
            $ubah[$kolom] = $baru[$kolom];
        }
    }
    $pesan = [];
    // akun superadmin portal hanya boleh diubah pemiliknya sendiri
    if ((int) $a['superadmin'] === 1 && $penggunaId !== uid()) {
        return $ubah ? 'Akun ini superadmin portal, sehingga data portalnya tidak ikut diubah.' : '';
    }
    if (isset($ubah['username']) && $penggunaId !== uid() && !sso_boleh_ubah_sandi($penggunaId)) {
        unset($ubah['username']);
        $pesan[] = 'Nama pengguna untuk masuk portal tidak diubah karena akun ini juga dipakai modul lain.';
    }
    if (sinkron_identitas((int) $a['id'], $ubah)) {
        $pesan[] = 'Nama pengguna itu sudah dipakai akun portal lain, sehingga cara masuk portal tidak berubah.';
    }
    if (array_key_exists('aktif', $baru) && (int) $baru['aktif'] !== (int) ($lama['aktif'] ?? 0)) {
        q("UPDATE core_akses_modul x JOIN core_modul m ON m.id = x.modul_id AND m.kode = 'kinerja' SET x.aktif = ? WHERE x.akun_modul_id = ?",
          [(int) $baru['aktif'], $penggunaId]);
    }
    if (array_key_exists('peran_id', $baru) && (int) $baru['peran_id'] !== (int) ($lama['peran_id'] ?? 0)) {
        q("UPDATE core_akses_modul x JOIN core_modul m ON m.id = x.modul_id AND m.kode = 'kinerja'
              SET x.peran_label = (SELECT nama FROM kinerja_peran WHERE id = ?) WHERE x.akun_modul_id = ?", [(int) $baru['peran_id'], $penggunaId]);
    }
    if (array_key_exists('unit_id', $baru) && (int) $baru['unit_id'] !== (int) ($lama['unit_id'] ?? 0)) {
        // unit portal hanya diikutkan bila sebelumnya kosong atau memang sama dengan unit lama di SIM Kinerja
        $intiLama = sinkron_unit_inti('kinerja', $lama['unit_id'] ?? 0);
        $intiBaru = sinkron_unit_inti('kinerja', $baru['unit_id']);
        if ($intiBaru) {
            q('UPDATE core_pengguna SET unit_id = ? WHERE id = ? AND (unit_id IS NULL OR unit_id <=> ?)', [$intiBaru, $a['id'], $intiLama]);
        }
    }
    return implode(' ', $pesan);
}

/** Apakah nama pengguna sudah dipakai akun portal mana pun. */
function sso_username_dipakai(string $username): bool
{
    return (int) val('SELECT COUNT(*) FROM core_pengguna WHERE username = ?', [$username], 0) > 0;
}

/**
 * Terapkan kata sandi sementara ke akun portal (dibuatkan bila belum ada) dan akhiri sesi lamanya.
 * @return string|null nama pengguna untuk masuk, atau null bila gagal.
 */
function sso_setel_sandi(int $penggunaId, string $sandi): ?string
{
    if (!sso_akun($penggunaId)) {
        sinkron_modul('kinerja', $penggunaId);
        $baru = sso_akun($penggunaId);
        if ($baru) {
            q('UPDATE core_pengguna c SET c.unit_id = COALESCE((SELECT cu.id FROM kinerja_pengguna p
                    JOIN kinerja_unit u ON u.id = p.unit_id JOIN core_unit cu ON cu.kode = u.kode WHERE p.id = ?), c.unit_id)
                WHERE c.id = ?', [$penggunaId, $baru['id']]);
        }
    }
    $a = sso_akun($penggunaId);
    if (!$a || (int) $a['superadmin'] === 1) {
        return null;
    }
    q('UPDATE core_pengguna SET password_hash = ?, sandi_bawaan = 1 WHERE id = ?', [password_hash($sandi, PASSWORD_DEFAULT), $a['id']]);
    q('UPDATE core_sesi SET dicabut = NOW() WHERE pengguna_id = ? AND dicabut IS NULL', [$a['id']]);
    return (string) $a['username'];
}

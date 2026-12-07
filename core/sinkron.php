<?php
/**
 * SINKRONISASI AKUN MODUL → AKUN SSO (core_pengguna)
 *
 * Akun yang dibuat langsung di dalam modul (mis. operator menambah pengguna di SIM Kinerja) belum punya
 * identitas SSO sehingga tidak bisa masuk lewat portal. Fungsi ini menautkan / membuatkannya.
 * Aturan:
 *   1. Bila ada akun SSO dengan username sama (tanpa membedakan huruf besar/kecil) dan belum terpetakan ke modul ini → ditautkan.
 *   2. Bila tidak ada → dibuat akun SSO baru, kata sandi disalin dari hash modul (pengguna tetap memakai sandi lamanya).
 * Tidak pernah menghapus atau mengubah akun yang sudah terpetakan.
 */

/** Pemetaan kolom tiap modul: tabel akun, unit, label peran, jenis. Tambahkan entri saat modul baru punya akun lokal. */
function sinkron_konfigurasi(): array
{
    return [
        'kinerja' => [
            'tabel' => 'kinerja_pengguna',
            'sql'   => "SELECT t.id, t.username, t.password_hash, t.nama, t.nip, t.jabatan, t.email, t.foto, t.unit_id,
                               t.aktif, t.sandi_bawaan, t.login_terakhir, pr.nama AS peran_label
                          FROM kinerja_pengguna t JOIN kinerja_peran pr ON pr.id = t.peran_id",
            'jenis' => static fn (array $r): string => 'tendik',
        ],
        'bauk' => [
            'tabel' => 'bauk_pengguna',
            'sql'   => "SELECT t.id, t.username, t.password_hash, t.nama, t.nip, t.jabatan, t.email, t.foto, t.unit_id,
                               t.aktif, t.sandi_bawaan, t.login_terakhir, pr.nama AS peran_label
                          FROM bauk_pengguna t JOIN bauk_peran pr ON pr.id = t.peran_id",
            'jenis' => static fn (array $r): string => 'tendik',
        ],
        'sirkat' => [
            'tabel' => 'sirkat_pengguna',
            'sql'   => "SELECT t.id, t.username, t.password_hash, t.nama, '' AS nip, COALESCE(t.jabatan, '') AS jabatan,
                               COALESCE(t.email, '') AS email, NULL AS foto, t.unit_id, t.aktif, t.sandi_bawaan, t.login_terakhir,
                               CASE t.role WHEN 'admin' THEN 'Administrator' WHEN 'unit' THEN 'Operator Unit Perencana'
                                           WHEN 'pejabat' THEN 'Pejabat Penanggung Jawab' ELSE 'Pimpinan Universitas' END AS peran_label
                          FROM sirkat_pengguna t",
            'jenis' => static fn (array $r): string => 'akun_unit',
        ],
    ];
}

/** Akun modul aktif yang belum punya baris di core_akses_modul. */
function sinkron_akun_belum(string $kodeModul): array
{
    $cfg = sinkron_konfigurasi()[$kodeModul] ?? null;
    $modul = row('SELECT id FROM core_modul WHERE kode = ?', [$kodeModul]);
    if (!$cfg || !$modul) {
        return [];
    }
    return rows($cfg['sql'] . ' WHERE t.aktif = 1 AND NOT EXISTS (
                   SELECT 1 FROM core_akses_modul a WHERE a.modul_id = ? AND a.akun_modul_id = t.id) ORDER BY t.id', [$modul['id']]);
}

/** Petakan unit modul → unit inti. */
function sinkron_unit_inti(string $kodeModul, $unitModul): ?int
{
    if (!$unitModul) {
        return null;
    }
    $v = val('SELECT core_unit_id FROM int_peta_unit WHERE modul_kode = ? AND unit_modul_id = ?', [$kodeModul, (int) $unitModul]);
    return $v ? (int) $v : null;
}

/** Username SSO unik dari username modul (tambahkan angka bila bentrok). */
function sinkron_username_unik(string $dasar): string
{
    $dasar = mb_substr(trim($dasar) ?: 'pengguna', 0, 56);
    $u = $dasar;
    for ($i = 2; (int) val('SELECT COUNT(*) FROM core_pengguna WHERE username = ?', [$u], 0) > 0; $i++) {
        $u = $dasar . $i;
    }
    return $u;
}

/**
 * Sinkronkan semua akun modul yang belum terpetakan.
 * @return array{ditautkan:int, dibuat:int, daftar: array<int, string>}
 */
function sinkron_modul(string $kodeModul, ?int $hanyaAkunId = null): array
{
    $hasil = ['ditautkan' => 0, 'dibuat' => 0, 'daftar' => []];
    $cfg = sinkron_konfigurasi()[$kodeModul] ?? null;
    $modul = row('SELECT id FROM core_modul WHERE kode = ?', [$kodeModul]);
    if (!$cfg || !$modul) {
        return $hasil;
    }
    foreach (sinkron_akun_belum($kodeModul) as $a) {
        if ($hanyaAkunId !== null && (int) $a['id'] !== $hanyaAkunId) {
            continue;
        }
        // SSO yang username-nya sama dan belum dipetakan ke modul ini
        $cocok = row('SELECT p.id FROM core_pengguna p
                       WHERE LOWER(p.username) = LOWER(?) AND NOT EXISTS (
                             SELECT 1 FROM core_akses_modul x WHERE x.pengguna_id = p.id AND x.modul_id = ?)', [$a['username'], $modul['id']]);
        if ($cocok) {
            $idCore = (int) $cocok['id'];
            q("UPDATE core_pengguna SET asal_data = CONCAT(asal_data, ',', ?) WHERE id = ?", [$kodeModul . ':' . $a['id'], $idCore]);
            $hasil['ditautkan']++;
        } else {
            $idCore = insert('core_pengguna', [
                'username'       => sinkron_username_unik((string) $a['username']),
                'password_hash'  => $a['password_hash'],
                'nama'           => $a['nama'],
                'nip'            => (string) $a['nip'],
                'jabatan'        => (string) $a['jabatan'],
                'email'          => (string) $a['email'],
                'foto'           => $a['foto'],
                'unit_id'        => sinkron_unit_inti($kodeModul, $a['unit_id']),
                'jenis'          => $cfg['jenis']($a),
                'aktif'          => 1,
                'sandi_bawaan'   => (int) $a['sandi_bawaan'],
                'login_terakhir' => $a['login_terakhir'],
                'asal_data'      => $kodeModul . ':' . $a['id'] . ' (sinkron)',
            ]);
            $hasil['dibuat']++;
        }
        insert('core_akses_modul', ['pengguna_id' => $idCore, 'modul_id' => $modul['id'], 'akun_modul_id' => (int) $a['id'],
                                    'peran_label' => $a['peran_label'], 'aktif' => 1]);
        $hasil['daftar'][] = $a['nama'] . ' (' . $a['username'] . ')';
    }
    return $hasil;
}

/* ---------------------------------------------------------------------------------------------
 * KATA SANDI — satu-satunya sandi yang dipakai untuk masuk adalah sandi akun portal (core_pengguna).
 * Halaman Profil / menu Pengguna di modul wajib memakai fungsi di bawah agar perubahannya benar-benar
 * berlaku; kolom password_hash di tabel akun modul hanya salinan.
 * ------------------------------------------------------------------------------------------- */

/** Akun portal yang tertaut ke akun lokal modul: id, username, superadmin, lain (jumlah akses modul lain). */
function sso_akun_modul(string $kodeModul, int $akunId): ?array
{
    return row(
        'SELECT c.id, c.username, c.superadmin,
                (SELECT COUNT(*) FROM core_akses_modul x WHERE x.pengguna_id = c.id AND x.modul_id <> m.id AND x.aktif = 1) AS lain
           FROM core_akses_modul a
           JOIN core_modul m ON m.id = a.modul_id AND m.kode = ?
           JOIN core_pengguna c ON c.id = a.pengguna_id
          WHERE a.akun_modul_id = ?',
        [$kodeModul, $akunId]
    ) ?: null;
}

/** Daftar akun lokal modul yang tertaut ke satu akun portal: [[tabel, id], ...]. */
function sso_akun_lokal(int $coreId): array
{
    $cfg = sinkron_konfigurasi();
    $hasil = [];
    foreach (rows('SELECT m.kode, a.akun_modul_id FROM core_akses_modul a JOIN core_modul m ON m.id = a.modul_id
                    WHERE a.pengguna_id = ? AND a.akun_modul_id IS NOT NULL', [$coreId]) as $a) {
        if (isset($cfg[$a['kode']])) {
            $hasil[] = [$cfg[$a['kode']]['tabel'], (int) $a['akun_modul_id']];
        }
    }
    return $hasil;
}

/** Pemilik akun mengganti sandinya sendiri: berlaku di portal, penanda sandi bawaan hilang di semua modul. */
function sso_ganti_sandi_sendiri(int $coreId, string $baru, int $sesiKini): void
{
    $hash = password_hash($baru, PASSWORD_DEFAULT);
    q('UPDATE core_pengguna SET password_hash = ?, sandi_bawaan = 0 WHERE id = ?', [$hash, $coreId]);
    // perangkat lain yang masih memakai sandi lama dikeluarkan
    q('UPDATE core_sesi SET dicabut = NOW() WHERE pengguna_id = ? AND id <> ? AND dicabut IS NULL', [$coreId, $sesiKini]);
    foreach (sso_akun_lokal($coreId) as [$tabel, $id]) {
        q("UPDATE $tabel SET password_hash = ?, sandi_bawaan = 0 WHERE id = ?", [$hash, $id]);
    }
}

/** Setelah administrator menyetel ulang sandi portal: tandai akun modul yang tertaut. */
function sso_tandai_sandi(int $coreId, int $bawaan): void
{
    foreach (sso_akun_lokal($coreId) as [$tabel, $id]) {
        q("UPDATE $tabel SET sandi_bawaan = ? WHERE id = ?", [$bawaan, $id]);
    }
}

/**
 * Bolehkah operator sebuah modul mengganti sandi portal akun ini? Sandi portal berlaku di SEMUA modul, jadi
 * akun superadmin portal tidak pernah diubah dari modul, dan akun yang juga membuka modul lain hanya boleh
 * diubah oleh administrator modul tersebut.
 */
function sso_boleh_ubah_sandi_modul(string $kodeModul, int $akunId, bool $pelakuAdmin): bool
{
    $a = sso_akun_modul($kodeModul, $akunId);
    if (!$a) {
        return true; // belum punya akun portal: akan dibuatkan
    }
    if ((int) $a['superadmin'] === 1) {
        return false;
    }
    return (int) $a['lain'] === 0 || $pelakuAdmin;
}

/**
 * Terapkan kata sandi sementara ke akun portal (dibuatkan bila belum ada) dan akhiri sesi lamanya.
 * @return string|null nama pengguna untuk masuk, atau null bila gagal / akun superadmin.
 */
function sso_setel_sandi_modul(string $kodeModul, int $akunId, string $sandi): ?string
{
    if (!sso_akun_modul($kodeModul, $akunId)) {
        sinkron_modul($kodeModul, $akunId);
    }
    $a = sso_akun_modul($kodeModul, $akunId);
    if (!$a || (int) $a['superadmin'] === 1) {
        return null;
    }
    q('UPDATE core_pengguna SET password_hash = ?, sandi_bawaan = 1 WHERE id = ?', [password_hash($sandi, PASSWORD_DEFAULT), $a['id']]);
    q('UPDATE core_sesi SET dicabut = NOW() WHERE pengguna_id = ? AND dicabut IS NULL', [$a['id']]);
    return (string) $a['username'];
}

/** Nama pengguna sudah dipakai akun portal mana pun. */
function sso_username_ada(string $username): bool
{
    return (int) val('SELECT COUNT(*) FROM core_pengguna WHERE username = ?', [$username], 0) > 0;
}

/**
 * Setelah data pengguna diubah di sebuah modul: samakan akun portal & modul lain yang tertaut
 * (identitas, status aktif akses modul, label peran).
 * @return string pesan peringatan bila ada yang tidak dapat disamakan, atau ''.
 */
function sso_teruskan_dari_modul(string $kodeModul, int $akunId, array $lama, array $baru, bool $diriSendiri, bool $pelakuAdmin, ?string $labelPeran = null): string
{
    $a = sso_akun_modul($kodeModul, $akunId);
    if (!$a) {
        return '';
    }
    $ubah = [];
    foreach (['nama', 'jabatan', 'nip', 'email', 'username'] as $kolom) {
        if (array_key_exists($kolom, $baru) && (string) $baru[$kolom] !== (string) ($lama[$kolom] ?? '')) {
            $ubah[$kolom] = $baru[$kolom];
        }
    }
    if ((int) $a['superadmin'] === 1 && !$diriSendiri) {
        return $ubah ? 'Akun ini superadmin portal, sehingga data portalnya tidak ikut diubah.' : '';
    }
    $pesan = [];
    if (isset($ubah['username']) && !$diriSendiri && !sso_boleh_ubah_sandi_modul($kodeModul, $akunId, $pelakuAdmin)) {
        unset($ubah['username']);
        $pesan[] = 'Nama pengguna untuk masuk portal tidak diubah karena akun ini juga dipakai modul lain.';
    }
    if (sinkron_identitas((int) $a['id'], $ubah)) {
        $pesan[] = 'Nama pengguna itu sudah dipakai akun portal lain, sehingga cara masuk portal tidak berubah.';
    }
    if (array_key_exists('aktif', $baru) && (int) $baru['aktif'] !== (int) ($lama['aktif'] ?? 0)) {
        q('UPDATE core_akses_modul x JOIN core_modul m ON m.id = x.modul_id AND m.kode = ? SET x.aktif = ? WHERE x.akun_modul_id = ?',
          [$kodeModul, (int) $baru['aktif'], $akunId]);
    }
    if ($labelPeran !== null) {
        q('UPDATE core_akses_modul x JOIN core_modul m ON m.id = x.modul_id AND m.kode = ? SET x.peran_label = ? WHERE x.akun_modul_id = ?',
          [$kodeModul, mb_substr($labelPeran, 0, 100), $akunId]);
    }
    return implode(' ', $pesan);
}

/** Akun modul dihapus: putuskan pemetaan akses di portal agar tidak menunjuk akun yang sudah tidak ada. */
function sso_lepas_akun_modul(string $kodeModul, int $akunId): void
{
    q('DELETE x FROM core_akses_modul x JOIN core_modul m ON m.id = x.modul_id AND m.kode = ? WHERE x.akun_modul_id = ?', [$kodeModul, $akunId]);
}

/**
 * Teruskan perubahan identitas ke akun portal dan semua akun modul yang tertaut dengannya.
 * $ubah hanya berisi kolom yang BARU SAJA diubah (nama, jabatan, nip, email, username) sehingga
 * perbedaan lama tidak tertimpa. Mengembalikan daftar kolom yang tidak dapat diterapkan.
 */
function sinkron_identitas(int $coreId, array $ubah): array
{
    $kolom = [
        'core_pengguna'    => ['nama', 'jabatan', 'nip', 'email', 'username'],
        'kinerja_pengguna' => ['nama', 'jabatan', 'nip', 'email', 'username'],
        'bauk_pengguna'    => ['nama', 'jabatan', 'nip', 'email', 'username'],
        'sirkat_pengguna'  => ['nama', 'jabatan', 'email', 'username'],
    ];
    $ubah = array_intersect_key($ubah, array_flip($kolom['core_pengguna']));
    $gagal = [];
    if ($coreId <= 0 || !$ubah) {
        return $gagal;
    }
    $sasaran = [['core_pengguna', $coreId]];
    foreach (rows('SELECT m.kode, a.akun_modul_id FROM core_akses_modul a JOIN core_modul m ON m.id = a.modul_id
                    WHERE a.pengguna_id = ? AND a.akun_modul_id IS NOT NULL', [$coreId]) as $a) {
        if (isset($kolom[$a['kode'] . '_pengguna'])) {
            $sasaran[] = [$a['kode'] . '_pengguna', (int) $a['akun_modul_id']];
        }
    }
    foreach ($sasaran as [$tabel, $id]) {
        foreach ($ubah as $nama => $nilai) {
            if (!in_array($nama, $kolom[$tabel], true) || ($nama === 'username' && trim((string) $nilai) === '')) {
                continue;
            }
            try {
                q("UPDATE $tabel SET $nama = ? WHERE id = ?", [$nilai, $id]);
            } catch (PDOException $e) {
                $gagal[$nama] = $nama; // mis. nama pengguna sudah dipakai akun lain
            }
        }
    }
    return array_values($gagal);
}

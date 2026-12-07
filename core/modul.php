<?php
/**
 * Registri modul & penerbitan tiket SSO.
 */

const KATEGORI_MODUL = [
    'akademik'      => 'Akademik',
    'keuangan'      => 'Keuangan',
    'sdm'           => 'SDM & Kinerja',
    'perencanaan'   => 'Perencanaan',
    'mutu'          => 'Penjaminan Mutu',
    'sarpras'       => 'Sarana Prasarana',
    'penelitian'    => 'Penelitian & PkM',
    'kemahasiswaan' => 'Kemahasiswaan',
    'umum'          => 'Umum',
];

const STATUS_MODUL = [
    'aktif'        => 'Aktif',
    'pengembangan' => 'Dalam Pengembangan',
    'nonaktif'     => 'Nonaktif',
];

const JENIS_UNIT = [
    'universitas' => 'Universitas', 'pimpinan' => 'Pimpinan', 'biro' => 'Biro', 'lembaga' => 'Lembaga',
    'fakultas' => 'Fakultas', 'prodi' => 'Program Studi', 'bidang' => 'Bidang', 'upt' => 'UPT / Laboratorium', 'unit' => 'Unit',
];

const JENIS_PENGGUNA = [
    'tendik' => 'Tenaga Kependidikan', 'dosen' => 'Dosen', 'pimpinan' => 'Pimpinan',
    'akun_unit' => 'Akun Unit', 'mahasiswa' => 'Mahasiswa', 'lainnya' => 'Lainnya',
];

/**
 * Modul yang dibuka untuk modul "terpasang" (punya folder & tabel pengguna sendiri).
 * Kunci = kode modul, nilai = tabel akun lokal modul + kolom tampilan.
 */
const AKUN_MODUL = [
    'kinerja' => ['tabel' => 'kinerja_pengguna', 'label' => "CONCAT(t.nama, ' — ', t.username)"],
    'sirkat'  => ['tabel' => 'sirkat_pengguna',  'label' => "CONCAT(t.nama, ' — ', t.username)"],
    'bauk'    => ['tabel' => 'bauk_pengguna',    'label' => "CONCAT(t.nama, ' — ', t.username)"],
];

/** Semua modul untuk Daftar Modul + status akses pengguna saat ini. */
function daftar_modul_pengguna(int $pid): array
{
    $daftar = rows(
        "SELECT m.*, a.id AS akses_id, a.peran_label, a.akun_modul_id,
                (a.id IS NOT NULL AND a.aktif = 1 AND a.akun_modul_id IS NOT NULL) AS boleh
           FROM core_modul m
           LEFT JOIN core_akses_modul a ON a.modul_id = m.id AND a.pengguna_id = ?
          WHERE m.status <> 'nonaktif'
          ORDER BY m.status = 'aktif' DESC, m.urut, m.nama",
        [$pid]
    );
    // Superadmin otomatis boleh membuka modul berbasis modul-kit (peran admin dibuat saat pertama dibuka)
    foreach ($daftar as &$m) {
        if (superadmin() && !isset(AKUN_MODUL[$m['kode']]) && $m['path'] !== '') {
            $m['boleh'] = 1;
            $m['peran_label'] = $m['peran_label'] ?: 'Administrator';
        }
    }
    unset($m);
    return $daftar;
}

function modul_url(array $m, string $tambahan = ''): string
{
    return base_url('modul/' . $m['path'] . '/' . ltrim($tambahan !== '' ? $tambahan : 'index.php', '/'));
}

/** Terbitkan tiket sekali pakai lalu kembalikan URL tujuan di modul. */
function terbitkan_tiket(array $modul, string $kembali = ''): string
{
    $tiket = rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
    insert('core_sso_tiket', [
        'tiket_hash'  => hash('sha256', $tiket),
        'pengguna_id' => pid(),
        'modul_id'    => $modul['id'],
        'sesi_id'     => sesi_id(),
        'kedaluwarsa' => date('Y-m-d H:i:s', time() + 60),
    ]);
    q('DELETE FROM core_sso_tiket WHERE kedaluwarsa < (NOW() - INTERVAL 1 DAY)');

    // Hanya izinkan kembali ke alamat di dalam folder modul itu sendiri (cegah open redirect)
    $dasar = modul_url($modul, '');
    $dasar = substr($dasar, 0, strrpos($dasar, '/') + 1);
    $tujuan = ($kembali !== '' && strpos($kembali, $dasar) === 0 && strpos($kembali, '//') === false)
        ? $kembali : modul_url($modul);
    $tujuan = preg_replace('/([?&])uis_tiket=[^&]*/', '$1', $tujuan);
    return rtrim($tujuan, '?&') . (strpos($tujuan, '?') === false ? '?' : '&') . 'uis_tiket=' . $tiket;
}

/**
 * LINGKUP AKSES MENU INTEGRASI.
 *   - superadmin                         → semua unit ('semua')
 *   - pejabat (kepala biro/bidang di SIM Kinerja, atau pejabat/pimpinan di SIRKAT)
 *                                        → unit sendiri + seluruh turunannya
 *   - lainnya                            → tidak berhak (null)
 * @return null|'semua'|int[]  daftar id core_unit yang boleh dilihat
 */
function lingkup_integrasi()
{
    static $hasil = false;
    if ($hasil !== false) {
        return $hasil;
    }
    $p = pengguna();
    if (!$p) {
        return $hasil = null;
    }
    if (superadmin()) {
        return $hasil = 'semua';
    }
    $unit = (int) $p['unit_id'];
    if (!$unit) {
        return $hasil = null;
    }
    $pejabat = (int) val(
        "SELECT COUNT(*) FROM core_akses_modul a JOIN core_modul m ON m.id = a.modul_id
           LEFT JOIN kinerja_pengguna kp ON m.kode = 'kinerja' AND kp.id = a.akun_modul_id
           LEFT JOIN kinerja_peran kr    ON kr.id = kp.peran_id
           LEFT JOIN sirkat_pengguna sp  ON m.kode = 'sirkat' AND sp.id = a.akun_modul_id
          WHERE a.pengguna_id = ? AND a.aktif = 1
            AND (kr.kode IN ('kabiro', 'kabid') OR sp.role IN ('pejabat', 'pimpinan'))",
        [$p['id']],
        0
    ) > 0;
    if (!$pejabat) {
        return $hasil = null;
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

function boleh_integrasi(): bool
{
    return lingkup_integrasi() !== null;
}

/** Apakah unit inti ini termasuk lingkup pengguna? */
function unit_dalam_lingkup(int $unitId): bool
{
    $l = lingkup_integrasi();
    return $l === 'semua' || (is_array($l) && in_array($unitId, $l, true));
}

/** Peran standar modul berbasis modul-kit (dipilih administrator di Pengguna & Akses Modul). */
const PERAN_KIT = [
    'admin'    => 'Administrator modul — kelola penuh',
    'operator' => 'Operator unit — input data di unit sendiri',
    'pimpinan' => 'Pimpinan — lihat semua data & laporan',
    'pembaca'  => 'Pembaca — lihat saja',
];

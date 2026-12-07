<?php
/**
 * DATA INDUK BERSAMA — tahun anggaran/periode dan unit kerja yang dipakai seluruh modul.
 *   core_periode     : daftar tahun anggaran / tahun akademik (induk)
 *   int_peta_periode : periode di tiap modul → periode induk
 *   core_unit        : unit kerja (induk), int_peta_unit : unit tiap modul → unit induk
 * (Data induk pengguna ada di core_pengguna + core_akses_modul, lihat core/sinkron.php.)
 * Hanya memakai q/rows/row/val/insert, sehingga dapat dipanggil dari portal maupun modul.
 */

const INDUK_PERIODE_MODUL = [
    'sirkat'  => ['tabel' => 'sirkat_periode',  'nama' => 'SIRKAT (RKAT)'],
    'kinerja' => ['tabel' => 'kinerja_periode', 'nama' => 'SIM Kinerja'],
];

/** Dua periode dianggap sama bila beririsan paling sedikit sekian hari (setengah tahun). */
const INDUK_IRISAN_MIN = 183;

function induk_siap(): bool
{
    static $siap = null;
    if ($siap === null) {
        try {
            $siap = (int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                                 AND table_name IN ('core_periode', 'int_peta_periode')", [], 0) === 2;
        } catch (Throwable $e) {
            $siap = false;
        }
    }
    return $siap;
}

function induk_tanya(array $a): string
{
    return $a ? implode(',', array_fill(0, count($a), '?')) : 'NULL';
}

/* ------------------------------------------------------------------ PERIODE */

function induk_irisan_hari(string $a1, string $b1, string $a2, string $b2): int
{
    $awal = max(strtotime($a1), strtotime($a2));
    $akhir = min(strtotime($b1), strtotime($b2));
    return $akhir < $awal ? 0 : (int) round(($akhir - $awal) / 86400) + 1;
}

/** Periode milik sebuah modul dalam bentuk seragam: id, nama, mulai, selesai, aktif. */
function induk_periode_modul(string $modul): array
{
    $sql = [
        'sirkat'  => "SELECT id, nama, mulai, selesai, tahun, (status = 'aktif') AS aktif FROM sirkat_periode ORDER BY mulai",
        'kinerja' => 'SELECT id, nama, mulai, selesai, YEAR(selesai) AS tahun, aktif FROM kinerja_periode ORDER BY mulai',
    ][$modul] ?? '';
    if ($sql === '') {
        return [];
    }
    try {
        return rows($sql);
    } catch (Throwable $e) {
        return []; // modul tidak terpasang
    }
}

function induk_kode_periode(string $mulai, string $selesai): string
{
    $a = substr($mulai, 0, 4);
    $b = substr($selesai, 0, 4);
    $dasar = $a === $b ? $a : "$a/$b";
    $kode = $dasar;
    for ($i = 2; (int) val('SELECT COUNT(*) FROM core_periode WHERE kode = ?', [$kode], 0) > 0; $i++) {
        $kode = "$dasar-$i";
    }
    return $kode;
}

/**
 * Petakan setiap periode modul yang belum terhubung (atau yang tanggalnya sudah tidak cocok) ke periode induk.
 * Periode SIRKAT diproses lebih dahulu karena tahun anggaran mengikuti RKAT. Aman dijalankan berulang.
 * @return int jumlah pemetaan yang dibuat / dipindahkan
 */
function induk_periode_selaraskan(): int
{
    if (!induk_siap()) {
        return 0;
    }
    $berubah = 0;
    foreach (array_keys(INDUK_PERIODE_MODUL) as $modul) {
        $punya = array_column(rows('SELECT periode_modul_id, core_periode_id FROM int_peta_periode WHERE modul_kode = ?', [$modul]), 'core_periode_id', 'periode_modul_id');
        $daftar = induk_periode_modul($modul);
        foreach ($daftar as $p) {
            $induk = isset($punya[$p['id']]) ? row('SELECT * FROM core_periode WHERE id = ?', [$punya[$p['id']]]) : null;
            if ($induk && induk_irisan_hari($p['mulai'], $p['selesai'], $induk['mulai'], $induk['selesai']) >= INDUK_IRISAN_MIN) {
                continue;
            }
            $cocok = 0;
            $terbaik = 0;
            foreach (rows('SELECT * FROM core_periode') as $c) {
                $n = induk_irisan_hari($p['mulai'], $p['selesai'], $c['mulai'], $c['selesai']);
                if ($n >= INDUK_IRISAN_MIN && $n > $terbaik) {
                    $terbaik = $n;
                    $cocok = (int) $c['id'];
                }
            }
            if (!$cocok) {
                $rentang = substr($p['mulai'], 0, 4) === substr($p['selesai'], 0, 4) ? substr($p['mulai'], 0, 4) : substr($p['mulai'], 0, 4) . '/' . substr($p['selesai'], 0, 4);
                $cocok = insert('core_periode', [
                    'kode'    => induk_kode_periode($p['mulai'], $p['selesai']),
                    'nama'    => 'Tahun Akademik ' . $rentang,
                    'tahun'   => (int) $p['tahun'],
                    'mulai'   => $p['mulai'],
                    'selesai' => $p['selesai'],
                    'aktif'   => 0,
                ]);
            }
            q('INSERT INTO int_peta_periode (modul_kode, periode_modul_id, core_periode_id) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE core_periode_id = VALUES(core_periode_id)', [$modul, (int) $p['id'], $cocok]);
            $berubah++;
        }
        // pemetaan ke periode modul yang sudah dihapus
        $ada = array_map('intval', array_column($daftar, 'id'));
        foreach (array_keys($punya) as $id) {
            if (!in_array((int) $id, $ada, true)) {
                q('DELETE FROM int_peta_periode WHERE modul_kode = ? AND periode_modul_id = ?', [$modul, $id]);
                $berubah++;
            }
        }
    }
    // bila belum ada periode induk aktif: ikuti tahun anggaran SIRKAT yang aktif
    if ((int) val('SELECT COUNT(*) FROM core_periode WHERE aktif = 1', [], 0) === 0) {
        $id = (int) val("SELECT m.core_periode_id FROM int_peta_periode m JOIN sirkat_periode s ON s.id = m.periode_modul_id AND s.status = 'aktif'
                          WHERE m.modul_kode = 'sirkat' LIMIT 1", [], 0)
            ?: (int) val('SELECT id FROM core_periode ORDER BY (CURDATE() BETWEEN mulai AND selesai) DESC, mulai DESC LIMIT 1', [], 0);
        if ($id) {
            q('UPDATE core_periode SET aktif = 1 WHERE id = ?', [$id]);
        }
    }
    return $berubah;
}

function induk_periode_aktif(): ?array
{
    if (!induk_siap()) {
        return null;
    }
    return row('SELECT * FROM core_periode ORDER BY aktif DESC, (CURDATE() BETWEEN mulai AND selesai) DESC, mulai DESC LIMIT 1');
}

/** Periode induk bagi sebuah periode modul (atau null). */
function induk_periode_untuk(string $modul, int $periodeModulId): ?array
{
    if (!induk_siap()) {
        return null;
    }
    return row('SELECT c.* FROM int_peta_periode m JOIN core_periode c ON c.id = m.core_periode_id WHERE m.modul_kode = ? AND m.periode_modul_id = ?',
               [$modul, $periodeModulId]);
}

/** Daftar periode induk beserta periode modul yang terhubung: [..., 'modul' => [kode => [periode, ...]]]. */
function induk_periode_daftar(): array
{
    if (!induk_siap()) {
        return [];
    }
    $daftar = [];
    foreach (rows('SELECT * FROM core_periode ORDER BY mulai DESC') as $c) {
        $c['modul'] = [];
        $daftar[(int) $c['id']] = $c;
    }
    $peta = rows('SELECT * FROM int_peta_periode');
    foreach (array_keys(INDUK_PERIODE_MODUL) as $modul) {
        $per = array_column(induk_periode_modul($modul), null, 'id');
        foreach ($peta as $m) {
            if ($m['modul_kode'] === $modul && isset($per[$m['periode_modul_id']], $daftar[(int) $m['core_periode_id']])) {
                $daftar[(int) $m['core_periode_id']]['modul'][$modul][] = $per[$m['periode_modul_id']];
            }
        }
    }
    return $daftar;
}

/** Kalimat singkat untuk halaman periode di modul. */
function induk_periode_keterangan(string $modul, array $periode): string
{
    $c = induk_periode_untuk($modul, (int) $periode['id']);
    if (!$c) {
        return 'Belum terhubung ke tahun anggaran induk.';
    }
    $sama = $c['mulai'] === $periode['mulai'] && $c['selesai'] === $periode['selesai'];
    return 'Terhubung ke tahun anggaran induk ' . $c['nama'] . ($sama ? ' (tanggal sama).' : ' — tanggalnya berbeda dari induk.');
}

/* ------------------------------------------------------------------ UNIT */

/** Nama unit disederhanakan untuk dibandingkan: tanpa singkatan dalam kurung dan tanda baca. */
function induk_nama_unit_baku(string $nama): string
{
    $nama = preg_replace('/\([^)]*\)/u', ' ', mb_strtolower($nama));
    return trim((string) preg_replace('/[^a-z0-9]+/u', ' ', $nama));
}

/**
 * Pastikan unit sebuah modul terhubung ke unit induk: dicocokkan menurut nama, bila tidak ada dibuatkan.
 * @return int|null id core_unit
 */
function induk_unit_petakan(string $modul, int $unitModulId): ?int
{
    $tabel = ['kinerja' => 'kinerja_unit', 'bauk' => 'bauk_unit', 'sirkat' => 'sirkat_unit'][$modul] ?? '';
    if ($tabel === '' || $unitModulId <= 0) {
        return null;
    }
    try {
        $ada = (int) val('SELECT core_unit_id FROM int_peta_unit WHERE modul_kode = ? AND unit_modul_id = ?', [$modul, $unitModulId], 0);
        if ($ada) {
            return $ada;
        }
        $u = row("SELECT * FROM $tabel WHERE id = ?", [$unitModulId]);
        if (!$u) {
            return null;
        }
        $semua = rows('SELECT id, nama FROM core_unit');
        $cari = static function (string $nama) use ($semua): int {
            $baku = induk_nama_unit_baku($nama);
            foreach ($semua as $c) {
                if ($baku !== '' && induk_nama_unit_baku($c['nama']) === $baku) {
                    return (int) $c['id'];
                }
            }
            return 0;
        };
        $inti = $cari((string) $u['nama']);
        if (!$inti) {
            $induk = 0;
            if (!empty($u['induk_id'])) {
                $induk = (int) val('SELECT core_unit_id FROM int_peta_unit WHERE modul_kode = ? AND unit_modul_id = ?', [$modul, (int) $u['induk_id']], 0);
            } elseif (!empty($u['induk'])) {
                $induk = $cari((string) $u['induk']);
            }
            $induk = $induk ?: (int) val("SELECT id FROM core_unit WHERE jenis = 'universitas' ORDER BY id LIMIT 1", [], 0);
            $dasar = strtoupper(substr($modul, 0, 3)) . '-U' . $unitModulId;
            $kode = $dasar;
            for ($i = 2; (int) val('SELECT COUNT(*) FROM core_unit WHERE kode = ?', [$kode], 0) > 0; $i++) {
                $kode = "$dasar-$i";
            }
            $inti = insert('core_unit', ['induk_id' => $induk ?: null, 'kode' => $kode, 'nama' => mb_substr((string) $u['nama'], 0, 190),
                                         'singkatan' => '', 'jenis' => 'unit', 'urut' => 999, 'aktif' => 1]);
        }
        q('INSERT INTO int_peta_unit (modul_kode, unit_modul_id, core_unit_id) VALUES (?, ?, ?)', [$modul, $unitModulId, $inti]);
        return $inti;
    } catch (Throwable $e) {
        error_log('induk_unit_petakan: ' . $e->getMessage());
        return null;
    }
}

/**
 * Nama unit induk diganti: unit SIM Kinerja dan BAUK yang namanya masih sama dengan nama lama ikut diganti
 * (singkatan dalam kurung dipertahankan). Unit SIRKAT memakai sebutan jabatan penyusun RKAT sehingga tidak diubah.
 * @return int jumlah unit modul yang ikut diganti
 */
function induk_unit_ganti_nama(int $coreUnitId, string $lama, string $baru): int
{
    if ($coreUnitId <= 0 || $lama === '' || $baru === '' || $lama === $baru) {
        return 0;
    }
    $n = 0;
    foreach (['kinerja' => 'kinerja_unit', 'bauk' => 'bauk_unit'] as $modul => $tabel) {
        foreach (rows("SELECT u.id, u.nama FROM $tabel u JOIN int_peta_unit p ON p.modul_kode = ? AND p.unit_modul_id = u.id AND p.core_unit_id = ?",
                      [$modul, $coreUnitId]) as $u) {
            $nama = (string) $u['nama'];
            if ($nama === $lama || (str_starts_with($nama, $lama . ' (') && str_ends_with($nama, ')'))) {
                q("UPDATE $tabel SET nama = ? WHERE id = ?", [mb_substr($baru . substr($nama, strlen($lama)), 0, 150), $u['id']]);
                $n++;
            }
        }
    }
    return $n;
}

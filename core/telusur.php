<?php
/**
 * TELUSUR CAPAIAN KINERJA ⇄ ANGGARAN (hanya MEMBACA tabel SIRKAT dan SIM Kinerja).
 *
 * Rantai yang ditelusuri:
 *   indikator Renop (sirkat_ref_indikator) → program RKAT → target & realisasi keluaran (sirkat_monev)
 *   → kegiatan & pagu RAB (sirkat_rab_item) & realisasi dana → pembagian tugas (kinerja_tugas_program)
 *   → catatan harian pegawai yang ditautkan (int_tautan_program → kinerja_kegiatan).
 *
 * Dipakai SIM Kinerja (Capaian & Anggaran), SIRKAT (Kinerja vs Anggaran), dan kedua Beranda.
 * Hanya memakai q/rows/row/val dan e(), yang tersedia di semua modul.
 */

const TLS_STATUS = [
    'selesai'  => ['Selesai', 'hijau'],
    'menunggu' => ['Menunggu verifikasi', 'kuning'],
    'jalan'    => ['Sedang dikerjakan', 'biru'],
    'belum'    => ['Belum dikerjakan', 'abu'],
    'kosong'   => ['Belum dibagikan', 'abu'],
];

function tls_siap(): bool
{
    static $siap = null;
    if ($siap === null) {
        try {
            $siap = (int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                                 AND table_name IN ('sirkat_rkat_program', 'sirkat_rab_item', 'sirkat_monev', 'int_tautan_program', 'kinerja_kegiatan', 'kinerja_tugas_program')", [], 0) === 6;
        } catch (Throwable $e) {
            $siap = false;
        }
    }
    return $siap;
}

function tls_tanya(array $a): string
{
    return $a ? implode(',', array_fill(0, count($a), '?')) : 'NULL';
}

/* ------------------------------------------------------------------ FORMAT */

function tls_rp(float $n): string
{
    return 'Rp ' . number_format($n, 0, ',', '.');
}

function tls_rp_ringkas(float $n): string
{
    $m = abs($n);
    if ($m >= 1e9) {
        return 'Rp ' . number_format($n / 1e9, 2, ',', '.') . ' M';
    }
    if ($m >= 1e6) {
        return 'Rp ' . number_format($n / 1e6, 1, ',', '.') . ' jt';
    }
    return tls_rp($n);
}

function tls_angka(float $n): string
{
    return abs($n - round($n)) < 0.005 ? number_format($n, 0, ',', '.') : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
}

function tls_pct(?float $v, int $desimal = 0): string
{
    return $v === null ? '—' : number_format($v * 100, $v > 0 && $v < 0.1 ? 1 : $desimal, ',', '.') . '%';
}

/* ------------------------------------------------------------------ HITUNGAN */

/** Triwulan (1–4) yang sedang berjalan pada periode; di luar periode dibulatkan ke 1 atau 4. */
function tls_triwulan_berjalan(array $periode, ?string $hari = null): int
{
    $a = new DateTimeImmutable($periode['mulai']);
    $b = new DateTimeImmutable($hari ?? date('Y-m-d'));
    if ($b < $a) {
        return 1;
    }
    $bulan = ((int) $b->format('Y') - (int) $a->format('Y')) * 12 + (int) $b->format('n') - (int) $a->format('n');
    return min(4, intdiv(max(0, $bulan), 3) + 1);
}

/** Tanggal terakhir triwulan ke-n. */
function tls_akhir_triwulan(array $periode, int $tw): string
{
    if ($tw >= 4) {
        return $periode['selesai'];
    }
    return (new DateTimeImmutable($periode['mulai']))->modify('+' . (3 * $tw) . ' months')->modify('-1 day')->format('Y-m-d');
}

/** Nilai kumulatif s.d. triwulan ke-n: "Kumulatif (posisi akhir)" memakai nilai terbesar, selainnya dijumlahkan. */
function tls_sd(array $nilai, string $cara, int $n): ?float
{
    $isi = [];
    foreach (array_slice($nilai, 0, $n) as $v) {
        if ($v !== null && $v !== '') {
            $isi[] = (float) $v;
        }
    }
    if (!$isi) {
        return null;
    }
    return str_starts_with(strtolower($cara), 'kumulatif') ? max($isi) : array_sum($isi);
}

/** Catatan harian yang masih draft di SIM Kinerja bukan bukti kinerja. */
function tls_draft_ids(): array
{
    static $ids = null;
    if ($ids === null) {
        $berkas = __DIR__ . '/../modul/kinerja/uploads/kegiatan/draft.json';
        $isi = is_file($berkas) ? json_decode((string) @file_get_contents($berkas), true) : null;
        $ids = is_array($isi) ? array_values(array_filter(array_map('intval', array_keys($isi)))) : [];
    }
    return $ids;
}

/** Jumlah jam dari catatan banyak pegawai; jam yang beririsan pada orang & tanggal yang sama dihitung sekali. */
function tls_jam(array $catatan): float
{
    $per = [];
    foreach ($catatan as $k) {
        $a = strtotime('1970-01-01 ' . $k['jam_mulai']);
        $b = strtotime('1970-01-01 ' . $k['jam_selesai']);
        if ($a !== false && $b !== false && $b > $a) {
            $per[$k['pengguna_id'] . '|' . $k['tanggal']][] = [$a, $b];
        }
    }
    $detik = 0;
    foreach ($per as $selang) {
        sort($selang);
        [$awal, $akhir] = $selang[0];
        foreach ($selang as [$a, $b]) {
            if ($a > $akhir) {
                $detik += $akhir - $awal;
                [$awal, $akhir] = [$a, $b];
            } else {
                $akhir = max($akhir, $b);
            }
        }
        $detik += $akhir - $awal;
    }
    return $detik / 3600;
}

/** Status pelaksanaan dari pembagian tugas & catatan harian (aturan sama dengan menu Program RKAT di SIM Kinerja). */
function tls_status(array $tugas, array $catatan): string
{
    $status = array_column($tugas, 'status');
    if ($status && count(array_keys($status, 'selesai', true)) === count($status)) {
        foreach ($tugas as $t) {
            $s = array_column(array_filter($catatan, static fn($k) => (int) $k['pengguna_id'] === (int) $t['penerima_id']), 'status');
            if (!in_array('disetujui', $s, true) || array_diff($s, ['disetujui'])) {
                return 'menunggu';
            }
        }
        return 'selesai';
    }
    if ($catatan || array_intersect($status, ['dikerjakan', 'selesai'])) {
        return 'jalan';
    }
    return $status ? 'belum' : 'kosong';
}

/**
 * Program RKAT periode terpilih beserta rantai capaian & anggarannya.
 * @param int[]|null $unitIds    unit SIRKAT (null = semua unit)
 * @param int[]      $programIds program tambahan di luar unit tersebut (mis. yang ditugaskan kepada pengguna)
 */
function tls_program(array $periode, ?array $unitIds, array $programIds = [], int $tw = 4): array
{
    if (!tls_siap() || ($unitIds !== null && !$unitIds && !$programIds)) {
        return [];
    }
    $tw = max(1, min(4, $tw));
    $syarat = '';
    $param = [(int) $periode['id']];
    if ($unitIds !== null) {
        $bagian = [];
        if ($unitIds) {
            $bagian[] = 'r.unit_id IN (' . tls_tanya($unitIds) . ')';
            $param = array_merge($param, array_values($unitIds));
        }
        if ($programIds) {
            $bagian[] = 'rp.id IN (' . tls_tanya($programIds) . ')';
            $param = array_merge($param, array_values($programIds));
        }
        $syarat = ' AND (' . implode(' OR ', $bagian) . ')';
    }
    $daftarTw = $tw >= 4 ? null : "'" . implode("','", array_slice(['TW1', 'TW2', 'TW3', 'TW4'], 0, $tw)) . "'";
    $program = rows(
        "SELECT rp.id, rp.urut, rp.kode_renop, COALESCE(NULLIF(rp.kode_program, ''), rp.kode_renop) AS kode, rp.program,
                rp.indikator_keluaran, rp.satuan, rp.cara_akumulasi, rp.tw1, rp.tw2, rp.tw3, rp.tw4, rp.status_komite,
                r.unit_id, r.status AS status_rkat, su.nama AS unit, su.induk,
                ind.indikator AS indikator_renop, ind.target AS target_renop, ind.prioritas,
                m.realisasi_tw1, m.realisasi_tw2, m.realisasi_tw3, m.realisasi_tw4, m.realisasi_anggaran, m.catatan AS catatan_monev,
                COALESCE(rb.total, 0) AS pagu, COALESCE(rb.rencana, 0) AS rencana
           FROM sirkat_rkat_program rp
           JOIN sirkat_rkat r ON r.id = rp.rkat_id AND r.periode_id = ?
           JOIN sirkat_unit su ON su.id = r.unit_id
           LEFT JOIN sirkat_ref_indikator ind ON ind.kode = rp.kode_renop
           LEFT JOIN sirkat_monev m ON m.program_id = rp.id
           LEFT JOIN (SELECT program_id, SUM(jumlah) AS total, SUM(" . ($daftarTw ? "IF(tw_penarikan IN ($daftarTw), jumlah, 0)" : 'jumlah') . ") AS rencana
                        FROM sirkat_rab_item GROUP BY program_id) rb ON rb.program_id = rp.id
          WHERE rp.status_komite <> 'tolak'$syarat
          ORDER BY su.nama, COALESCE(ind.urut_prioritas, 9), rp.kode_renop, rp.urut, rp.id",
        $param
    );
    if (!$program) {
        return [];
    }
    $ids = array_map('intval', array_column($program, 'id'));
    $draft = tls_draft_ids();
    $catatan = [];
    foreach (rows(
        'SELECT t.sirkat_program_id AS pid, k.id, k.pengguna_id, k.tanggal, k.jam_mulai, k.jam_selesai, k.status, k.judul, k.tautan_bukti, p.nama
           FROM int_tautan_program t
           JOIN kinerja_kegiatan k ON k.id = t.objek_id
           JOIN kinerja_pengguna p ON p.id = k.pengguna_id
          WHERE t.objek = \'kegiatan\' AND k.tanggal <= ? AND t.sirkat_program_id IN (' . tls_tanya($ids) . ')'
          . ($draft ? ' AND k.id NOT IN (' . implode(',', $draft) . ')' : '') . '
          ORDER BY k.tanggal DESC, k.id DESC',
        array_merge([tls_akhir_triwulan($periode, $tw)], $ids)
    ) as $r) {
        $catatan[(int) $r['pid']][] = $r;
    }
    $tugas = [];
    foreach (rows('SELECT t.sirkat_program_id AS pid, t.penerima_id, t.status, t.uraian, t.tenggat, p.nama
                     FROM kinerja_tugas_program t JOIN kinerja_pengguna p ON p.id = t.penerima_id
                    WHERE t.sirkat_program_id IN (' . tls_tanya($ids) . ') ORDER BY p.nama', $ids) as $r) {
        $tugas[(int) $r['pid']][] = $r;
    }
    foreach ($program as &$p) {
        $id = (int) $p['id'];
        $cara = (string) $p['cara_akumulasi'];
        $p['catatan'] = $catatan[$id] ?? [];
        $p['tugas'] = $tugas[$id] ?? [];
        $p['target'] = tls_sd([$p['tw1'], $p['tw2'], $p['tw3'], $p['tw4']], $cara, $tw);
        $p['realisasi'] = tls_sd([$p['realisasi_tw1'], $p['realisasi_tw2'], $p['realisasi_tw3'], $p['realisasi_tw4']], $cara, $tw);
        $p['capaian'] = $p['target'] !== null && $p['target'] > 0 ? (float) ($p['realisasi'] ?? 0) / $p['target'] : null;
        $p['pagu'] = (float) $p['pagu'];
        $p['rencana'] = (float) $p['rencana'];
        $p['dana'] = (float) ($p['realisasi_anggaran'] ?? 0);
        $p['serapan'] = $p['pagu'] > 0 ? $p['dana'] / $p['pagu'] : null;
        $p['disetujui'] = count(array_filter($p['catatan'], static fn($k) => $k['status'] === 'disetujui'));
        $p['jam'] = tls_jam($p['catatan']);
        $p['status'] = tls_status($p['tugas'], $p['catatan']);
        $p['tanda'] = tls_tanda($p);
    }
    unset($p);
    return $program;
}

/** Angka target yang tertulis di uraian indikator ("Target TW1–TW4: a / b / c / d"), atau null bila tidak ditulis. */
function tls_target_teks(string $indikator): ?array
{
    if (!preg_match('~Target TW1.TW4:\s*([0-9.,]+)\s*%?\s*/\s*([0-9.,]+)\s*%?\s*/\s*([0-9.,]+)\s*%?\s*/\s*([0-9.,]+)~iu', $indikator, $m)) {
        return null;
    }
    return array_map('tls_angka_teks', array_slice($m, 1, 4));
}

/** Angka berformat Indonesia pada uraian indikator ("1.250", "2,5") menjadi bilangan. */
function tls_angka_teks(string $a): float
{
    $a = rtrim($a, '.,');
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $a)) {
        $a = str_replace('.', '', $a); // pemisah ribuan
    }
    return (float) str_replace(',', '.', $a);
}

/** Target setahun yang tertulis sesudah "Target TW1–TW4: …; tahunan N", atau null bila tidak ditulis. */
function tls_target_tahunan_teks(string $indikator): ?float
{
    return preg_match('~Target TW1.TW4:[^;]*;\s*tahunan\s*:?\s*(\d[0-9.,]*)~iu', $indikator, $m) ? tls_angka_teks($m[1]) : null;
}

/**
 * Cara akumulasi yang membuat angka TW pada indikator menghasilkan target tahunan yang tertulis di sana:
 * 'jumlah', 'kumulatif', 'bebas' (keduanya sama), atau null bila tidak dapat disimpulkan.
 */
function tls_cara_menurut_teks(array $tw, ?float $tahunan): ?string
{
    if ($tahunan === null) {
        return null;
    }
    $jumlah = abs(array_sum($tw) - $tahunan) <= 0.001;
    $puncak = abs(max($tw) - $tahunan) <= 0.001;
    return $jumlah ? ($puncak ? 'bebas' : 'jumlah') : ($puncak ? 'kumulatif' : null);
}

/** Cara akumulasi program membuat target tahunan berbeda dari yang tertulis di indikator keluaran. */
function tls_cara_keliru(array $p): bool
{
    $teks = tls_target_teks((string) ($p['indikator_keluaran'] ?? ''));
    $cara = $teks ? tls_cara_menurut_teks($teks, tls_target_tahunan_teks((string) $p['indikator_keluaran'])) : null;
    if ($cara === null || $cara === 'bebas') {
        return false;
    }
    return $cara !== (str_starts_with(strtolower((string) ($p['cara_akumulasi'] ?? '')), 'kumulatif') ? 'kumulatif' : 'jumlah');
}

/** Kolom TW (dipakai menghitung capaian) tidak sama dengan angka yang tertulis pada indikator keluaran. */
function tls_target_beda(array $p): bool
{
    $teks = tls_target_teks((string) ($p['indikator_keluaran'] ?? ''));
    if (!$teks) {
        return false;
    }
    foreach (['tw1', 'tw2', 'tw3', 'tw4'] as $i => $k) {
        if (abs((float) ($p[$k] ?? 0) - $teks[$i]) > 0.001) {
            return true;
        }
    }
    return false;
}

/** Hal yang perlu diperhatikan: capaian dan dana tidak sejalan, atau data target tidak konsisten. */
function tls_tanda(array $p): array
{
    $t = [];
    if (tls_target_beda($p)) {
        $t[] = ['kuning', 'Target kolom TW berbeda dari uraian indikator'];
    }
    if (tls_cara_keliru($p)) {
        $t[] = ['kuning', 'Cara akumulasi tidak sesuai target tahunan pada indikator'];
    }
    if ($p['pagu'] > 0 && $p['dana'] > $p['pagu'] + 0.5) {
        $t[] = ['merah', 'Realisasi dana melebihi pagu'];
    }
    if ($p['dana'] > 0 && !$p['catatan']) {
        $t[] = ['merah', 'Dana terpakai tanpa bukti kinerja'];
    }
    if ($p['dana'] > 0 && $p['capaian'] !== null && $p['serapan'] !== null && $p['serapan'] - $p['capaian'] > 0.25) {
        $t[] = ['kuning', 'Serapan dana jauh di atas capaian keluaran'];
    }
    if ($p['disetujui'] > 0 && $p['pagu'] > 0 && $p['dana'] <= 0) {
        $t[] = ['kuning', 'Ada bukti kinerja, realisasi dana belum dilaporkan di Monev'];
    }
    return $t;
}

function tls_ringkas(array $program): array
{
    $r = ['program' => count($program), 'bertarget' => 0, 'lapor' => 0, 'capaian' => null, 'pagu' => 0.0, 'rencana' => 0.0, 'dana' => 0.0,
          'serapan' => null, 'berbukti' => 0, 'catatan' => 0, 'disetujui' => 0, 'jam' => 0.0, 'perhatian' => 0, 'selesai' => 0, 'jalan' => 0];
    $jml = 0.0;
    foreach ($program as $p) {
        if ($p['capaian'] !== null) {
            $r['bertarget']++;
            $jml += min(1.0, $p['capaian']);
        }
        $r['lapor'] += $p['realisasi'] !== null ? 1 : 0;
        $r['pagu'] += $p['pagu'];
        $r['rencana'] += $p['rencana'];
        $r['dana'] += $p['dana'];
        $r['berbukti'] += $p['catatan'] ? 1 : 0;
        $r['catatan'] += count($p['catatan']);
        $r['disetujui'] += $p['disetujui'];
        $r['jam'] += $p['jam'];
        $r['perhatian'] += $p['tanda'] ? 1 : 0;
        $r['selesai'] += $p['status'] === 'selesai' ? 1 : 0;
        $r['jalan'] += in_array($p['status'], ['jalan', 'menunggu'], true) ? 1 : 0;
    }
    // tanpa satu pun laporan realisasi, capaian tidak ditampilkan sebagai 0% agar tidak terbaca "gagal"
    $r['capaian'] = $r['bertarget'] && $r['lapor'] ? $jml / $r['bertarget'] : null;
    $r['serapan'] = $r['pagu'] > 0 ? $r['dana'] / $r['pagu'] : null;
    return $r;
}

/** Label triwulan berikut rentang bulannya, mis. "Triwulan 2 (Des–Feb)". */
function tls_label_triwulan(array $periode, int $n): string
{
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $awal = (new DateTimeImmutable($periode['mulai']))->modify('first day of this month')->modify('+' . (3 * ($n - 1)) . ' months');
    return 'Triwulan ' . $n . ' (' . $bulan[(int) $awal->format('n') - 1] . '–' . $bulan[(int) $awal->modify('+2 months')->format('n') - 1] . ')';
}

/** Unit SIRKAT yang punya program pada periode, dikelompokkan menurut induk: [induk => [id => nama]]. */
function tls_unit_berprogram(array $periode): array
{
    $hasil = [];
    foreach (rows("SELECT DISTINCT su.id, su.nama, su.induk FROM sirkat_unit su
                     JOIN sirkat_rkat r ON r.unit_id = su.id AND r.periode_id = ?
                     JOIN sirkat_rkat_program rp ON rp.rkat_id = r.id AND rp.status_komite <> 'tolak'
                    ORDER BY su.induk, su.nama", [(int) $periode['id']]) as $u) {
        $hasil[trim((string) $u['induk']) ?: 'Lainnya'][(int) $u['id']] = $u['nama'];
    }
    uksort($hasil, static fn($a, $b) => [$a !== 'Rektorat & Unit Universitas', $a] <=> [$b !== 'Rektorat & Unit Universitas', $b]);
    return $hasil;
}

/** Kontribusi tiap pegawai pada program yang ditampilkan: catatan, jam (tanpa hitung ganda), dan pagu program terkait. */
function tls_per_orang(array $program): array
{
    $orang = [];
    foreach ($program as $p) {
        foreach ($p['catatan'] as $k) {
            $id = (int) $k['pengguna_id'];
            $orang[$id] ??= ['nama' => $k['nama'], 'catatan' => [], 'program' => [], 'disetujui' => 0];
            $orang[$id]['catatan'][] = $k;
            $orang[$id]['program'][(int) $p['id']] = $p;
            $orang[$id]['disetujui'] += $k['status'] === 'disetujui' ? 1 : 0;
        }
    }
    $hasil = [];
    foreach ($orang as $id => $o) {
        $hasil[$id] = ['nama' => $o['nama'], 'catatan' => count($o['catatan']), 'disetujui' => $o['disetujui'], 'jam' => tls_jam($o['catatan']),
                       'program' => count($o['program']), 'pagu' => array_sum(array_column($o['program'], 'pagu')), 'dana' => array_sum(array_column($o['program'], 'dana'))];
    }
    uasort($hasil, static fn($a, $b) => [$b['jam'], $a['nama']] <=> [$a['jam'], $b['nama']]);
    return $hasil;
}

function tls_tabel_orang(array $orang): string
{
    if (!$orang) {
        return '';
    }
    $s = '<div class="kartu"><div class="kartu-kepala"><div><h2>Kontribusi pegawai pada program</h2>'
       . '<p class="ket">Dari catatan harian SIM Kinerja yang memilih program RKAT.</p></div></div><div class="tabel-bungkus"><table class="tabel tls-tabel">'
       . '<thead><tr><th>Pegawai</th><th class="tls-kanan">Program</th><th class="tls-kanan">Catatan</th><th class="tls-kanan">Terverifikasi</th>'
       . '<th class="tls-kanan">Jam</th><th class="tls-kanan">Pagu program terkait</th></tr></thead><tbody>';
    foreach ($orang as $o) {
        $s .= '<tr><td><b>' . e($o['nama']) . '</b></td><td class="tls-kanan">' . $o['program'] . '</td><td class="tls-kanan">' . $o['catatan'] . '</td>'
            . '<td class="tls-kanan">' . $o['disetujui'] . '</td><td class="tls-kanan">' . e(tls_angka(round($o['jam'], 1))) . '</td>'
            . '<td class="tls-kanan">' . e(tls_rp_ringkas((float) $o['pagu'])) . '</td></tr>';
    }
    return $s . '</tbody></table></div></div>';
}

/** Rantai penelusuran yang dijelaskan di atas halaman. */
function tls_rantai(): string
{
    $langkah = ['Indikator Renop', 'Program RKAT', 'Target & realisasi keluaran', 'RAB & realisasi dana', 'Pembagian tugas', 'Catatan harian terverifikasi'];
    return '<p class="tls-rantai">' . implode('<i aria-hidden="true">→</i>', array_map(static fn($l) => '<span>' . e($l) . '</span>', $langkah)) . '</p>';
}

/** Tautan lembar gaya telusur; $urlAkar = alamat folder aplikasi relatif dari modul. */
function tls_gaya(string $urlCss): string
{
    $berkas = __DIR__ . '/../assets/css/telusur.css';
    return '<link rel="stylesheet" href="' . e($urlCss . '?v=' . (int) @filemtime($berkas)) . '">';
}

/** [unit_id => ['id','nama','induk', ...ringkasan]] diurutkan dari pagu terbesar. */
function tls_per_unit(array $program): array
{
    $kel = [];
    foreach ($program as $p) {
        $kel[(int) $p['unit_id']][] = $p;
    }
    $hasil = [];
    foreach ($kel as $id => $daftar) {
        $hasil[$id] = ['id' => $id, 'nama' => $daftar[0]['unit'], 'induk' => (string) $daftar[0]['induk']] + tls_ringkas($daftar);
    }
    uasort($hasil, static fn($a, $b) => [$b['pagu'], $a['nama']] <=> [$a['pagu'], $b['nama']]);
    return $hasil;
}

/** Rincian RAB per kegiatan: [program_id => [nama_kegiatan => ['jumlah'=>, 'item'=>n]]]. */
function tls_kegiatan_rab(array $programIds): array
{
    if (!$programIds) {
        return [];
    }
    $hasil = [];
    foreach (rows('SELECT program_id, catatan, jumlah, tw_penarikan FROM sirkat_rab_item WHERE program_id IN (' . tls_tanya($programIds) . ') ORDER BY program_id, urut, id',
                  array_values($programIds)) as $r) {
        // nama kegiatan disimpan SIRKAT di awal catatan item: [[Kegiatan: ...]]
        $nama = preg_match('/^\[\[Kegiatan:\s*(.*?)\s*\]\]/su', (string) $r['catatan'], $m) ? trim($m[1]) : '';
        $nama = $nama !== '' ? $nama : 'Rincian biaya';
        $g = &$hasil[(int) $r['program_id']][$nama];
        $g ??= ['jumlah' => 0.0, 'item' => 0, 'tw' => []];
        $g['jumlah'] += (float) $r['jumlah'];
        $g['item']++;
        if ($r['tw_penarikan']) {
            $g['tw'][$r['tw_penarikan']] = true;
        }
        unset($g);
    }
    return $hasil;
}

/* ------------------------------------------------------------------ TAMPILAN */

function tls_meter(?float $v, string $warna = 'biru'): string
{
    $w = $v === null ? 0 : max(0, min(100, $v * 100));
    return '<span class="tls-meter tls-' . $warna . '" role="img" aria-label="' . e(tls_pct($v)) . '"><i style="width:' . round($w, 1) . '%"></i></span>';
}

function tls_lencana(string $teks, string $warna): string
{
    return '<span class="tls-lencana tls-' . $warna . '">' . e($teks) . '</span>';
}

/** Lima kartu ringkasan di atas halaman telusur dan Beranda. */
function tls_kartu(array $r, int $tw): string
{
    $kartu = [
        ['biru', 'Program kerja', number_format($r['program'], 0, ',', '.'), number_format($r['selesai'], 0, ',', '.') . ' selesai · ' . number_format($r['jalan'], 0, ',', '.') . ' berjalan', null],
        ['hijau', 'Capaian keluaran s.d. TW' . $tw, tls_pct($r['capaian'], 1), !$r['bertarget'] ? 'belum ada target pada rentang ini' : ($r['lapor'] ? $r['lapor'] . ' dari ' . $r['bertarget'] . ' program bertarget sudah melapor' : 'belum ada realisasi dilaporkan di Monev'), $r['capaian']],
        ['ungu', 'Serapan anggaran', tls_pct($r['serapan'], 1), tls_rp_ringkas($r['dana']) . ' dari pagu ' . tls_rp_ringkas($r['pagu']), $r['serapan']],
        ['jingga', 'Program berbukti kinerja', $r['program'] ? tls_pct($r['berbukti'] / $r['program'], 1) : '—', $r['berbukti'] . ' program · ' . $r['catatan'] . ' catatan · ' . tls_angka(round($r['jam'], 1)) . ' jam', $r['program'] ? $r['berbukti'] / $r['program'] : null],
        [$r['perhatian'] ? 'merah' : 'abu', 'Perlu perhatian', number_format($r['perhatian'], 0, ',', '.'), $r['perhatian'] ? 'target, capaian, atau dana perlu dicek' : 'tidak ada ketidaksesuaian', null],
    ];
    $s = '<div class="tls-kartu-baris">';
    foreach ($kartu as [$warna, $label, $nilai, $ket, $meter]) {
        $s .= '<div class="tls-kartu tls-' . $warna . '"><span>' . e($label) . '</span><b>' . e($nilai) . '</b>'
            . ($meter !== null ? tls_meter($meter, $warna) : '') . '<small>' . e($ket) . '</small></div>';
    }
    return $s . '</div>';
}

/** Tabel ringkas per unit (tampilan lintas unit). $urlUnit: callable(int $unitId): string */
function tls_tabel_unit(array $unit, callable $urlUnit): string
{
    if (!$unit) {
        return '';
    }
    $s = '<div class="kartu"><div class="kartu-kepala"><div><h2>Capaian dan anggaran per unit</h2>'
       . '<p class="ket">' . count($unit) . ' unit, diurutkan dari pagu terbesar. Pilih unit untuk menelusuri sampai program dan bukti kinerjanya.</p></div></div>'
       . '<div class="tabel-bungkus"><table class="tabel tls-tabel"><thead><tr><th>Unit penyusun RKAT</th><th class="tls-kanan">Program</th><th class="tls-kanan">Pagu</th>'
       . '<th class="tls-kanan">Realisasi dana</th><th>Serapan</th><th>Capaian keluaran</th><th class="tls-kanan">Berbukti</th><th class="tls-kanan">Perhatian</th></tr></thead><tbody>';
    foreach ($unit as $u) {
        $s .= '<tr><td><a href="' . e($urlUnit((int) $u['id'])) . '"><b>' . e($u['nama']) . '</b></a>' . ($u['induk'] !== '' ? '<span class="tls-sub">' . e($u['induk']) . '</span>' : '') . '</td>'
            . '<td class="tls-kanan">' . $u['program'] . '</td><td class="tls-kanan">' . e(tls_rp_ringkas($u['pagu'])) . '</td><td class="tls-kanan">' . e(tls_rp_ringkas($u['dana'])) . '</td>'
            . '<td class="tls-sel-meter">' . tls_meter($u['serapan'], 'ungu') . '<em>' . e(tls_pct($u['serapan'])) . '</em></td>'
            . '<td class="tls-sel-meter">' . tls_meter($u['capaian'], 'hijau') . '<em>' . e(tls_pct($u['capaian'])) . '</em></td>'
            . '<td class="tls-kanan">' . $u['berbukti'] . '/' . $u['program'] . '</td>'
            . '<td class="tls-kanan">' . ($u['perhatian'] ? tls_lencana((string) $u['perhatian'], 'merah') : '0') . '</td></tr>';
    }
    return $s . '</tbody></table></div></div>';
}

/** Rincian program satu/beberapa unit, dikelompokkan menurut indikator Renop. */
function tls_daftar_program(array $program, int $tw, bool $tampilUnit = false): string
{
    if (!$program) {
        return '<div class="kartu"><div class="tls-kosong">Belum ada program kerja pada pilihan ini.</div></div>';
    }
    $rab = tls_kegiatan_rab(array_map('intval', array_column($program, 'id')));
    $kel = [];
    foreach ($program as $p) {
        $kel[($tampilUnit ? $p['unit'] . '|' : '') . $p['kode_renop']][] = $p;
    }
    $s = '';
    foreach ($kel as $daftar) {
        $a = $daftar[0];
        $ring = tls_ringkas($daftar);
        $s .= '<section class="tls-indikator"><header><div class="tls-ind-judul"><code>' . e($a['kode_renop']) . '</code>'
            . ($a['prioritas'] ? tls_lencana((string) $a['prioritas'], $a['prioritas'] === 'P1' ? 'merah' : ($a['prioritas'] === 'P2' ? 'kuning' : 'abu')) : '')
            . ($tampilUnit ? '<span class="tls-sub">' . e($a['unit']) . '</span>' : '') . '</div>'
            . '<h3>' . e($a['indikator_renop'] ?: (str_starts_with(strtoupper((string) $a['kode_renop']), 'NR.') ? 'Usulan di luar Renop' : 'Indikator belum terdaftar di referensi')) . '</h3>'
            . '<p>' . ($a['target_renop'] ? 'Target Renop: <b>' . e($a['target_renop']) . '</b> · ' : '')
            . count($daftar) . ' program · pagu ' . e(tls_rp_ringkas($ring['pagu'])) . ' · serapan ' . e(tls_pct($ring['serapan'])) . '</p></header>';
        foreach ($daftar as $p) {
            [$lbl, $warna] = TLS_STATUS[$p['status']];
            $satuan = trim((string) $p['satuan']);
            $s .= '<article class="tls-prog" id="program-' . (int) $p['id'] . '">'
                . '<div class="tls-prog-nama"><span class="tls-sub">' . e($p['kode']) . '</span><b>' . e($p['program']) . '</b>'
                . '<div class="tls-baris">' . tls_lencana($lbl, $warna) . ($p['status_komite'] === 'terima' ? tls_lencana('Disetujui komite', 'hijau') : tls_lencana($p['status_komite'] === 'revisi' ? 'Perlu revisi' : 'Menunggu komite', 'abu'));
            foreach ($p['tanda'] as [$w, $teks]) {
                $s .= tls_lencana($teks, $w);
            }
            $s .= '</div></div>'
                . '<div class="tls-prog-kol"><span class="tls-label">Keluaran s.d. TW' . $tw . '</span>'
                . '<b>' . ($p['target'] === null ? 'Target belum diisi' : e(($p['realisasi'] === null ? '—' : tls_angka($p['realisasi'])) . ' / ' . tls_angka($p['target']) . ' ' . $satuan)) . '</b>'
                . tls_meter($p['capaian'], 'hijau') . '<small>' . e($p['indikator_keluaran'] ?: 'Indikator keluaran belum dirumuskan') . '</small></div>'
                . '<div class="tls-prog-kol"><span class="tls-label">Anggaran</span>'
                . '<b>' . e(tls_rp_ringkas($p['dana'])) . ' / ' . e(tls_rp_ringkas($p['pagu'])) . '</b>' . tls_meter($p['serapan'], 'ungu')
                . '<small>serapan ' . e(tls_pct($p['serapan'])) . ' · rencana tarik s.d. TW' . $tw . ' ' . e(tls_rp_ringkas($p['rencana'])) . '</small></div>'
                . '<div class="tls-prog-kol"><span class="tls-label">Bukti kinerja</span>'
                . '<b>' . count($p['catatan']) . ' catatan · ' . e(tls_angka(round($p['jam'], 1))) . ' jam</b>'
                . '<small>' . $p['disetujui'] . ' terverifikasi' . ($p['tugas'] ? ' · ditugaskan ke ' . e(implode(', ', array_column($p['tugas'], 'nama'))) : ' · belum dibagikan') . '</small></div>';
            $s .= '<details class="tls-rinci"><summary>Telusuri kegiatan, anggaran, dan bukti</summary><div class="tls-rinci-isi"><div><h4>Kegiatan &amp; RAB</h4>';
            $kg = $rab[(int) $p['id']] ?? [];
            if (!$kg) {
                $s .= '<p class="tls-sub">Belum ada rincian anggaran.</p>';
            } else {
                $s .= '<ul>';
                foreach ($kg as $nama => $g) {
                    $cocok = count(array_filter($p['catatan'], static fn($k) => mb_strtolower(trim($k['judul'])) === mb_strtolower(trim((string) $nama))));
                    $tws = array_keys($g['tw']);
                    sort($tws);
                    $s .= '<li><span>' . e($nama) . '<em>' . $g['item'] . ' rincian' . ($tws ? ' · ' . e(implode(', ', $tws)) : '') . ($cocok ? ' · ' . $cocok . ' catatan kinerja' : '') . '</em></span><b>' . e(tls_rp($g['jumlah'])) . '</b></li>';
                }
                $s .= '</ul>';
            }
            $s .= '</div><div><h4>Catatan kinerja (SIM Kinerja)</h4>';
            if (!$p['catatan']) {
                $s .= '<p class="tls-sub">Belum ada catatan harian yang ditautkan. Pegawai memilih program ini saat mengisi Catatan Harian.</p>';
            } else {
                $s .= '<ul>';
                foreach (array_slice($p['catatan'], 0, 10) as $k) {
                    $url = trim((string) $k['tautan_bukti']);
                    $s .= '<li><span>' . e($k['judul']) . '<em>' . e(date('d/m/Y', strtotime($k['tanggal']))) . ' · ' . e($k['nama']) . ' · ' . e($k['status'])
                        . (preg_match('~^https?://~i', $url) ? ' · <a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">dokumen</a>' : '') . '</em></span></li>';
                }
                $s .= '</ul>' . (count($p['catatan']) > 10 ? '<p class="tls-sub">dan ' . (count($p['catatan']) - 10) . ' catatan lainnya.</p>' : '');
            }
            if (trim((string) $p['catatan_monev']) !== '') {
                $s .= '<h4>Catatan monev</h4><p>' . nl2br(e($p['catatan_monev'])) . '</p>';
            }
            $s .= '</div></div></details></article>';
        }
        $s .= '</section>';
    }
    return $s;
}

/** Unduhan Excel hasil telusur. */
function tls_ekspor(array $program, array $periode, int $tw, string $cakupan): void
{
    if (!function_exists('xlsx_kirim')) {
        require_once __DIR__ . '/../modul/kinerja/lib/xlsx_sederhana.php';
    }
    $kepala = ['Unit', 'Kode indikator', 'Indikator Renop', 'Target Renop', 'Kode program', 'Program kerja', 'Indikator keluaran', 'Satuan',
               "Target s.d. TW$tw", "Realisasi s.d. TW$tw", 'Capaian (%)', 'Pagu RAB', "Rencana tarik s.d. TW$tw", 'Realisasi dana', 'Serapan (%)',
               'Catatan kinerja', 'Terverifikasi', 'Jam', 'Status pelaksanaan', 'Perlu perhatian'];
    $teks = static fn($v) => ['v' => (string) $v, 's' => XLSX_GAYA_TEKS];
    $angka = static fn($v) => ['v' => $v === null ? '' : (float) $v, 's' => XLSX_GAYA_TEKS_KANAN];
    $uang = static fn($v) => ['v' => (float) $v, 's' => XLSX_GAYA_ANGKA];
    $baris = [
        [['v' => 'Telusur Capaian Kinerja dan Anggaran', 's' => XLSX_GAYA_TEKS_TEBAL]],
        [['v' => $periode['nama'] . ' · s.d. triwulan ' . $tw . ' · ' . $cakupan . ' · dicetak ' . date('d/m/Y H:i'), 's' => XLSX_GAYA_BIASA]],
        [],
        array_map(static fn($k) => ['v' => $k, 's' => XLSX_GAYA_KEPALA], $kepala),
    ];
    foreach ($program as $p) {
        $baris[] = [$teks($p['unit']), $teks($p['kode_renop']), $teks($p['indikator_renop']), $teks($p['target_renop']), $teks($p['kode']), $teks($p['program']),
                    $teks($p['indikator_keluaran']), $teks($p['satuan']), $angka($p['target']), $angka($p['realisasi']),
                    $angka($p['capaian'] === null ? null : round($p['capaian'] * 100, 1)), $uang($p['pagu']), $uang($p['rencana']), $uang($p['dana']),
                    $angka($p['serapan'] === null ? null : round($p['serapan'] * 100, 1)), $angka(count($p['catatan'])), $angka($p['disetujui']), $angka(round($p['jam'], 1)),
                    $teks(TLS_STATUS[$p['status']][0]), $teks(implode('; ', array_column($p['tanda'], 1)))];
    }
    $lebar = array_combine(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T'],
                           [26, 14, 44, 18, 14, 46, 36, 10, 12, 12, 11, 17, 17, 17, 11, 10, 11, 8, 18, 40]);
    xlsx_kirim('telusur-capaian-anggaran-' . date('Ymd') . '.xlsx', [[
        'nama' => 'Telusur', 'baris' => $baris, 'lebar' => $lebar, 'bekukan' => 4, 'lanskap' => true, 'judul_cetak' => [4, 4],
    ]]);
}

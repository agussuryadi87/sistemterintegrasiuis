<?php

const INDUK_KOSONG = '(belum dikelompokkan)';

function rekap_daftar_induk(): array
{
    $daftar = array_column(rows(
        "SELECT DISTINCT u.induk
           FROM sirkat_unit u
           JOIN sirkat_rkat r         ON r.unit_id = u.id
           JOIN sirkat_periode p      ON p.id = r.periode_id AND p.status = 'aktif'
           JOIN sirkat_rkat_program pr ON pr.rkat_id = r.id
          WHERE u.induk IS NOT NULL AND u.induk <> ''
          ORDER BY u.induk"), 'induk');

    $adaKosong = (int) val(
        "SELECT COUNT(*)
           FROM sirkat_unit u
           JOIN sirkat_rkat r         ON r.unit_id = u.id
           JOIN sirkat_periode p      ON p.id = r.periode_id AND p.status = 'aktif'
           JOIN sirkat_rkat_program pr ON pr.rkat_id = r.id
          WHERE u.induk IS NULL OR u.induk = ''", [], 0) > 0;
    if ($adaKosong) {
        $daftar[] = INDUK_KOSONG;
    }
    return $daftar;
}

function rekap_daftar_jenis(): array
{
    return array_column(rows(
        "SELECT DISTINCT u.jenis
           FROM sirkat_unit u
           JOIN sirkat_rkat r         ON r.unit_id = u.id
           JOIN sirkat_periode p      ON p.id = r.periode_id AND p.status = 'aktif'
           JOIN sirkat_rkat_program pr ON pr.rkat_id = r.id
          WHERE u.jenis IS NOT NULL AND u.jenis <> ''
          ORDER BY u.jenis"), 'jenis');
}

function rekap_saringan(array $get): array
{
    $larikTeks = static fn($v): array => array_values(array_filter(
        is_array($v) ? $v : [$v],
        static fn($x) => is_string($x) && $x !== ''
    ));
    $tglSah = static function (string $v): string {
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : '';
    };
    $teks = static fn($v): string => is_string($v) ? trim($v) : '';

    $f = [
        'induk'  => $larikTeks($get['induk']  ?? []),
        'jenis'  => $larikTeks($get['jenis']  ?? []),
        'status' => $larikTeks($get['status'] ?? []),
        'pri'    => $larikTeks($get['pri']    ?? []),
        'dari'   => $tglSah($teks($get['dari']   ?? '')),
        'sampai' => $tglSah($teks($get['sampai'] ?? '')),
        'q'      => $teks($get['q'] ?? ''),
        'ditukar' => false,
    ];

    $f['induk']  = array_values(array_intersect($f['induk'],  rekap_daftar_induk()));
    $f['jenis']  = array_values(array_intersect($f['jenis'],  rekap_daftar_jenis()));
    $f['status'] = array_values(array_intersect($f['status'], array_keys(STATUS_DOK)));
    $f['pri']    = array_values(array_intersect($f['pri'],    array_keys(PRIORITAS)));

    if ($f['dari'] !== '' && $f['sampai'] !== '' && $f['dari'] > $f['sampai']) {
        [$f['dari'], $f['sampai']] = [$f['sampai'], $f['dari']];
        $f['ditukar'] = true;
    }
    return $f;
}

function rekap_ada_saringan(array $f): bool
{
    return $f['induk'] || $f['jenis'] || $f['status'] || $f['pri']
        || $f['dari'] !== '' || $f['sampai'] !== '' || $f['q'] !== '';
}

function rekap_ambil(array $f, int $periodeId): array
{
    $syarat = ['r.periode_id = ?'];
    $par    = [$periodeId];
    $isi    = static fn(array $d): string => implode(',', array_fill(0, count($d), '?'));

    if ($f['induk']) {
        $nyata  = array_values(array_filter($f['induk'], static fn($x) => $x !== INDUK_KOSONG));
        $kosong = count($nyata) !== count($f['induk']);
        $bagian = [];
        if ($nyata)  { $bagian[] = 'u.induk IN (' . $isi($nyata) . ')'; array_push($par, ...$nyata); }
        if ($kosong) { $bagian[] = "(u.induk IS NULL OR u.induk = '')"; }
        $syarat[] = '(' . implode(' OR ', $bagian) . ')';
    }
    if ($f['jenis'])  { $syarat[] = 'u.jenis IN ('  . $isi($f['jenis'])  . ')'; array_push($par, ...$f['jenis']); }
    if ($f['status']) { $syarat[] = 'r.status IN (' . $isi($f['status']) . ')'; array_push($par, ...$f['status']); }
    if ($f['q'] !== '') {
        $syarat[] = "(u.nama LIKE ? ESCAPE '!' OR pr.program LIKE ? ESCAPE '!'"
                  . " OR pr.kode_renop LIKE ? ESCAPE '!' OR pr.kode_program LIKE ? ESCAPE '!')";
        $s = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $f['q']) . '%';
        array_push($par, $s, $s, $s, $s);
    }
    if ($f['dari'] !== '' || $f['sampai'] !== '') {
        $sub = 'SELECT 1 FROM sirkat_program_tanggal pt WHERE pt.program_id = pr.id';
        if ($f['dari'] !== '')   { $sub .= ' AND pt.tanggal >= ?'; $par[] = $f['dari']; }
        if ($f['sampai'] !== '') { $sub .= ' AND pt.tanggal <= ?'; $par[] = $f['sampai']; }
        $syarat[] = 'EXISTS (' . $sub . ')';
    }

    $baris = rows(
        'SELECT u.id AS unit_id, u.nama AS unit, u.jenis, u.induk, r.status,
                pr.id AS program_id, pr.urut, pr.kode_renop, pr.kode_program, pr.program,
                COALESCE(ind.prioritas, "Non-Renop") AS prioritas,
                COALESCE(rb.total, 0)       AS anggaran,
                COALESCE(rb.jumlah_item, 0) AS jumlah_item
           FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r ON r.id = pr.rkat_id
           JOIN sirkat_unit u ON u.id = r.unit_id
           LEFT JOIN sirkat_ref_indikator ind ON ind.kode = pr.kode_renop
           LEFT JOIN (
                SELECT program_id, COUNT(*) AS jumlah_item,
                       SUM(jumlah) AS total
                  FROM sirkat_rab_item GROUP BY program_id
           ) rb ON rb.program_id = pr.id
          WHERE ' . implode(' AND ', $syarat) . '
          ORDER BY u.induk, u.nama, pr.urut',
        $par
    );

    if ($f['pri']) {
        $baris = array_values(array_filter($baris,
            static fn($b) => in_array($b['prioritas'], $f['pri'], true)));
    }
    return $baris;
}

function rekap_pohon(array $baris): array
{
    $pohon = [];
    foreach ($baris as $b) {
        $induk = $b['induk'] ?: 'Belum dikelompokkan';
        $uid   = (int) $b['unit_id'];
        if (!isset($pohon[$induk])) {
            $pohon[$induk] = ['total' => 0.0, 'program' => 0, 'item' => 0, 'unit' => []];
        }
        if (!isset($pohon[$induk]['unit'][$uid])) {
            $pohon[$induk]['unit'][$uid] = [
                'nama' => $b['unit'], 'jenis' => $b['jenis'], 'status' => $b['status'],
                'total' => 0.0, 'item' => 0, 'program' => [],
            ];
        }
        $n = (float) $b['anggaran'];
        $pohon[$induk]['total'] += $n;
        $pohon[$induk]['program']++;
        $pohon[$induk]['item'] += (int) $b['jumlah_item'];
        $pohon[$induk]['unit'][$uid]['total'] += $n;
        $pohon[$induk]['unit'][$uid]['item']  += (int) $b['jumlah_item'];
        $pohon[$induk]['unit'][$uid]['program'][] = $b;
    }
    uasort($pohon, static fn($a, $b) => $b['total'] <=> $a['total']);
    foreach ($pohon as &$g) {
        uasort($g['unit'], static fn($a, $b) => $b['total'] <=> $a['total']);
    }
    unset($g);
    return $pohon;
}

function rekap_tambah_unit_kosong(array $pohon, array $f, int $periodeId): array
{
    if ($f['status'] || $f['pri'] || $f['q'] !== '' || $f['dari'] !== '' || $f['sampai'] !== '') {
        return $pohon;
    }

    $syarat = ['u.aktif = 1'];
    $par    = [$periodeId, $periodeId];
    $isi    = static fn(array $d): string => implode(',', array_fill(0, count($d), '?'));

    if ($f['induk']) {
        $nyata  = array_values(array_filter($f['induk'], static fn($x) => $x !== INDUK_KOSONG));
        $bagian = [];
        if ($nyata) { $bagian[] = 'u.induk IN (' . $isi($nyata) . ')'; array_push($par, ...$nyata); }
        if (count($nyata) !== count($f['induk'])) { $bagian[] = "(u.induk IS NULL OR u.induk = '')"; }
        $syarat[] = '(' . implode(' OR ', $bagian) . ')';
    }
    if ($f['jenis']) { $syarat[] = 'u.jenis IN (' . $isi($f['jenis']) . ')'; array_push($par, ...$f['jenis']); }

    $kosong = rows(
        'SELECT u.id, u.nama, u.jenis, u.induk, r.status
           FROM sirkat_unit u
           LEFT JOIN sirkat_rkat r ON r.unit_id = u.id AND r.periode_id = ?
          WHERE NOT EXISTS (
                SELECT 1 FROM sirkat_rkat_program pr
                  JOIN sirkat_rkat r2 ON r2.id = pr.rkat_id
                 WHERE r2.unit_id = u.id AND r2.periode_id = ?)
            AND ' . implode(' AND ', $syarat),
        $par
    );

    foreach ($kosong as $u) {
        $induk = $u['induk'] ?: 'Belum dikelompokkan';
        $pohon[$induk] ??= ['total' => 0.0, 'program' => 0, 'item' => 0, 'unit' => []];
        $pohon[$induk]['unit'][(int) $u['id']] = [
            'nama' => $u['nama'], 'jenis' => $u['jenis'], 'status' => $u['status'] ?: 'draft',
            'total' => 0.0, 'item' => 0, 'program' => [], 'kosong' => true,
        ];
    }
    return $pohon;
}

function rekap_per_tw(array $baris): array
{
    $per = array_fill_keys(array_keys(TRIWULAN), 0.0);
    $per['belum'] = 0.0;
    if (!$baris) {
        return $per;
    }
    $ids = array_column($baris, 'program_id');
    foreach (rows(
        'SELECT COALESCE(NULLIF(TRIM(tw_penarikan), ""), "belum") AS tw,
                SUM(jumlah) AS n
           FROM sirkat_rab_item WHERE program_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
          GROUP BY tw',
        $ids
    ) as $t) {
        $kunci = isset($per[$t['tw']]) ? $t['tw'] : 'belum';
        $per[$kunci] += (float) $t['n'];
    }
    return $per;
}

function rekap_rab_item(array $programId): array
{
    $programId = array_values(array_unique(array_map('intval', $programId)));
    if (!$programId) {
        return [];
    }

    $isi  = implode(',', array_fill(0, count($programId), '?'));
    $baris = rows(
        'SELECT ri.id, ri.program_id, ri.urut, ri.kelompok, ri.uraian, ri.volume,
                ri.satuan, ri.harga_satuan, ri.frekuensi, ri.tw_penarikan,
                ri.acuan_sbm, ri.jumlah,
                s.kode AS sbm_kode
           FROM sirkat_rab_item ri
           LEFT JOIN sirkat_ref_sbm s ON s.id = ri.sbm_id
          WHERE ri.program_id IN (' . $isi . ')
          ORDER BY ri.program_id, ri.urut, ri.id',
        $programId
    );

    $per = [];
    foreach ($baris as $b) {
        $per[(int) $b['program_id']][] = $b;
    }
    return $per;
}

function ringkasan_data(int $rkatId, array $g): array
{
    $cari   = trim((string) ($g['q'] ?? ''));
    $dari   = trim((string) ($g['dari'] ?? ''));
    $sampai = trim((string) ($g['sampai'] ?? ''));

    $program = program_list($rkatId);
    $semula  = count($program);

    $item = rekap_rab_item(array_column($program, 'id'));

    if ($cari !== '') {
        $kunci   = mb_strtolower($cari);
        $program = array_values(array_filter($program, static function (array $p) use ($kunci, $item): bool {
            foreach (['kode_renop', 'kode_program', 'program', 'baseline', 'mekanisme',
                      'kpi', 'indikator_keluaran', 'pic_program'] as $m) {
                if (str_contains(mb_strtolower((string) ($p[$m] ?? '')), $kunci)) { return true; }
            }
            if (str_contains(mb_strtolower(pic_tampil($p)), $kunci)) { return true; }
            foreach ($item[(int) $p['id']] ?? [] as $it) {
                if (str_contains(mb_strtolower((string) ($it['uraian'] ?? '')), $kunci)) { return true; }
            }
            return false;
        }));
    }

    $tanggal = tanggal_program(array_column($program, 'id'));

    if ($dari !== '' || $sampai !== '') {
        $program = array_values(array_filter($program, static function (array $p) use ($tanggal, $dari, $sampai): bool {
            foreach ($tanggal[(int) $p['id']] ?? [] as $t) {
                if ($dari !== ''   && $t['tanggal'] < $dari)   { continue; }
                if ($sampai !== '' && $t['tanggal'] > $sampai) { continue; }
                return true;
            }
            return false;
        }));
    }

    $laporan = laporan_program(array_column($program, 'id'));

    $baris = [];
    $n = 0;
    foreach ($program as $p) {
        $pid    = (int) $p['id'];
        $daftar = $item[$pid] ?? [];
        if (!$daftar) { $daftar = [null]; }

        $urut  = 0;
        $huruf = 'a';
        foreach ($daftar as $it) {
            $urut++;
            $awal = $urut === 1;
            if ($awal) { $n++; }

            $aktivitas = trim((string) ($it['uraian'] ?? ''));
            if ($awal && mb_strtolower($aktivitas)
                         === mb_strtolower(trim((string) $p['program']))) {
                $aktivitas = '';
            }

            $baris[] = [
                'awal'      => $awal,
                'akhir'     => $urut === count($daftar),
                'label'     => $awal ? (string) $n : $huruf,
                'program'   => $p,
                'item'      => $it,
                'aktivitas' => $aktivitas,
                'tanggal'   => $awal ? ($tanggal[$pid] ?? []) : [],
                'tanggal_program' => $tanggal[$pid] ?? [],
                'laporan'   => $laporan[$pid] ?? null,
            ];
            if (!$awal) { $huruf++; }
        }
    }

    $total       = 0.0;
    $ditolak     = 0;
    $nilaiTolak  = 0.0;
    foreach ($program as $p) {
        $nilai = (float) $p['total_anggaran'];
        if ((string) ($p['status_komite'] ?? '') === 'tolak') {
            $ditolak++;
            $nilaiTolak += $nilai;
            continue;
        }
        $total += $nilai;
    }

    return [
        'program'   => $program,
        'baris'     => $baris,
        'total'     => $total,
        'ditolak'      => $ditolak,
        'nilai_tolak'  => $nilaiTolak,
        'semula'    => $semula,
        'tersaring' => $cari !== '' || $dari !== '' || $sampai !== '',
        'cari'      => $cari,
        'dari'      => $dari,
        'sampai'    => $sampai,
    ];
}

function ringkasan_blok(int $rkatId, array $data): array
{
    $rincian = rab_per_program(rab_list($rkatId));

    $info = [];
    foreach ($data['baris'] as $b) {
        if ($b['awal']) { $info[(int) $b['program']['id']] = $b; }
    }

    $blok = [];
    foreach ($data['program'] as $p) {
        $pid   = (int) $p['id'];
        $susun = $rincian[$pid] ?? ['pakai_kegiatan' => false, 'grup' => []];

        $baris = [];
        foreach ($susun['grup'] as $grup) {
            if ($susun['pakai_kegiatan']) {
                $baris[] = [
                    'jenis'    => 'kegiatan',
                    'huruf'    => $grup['huruf'],
                    'nama'     => $grup['nama'],
                    'item'     => count($grup['item']),
                    'subtotal' => array_sum(array_map(static fn($x) => (float) $x['jumlah'], $grup['item'])),
                ];
            }
            $n = 0;
            foreach ($grup['item'] as $it) {
                $baris[] = ['jenis' => 'item', 'no' => ++$n, 'it' => $it];
            }
        }
        if (!$baris) { $baris[] = ['jenis' => 'kosong']; }
        $baris[] = ['jenis' => 'total'];

        $blok[] = [
            'program'         => $p,
            'label'           => (string) ($info[$pid]['label'] ?? ''),
            'tanggal'         => $info[$pid]['tanggal'] ?? [],
            'tanggal_program' => $info[$pid]['tanggal_program'] ?? [],
            'laporan'         => $info[$pid]['laporan'] ?? null,
            'pakai_kegiatan'  => $susun['pakai_kegiatan'],
            'tolak'           => (string) ($p['status_komite'] ?? '') === 'tolak',
            'baris'           => $baris,
        ];
    }
    return $blok;
}

function ringkasan_kolom(): array
{
    return ['No', 'Kode Renop', 'Nama Program', 'Baseline', 'Tahapan Aktivitas',
            'KPI', 'PIC', 'JWD (Jam)', 'Waktu Pelaksanaan',
            'Uraian Item Biaya', 'Volume', 'Satuan', 'Harga Satuan',
            'Frekwensi (Kegiatan)', 'Jumlah',
            'Saran Perbaikan', 'Catatan Keputusan', 'Keputusan Komite'];
}

function ringkasan_tanggal(array $daftar): array
{
    $teks = [];
    foreach ($daftar as $t) {
        $teks[] = tanggal_id($t['tanggal']) . ($t['perkiraan'] ? '*' : '');
    }
    return $teks;
}

function rekap_ringkas_saringan(array $f): string
{
    $bagian = [];
    if ($f['induk'])  { $bagian[] = 'Fakultas/Lembaga: ' . implode(', ', $f['induk']); }
    if ($f['jenis'])  { $bagian[] = 'Jenis unit: ' . implode(', ', $f['jenis']); }
    if ($f['pri'])    { $bagian[] = 'Prioritas: ' . implode(', ', $f['pri']); }
    if ($f['status']) {
        $bagian[] = 'Status: ' . implode(', ', array_map(
            static fn($s) => STATUS_DOK[$s]['label'] ?? $s, $f['status']));
    }
    if ($f['dari'] !== '' || $f['sampai'] !== '') {
        $bagian[] = 'Tanggal kegiatan: '
            . ($f['dari'] !== '' ? tanggal_id($f['dari']) : 'awal')
            . ' s.d. ' . ($f['sampai'] !== '' ? tanggal_id($f['sampai']) : 'akhir');
    }
    if ($f['q'] !== '') { $bagian[] = 'Kata kunci: "' . $f['q'] . '"'; }

    return $bagian ? implode(' · ', $bagian) : 'Tanpa saringan, seluruh unit perencana';
}

<?php

const BA_DIKECUALIKAN = ['Templat Unit Fakultas (belum ditetapkan)'];

function ba_susunan(): array
{
    return [
        ['label' => 'Rektorat',     'induk' => [],
         'unit' => ['Rektor', 'Wakil Rektor I', 'Wakil Rektor II', 'Wakil Rektor III']],
        ['label' => 'BAAK',         'induk' => ['Biro Administrasi Akademik dan Kemahasiswaan (BAAK)'], 'unit' => []],
        ['label' => 'BAUK',         'induk' => ['Biro Administrasi Umum dan Keuangan (BAUK)'],          'unit' => []],
        ['label' => 'BKAK',         'induk' => ['Biro Kemahasiswaan, Alumni dan Karir (BKAK)'],         'unit' => []],
        ['label' => 'Perpustakaan', 'induk' => [],                                                     'unit' => ['Kepala Perpustakaan']],
        ['label' => 'LPMI',         'induk' => ['Lembaga Penjaminan Mutu Internal (LPMI)'],             'unit' => []],
        ['label' => 'LPPM',         'induk' => ['Lembaga Penelitian dan Pengabdian Masyarakat (LPPM)'], 'unit' => []],
        ['label' => 'LPTI',         'induk' => ['Lembaga Pengembangan Teknologi Informasi (LPTI)'],     'unit' => []],
        ['label' => 'FEB',          'induk' => ['Fakultas Ekonomi dan Bisnis (FEB)'],                   'unit' => []],
        ['label' => 'FST',          'induk' => ['Fakultas Sains dan Teknologi (FST)'],                  'unit' => []],
        ['label' => 'FIKES',        'induk' => ['Fakultas Ilmu Kesehatan (FIKes)'],                     'unit' => []],
    ];
}

function ba_hitung(int $periodeId): array
{
    // Penetapan anggaran tidak memuat program yang sudah ditolak komite.
    $unit = rows(
        'SELECT u.id, u.nama, u.induk,
                COALESCE(SUM(ri.jumlah), 0) AS anggaran,
                COUNT(DISTINCT pr.id) AS jumlah_program
           FROM sirkat_unit u
           LEFT JOIN sirkat_rkat r          ON r.unit_id = u.id AND r.periode_id = ?
           LEFT JOIN sirkat_rkat_program pr ON pr.rkat_id = r.id AND pr.status_komite <> "tolak"
           LEFT JOIN sirkat_rab_item ri     ON ri.program_id = pr.id
          GROUP BY u.id, u.nama, u.induk
          ORDER BY u.nama',
        [$periodeId]
    );
    $ditolak = row(
        'SELECT COUNT(DISTINCT pr.id) AS program, COALESCE(SUM(ri.jumlah), 0) AS anggaran
           FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r ON r.id = pr.rkat_id AND r.periode_id = ?
           LEFT JOIN sirkat_rab_item ri ON ri.program_id = pr.id
          WHERE pr.status_komite = "tolak"',
        [$periodeId]
    );

    $susunan = ba_susunan();

    $pemilik = [];
    foreach ($susunan as $i => $s) {
        foreach ($s['unit'] as $nama) {
            foreach ($unit as $u) {
                if ($u['nama'] === $nama) { $pemilik[(int) $u['id']] = $i; }
            }
        }
    }
    foreach ($susunan as $i => $s) {
        if (!$s['induk']) { continue; }
        foreach ($unit as $u) {
            $id = (int) $u['id'];
            if (isset($pemilik[$id])) { continue; }
            if (in_array((string) $u['induk'], $s['induk'], true)) { $pemilik[$id] = $i; }
        }
    }

    $baris = [];
    foreach ($susunan as $i => $s) {
        $baris[$i] = [
            'label'          => $s['label'],
            'anggaran'       => 0.0,
            'jumlah_unit'    => 0,
            'jumlah_program' => 0,
            'unit'           => [],
        ];
    }

    $takTercakup  = [];
    $dikecualikan = [];

    foreach ($unit as $u) {
        $id = (int) $u['id'];
        if (isset($pemilik[$id])) {
            $i = $pemilik[$id];
            $baris[$i]['anggaran']       += (float) $u['anggaran'];
            $baris[$i]['jumlah_unit']    += 1;
            $baris[$i]['jumlah_program'] += (int) $u['jumlah_program'];
            $baris[$i]['unit'][]          = ['nama' => $u['nama'], 'anggaran' => (float) $u['anggaran']];
            continue;
        }
        if (in_array((string) $u['induk'], BA_DIKECUALIKAN, true)) {
            $dikecualikan[] = $u;
            continue;
        }
        $takTercakup[] = $u;
    }

    $total = 0.0;
    foreach ($baris as $b) { $total += $b['anggaran']; }

    $genting = array_values(array_filter(
        array_merge($takTercakup, $dikecualikan),
        static fn(array $u): bool => (float) $u['anggaran'] > 0
    ));

    return [
        'baris'                   => array_values($baris),
        'total'                   => $total,
        'tak_tercakup'            => $takTercakup,
        'tak_tercakup_beranggaran' => $genting,
        'dikecualikan'            => $dikecualikan,
        'ditolak'                 => ['program' => (int) ($ditolak['program'] ?? 0), 'anggaran' => (float) ($ditolak['anggaran'] ?? 0)],
    ];
}

function terbilang(float $n): string
{
    $n = (int) round(abs($n));
    if ($n === 0) { return 'Nol'; }

    $angka = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima',
              'Enam', 'Tujuh', 'Delapan', 'Sembilan'];

    $kecil = static function (int $x) use ($angka, &$kecil): string {
        if ($x < 10)  { return $angka[$x]; }
        if ($x < 20)  {
            if ($x === 10) { return 'Sepuluh'; }
            if ($x === 11) { return 'Sebelas'; }
            return $angka[$x - 10] . ' Belas';
        }
        if ($x < 100) {
            $p = intdiv($x, 10); $s = $x % 10;
            return $angka[$p] . ' Puluh' . ($s ? ' ' . $angka[$s] : '');
        }
        $r = intdiv($x, 100); $s = $x % 100;
        $awal = $r === 1 ? 'Seratus' : $angka[$r] . ' Ratus';
        return $awal . ($s ? ' ' . $kecil($s) : '');
    };

    $skala = [
        1000000000000 => 'Triliun',
        1000000000    => 'Milyar',
        1000000       => 'Juta',
        1000          => 'Ribu',
    ];

    $keluar = [];
    foreach ($skala as $nilai => $nama) {
        if ($n < $nilai) { continue; }
        $bagian = intdiv($n, $nilai);
        $n     %= $nilai;
        $keluar[] = ($nilai === 1000 && $bagian === 1) ? 'Seribu'
                                                       : $kecil($bagian) . ' ' . $nama;
    }
    if ($n > 0) { $keluar[] = $kecil($n); }

    return implode(' ', $keluar);
}

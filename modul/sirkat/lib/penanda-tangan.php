<?php

const PENANDA_TANGAN = [
    'rektor' => [
        'nama'  => 'Assoc. Prof. Dr. Ir. Larisang, MT., IPU, ASEAN Eng',
        'nomor' => 'NIP. 196505132005011001',
    ],
    'wakil_rektor_2' => [
        'nama'  => 'Dr. Andi Auliya Ramadhany, S.E., M.Ak',
        'nomor' => 'NUP. 777 0913 593',
    ],
    'lpmi' => [
        'nama'  => 'Roni Saputra, S.Si., M.Si',
        'nomor' => 'NUP. 777 0116 613',
    ],
    'kabid_perencanaan' => [
        'nama'  => 'Agus Suryadi,  S.Kom., M.Kom',
        'nomor' => 'NUP. 777 1120 711',
    ],
    'kabid_pengabdian' => [
        'nama'  => 'Ir. Khoerun Nisa Safitri, S.T., M.T',
        'nomor' => 'NUP. 777 0722 778',
    ],
    'kabid_hki' => [
        'nama'  => 'Nanda Jarti, S.Kom, M.Kom',
        'nomor' => 'NUP. 7770124830',
    ],
    'kabid_dokumen_mutu' => [
        'nama'  => 'Assoc. Prof. Dr. Novi Hendri Adi, S.Pd., M.Pd.T',
        'nomor' => 'NUP. 777 1019 684',
    ],

    'ketua_komite' => ['nama' => '', 'nomor' => ''],
];

const PENANDA_TANGAN_UNIT = [
    'Rektor'                                    => 'rektor',
    'Wakil Rektor II'                           => 'wakil_rektor_2',
    'Kabid Perencanaan dan Pengembangan (BAUK)' => 'kabid_perencanaan',
    'Kabid Pengabdian kepada Masyarakat (LPPM)' => 'kabid_pengabdian',
    'Kabid HKI dan Publikasi (LPPM)'            => 'kabid_hki',
    'Kabid Dokumen Mutu dan Akreditasi (LPMI)'  => 'kabid_dokumen_mutu',
];

const LABEL_PENANDA_TETAP = [
    'rektor'             => 'Rektor',
    'wakil_rektor_2'     => 'Wakil Rektor II',
    'lpmi'               => 'Kepala LPMI',
    'ketua_komite'       => 'Ketua Komite Pemeriksa',
    'kabid_perencanaan'  => 'Kabid Perencanaan dan Pengembangan (BAUK)',
    'kabid_pengabdian'   => 'Kabid Pengabdian kepada Masyarakat (LPPM)',
    'kabid_hki'          => 'Kabid HKI dan Publikasi (LPPM)',
    'kabid_dokumen_mutu' => 'Kabid Dokumen Mutu dan Akreditasi (LPMI)',
];

function berkas_penanda_tangan(): string
{
    return APP_ROOT . '/data/penanda-tangan.json';
}

function data_penanda_tangan(): array
{
    $isi  = @file_get_contents(berkas_penanda_tangan());
    $data = $isi === false ? null : json_decode($isi, true);
    $data = is_array($data) ? $data : [];

    return [
        'tetap' => is_array($data['tetap'] ?? null) ? $data['tetap'] : [],
        'unit'  => is_array($data['unit'] ?? null) ? $data['unit'] : [],
    ];
}

function simpan_penanda_tangan(array $tetap, array $unit): bool
{
    $bersih = static function (array $sumber): array {
        $hasil = [];
        foreach ($sumber as $k => $v) {
            $nama  = trim(preg_replace('/\s+/u', ' ', (string) ($v['nama'] ?? '')));
            $nomor = trim(preg_replace('/\s+/u', ' ', (string) ($v['nomor'] ?? '')));
            if ($nama !== '') {
                $hasil[(string) $k] = [
                    'nama'  => mb_substr($nama, 0, 150),
                    'nomor' => mb_substr($nomor, 0, 60),
                ];
            }
        }
        return $hasil;
    };

    $data = [
        'tetap' => array_filter(
            array_intersect_key($bersih($tetap), PENANDA_TANGAN),
            static fn($v, $k) => $v !== ['nama' => trim(PENANDA_TANGAN[$k]['nama']), 'nomor' => PENANDA_TANGAN[$k]['nomor']],
            ARRAY_FILTER_USE_BOTH
        ),
        'unit'  => array_filter($bersih($unit), static fn($k) => ctype_digit((string) $k), ARRAY_FILTER_USE_KEY),
    ];

    $gagang = @fopen(berkas_penanda_tangan(), 'c+');
    if (!$gagang) {
        return false;
    }
    flock($gagang, LOCK_EX);
    ftruncate($gagang, 0);
    rewind($gagang);
    $ok = fwrite($gagang, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
    fflush($gagang);
    flock($gagang, LOCK_UN);
    fclose($gagang);

    return $ok;
}

function penanda_tangan(?string $kunci): ?array
{
    if ($kunci === null || !isset(PENANDA_TANGAN[$kunci])) {
        return null;
    }
    $t = data_penanda_tangan()['tetap'][$kunci] ?? PENANDA_TANGAN[$kunci];
    return trim($t['nama']) === '' ? null : $t;
}

function penanda_tangan_unit(?string $namaUnit): ?string
{
    $nama = trim((string) $namaUnit);
    return PENANDA_TANGAN_UNIT[$nama] ?? null;
}

function penanda_tangan_unit_id(int $unitId, ?string $namaUnit): ?array
{
    $t = data_penanda_tangan()['unit'][$unitId] ?? null;
    if ($t && trim((string) ($t['nama'] ?? '')) !== '') {
        return $t;
    }
    return penanda_tangan(penanda_tangan_unit($namaUnit));
}

function blok_ttd(array|string|null $kunci, string $kelas = 'nama'): string
{
    $t = is_array($kunci) ? $kunci : penanda_tangan($kunci);

    if ($t === null) {
        return '<div class="' . e($kelas) . '">(&nbsp;'
             . str_repeat('.', 37) . '&nbsp;)</div>';
    }

    return '<div class="' . e($kelas) . '">'
         . '<span class="ttd-nama">' . e($t['nama']) . '</span>'
         . ($t['nomor'] !== ''
             ? '<br><span class="ttd-nomor">' . e($t['nomor']) . '</span>'
             : '')
         . '</div>';
}

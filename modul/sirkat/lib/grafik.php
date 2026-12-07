<?php

function grafik_donat(array $data, string $judul = '', int $ukuran = 200, int $tebal = 28,
                      ?string $tengah = null, bool $rupiah = false): string
{
    $total = 0.0;
    foreach ($data as $d) {
        $total += (float) $d['nilai'];
    }
    if ($total <= 0) {
        return '<div class="grafik-kosong">Belum ada data untuk ditampilkan.</div>';
    }

    $r     = ($ukuran - $tebal) / 2;
    $pusat = $ukuran / 2;
    $keliling = 2 * M_PI * $r;
    $celah = 2.0;

    $svg = '<svg class="grafik-donat" viewBox="0 0 ' . $ukuran . ' ' . $ukuran . '"'
         . ' width="' . $ukuran . '" height="' . $ukuran . '" role="img">'
         . '<circle cx="' . $pusat . '" cy="' . $pusat . '" r="' . $r . '" fill="none"'
         . ' stroke="var(--garis)" stroke-width="' . $tebal . '"/>';

    $geser = 0.0;
    foreach ($data as $d) {
        $nilai = (float) $d['nilai'];
        if ($nilai <= 0) {
            continue;
        }
        $panjang = $keliling * $nilai / $total;
        $tampak  = max(0.5, $panjang - $celah);

        $svg .= '<circle cx="' . $pusat . '" cy="' . $pusat . '" r="' . $r . '" fill="none"'
              . ' stroke="' . e($d['warna']) . '" stroke-width="' . $tebal . '"'
              . ' stroke-dasharray="' . round($tampak, 2) . ' ' . round($keliling - $tampak, 2) . '"'
              . ' stroke-dashoffset="' . round(-$geser, 2) . '"'
              . ' transform="rotate(-90 ' . $pusat . ' ' . $pusat . ')">'
              . '<title>' . e($d['label']) . ': '
              . ($rupiah ? rupiah($nilai) : angka($nilai)) . ' ('
              . persen($nilai / $total) . ')</title></circle>';
        $geser += $panjang;
    }

    $svg .= '<text x="' . $pusat . '" y="' . ($pusat - ($judul !== '' ? 4 : -6)) . '"'
          . ' class="angka-pusat' . ($tengah !== null ? ' ringkas' : '') . '" text-anchor="middle">'
          . e($tengah ?? angka($total)) . '</text>';
    if ($judul !== '') {
        $svg .= '<text x="' . $pusat . '" y="' . ($pusat + 16) . '"'
              . ' class="ket-pusat" text-anchor="middle">' . e($judul) . '</text>';
    }

    return $svg . '</svg>';
}

function grafik_legenda(array $data, bool $rupiah = false): string
{
    $total = 0.0;
    foreach ($data as $d) {
        $total += (float) $d['nilai'];
    }

    $html = '<ul class="grafik-legenda">';
    foreach ($data as $d) {
        $nilai = (float) $d['nilai'];
        $html .= '<li' . ($nilai > 0 ? '' : ' class="nol"') . '>'
               . '<i style="background:' . e($d['warna']) . '"></i>'
               . '<span class="nm">' . e($d['label']) . '</span>'
               . '<b>' . ($rupiah ? rupiah_ringkas($nilai) : angka($nilai)) . '</b>'
               . '<em>' . ($total > 0 ? persen($nilai / $total, 0) : '0%') . '</em>'
               . '</li>';
    }
    return $html . '</ul>';
}

function grafik_batang(array $data, bool $rupiah = false, ?float $maksTetap = null): string
{
    $maks = (float) ($maksTetap ?? 0);
    if ($maksTetap === null) {
        foreach ($data as $d) {
            $maks = max($maks, (float) $d['nilai']);
        }
    }
    if ($maks <= 0) {
        return '<div class="grafik-kosong">Belum ada data untuk ditampilkan.</div>';
    }

    $html = '<div class="grafik-batang">';
    foreach ($data as $d) {
        $nilai = (float) $d['nilai'];
        $html .= '<div class="baris">'
               . '<div class="atas">'
               . '<span class="nm">' . e($d['label']) . '</span>'
               . '<span class="nilai">'
               . e($d['teks'] ?? ($rupiah ? rupiah($nilai) : angka($nilai)))
               . (isset($d['sub']) ? ' <em>' . e($d['sub']) . '</em>' : '')
               . '</span></div>'
               . '<div class="jalur"><span style="width:' . round(min(1, $nilai / $maks) * 100, 2) . '%;'
               . 'background:' . e($d['warna'] ?? 'var(--merek-500)') . '"></span></div>'
               . '</div>';
    }
    return $html . '</div>';
}

function grafik_kolom(array $data, bool $rupiah = true, int $tinggi = 190): string
{
    $maks = 0.0;
    foreach ($data as $d) {
        $maks = max($maks, (float) $d['nilai']);
    }
    if ($maks <= 0) {
        return '<div class="grafik-kosong">Belum ada data untuk ditampilkan.</div>';
    }

    $n       = max(1, count($data));
    $lebar   = 100 / $n;
    $areaBar = $tinggi - 46;

    $html = '<div class="grafik-kolom" style="height:' . $tinggi . 'px">';
    foreach ($data as $d) {
        $nilai = (float) $d['nilai'];
        $tinggiBar = $maks > 0 ? max(2, (int) round($nilai / $maks * $areaBar)) : 2;
        $html .= '<div class="kolom" style="width:' . round($lebar, 3) . '%">'
               . '<span class="nilai">' . ($rupiah ? rupiah_ringkas($nilai) : angka($nilai)) . '</span>'
               . '<span class="bar" style="height:' . $tinggiBar . 'px;'
               . 'background:' . e($d['warna'] ?? 'var(--merek-500)') . '"'
               . ' title="' . e($d['label']) . ': '
               . ($rupiah ? rupiah($nilai) : angka($nilai)) . '"></span>'
               . '<span class="label">' . e($d['label']) . '</span>'
               . '</div>';
    }
    return $html . '<div class="dasar"></div></div>';
}

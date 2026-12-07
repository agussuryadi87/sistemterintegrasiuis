<?php
/**
 * KOMPONEN BERANDA UIS — dipakai Beranda SIM Kinerja dan SIRKAT supaya identitas visualnya sama:
 * pita identitas, tombol pintas, kartu indikator, panel, dan grafik sederhana (HTML/CSS, tanpa pustaka luar).
 * Hanya memakai e(); ikon dikirim pemanggil dalam bentuk HTML jadi (ikon tiap modul berbeda).
 */

const BU_WARNA = ['biru' => '#2468d8', 'hijau' => '#0f8a5f', 'ungu' => '#6a4ce2', 'jingga' => '#d9700d', 'merah' => '#c53030', 'toska' => '#0e7c86', 'mawar' => '#b83280', 'emas' => '#b7860b', 'abu' => '#7b8494'];

function bu_warna(string $nama): string
{
    return BU_WARNA[$nama] ?? $nama;
}

/** Lembar gaya & skrip jam; $akar = alamat folder aplikasi relatif dari modul (mis. base_url('../..')). */
function bu_aset(string $akar): string
{
    $css = __DIR__ . '/../assets/css/beranda-uis.css';
    $js = __DIR__ . '/../assets/js/beranda-uis.js';
    return '<link rel="stylesheet" href="' . e($akar . '/assets/css/beranda-uis.css?v=' . (int) @filemtime($css)) . '">'
         . '<script defer src="' . e($akar . '/assets/js/beranda-uis.js?v=' . (int) @filemtime($js)) . '"></script>';
}

function bu_salam(): string
{
    $jam = (int) (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('G');
    return $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam'));
}

/**
 * Pita identitas. $o: logo, sistem, nama, sub, chip => [[ikonHtml, teks]], aksi => [[url, ikonHtml, teks, utama]]
 */
function bu_kepala(array $o): string
{
    $kini = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][(int) $kini->format('w')];
    $bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][(int) $kini->format('n') - 1];
    $s = '<header class="bu-kepala"><div class="bu-identitas"><span class="bu-logo"><img src="' . e($o['logo']) . '" alt="Logo Universitas Ibnu Sina"></span>'
       . '<div><span class="bu-sistem">Universitas Ibnu Sina · ' . e($o['sistem']) . '</span><h1>' . e(bu_salam()) . ', ' . e($o['nama']) . '</h1>'
       . ($o['sub'] !== '' ? '<p>' . e($o['sub']) . '</p>' : '') . '</div></div>'
       . '<div class="bu-jam" id="buJam"><span data-bu="hari">' . e($hari) . '</span><b><span data-bu="jam">' . e($kini->format('H:i')) . '</span><small>WIB</small></b>'
       . '<span data-bu="tanggal">' . e($kini->format('j') . ' ' . $bulan . ' ' . $kini->format('Y')) . '</span></div>';
    $s .= '<div class="bu-bawah">';
    if (!empty($o['chip'])) {
        $s .= '<div class="bu-chips">';
        foreach ($o['chip'] as [$ikon, $teks]) {
            $s .= '<span class="bu-chip">' . $ikon . '<span>' . e($teks) . '</span></span>';
        }
        $s .= '</div>';
    }
    $s .= '<div class="bu-aksi">';
    foreach ($o['aksi'] ?? [] as [$url, $ikon, $teks, $utama]) {
        $s .= '<a class="bu-tombol' . ($utama ? ' bu-primer' : '') . '" href="' . e($url) . '">' . $ikon . '<span>' . e($teks) . '</span></a>';
    }
    return $s . '</div></div></header>';
}

/** Tombol pintas ke fitur yang paling sering dipakai: [url, ikonHtml, label, keterangan (hanya muncul saat disorot), warna, lencana] */
function bu_pintas(array $daftar): string
{
    if (!$daftar) {
        return '';
    }
    $s = '<nav class="bu-pintas" aria-label="Pintasan">';
    foreach ($daftar as [$url, $ikon, $label, $ket, $warna, $lencana]) {
        $s .= '<a href="' . e($url) . '" title="' . e($ket) . '" style="--c:' . bu_warna($warna) . '"><span class="bu-ik">' . $ikon . '</span><span class="bu-pintas-teks"><b>' . e($label) . '</b></span>'
            . ((string) $lencana !== '' && (string) $lencana !== '0' ? '<em>' . e($lencana) . '</em>' : '') . '</a>';
    }
    return $s . '</nav>';
}

/** Kartu indikator utama: [url, warna, ikonHtml, label, nilai, keterangan, meter(0..1|null)] */
function bu_kpi(array $daftar): string
{
    $s = '<section class="bu-kpi" data-n="' . count($daftar) . '">';
    foreach ($daftar as [$url, $warna, $ikon, $label, $nilai, $ket, $meter]) {
        $s .= '<a class="bu-kartu" href="' . e($url) . '" style="--c:' . bu_warna($warna) . '"><span class="bu-kartu-label">' . $ikon . '<span>' . e($label) . '</span></span>'
            . '<b' . (mb_strlen((string) $nilai) > 8 ? ' class="panjang"' : '') . '>' . e($nilai) . '</b>'
            . ($meter !== null ? '<span class="bu-meter" role="img" aria-label="' . e(round($meter * 100, 1)) . ' persen"><i style="width:' . round(max(0, min(1, $meter)) * 100, 1) . '%"></i></span>' : '')
            . ($ket !== '' ? '<small>' . e($ket) . '</small>' : '') . '</a>';
    }
    return $s . '</section>';
}

function bu_panel_awal(string $judul, string $ket = '', string $aksi = '', string $ikon = '', string $warna = 'biru'): string
{
    return '<section class="bu-panel" style="--c:' . bu_warna($warna) . '"><header>' . ($ikon !== '' ? '<span class="bu-ik">' . $ikon . '</span>' : '')
         . '<div><h2>' . e($judul) . '</h2>' . ($ket !== '' ? '<p>' . e($ket) . '</p>' : '') . '</div>' . ($aksi !== '' ? '<span class="bu-panel-aksi">' . $aksi . '</span>' : '') . '</header>';
}

function bu_panel_akhir(): string
{
    return '</section>';
}

function bu_tautan(string $url, string $teks): string
{
    return '<a class="bu-tautan" href="' . e($url) . '">' . e($teks) . ' →</a>';
}

function bu_kosong(string $teks, string $aksi = ''): string
{
    return '<div class="bu-kosong"><p>' . e($teks) . '</p>' . $aksi . '</div>';
}

/** Batang status bertumpuk + legenda berangka. $bagian: [[label, jumlah, warna, url?]] */
function bu_status(string $judul, array $bagian, string $satuan = ''): string
{
    $total = array_sum(array_column($bagian, 1));
    $s = '<div class="bu-status"><div class="bu-status-judul"><span>' . e($judul) . '</span><b>' . number_format($total, 0, ',', '.') . ($satuan !== '' ? ' <small>' . e($satuan) . '</small>' : '') . '</b></div><div class="bu-tumpuk-h" role="img" aria-label="' . e($judul) . '">';
    if ($total > 0) {
        foreach ($bagian as [$label, $n, $warna]) {
            if ($n > 0) {
                $s .= '<i style="flex:' . (int) $n . ' 0 0;background:' . bu_warna($warna) . '" title="' . e($label . ': ' . $n) . '"></i>';
            }
        }
    }
    $s .= '</div><ul class="bu-legenda">';
    foreach ($bagian as $b) {
        [$label, $n, $warna] = $b;
        $isi = '<i style="background:' . bu_warna($warna) . '"></i><span>' . e($label) . '</span><b>' . number_format($n, 0, ',', '.') . '</b>';
        $s .= '<li>' . (!empty($b[3]) && $n > 0 ? '<a href="' . e($b[3]) . '">' . $isi . '</a>' : $isi) . '</li>';
    }
    return $s . '</ul></div>';
}

/** Grafik kolom satu deret: [[label, nilai(float|null), teks, sorot(bool), judulKursor]] ; $maks = tinggi penuh. */
function bu_kolom(array $data, float $maks, ?float $garis = null, string $labelGaris = '', string $warna = 'biru'): string
{
    $maks = max($maks, 0.000001);
    $s = '<div class="bu-kolom" style="--c:' . bu_warna($warna) . '">';
    if (!array_filter(array_column($data, 1), fn($n) => $n > 0)) {
        $s .= '<p class="bu-kolom-catatan">Belum ada angka yang bisa digambar.</p>';
    }
    if ($garis !== null && $garis <= $maks) {
        $s .= '<span class="bu-garis" style="bottom:calc(26px + (100% - 52px) * ' . round($garis / $maks, 4) . ')"><em>' . e($labelGaris) . '</em></span>';
    }
    foreach ($data as [$label, $nilai, $teks, $sorot, $judul]) {
        $t = $nilai === null ? 0 : max(0, min(1, $nilai / $maks));
        $s .= '<div class="bu-kol' . ($sorot ? ' kini' : '') . '" title="' . e($judul) . '"><div class="bu-kol-area"><span class="bu-kol-nilai" style="bottom:' . round($t * 100, 2) . '%">' . e($teks) . '</span>'
            . '<i style="height:' . round($t * 100, 2) . '%"></i></div><span class="bu-kol-label">' . e($label) . '</span></div>';
    }
    return $s . '</div>';
}

/** Grafik kolom bertumpuk: $data [[label, [kunci=>n], judulKursor]], $deret [kunci => [label, warna]] */
function bu_kolom_tumpuk(array $data, array $deret): string
{
    $maks = 1;
    foreach ($data as [, $v]) {
        $maks = max($maks, array_sum($v));
    }
    $s = '<ul class="bu-legenda datar">';
    foreach ($deret as [$label, $warna]) {
        $s .= '<li><i style="background:' . bu_warna($warna) . '"></i><span>' . e($label) . '</span></li>';
    }
    $s .= '</ul><div class="bu-kolom tumpuk">';
    foreach ($data as [$label, $v, $judul]) {
        $jml = array_sum($v);
        $s .= '<div class="bu-kol" title="' . e($judul) . '"><div class="bu-kol-area"><span class="bu-kol-nilai" style="bottom:' . round($jml / $maks * 100, 2) . '%">' . ($jml ?: '') . '</span><span class="bu-susun" style="height:' . round($jml / $maks * 100, 2) . '%">';
        foreach ($deret as $k => [$nama, $warna]) {
            if (($v[$k] ?? 0) > 0) {
                $s .= '<i style="flex:' . (int) $v[$k] . ' 0 0;background:' . bu_warna($warna) . '" title="' . e($nama . ': ' . $v[$k]) . '"></i>';
            }
        }
        $s .= '</span></div><span class="bu-kol-label">' . e($label) . '</span></div>';
    }
    return $s . '</div>';
}

/** Daftar batang mendatar: [[label, sub, nilai(0..1|null), teks, url]] */
function bu_baris_meter(array $data, string $warna = 'ungu'): string
{
    $s = '<ul class="bu-baris-meter" style="--c:' . bu_warna($warna) . '">';
    foreach ($data as [$label, $sub, $nilai, $teks, $url]) {
        $isi = '<span class="bu-bm-nama"><b>' . e($label) . '</b><small>' . e($sub) . '</small></span><span class="bu-meter"><i style="width:' . ($nilai === null ? 0 : round(max(0, min(1, $nilai)) * 100, 1)) . '%"></i></span><em>' . e($teks) . '</em>';
        $s .= '<li>' . ($url !== '' ? '<a href="' . e($url) . '">' . $isi . '</a>' : '<div>' . $isi . '</div>') . '</li>';
    }
    return $s . '</ul>';
}

/** Deretan angka ringkas: [[label, nilai, keterangan?]] */
function bu_angka(array $data): string
{
    $s = '<div class="bu-angka">';
    foreach ($data as $d) {
        $s .= '<div><span>' . e($d[0]) . '</span><b>' . e($d[1]) . '</b>' . (!empty($d[2]) ? '<small>' . e($d[2]) . '</small>' : '') . '</div>';
    }
    return $s . '</div>';
}

/** Daftar butir (pekerjaan, pengajuan, umpan balik): [[url, judul, ket, pil(teks)|'', warnaPil]] */
function bu_daftar(array $data, string $kosong = 'Belum ada data.'): string
{
    if (!$data) {
        return bu_kosong($kosong);
    }
    $s = '<ul class="bu-daftar">';
    foreach ($data as [$url, $judul, $ket, $pil, $warna]) {
        $isi = '<span><b>' . e($judul) . '</b>' . ($ket !== '' ? '<small>' . e($ket) . '</small>' : '') . '</span>' . ($pil !== '' ? '<em style="--p:' . bu_warna($warna ?: 'abu') . '">' . e($pil) . '</em>' : '');
        $s .= '<li>' . ($url !== '' ? '<a href="' . e($url) . '">' . $isi . '</a>' : '<div>' . $isi . '</div>') . '</li>';
    }
    return $s . '</ul>';
}

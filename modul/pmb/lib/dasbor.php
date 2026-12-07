<?php
/**
 * Beranda PMB: pengumpulan data dan penggambar grafik (SVG/HTML buatan sendiri, tanpa pustaka luar).
 * Urutan warna status dan corong sudah diuji aman untuk buta warna.
 */

/** Titik waktu grafik: harian (≤21 hari), mingguan (≤150 hari), selebihnya akhir tiap bulan. */
function dsb_titik(string $awal, string $akhir): array
{
    $a = new DateTimeImmutable($awal);
    $z = new DateTimeImmutable($akhir);
    $hari = (int) $a->diff($z)->days;
    $t = [];
    if ($hari <= 150) {
        $langkah = $hari <= 21 ? 1 : 7;
        for ($d = $z; $d > $a; $d = $d->modify("-$langkah days")) {
            $t[] = $d->format('Y-m-d');
        }
        $t[] = $a->format('Y-m-d');
        return [array_reverse($t), $hari <= 21 ? 'harian' : 'mingguan'];
    }
    for ($d = $a->modify('last day of this month'); $d < $z; $d = $d->modify('last day of next month')) {
        $t[] = $d->format('Y-m-d');
    }
    array_unshift($t, $a->format('Y-m-d'));
    $t[] = $z->format('Y-m-d');
    return [array_values(array_unique($t)), 'bulanan'];
}

/** Jumlah kumulatif sampai tiap titik waktu. */
function dsb_kumulatif(array $tanggal, array $titik): array
{
    sort($tanggal);
    $n = count($tanggal);
    $i = 0;
    $hasil = [];
    foreach ($titik as $t) {
        while ($i < $n && $tanggal[$i] <= $t) {
            $i++;
        }
        $hasil[] = $i;
    }
    return $hasil;
}

/**
 * Deret waktu seluruh grafik. $tgl: ['peminat' => [Y-m-d...], 'pendaftar' => [...], 'surat' => [...]].
 * Rentang mengikuti periode, diperlebar bila ada data di luar periode.
 */
function dsb_deret(?string $mulai, ?string $selesai, string $kini, array $tgl): array
{
    $semua = array_merge(...array_values($tgl));
    $awal = $mulai ?: date('Y-m-d', strtotime("$kini -83 days"));
    $akhir = $selesai ? min($kini, $selesai) : $kini;
    if ($semua) {
        $awal = min($awal, min($semua));
        $akhir = max($akhir, max($semua));
    }
    $awal = min($awal, date('Y-m-d', strtotime("$akhir -6 days")));
    [$titik, $satuan] = dsb_titik($awal, $akhir);
    $hasil = ['awal' => $awal, 'akhir' => $akhir, 'satuan' => $satuan, 'titik' => $titik, 'seri' => [], 'baru' => []];
    $batas = date('Y-m-d', strtotime("$kini -29 days"));
    foreach ($tgl as $k => $v) {
        $hasil['seri'][$k] = dsb_kumulatif($v, $titik);
        $hasil['baru'][$k] = count(array_filter($v, static fn ($t) => $t >= $batas));
    }
    return $hasil;
}

/** Jalur kurva halus yang tidak pernah melampaui datanya (interpolasi monoton). */
function dsb_jalur(array $x, array $y): string
{
    $n = count($x);
    if ($n < 2) {
        return '';
    }
    $m = [];
    for ($i = 0; $i < $n - 1; $i++) {
        $m[$i] = ($y[$i + 1] - $y[$i]) / max(1e-6, $x[$i + 1] - $x[$i]);
    }
    $g = [$m[0]];
    for ($i = 1; $i < $n - 1; $i++) {
        $g[$i] = $m[$i - 1] * $m[$i] <= 0 ? 0.0 : ($m[$i - 1] + $m[$i]) / 2;
    }
    $g[$n - 1] = $m[$n - 2];
    for ($i = 0; $i < $n - 1; $i++) {
        if (abs($m[$i]) < 1e-9) {
            $g[$i] = $g[$i + 1] = 0.0;
            continue;
        }
        $a = $g[$i] / $m[$i];
        $b = $g[$i + 1] / $m[$i];
        $p = hypot($a, $b);
        if ($p > 3) {
            $g[$i] = 3 * $a / $p * $m[$i];
            $g[$i + 1] = 3 * $b / $p * $m[$i];
        }
    }
    $s = 'M' . round($x[0], 2) . ' ' . round($y[0], 2);
    for ($i = 0; $i < $n - 1; $i++) {
        $d = ($x[$i + 1] - $x[$i]) / 3;
        $s .= 'C' . round($x[$i] + $d, 2) . ' ' . round($y[$i] + $g[$i] * $d, 2) . ' ' . round($x[$i + 1] - $d, 2) . ' ' . round($y[$i + 1] - $g[$i + 1] * $d, 2)
            . ' ' . round($x[$i + 1], 2) . ' ' . round($y[$i + 1], 2);
    }
    return $s;
}

/** Skala sumbu tegak berangka bulat dengan sedikit ruang di atas: [puncak, langkah]. */
function dsb_skala(int $maks): array
{
    $butuh = max(1, $maks) * 1.12;
    $l = 1;
    foreach ([1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000, 2500, 5000, 10000, 25000, 50000] as $l) {
        if ($l * 4 >= $butuh) {
            break;
        }
    }
    return [(int) (ceil($butuh / $l) * $l), $l];
}

/** Posisi mendatar (0–100) sebuah tanggal di dalam rentang deret. */
function dsb_x(array $deret, string $t): float
{
    $a = strtotime($deret['awal']);
    return round((strtotime($t) - $a) / max(1, strtotime($deret['akhir']) - $a) * 100, 3);
}

/** Grafik area kumulatif peminat & pendaftar, lengkap dengan garis bidik dan tabel angka. */
function dsb_grafik_area(array $deret): string
{
    $peminat = $deret['seri']['peminat'];
    $pendaftar = $deret['seri']['pendaftar'];
    [$puncak, $langkah] = dsb_skala(max(max($peminat), max($pendaftar)));
    $x = array_map(static fn ($t) => dsb_x($deret, $t) * 10, $deret['titik']);
    $ke = static fn (array $v): array => array_map(static fn ($n) => 1000 - $n / $puncak * 1000, $v);

    $kisi = $sumbuY = '';
    for ($v = 0; $v <= $puncak; $v += $langkah) {
        $y = round(1000 - $v / $puncak * 1000, 2);
        $kisi .= '<line class="dsb-kisi' . ($v === 0 ? ' dasar' : '') . '" x1="0" x2="1000" y1="' . $y . '" y2="' . $y . '" vector-effect="non-scaling-stroke"/>';
        $sumbuY .= '<span style="top:' . round($y / 10, 2) . '%">' . angka($v) . '</span>';
    }
    $isi = $garis = $titik = '';
    foreach (['peminat' => $peminat, 'pendaftar' => $pendaftar] as $k => $v) {
        $j = dsb_jalur($x, $ke($v));
        $isi .= '<linearGradient id="dsb-isi-' . $k . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="dsb-henti ' . $k . '" stop-opacity=".26"/><stop offset="1" class="dsb-henti ' . $k . '" stop-opacity=".02"/></linearGradient>';
        $garis .= '<path class="dsb-wilayah" d="' . $j . 'L1000 1000L0 1000Z" fill="url(#dsb-isi-' . $k . ')"/><path class="dsb-garis ' . $k . '" d="' . $j . '" fill="none" vector-effect="non-scaling-stroke"/>';
        $titik .= '<i class="dsb-titik ' . $k . '" style="left:100%;top:' . round(100 - end($v) / $puncak * 100, 2) . '%"></i>';
    }

    $bentuk = $deret['satuan'] === 'bulanan'
        ? static fn (int $u): string => mb_substr(NAMA_BULAN[(int) date('n', $u)], 0, 3) . ' ' . date('y', $u)
        : static fn (int $u): string => date('j', $u) . ' ' . mb_substr(NAMA_BULAN[(int) date('n', $u)], 0, 3);
    $a = strtotime($deret['awal']);
    $z = strtotime($deret['akhir']);
    $sumbuX = '';
    for ($i = 0; $i <= 4; $i++) {
        $sumbuX .= '<span class="p' . $i . '" style="left:' . ($i * 25) . '%">' . e($bentuk((int) round($a + ($z - $a) * $i / 4))) . '</span>';
    }

    $data = $baris = [];
    foreach ($deret['titik'] as $i => $t) {
        $data[] = [dsb_x($deret, $t), 's.d. ' . tanggal_pendek($t), $peminat[$i], $pendaftar[$i]];
        $baris[] = '<tr><td>' . e(tanggal_pendek($t)) . '</td><td class="angka">' . angka($peminat[$i]) . '</td><td class="angka">' . angka($pendaftar[$i]) . '</td></tr>';
    }

    return '<div class="dsb-area" tabindex="0" role="img" aria-label="Grafik kumulatif: ' . angka(end($peminat)) . ' peminat dan ' . angka(end($pendaftar)) . ' pendaftar. Tekan panah kiri atau kanan untuk membaca tiap titik." data-puncak="' . $puncak . '" data-titik="' . e((string) json_encode($data)) . '">'
        . '<div class="dsb-sumbu-y">' . $sumbuY . '</div>'
        . '<div class="dsb-plot"><svg viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true"><defs>' . $isi . '</defs>' . $kisi . $garis . '</svg>' . $titik
        . '<i class="dsb-bidik" hidden></i><i class="dsb-titik sorot peminat" hidden></i><i class="dsb-titik sorot pendaftar" hidden></i><div class="dsb-tip" hidden></div></div>'
        . '<div class="dsb-sumbu-x">' . $sumbuX . '</div></div>'
        . '<details class="dsb-rinci"><summary>Lihat angka (' . e($deret['satuan']) . ', kumulatif)</summary><div class="dsb-gulir"><table><thead><tr><th>Sampai tanggal</th><th class="angka">Peminat</th><th class="angka">Pendaftar</th></tr></thead><tbody>'
        . implode('', array_reverse($baris)) . '</tbody></table></div></details>';
}

/** Garis mungil di kartu angka. */
function dsb_spark(array $v): string
{
    $maks = max(1, max($v));
    $n = max(1, count($v) - 1);
    $x = array_map(static fn ($i) => $i / $n * 100, array_keys($v));
    $y = array_map(static fn ($nilai) => 31 - $nilai / $maks * 27, $v);
    $j = dsb_jalur($x, $y);
    return '<svg class="dsb-spark" viewBox="0 0 100 34" preserveAspectRatio="none" aria-hidden="true"><path class="isi" d="' . $j . 'L100 34L0 34Z"/><path class="grs" d="' . $j . '" fill="none" vector-effect="non-scaling-stroke"/></svg>';
}

/** Cincin capaian (0–100%). Nilai sangat kecil tetap diberi sedikit busur agar terlihat. */
function dsb_cincin(float $persen, string $tengah, string $kelas = ''): string
{
    $r = 42;
    $k = 2 * M_PI * $r;
    $p = $persen > 0 ? max(1.2, min(100, $persen)) : 0;
    return '<span class="dsb-cincin ' . e($kelas) . '"><svg viewBox="0 0 100 100" aria-hidden="true"><circle class="jalur" cx="50" cy="50" r="' . $r . '"/>'
        . ($p > 0 ? '<circle class="busur" cx="50" cy="50" r="' . $r . '" transform="rotate(-90 50 50)" stroke-dasharray="' . round($p / 100 * $k, 2) . ' ' . round($k, 2) . '"/>' : '')
        . '</svg><span>' . $tengah . '</span></span>';
}

function dsb_persen(float $bagian, float $total): string
{
    if ($total <= 0) {
        return '0%';
    }
    $p = $bagian / $total * 100;
    return number_format($p, $p > 0 && $p < 10 ? 1 : 0, ',', '.') . '%';
}

/** Donat status beserta keterangannya. $irisan: [[label, jumlah, warna], ...]. */
function dsb_donat(array $irisan, string $satuan): string
{
    $total = (int) array_sum(array_column($irisan, 1));
    $r = 64;
    $k = 2 * M_PI * $r;
    $busur = $ket = '';
    $geser = 0.0;
    $isi = count(array_filter($irisan, static fn ($s) => $s[1] > 0));
    foreach ($irisan as [$label, $n, $warna]) {
        $ket .= '<li' . ($n ? '' : ' class="nol"') . '><i style="background:' . $warna . '"></i><span>' . e($label) . '</span><b>' . angka($n) . '</b><em>' . dsb_persen($n, $total) . '</em></li>';
        if ($n <= 0) {
            continue;
        }
        $panjang = $n / $total * $k;
        $garis = max(0.8, $panjang - ($isi > 1 ? 2.2 : 0));
        $busur .= '<circle class="iris" cx="80" cy="80" r="' . $r . '" stroke="' . $warna . '" stroke-dasharray="' . round($garis, 2) . ' ' . round($k - $garis, 2) . '" stroke-dashoffset="' . round(-$geser, 2)
            . '" tabindex="0" data-tip="' . e(angka($n) . ' ' . $satuan . "\n" . $label . ' · ' . dsb_persen($n, $total)) . '"/>';
        $geser += $panjang;
    }
    return '<div class="dsb-donat"><div class="dsb-donat-gbr"><svg viewBox="0 0 160 160" role="img" aria-label="' . e('Diagram status ' . $satuan) . '"><circle class="jalur" cx="80" cy="80" r="' . $r . '"/>'
        . '<g transform="rotate(-90 80 80)">' . $busur . '</g></svg><span><b>' . angka($total) . '</b><small>' . e($satuan) . '</small></span></div><ul>' . $ket . '</ul></div>';
}

/** Batang mendatar berperingkat satu warna. $baris: [[label, nilai, keterangan], ...]. */
function dsb_batang(array $baris, string $kelas = ''): string
{
    $maks = max(1, max(array_column($baris, 1) ?: [0]));
    $s = '<ul class="dsb-batang ' . e($kelas) . '">';
    foreach ($baris as [$label, $n, $ket]) {
        $s .= '<li tabindex="0" data-tip="' . e(angka($n) . "\n" . $label . ($ket !== '' ? ' · ' . $ket : '')) . '"><span>' . e($label) . '</span><b>' . angka($n) . '</b>'
            . '<div><i style="width:' . round($n / $maks * 100, 2) . '%' . ($n ? ';min-width:8px' : '') . '"></i></div>' . ($ket !== '' ? '<small>' . e($ket) . '</small>' : '') . '</li>';
    }
    return $s . '</ul>';
}

/** Corong perjalanan peminat sampai daftar ulang. $tahap: [[label, jumlah, keterangan], ...]. */
function dsb_corong(array $tahap): string
{
    $maks = max(1, max(array_column($tahap, 1)));
    $s = '<ol class="dsb-corong">';
    foreach ($tahap as $i => [$label, $n, $ket]) {
        $s .= '<li tabindex="0" data-tip="' . e(angka($n) . " orang\n" . $label . ($ket !== '' ? ' · ' . $ket : '')) . '"><span class="nm">' . e($label) . ($ket !== '' ? '<small>' . e($ket) . '</small>' : '') . '</span>'
            . '<span class="jalur"><i class="t' . ($i + 1) . '" style="width:' . ($n ? round(max(4, $n / $maks * 100), 2) : 0) . '%"></i></span><b>' . angka($n) . '</b></li>';
    }
    return $s . '</ol>';
}

/** Seluruh data Beranda sesuai hak pengguna. */
function dsb_data(array $periode): array
{
    $id = (int) $periode['id'];
    $kini = date('Y-m-d');
    $r = lap_ringkasan($id);
    $u = pengguna();
    $jam = (int) date('G');
    $d = [
        'salam' => $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam')),
        'nama' => (string) $u['nama'],
        'jabatan' => ($u['jabatan'] ?: label_peran()) . ($u['unit_nama'] ? ' · ' . $u['unit_nama'] : ''),
        'periode' => 'PMB ' . $periode['nama'],
        'r' => $r,
    ];

    /* gelombang yang sedang berjalan / berikutnya */
    $sisa = static fn (string $t): int => (int) round((strtotime($t) - strtotime($kini)) / 86400);
    $d['tahap'] = '';
    $g = row('SELECT nama, mulai, selesai FROM pmb_gelombang WHERE periode_id = ? AND mulai IS NOT NULL AND selesai IS NOT NULL AND selesai >= ? ORDER BY mulai LIMIT 1', [$id, $kini]);
    if ($g) {
        $d['tahap'] = $g['mulai'] <= $kini
            ? $g['nama'] . ($sisa($g['selesai']) ? ' · tutup ' . $sisa($g['selesai']) . ' hari lagi' : ' · tutup hari ini')
            : $g['nama'] . ' · dibuka ' . $sisa($g['mulai']) . ' hari lagi';
    }

    $d['aksi'] = [];
    if (boleh_ubah('promosi')) {
        $d['aksi'][] = [pmb_url('surat', ['aksi' => 'buat']), 'surat', 'Buat surat sosialisasi'];
    }
    if (boleh_ubah('pendaftar')) {
        $d['aksi'][] = [pmb_url('impor', ['jenis' => 'pendaftar']), 'impor', 'Impor pendaftar Sevima'];
    }
    if (boleh_ubah('siaran')) {
        $d['aksi'][] = [pmb_url('siaran', ['aksi' => 'baru']), 'kirim', 'Siaran WhatsApp'];
    }
    if (boleh_ubah('tes')) {
        $d['aksi'][] = [pmb_url('jadwal'), 'kalender', 'Jadwal tes'];
    }
    if (boleh_lihat('laporan')) {
        $d['aksi'][] = [pmb_url('laporan'), 'grafik', 'Laporan PMB'];
    }

    /* kesiapan sistem: [label bila beres, label bila belum, beres, tautan] */
    $d['siap'] = [];
    if (pmb_admin()) {
        $d['siap'] = [
            ['Petugas seksi ditetapkan', 'Tetapkan petugas tiap seksi', (int) val('SELECT COUNT(*) FROM pmb_petugas WHERE aktif = 1', [], 0) > 0, pmb_url('petugas')],
            ['Alamat publik terisi', 'Isi alamat publik untuk link & QR', pengaturan('alamat_publik') !== '', pmb_url('referensi')],
            ['Tanggal gelombang terisi', 'Isi tanggal gelombang', (int) val('SELECT COUNT(*) FROM pmb_gelombang WHERE periode_id = ? AND mulai IS NOT NULL AND selesai IS NOT NULL', [$id], 0) > 0, pmb_url('referensi', ['tab' => 'gelombang'])],
            ['Data contoh sudah dihapus', 'Hapus data contoh sebelum dipakai resmi', pengaturan('data_contoh') === '', ''],
        ];
    }

    /* deret waktu */
    $kolom = static fn (string $sql): array => array_column(rows($sql, [$id]), 't');
    $d['deret'] = dsb_deret($periode['mulai'] ?? null, $periode['selesai'] ?? null, $kini, [
        'peminat' => $kolom('SELECT DATE(dibuat) AS t FROM pmb_peminat WHERE periode_id = ?'),
        'pendaftar' => $kolom('SELECT tgl_daftar AS t FROM pmb_pendaftar WHERE periode_id = ? AND tgl_daftar IS NOT NULL'),
        'surat' => $kolom("SELECT tanggal AS t FROM pmb_surat WHERE periode_id = ? AND status <> 'batal'"),
    ]);

    $d['tautan'] = [
        'surat' => boleh_lihat('promosi') ? pmb_url('surat') : '',
        'peminat' => boleh_lihat('followup') ? pmb_url('peminat') : '',
        'pendaftar' => boleh_lihat('pendaftar') ? pmb_url('pendaftar') : '',
        'lunas' => boleh_lihat('pendaftar') ? pmb_url('pendaftar', ['lunas' => '1']) : '',
        'lulus' => boleh_lihat('tes') ? pmb_url('kelulusan') : '',
    ];

    /* pekerjaan menunggu: [ikon, keterangan, jumlah, tautan, warna, mendesak] */
    $tugas = [];
    if (boleh_lihat('followup')) {
        $n = (int) val("SELECT COUNT(*) FROM pmb_peminat WHERE (periode_id = ? OR periode_id IS NULL) AND status IN ('baru','dihubungi','tertarik','ragu') AND " . sql_peminat_jatuh() . (boleh_ubah('followup') && !pmb_admin() ? ' AND petugas_id = ' . pid() : ''), [$id]);
        $tugas[] = ['telepon', 'Peminat harus dihubungi hari ini', $n, pmb_url('followup'), '#d97a12', true];
        $n = (int) val("SELECT COUNT(*) FROM pmb_peminat WHERE (periode_id = ? OR periode_id IS NULL) AND petugas_id IS NULL AND status IN ('baru','dihubungi','tertarik','ragu')", [$id]);
        $tugas[] = ['grup', 'Peminat belum punya petugas', $n, pmb_url('peminat', ['petugas' => 'kosong', 'status' => 'terbuka']), '#d9465f', false];
    }
    if (boleh_lihat('promosi')) {
        $n = (int) val("SELECT COUNT(*) FROM pmb_surat WHERE periode_id = ? AND status IN ('dibuat','dikirim') AND tanggal <= CURDATE() - INTERVAL 7 DAY", [$id]);
        $tugas[] = ['surat', 'Surat belum dijawab lebih dari 7 hari', $n, pmb_url('surat', ['status' => 'dikirim']), '#6a4ce2', false];
    }
    if (boleh_lihat('pendaftar')) {
        $n = (int) val("SELECT COUNT(*) FROM pmb_pendaftar WHERE periode_id = ? AND lunas = 0 AND status IN ('daftar','verifikasi')", [$id]);
        $tugas[] = ['uang', 'Pendaftar belum membayar formulir', $n, pmb_url('pendaftar', ['lunas' => '0']), '#00957a', false];
    }
    if (boleh_lihat('tes')) {
        $n = (int) val("SELECT COUNT(*) FROM pmb_pendaftar p WHERE p.periode_id = ? AND p.lunas = 1 AND p.status IN ('daftar','verifikasi') AND NOT EXISTS (SELECT 1 FROM pmb_peserta s WHERE s.pendaftar_id = p.id)", [$id]);
        $tugas[] = ['kalender', 'Sudah bayar, belum dijadwalkan tes', $n, pmb_url('jadwal'), '#2468d8', false];
        $n = count(array_filter(hasil_seleksi($id), static fn ($p) => !$p['diputuskan'] && $p['saran'] !== 'belum'));
        $tugas[] = ['topi', 'Siap diputuskan kelulusannya', $n, pmb_url('kelulusan', ['lihat' => 'siap']), '#008a17', true];
    }
    usort($tugas, static fn ($a, $b) => ($b[2] > 0) <=> ($a[2] > 0));
    $d['tugas'] = $tugas;

    /* corong */
    $dari = static fn (int $n, int $induk, string $teks): string => $induk > 0 && $n <= $induk ? dsb_persen($n, $induk) . ' ' . $teks : '';
    $d['corong'] = [
        ['Peminat', $r['peminat'], $r['peminat'] ? dsb_persen($r['konversi'], $r['peminat']) . ' sudah mendaftar' : ''],
        ['Pendaftar', $r['pendaftar'], ''],
        ['Formulir lunas', $r['lunas'], $dari($r['lunas'], $r['pendaftar'], 'dari pendaftar')],
        ['Ikut seleksi', $r['tes'], $dari($r['tes'], $r['lunas'], 'dari yang lunas')],
        ['Lulus', $r['lulus'], $dari($r['lulus'], $r['tes'], 'dari peserta')],
        ['Daftar ulang', $r['ulang'], $dari($r['ulang'], $r['lulus'], 'dari yang lulus')],
    ];

    /* status pendaftar (urutan warna tetap) */
    $d['status'] = null;
    if (boleh_lihat('pendaftar')) {
        $n = array_column(rows('SELECT status, COUNT(*) AS n FROM pmb_pendaftar WHERE periode_id = ? GROUP BY status', [$id]), 'n', 'status');
        $d['status'] = [];
        foreach ([['Dalam proses', ['daftar', 'verifikasi', 'tes'], '#2468d8'], ['Lulus', ['lulus'], '#008a17'], ['Daftar ulang', ['daftar_ulang'], '#00b894'],
            ['Cadangan', ['cadangan'], '#f2a600'], ['Tidak lulus', ['tidak_lulus'], '#dc3c3d'], ['Mundur', ['mundur'], '#a7afbd']] as [$label, $kunci, $warna]) {
            $d['status'][] = [$label, (int) array_sum(array_map(static fn ($k) => $n[$k] ?? 0, $kunci)), $warna];
        }
    }

    /* sumber peminat: 5 teratas, sisanya digabung */
    $d['sumber'] = null;
    if (boleh_lihat('followup')) {
        $s = lap_sumber($id);
        if (count($s) > 6) {
            $ekor = array_splice($s, 5);
            $s[] = ['sumber' => 'sisanya', 'peminat' => array_sum(array_column($ekor, 'peminat')), 'mendaftar' => array_sum(array_column($ekor, 'mendaftar'))];
        }
        $d['sumber'] = array_map(static fn ($x) => [$x['sumber'] === 'sisanya' ? 'Sumber lainnya' : (SUMBER_PEMINAT[$x['sumber']] ?? (string) $x['sumber']), (int) $x['peminat'],
            (int) $x['mendaftar'] . ' mendaftar (' . dsb_persen((int) $x['mendaftar'], (int) $x['peminat']) . ')'], $s);
    }

    /* status surat (urutan mengikuti alurnya) */
    $d['surat'] = null;
    if (boleh_lihat('promosi')) {
        $n = array_column(rows('SELECT status, COUNT(*) AS n FROM pmb_surat WHERE periode_id = ? GROUP BY status', [$id]), 'n', 'status');
        $d['surat'] = [];
        foreach (STATUS_SURAT as $k => $s) {
            if (!in_array($k, ['ditolak', 'batal'], true) || !empty($n[$k])) {
                $d['surat'][] = [$s['label'], (int) ($n[$k] ?? 0), ''];
            }
        }
    }

    $d['prodi'] = lap_per_prodi($id);

    /* agenda: kunjungan promosi & jadwal tes mendatang */
    $agenda = [];
    $bolehAgenda = boleh_lihat('promosi') || boleh_lihat('tes');
    if (boleh_lihat('promosi')) {
        foreach (rows("SELECT * FROM pmb_surat WHERE periode_id = ? AND jadwal_kunjungan >= ? AND status NOT IN ('batal','ditolak','terlaksana') ORDER BY jadwal_kunjungan LIMIT 6", [$id, $kini]) as $s) {
            $agenda[] = [$s['jadwal_kunjungan'], $s['tujuan_nama'], $s['petugas'] ?: STATUS_SURAT[$s['status']]['label'], pmb_url('surat', ['aksi' => 'lihat', 'id' => $s['id']]), 'Promosi', '#6a4ce2'];
        }
    }
    if (boleh_lihat('tes')) {
        foreach (rows('SELECT j.*, (SELECT COUNT(*) FROM pmb_peserta s WHERE s.jadwal_id = j.id) AS n FROM pmb_jadwal j WHERE j.periode_id = ? AND j.tanggal >= ? ORDER BY j.tanggal, j.jam_mulai LIMIT 6', [$id, $kini]) as $j) {
            $agenda[] = [$j['tanggal'], $j['nama'], JENIS_TES[$j['jenis']] . ' · ' . (int) $j['n'] . ' peserta' . ($j['lokasi'] !== '' ? ' · ' . $j['lokasi'] : ''), pmb_url('jadwal', ['id' => $j['id']]), 'Tes', '#2468d8'];
        }
    }
    usort($agenda, static fn ($a, $b) => $a[0] <=> $b[0]);
    $d['agenda'] = $bolehAgenda ? array_slice($agenda, 0, 6) : null;

    $d['baru'] = boleh_lihat('followup')
        ? array_map(static fn ($m) => [$m['nama'], (string) ($m['mitra'] ?: $m['asal']), $m['status'], $m['dibuat'], pmb_url('peminat', ['aksi' => 'lihat', 'id' => $m['id']])],
            rows('SELECT m.*, x.nama AS mitra FROM pmb_peminat m LEFT JOIN pmb_mitra x ON x.id = m.mitra_id WHERE m.periode_id = ? ORDER BY m.id DESC LIMIT 6', [$id]))
        : null;

    return $d;
}

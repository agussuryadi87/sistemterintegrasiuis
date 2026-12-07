<?php
/**
 * Beranda BAUK: pengumpulan data per bidang dan penggambar grafik (SVG/HTML buatan sendiri, tanpa pustaka luar).
 * Hanya membaca data. Yang tampil mengikuti hak akses pengguna.
 * Urutan warna grafik sudah diuji aman untuk buta warna.
 */

/* ================= alat angka ================= */

function dsb_persen(float $bagian, float $total): string
{
    if ($total <= 0) {
        return '0%';
    }
    $p = $bagian / $total * 100;
    return number_format($p, ($p > 0 && $p < 10) || ($p > 99 && $p < 100) ? 1 : 0, ',', '.') . '%';
}

/** Nilai uang diringkas: 1,54 M · 561,3 jt · 75 rb. */
function dsb_ringkas(float $n): string
{
    foreach ([[1e12, ' T', 2], [1e9, ' M', 2], [1e6, ' jt', 1], [1e3, ' rb', 0]] as [$batas, $satuan, $desimal]) {
        if (abs($n) >= $batas) {
            return angka_ringkas($n / $batas, $desimal) . $satuan;
        }
    }
    return angka($n);
}

function dsb_rp(float $n): string
{
    return 'Rp ' . dsb_ringkas($n);
}

/** Skala sumbu tegak: [puncak, langkah], dengan sedikit ruang di atas untuk label nilai. */
function dsb_skala(float $maks, bool $bulat = true): array
{
    $maks = $maks > 0 ? $maks : 1;
    $kasar = $maks * 1.12 / 4;
    $pangkat = 10 ** floor(log10($kasar));
    $langkah = $pangkat * 10;
    foreach ([1, 2, 2.5, 5, 10] as $k) {
        $calon = $k * $pangkat;
        if ($bulat && abs($calon - round($calon)) > 1e-9) {
            continue;
        }
        if ($calon >= $kasar) {
            $langkah = $calon;
            break;
        }
    }
    if ($bulat) {
        $langkah = max(1, round($langkah));
    }
    return [ceil($maks * 1.12 / $langkah) * $langkah, $langkah];
}

/* ================= alat gambar ================= */

/** Cincin capaian (0–100%). Nilai sangat kecil tetap diberi sedikit busur agar terlihat. */
function dsb_cincin(float $persen, string $tengah): string
{
    $r = 42;
    $k = 2 * M_PI * $r;
    $p = $persen > 0 ? max(1.2, min(100, $persen)) : 0;
    return '<span class="dsb-cincin"><svg viewBox="0 0 100 100" aria-hidden="true"><circle class="jalur" cx="50" cy="50" r="' . $r . '"/>'
        . ($p > 0 ? '<circle class="busur" cx="50" cy="50" r="' . $r . '" transform="rotate(-90 50 50)" stroke-dasharray="' . round($p / 100 * $k, 2) . ' ' . round($k, 2) . '"/>' : '')
        . '</svg><span>' . $tengah . '</span></span>';
}

/** Donat beserta keterangannya. $irisan: [[label, jumlah, warna], ...]. */
function dsb_donat(array $irisan, string $satuan): string
{
    $total = (int) array_sum(array_column($irisan, 1));
    $r = 64;
    $k = 2 * M_PI * $r;
    $busur = $ket = '';
    $geser = 0.0;
    $isi = count(array_filter($irisan, static function ($s) { return $s[1] > 0; }));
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
    return '<div class="dsb-donat"><div class="dsb-donat-gbr"><svg viewBox="0 0 160 160" role="img" aria-label="' . e('Diagram ' . $satuan) . '"><circle class="jalur" cx="80" cy="80" r="' . $r . '"/>'
        . '<g transform="rotate(-90 80 80)">' . $busur . '</g></svg><span><b>' . angka($total) . '</b><small>' . e($satuan) . '</small></span></div><ul>' . $ket . '</ul></div>';
}

/** Batang mendatar berperingkat. $baris: [[label, nilai, teks nilai, keterangan, warna (boleh kosong)], ...]. */
function dsb_batang(array $baris): string
{
    $maks = max(array_merge([1], array_column($baris, 1)));
    $s = '<ul class="dsb-batang">';
    foreach ($baris as $b) {
        [$label, $n, $teks, $ket] = $b;
        $s .= '<li' . (empty($b[4]) ? '' : ' style="--b:' . $b[4] . '"') . ' tabindex="0" data-tip="' . e($label . "\n" . $teks . ($ket !== '' ? ' · ' . $ket : '')) . '"><span>' . e($label) . '</span><b>' . e($teks) . '</b>'
            . '<div><i style="width:' . round($n / $maks * 100, 2) . '%' . ($n > 0 ? ';min-width:8px' : '') . '"></i></div>' . ($ket !== '' ? '<small>' . e($ket) . '</small>' : '') . '</li>';
    }
    return $s . '</ul>';
}

/**
 * Grafik kolom (berkelompok atau bertumpuk) dengan legenda dan tabel angka.
 * $label: judul tiap kolom. $seri: [[nama, warna, [nilai...]], ...].
 * $o: tumpuk (bool), uang (bool), angka ('semua'|'akhir'), aria (string), kepala (judul kolom pertama tabel).
 * 'akhir' = angka deret pertama di tiap kolom ditambah semua angka pada kolom terakhir.
 */
function dsb_kolom(array $label, array $seri, array $o = []): string
{
    $tumpuk = !empty($o['tumpuk']);
    $uang = !empty($o['uang']);
    $cara = $o['angka'] ?? ($tumpuk ? 'total' : 'semua');
    $teks = static function (float $v) use ($uang): string { return $uang ? dsb_ringkas($v) : angka($v); };
    $penuh = static function (float $v) use ($uang): string { return $uang ? 'Rp ' . angka($v) : angka($v); };

    $maks = 0.0;
    foreach ($label as $i => $_) {
        $nilai = array_map(static function ($s) use ($i) { return (float) ($s[2][$i] ?? 0); }, $seri);
        $maks = max($maks, $tumpuk ? array_sum($nilai) : max($nilai));
    }
    [$puncak, $langkah] = dsb_skala($maks, !$uang);

    $sumbu = $kisi = '';
    for ($v = 0; $v <= $puncak + $langkah / 2; $v += $langkah) {
        $y = round($v / $puncak * 100, 2);
        $sumbu .= '<span style="bottom:' . $y . '%">' . e($teks($v)) . '</span>';
        $kisi .= '<i class="kisi' . ($v == 0 ? ' dasar' : '') . '" style="bottom:' . $y . '%"></i>';
    }

    $grup = $baris = '';
    foreach ($label as $i => $nama) {
        $tip = [(string) $nama];
        $sel = '';
        $batang = '';
        $total = 0.0;
        foreach ($seri as $k => [$namaSeri, $warna, $nilai]) {
            $v = (float) ($nilai[$i] ?? 0);
            $total += $v;
            $tip[] = $namaSeri . ': ' . $penuh($v);
            $sel .= '<td class="angka">' . e($penuh($v)) . '</td>';
            $tinggi = round($v / $puncak * 100, 2);
            if ($tumpuk) {
                if ($v > 0) {
                    $batang = '<span class="ruas" style="--b:' . $warna . ';height:' . $tinggi . '%"></span>' . $batang;
                }
            } else {
                $berlabel = $cara === 'semua' || ($cara === 'akhir' && ($k === 0 || $i === array_key_last($label)));
                $batang .= '<span class="bt" style="--b:' . $warna . ';height:' . $tinggi . '%' . ($v > 0 ? ';min-height:3px' : '') . '">' . ($berlabel && $v > 0 ? '<em>' . e($teks($v)) . '</em>' : '') . '</span>';
            }
        }
        if ($tumpuk) {
            if (count($seri) > 1) {
                $tip[] = 'Jumlah: ' . $penuh($total);
            }
            $batang = '<span class="tmp">' . ($total > 0 ? '<em style="bottom:' . round($total / $puncak * 100, 2) . '%">' . e($teks($total)) . '</em>' : '') . $batang . '</span>';
        }
        $grup .= '<div class="grup" tabindex="0" data-tip="' . e(implode("\n", $tip)) . '"><div class="isi">' . $batang . '</div><small>' . e((string) $nama) . '</small></div>';
        $baris .= '<tr><td>' . e((string) $nama) . '</td>' . $sel . '</tr>';
    }

    $legenda = $kepalaTabel = '';
    foreach ($seri as [$namaSeri, $warna]) {
        $legenda .= '<li><i style="background:' . $warna . '"></i>' . e($namaSeri) . '</li>';
        $kepalaTabel .= '<th class="angka">' . e($namaSeri) . '</th>';
    }
    return '<div class="dsb-kolom' . (count($label) > 8 ? ' rapat' : '') . ($uang ? ' uang' : '') . '">'
        . (count($seri) > 1 ? '<ul class="dsb-legenda">' . $legenda . '</ul>' : '')
        . '<div class="badan" role="img" aria-label="' . e($o['aria'] ?? 'Grafik kolom') . '"><div class="sumbu">' . $sumbu . '</div><div class="plot">' . $kisi . '<div class="deret">' . $grup . '</div></div></div>'
        . '<details class="dsb-rinci"><summary>Lihat angka</summary><div class="dsb-gulir"><table><thead><tr><th>' . e($o['kepala'] ?? 'Periode') . '</th>' . $kepalaTabel . '</tr></thead><tbody>' . $baris . '</tbody></table></div></details></div>';
}

/** Pita proporsi 100% dengan keterangan. $irisan: [[label, jumlah, warna], ...]. */
function dsb_pita(string $judul, array $irisan): string
{
    $total = (float) array_sum(array_column($irisan, 1));
    $pita = $ket = '';
    foreach ($irisan as [$label, $n, $warna]) {
        if ($n > 0) {
            $pita .= '<i style="flex-grow:' . (float) $n . ';background:' . $warna . '" tabindex="0" data-tip="' . e(angka($n) . ' (' . dsb_persen($n, $total) . ")\n" . $label) . '"></i>';
        }
        $ket .= '<li><i style="background:' . $warna . '"></i><span>' . e($label) . '</span><b>' . angka($n) . '</b><em>' . dsb_persen($n, $total) . '</em></li>';
    }
    return '<div class="dsb-pita"><h3>' . e($judul) . '</h3><div class="pita">' . $pita . '</div><ul>' . $ket . '</ul></div>';
}

/** Garis mungil di kartu angka. */
function dsb_spark(array $v): string
{
    $v = array_values($v);
    if (count($v) < 2) {
        return '';
    }
    $maks = max(1, max($v));
    $n = count($v) - 1;
    $t = [];
    foreach ($v as $i => $nilai) {
        $t[] = round($i / $n * 100, 2) . ' ' . round(31 - $nilai / $maks * 27, 2);
    }
    $j = 'M' . implode('L', $t);
    return '<svg class="dsb-spark" viewBox="0 0 100 34" preserveAspectRatio="none" aria-hidden="true"><path class="isi" d="' . $j . 'L100 34L0 34Z"/><path class="grs" d="' . $j . '" fill="none" vector-effect="non-scaling-stroke"/></svg>';
}

function dsb_meter(float $bagian, float $total): string
{
    return '<span class="dsb-meter"><i style="width:' . ($total > 0 ? round(min(100, $bagian / $total * 100), 1) : 0) . '%' . ($bagian > 0 ? ';min-width:6px' : '') . '"></i></span>';
}

/** Belanja tiap unit: panjang lajur = rencana, bagian pekat = sudah terealisasi. */
function dsb_anggaran(array $dok): string
{
    $status = ['disetujui' => ['Disetujui', '#008a17'], 'diajukan' => ['Diajukan', '#2468d8'], 'draf' => ['Draf', '#7d8596'], 'ditolak' => ['Ditolak', '#dc3c3d']];
    $maks = max(array_merge([1], array_column($dok, 'bel')));
    $s = '<ul class="dsb-anggaran">';
    foreach ($dok as $r) {
        [$label, $warna] = $status[$r['status']] ?? [$r['status'], '#7d8596'];
        $jalan = $r['status'] === 'disetujui';
        $pct = $r['bel'] > 0 ? min(100, $r['rbel'] / $r['bel'] * 100) : 0;
        $tip = $r['nama'] . "\nRencana: Rp " . angka($r['bel']) . "\nRealisasi: Rp " . angka($r['rbel']) . ' (' . dsb_persen($r['rbel'], $r['bel']) . ")\nStatus: " . $label;
        $s .= '<li class="' . ($jalan ? '' : 'tunda') . '" tabindex="0" data-tip="' . e($tip) . '">'
            . '<span class="nm">' . e($r['nama']) . '<em style="--c:' . $warna . '">' . e($label) . '</em></span>'
            . '<span class="n"><b>' . e(dsb_rp($r['rbel'])) . '</b> / ' . e(dsb_ringkas($r['bel'])) . '</span>'
            . '<span class="lajur"><span style="width:' . round($r['bel'] / $maks * 100, 2) . '%"><i style="width:' . round($pct, 2) . '%"></i></span></span>'
            . '<span class="pct">' . e(dsb_persen($r['rbel'], $r['bel'])) . '</span></li>';
    }
    return $s . '</ul><ul class="dsb-legenda bawah"><li><i class="rencana"></i>Rencana belanja</li><li><i class="realisasi"></i>Sudah terealisasi</li></ul>';
}

/** Deretan tahun buku audit beserta opini / statusnya. */
function dsb_audit(array $audit): string
{
    $opini = ['wtp' => ['WTP', 'Wajar Tanpa Pengecualian', '#008a17'], 'wdp' => ['WDP', 'Wajar Dengan Pengecualian', '#d98e00'],
        'tmp' => ['TMP', 'Tidak Menyatakan Pendapat', '#dc3c3d'], 'tw' => ['TW', 'Tidak Wajar', '#dc3c3d']];
    $s = '<ol class="dsb-audit">';
    foreach ($audit as $a) {
        [$singkat, $panjang, $warna] = $opini[$a['opini']] ?? ($a['status'] === 'selesai' ? ['Selesai', 'Selesai, opini belum dicatat', '#6a4ce2'] : ['Proses', 'Audit masih berjalan', '#2468d8']);
        $s .= '<li style="--c:' . $warna . '" class="' . ($a['status'] === 'selesai' ? 'selesai' : 'jalan') . '" tabindex="0" data-tip="' . e('Tahun buku ' . $a['tahun'] . "\n" . $panjang . ($a['auditor'] !== '' ? "\nAuditor: " . $a['auditor'] : '')) . '">'
            . '<span>' . (int) $a['tahun'] . '</span><b>' . e($singkat) . '</b><small>' . e($a['status'] === 'selesai' ? 'Selesai' : 'Berjalan') . '</small></li>';
    }
    return $s . '</ol>';
}

/** Dosen per program studi: lajur pekat = tersertifikasi, lajur muda = belum. */
function dsb_prodi(array $prodi): string
{
    $maks = max(array_merge([1], array_map(static function ($p) { return (int) $p['n']; }, $prodi)));
    $s = '<ul class="dsb-prodi"><li class="kepala" aria-hidden="true"><span>Program studi</span><span></span><span class="n">Dosen</span><span class="n">Serdos</span><span class="n">S3</span></li>';
    foreach ($prodi as $p) {
        $n = (int) $p['n'];
        $serdos = (int) $p['serdos'];
        $nama = trim((string) $p['prodi']) === '' ? 'Belum diisi' : (string) $p['prodi'];
        $s .= '<li tabindex="0" data-tip="' . e($nama . "\n" . angka($n) . ' dosen' . "\nTersertifikasi: " . angka($serdos) . ' (' . dsb_persen($serdos, $n) . ")\nBerpendidikan S3: " . angka((int) $p['s3'])) . '">'
            . '<span class="nm">' . e($nama) . '</span><span class="lajur"><span style="width:' . round($n / $maks * 100, 2) . '%">'
            . ($serdos ? '<i class="sudah" style="flex-grow:' . $serdos . '"></i>' : '') . ($n - $serdos ? '<i class="belum" style="flex-grow:' . ($n - $serdos) . '"></i>' : '') . '</span></span>'
            . '<span class="n"><b>' . angka($n) . '</b></span><span class="n">' . angka($serdos) . '</span><span class="n">' . angka((int) $p['s3']) . '</span></li>';
    }
    return $s . '</ul><ul class="dsb-legenda bawah"><li><i class="sudah"></i>Tersertifikasi</li><li><i class="belum"></i>Belum tersertifikasi</li></ul>';
}

/** Tahapan pengajuan barang. $tahap: [[label, jumlah, nilai, keterangan, warna, url], ...]. */
function dsb_alur(array $tahap): string
{
    $s = '<ol class="dsb-alur">';
    foreach ($tahap as [$label, $n, $nilai, $ket, $warna, $url]) {
        $s .= '<li style="--c:' . $warna . '" class="' . ($n ? '' : 'nol') . '"><a href="' . e($url) . '"><b>' . angka($n) . '</b><span>' . e($label) . ($ket !== '' ? '<small>' . e($ket) . '</small>' : '') . '</span><em>' . ($nilai > 0 ? e(dsb_rp($nilai)) : '-') . '</em></a></li>';
    }
    return $s . '</ol>';
}

/* ================= data per bidang ================= */

function dsb_keu(): array
{
    $tahun = (int) val('SELECT MAX(tahun) FROM bauk_keu_rapb', [], 0);
    $dok = rows("SELECT r.id, r.nama, r.status,
          COALESCE(SUM(CASE WHEN i.jenis = 'belanja' THEN i.volume * i.harga END), 0) AS bel,
          COALESCE(SUM(CASE WHEN i.jenis = 'belanja' THEN i.realisasi END), 0) AS rbel,
          COALESCE(SUM(CASE WHEN i.jenis = 'pendapatan' THEN i.volume * i.harga END), 0) AS pend,
          COALESCE(SUM(CASE WHEN i.jenis = 'pendapatan' THEN i.realisasi END), 0) AS rpend
        FROM bauk_keu_rapb r LEFT JOIN bauk_keu_rapb_item i ON i.rapb_id = r.id
        WHERE r.tahun = ? GROUP BY r.id, r.nama, r.status ORDER BY bel DESC, r.nama", [$tahun]);

    $d = ['tahun' => $tahun, 'dok' => [], 'contoh' => false, 'status' => ['disetujui' => 0, 'diajukan' => 0, 'draf' => 0, 'ditolak' => 0]];
    $jml = ['bel' => 0.0, 'rbel' => 0.0, 'pend' => 0.0, 'rpend' => 0.0];
    $semua = $jml;
    foreach ($dok as $r) {
        $d['contoh'] = $d['contoh'] || stripos((string) $r['nama'], '[CONTOH]') === 0;
        $nama = trim((string) preg_replace('/^\[CONTOH\]\s*/i', '', (string) $r['nama']));
        $nama = trim((string) preg_replace('/^RAPB\s+/i', '', $nama));
        $d['dok'][] = ['id' => (int) $r['id'], 'nama' => $nama, 'status' => $r['status'], 'bel' => (float) $r['bel'], 'rbel' => (float) $r['rbel']];
        if (isset($d['status'][$r['status']])) {
            $d['status'][$r['status']]++;
        }
        foreach ($semua as $k => $_) {
            $semua[$k] += (float) $r[$k];
            if ($r['status'] === 'disetujui') {
                $jml[$k] += (float) $r[$k];
            }
        }
    }
    $d['setuju'] = $jml;
    $d['semua'] = $semua;
    $d['audit'] = rows('SELECT tahun, status, opini, auditor FROM bauk_keu_audit ORDER BY tahun DESC, id DESC LIMIT 8');
    $d['audit'] = array_reverse($d['audit']);
    $d['auditJumlah'] = (int) val('SELECT COUNT(*) FROM bauk_keu_audit', [], 0);
    $d['auditSelesai'] = (int) val("SELECT COUNT(*) FROM bauk_keu_audit WHERE status = 'selesai'", [], 0);
    $d['auditJalan'] = $d['auditJumlah'] - $d['auditSelesai'];
    $d['temuan'] = (int) val('SELECT COUNT(*) FROM bauk_keu_temuan', [], 0);
    $d['temuanBuka'] = (int) val("SELECT COUNT(*) FROM bauk_keu_temuan WHERE status <> 'selesai'", [], 0);
    $d['diajukan'] = (int) val("SELECT COUNT(*) FROM bauk_keu_rapb WHERE status = 'diajukan'", [], 0);
    return $d;
}

function dsb_jad(): array
{
    $per = [];
    foreach (rows("SELECT tahun, COUNT(*) AS n, SUM(tersertifikasi = 1) AS serdos, SUM(pendidikan = 'S3') AS s3 FROM bauk_dosen_data GROUP BY tahun ORDER BY tahun") as $r) {
        $per[(int) $r['tahun']] = ['n' => (int) $r['n'], 'serdos' => (int) $r['serdos'], 's3' => (int) $r['s3']];
    }
    $per = array_slice($per, -6, null, true);
    $tahun = $per ? (int) array_key_last($per) : (int) date('Y');
    $kini = $per[$tahun] ?? ['n' => 0, 'serdos' => 0, 's3' => 0];
    $lalu = count($per) > 1 ? array_values($per)[count($per) - 2] : null;

    $jafung = ['Tenaga Pendidik / Belum Jafung' => 0, 'Asisten Ahli' => 0, 'Lektor' => 0, 'Lektor Kepala' => 0, 'Guru Besar' => 0];
    foreach (rows('SELECT jafung, COUNT(*) AS n FROM bauk_dosen_data WHERE tahun = ? GROUP BY jafung', [$tahun]) as $r) {
        $jafung[jad_jafung_baku((string) $r['jafung'])] += (int) $r['n'];
    }
    $kelompok = static function (string $kolom) use ($tahun): array {
        $h = [];
        foreach (rows("SELECT $kolom AS k, COUNT(*) AS n FROM bauk_dosen_data WHERE tahun = ? GROUP BY $kolom ORDER BY n DESC", [$tahun]) as $r) {
            $h[trim((string) $r['k']) === '' ? 'Belum diisi' : (string) $r['k']] = (int) $r['n'];
        }
        return $h;
    };
    $prodi = rows('SELECT prodi, COUNT(*) AS n, SUM(tersertifikasi = 1) AS serdos, SUM(pendidikan = \'S3\') AS s3 FROM bauk_dosen_data WHERE tahun = ? GROUP BY prodi ORDER BY n DESC, prodi', [$tahun]);
    $eligible = ['gb' => 0, 'lk' => 0, 'lektor' => 0];
    foreach (rows('SELECT kategori, COUNT(*) AS n FROM bauk_dosen_eligible GROUP BY kategori') as $r) {
        $eligible[$r['kategori']] = (int) $r['n'];
    }
    return ['per' => $per, 'tahun' => $tahun, 'kini' => $kini, 'lalu' => $lalu, 'jafung' => $jafung,
        'pendidikan' => $kelompok('pendidikan'), 'ikatan' => $kelompok('status_dosen'), 'prodi' => $prodi, 'eligible' => $eligible];
}

function dsb_aset(): array
{
    $d = ['kondisi' => ['baik' => 0, 'rusak_ringan' => 0, 'rusak_berat' => 0, 'hilang' => 0], 'unit' => 0, 'nilai' => 0.0];
    foreach (rows("SELECT kondisi, COALESCE(SUM(jumlah), 0) AS u, COALESCE(SUM(jumlah * COALESCE(harga, 0)), 0) AS v FROM bauk_aset_barang WHERE status = 'aktif' GROUP BY kondisi") as $r) {
        if (isset($d['kondisi'][$r['kondisi']])) {
            $d['kondisi'][$r['kondisi']] = (int) $r['u'];
            $d['unit'] += (int) $r['u'];
            $d['nilai'] += (float) $r['v'];
        }
    }

    $namaKategori = array_column(rows('SELECT kode, nama FROM bauk_aset_kategori'), 'nama', 'kode');
    $kat = [];
    foreach (rows("SELECT kategori, COALESCE(SUM(jumlah), 0) AS u, COALESCE(SUM(jumlah * COALESCE(harga, 0)), 0) AS v FROM bauk_aset_barang WHERE status = 'aktif' GROUP BY kategori ORDER BY u DESC") as $r) {
        $kat[] = [(string) ($namaKategori[$r['kategori']] ?? ASET_KATEGORI[$r['kategori']] ?? $r['kategori']), (int) $r['u'], (float) $r['v']];
    }
    if (count($kat) > 7) {
        $ekor = array_splice($kat, 6);
        $kat[] = [count($ekor) . ' kategori lain', array_sum(array_column($ekor, 1)), array_sum(array_column($ekor, 2))];
    }
    $d['kategori'] = $kat;

    /* perolehan per tahun: 12 tahun terakhir; yang lebih lama digabung */
    $thn = [];
    $d['tanpaTahun'] = 0;
    foreach (rows("SELECT tahun, COALESCE(SUM(jumlah), 0) AS u FROM bauk_aset_barang WHERE status = 'aktif' GROUP BY tahun") as $r) {
        $t = (int) $r['tahun'];
        if ($t < 1950 || $t > (int) date('Y') + 1) {
            $d['tanpaTahun'] += (int) $r['u'];
        } else {
            $thn[$t] = (int) $r['u'];
        }
    }
    $d['perolehan'] = [];
    if ($thn) {
        $akhir = max(array_keys($thn));
        $awal = max(min(array_keys($thn)), $akhir - 11);
        $lama = array_sum(array_filter($thn, static function ($t) use ($awal) { return $t < $awal; }, ARRAY_FILTER_USE_KEY));
        if ($lama) {
            $d['perolehan']['<' . $awal] = $lama;
        }
        for ($t = $awal; $t <= $akhir; $t++) {
            $d['perolehan'][(string) $t] = $thn[$t] ?? 0;
        }
    }

    $d['ruang'] = (int) val('SELECT COUNT(*) FROM bauk_aset_ruang WHERE aktif = 1', [], 0);
    $d['ruangTerisi'] = (int) val("SELECT COUNT(DISTINCT r.id) FROM bauk_aset_ruang r JOIN bauk_aset_barang b ON b.ruang_id = r.id AND b.status = 'aktif' WHERE r.aktif = 1", [], 0);

    $rusak = ['dilaporkan' => 0, 'diproses' => 0, 'selesai' => 0, 'ditolak' => 0];
    $buka = ['sarana' => 0, 'prasarana' => 0];
    foreach (rows('SELECT jenis, status, COUNT(*) AS n FROM bauk_aset_kerusakan GROUP BY jenis, status') as $r) {
        $rusak[$r['status']] = ($rusak[$r['status']] ?? 0) + (int) $r['n'];
        if (in_array($r['status'], ['dilaporkan', 'diproses'], true)) {
            $buka[$r['jenis']] = ($buka[$r['jenis']] ?? 0) + (int) $r['n'];
        }
    }
    $d['rusak'] = $rusak;
    $d['rusakBuka'] = $buka;

    $bln = [];
    for ($i = 5; $i >= 0; $i--) {
        $ts = strtotime(date('Y-m-01') . " -$i months");
        $bln[date('Y-m', $ts)] = mb_substr(NAMA_BULAN[(int) date('n', $ts)], 0, 3) . ' ' . date('y', $ts);
    }
    $pb = ['sarana' => array_fill_keys(array_keys($bln), 0), 'prasarana' => array_fill_keys(array_keys($bln), 0)];
    foreach (rows("SELECT DATE_FORMAT(tanggal_lapor, '%Y-%m') AS ym, jenis, COUNT(*) AS n FROM bauk_aset_kerusakan WHERE tanggal_lapor >= ? GROUP BY ym, jenis", [array_key_first($bln) . '-01']) as $r) {
        if (isset($pb[$r['jenis']][$r['ym']])) {
            $pb[$r['jenis']][$r['ym']] = (int) $r['n'];
        }
    }
    $d['bulan'] = array_values($bln);
    $d['rusakBulan'] = ['sarana' => array_values($pb['sarana']), 'prasarana' => array_values($pb['prasarana'])];

    /* alur pengajuan barang: jumlah pengajuan dan nilainya per tahap */
    $alur = [];
    foreach (['diajukan', 'disetujui', 'dibeli', 'diterima', 'ditolak'] as $s) {
        $alur[$s] = ['n' => 0, 'nilai' => 0.0];
    }
    $tambahan = aset_pengajuan_item_tambahan_semua();
    foreach (rows('SELECT * FROM bauk_aset_pengajuan') as $p) {
        if (!isset($alur[$p['status']])) {
            continue;
        }
        $nilai = $p['nilai_realisasi'] !== null && in_array($p['status'], ['dibeli', 'diterima'], true)
            ? (float) $p['nilai_realisasi']
            : (float) aset_pengajuan_total_item(aset_pengajuan_semua_item($p, $tambahan));
        $alur[$p['status']]['n']++;
        $alur[$p['status']]['nilai'] += $nilai;
    }
    $d['alur'] = $alur;
    $d['opnameJalan'] = (int) val("SELECT COUNT(*) FROM bauk_aset_opname WHERE status = 'berjalan'", [], 0);
    return $d;
}

function dsb_hibah(): array
{
    $semua = hibah_semua();
    $tahun = hibah_kelompok($semua, 'tahun');
    ksort($tahun);
    $d = ['total' => hibah_total($semua), 'label' => [], 'diusulkan' => [], 'disetujui' => [], 'status' => [], 'sumber' => [], 'contoh' => false, 'menunggu' => 0];
    foreach (array_slice($tahun, -6, null, true) as $t => $daftar) {
        $n = hibah_total($daftar);
        $d['label'][] = (string) $t;
        $d['diusulkan'][] = $n['diusulkan'];
        $d['disetujui'][] = $n['disetujui'];
    }
    foreach (array_keys(HIBAH_STATUS) as $s) {
        $d['status'][$s] = 0;
    }
    foreach ($semua as $x) {
        $s = (string) ($x['status'] ?? 'diusulkan');
        $d['status'][$s] = ($d['status'][$s] ?? 0) + 1;
        $d['contoh'] = $d['contoh'] || stripos((string) ($x['keterangan'] ?? ''), '[CONTOH]') !== false;
    }
    $d['menunggu'] = ($d['status']['diusulkan'] ?? 0) + ($d['status']['direview'] ?? 0);
    foreach (hibah_kelompok($semua, 'sumber') as $nama => $daftar) {
        $n = hibah_total($daftar);
        $d['sumber'][] = [(string) $nama === '-' ? 'Belum diisi' : (string) $nama, $n['disetujui'], $n['diusulkan'], $n['jumlah']];
    }
    usort($d['sumber'], static function ($a, $b) { return [$b[1], $b[2]] <=> [$a[1], $a[2]]; });
    if (count($d['sumber']) > 6) {
        $ekor = array_splice($d['sumber'], 5);
        $d['sumber'][] = ['Sumber lainnya', array_sum(array_column($ekor, 1)), array_sum(array_column($ekor, 2)), array_sum(array_column($ekor, 3))];
    }
    return $d;
}

/** Data seluruh bidang yang boleh dilihat pengguna: ['keu' => [...], 'jad' => [...], 'aset' => [...], 'hibah' => [...]]. */
function dsb_data(): array
{
    $d = [];
    foreach (['keu' => boleh_keu(), 'jad' => boleh_jad(), 'aset' => boleh_aset(), 'hibah' => can('menu_hibah')] as $k => $boleh) {
        if (!$boleh) {
            continue;
        }
        try {
            $d[$k] = ('dsb_' . $k)();
        } catch (Throwable $e) {
            error_log('beranda BAUK (' . $k . '): ' . $e->getMessage());
            $d[$k] = null;
        }
    }
    return $d;
}

<?php
/** Rekap & laporan PMB (dimensi mengikuti pmb.uis.ac.id: periode, jalur, gelombang, jenjang, prodi, sistem kuliah). */

const SQL_LULUS = "p.status IN ('lulus','daftar_ulang')";

function lap_ringkasan(int $periodeId): array
{
    $p = row("SELECT COUNT(*) AS pendaftar, SUM(lunas) AS lunas, SUM(status IN ('tes','lulus','cadangan','tidak_lulus','daftar_ulang')) AS tes,
                SUM(status IN ('lulus','daftar_ulang')) AS lulus, SUM(status = 'daftar_ulang') AS ulang, SUM(status = 'mundur') AS mundur, SUM(CASE WHEN lunas = 1 THEN COALESCE(nominal, 0) ELSE 0 END) AS uang
              FROM pmb_pendaftar WHERE periode_id = ?", [$periodeId]);
    $p['peminat'] = (int) val('SELECT COUNT(*) FROM pmb_peminat WHERE periode_id = ?', [$periodeId], 0);
    $p['konversi'] = (int) val("SELECT COUNT(*) FROM pmb_peminat WHERE periode_id = ? AND status = 'mendaftar'", [$periodeId], 0);
    $p['surat'] = (int) val("SELECT COUNT(*) FROM pmb_surat WHERE periode_id = ? AND status <> 'batal'", [$periodeId], 0);
    $p['kunjungan'] = (int) val("SELECT COUNT(*) FROM pmb_surat WHERE periode_id = ? AND status = 'terlaksana'", [$periodeId], 0);
    return array_map(static fn ($v) => (int) $v, $p);
}

function lap_per_prodi(int $periodeId): array
{
    $d = array_column(rows("SELECT prodi_id, COUNT(*) AS pendaftar, SUM(lunas) AS lunas FROM pmb_pendaftar WHERE periode_id = ? GROUP BY prodi_id", [$periodeId]), null, 'prodi_id');
    $l = array_column(rows("SELECT COALESCE(prodi_lulus_id, prodi_id) AS pr, COUNT(*) AS lulus, SUM(status = 'daftar_ulang') AS ulang FROM pmb_pendaftar p WHERE periode_id = ? AND " . SQL_LULUS . ' GROUP BY pr', [$periodeId]), null, 'pr');
    $m = array_column(rows('SELECT prodi_id, COUNT(*) AS n FROM pmb_peminat WHERE periode_id = ? GROUP BY prodi_id', [$periodeId]), 'n', 'prodi_id');
    $hasil = [];
    foreach (prodi_semua(false) as $pr) {
        $id = $pr['id'];
        $baris = ['prodi' => $pr['nama'], 'fakultas' => $pr['fakultas'], 'jenjang' => $pr['jenjang'], 'kuota' => (int) $pr['kuota'], 'target' => (int) $pr['target'],
            'peminat' => (int) ($m[$id] ?? 0), 'pendaftar' => (int) ($d[$id]['pendaftar'] ?? 0), 'lunas' => (int) ($d[$id]['lunas'] ?? 0),
            'lulus' => (int) ($l[$id]['lulus'] ?? 0), 'ulang' => (int) ($l[$id]['ulang'] ?? 0)];
        if ($pr['aktif'] || $baris['pendaftar'] || $baris['peminat']) {
            $hasil[] = $baris;
        }
    }
    $tak = $d[''] ?? $d[null] ?? null;
    if ($tak) {
        $hasil[] = ['prodi' => '(prodi tidak dikenali)', 'fakultas' => '-', 'jenjang' => '-', 'kuota' => 0, 'target' => 0, 'peminat' => 0, 'pendaftar' => (int) $tak['pendaftar'], 'lunas' => (int) $tak['lunas'], 'lulus' => 0, 'ulang' => 0];
    }
    return $hasil;
}

/** Rekap pendaftar menurut satu kolom: [label, pendaftar, lunas, lulus, ulang]. */
function lap_kelompok(int $periodeId, string $kolom, int $batas = 100): array
{
    $sah = ['jalur', 'gelombang', 'jenjang', 'sistem_kuliah', 'jk', 'asal_sekolah', 'kota', 'status'];
    if (!in_array($kolom, $sah, true)) {
        return [];
    }
    return rows("SELECT COALESCE(NULLIF(p.$kolom, ''), '(tidak diisi)') AS label, COUNT(*) AS pendaftar, SUM(p.lunas) AS lunas,
                   SUM(" . SQL_LULUS . ") AS lulus, SUM(p.status = 'daftar_ulang') AS ulang, SUM(CASE WHEN p.lunas = 1 THEN COALESCE(p.nominal, 0) ELSE 0 END) AS uang
                 FROM pmb_pendaftar p WHERE p.periode_id = ? GROUP BY label ORDER BY pendaftar DESC, label LIMIT " . (int) $batas, [$periodeId]);
}

/** Tren 12 bulan terakhir: [bulan => [peminat, pendaftar]]. */
function lap_tren(int $periodeId): array
{
    $p = array_column(rows("SELECT DATE_FORMAT(tgl_daftar, '%Y-%m') AS b, COUNT(*) AS n FROM pmb_pendaftar WHERE periode_id = ? AND tgl_daftar IS NOT NULL GROUP BY b", [$periodeId]), 'n', 'b');
    $m = array_column(rows("SELECT DATE_FORMAT(dibuat, '%Y-%m') AS b, COUNT(*) AS n FROM pmb_peminat WHERE periode_id = ? GROUP BY b", [$periodeId]), 'n', 'b');
    $semua = array_merge(array_keys($p), array_keys($m), [date('Y-m')]);
    $akhir = max($semua);
    $hasil = [];
    for ($i = 11; $i >= 0; $i--) {
        $b = date('Y-m', strtotime($akhir . "-01 -$i months"));
        $hasil[$b] = [(int) ($m[$b] ?? 0), (int) ($p[$b] ?? 0)];
    }
    return $hasil;
}

function lap_sumber(int $periodeId): array
{
    return rows("SELECT sumber, COUNT(*) AS peminat, SUM(jumlah_kontak > 0) AS dihubungi, SUM(status = 'mendaftar') AS mendaftar
                   FROM pmb_peminat WHERE periode_id = ? GROUP BY sumber ORDER BY peminat DESC", [$periodeId]);
}

function lap_mitra(int $periodeId, int $batas = 200): array
{
    return rows("SELECT m.id, m.nama, m.jenis, m.kota,
          (SELECT COUNT(*) FROM pmb_surat s WHERE s.mitra_id = m.id AND s.periode_id = ? AND s.status <> 'batal') AS surat,
          (SELECT COUNT(*) FROM pmb_surat s WHERE s.mitra_id = m.id AND s.periode_id = ? AND s.status = 'terlaksana') AS kunjungan,
          (SELECT COALESCE(SUM(s.jumlah_hadir), 0) FROM pmb_surat s WHERE s.mitra_id = m.id AND s.periode_id = ?) AS hadir,
          (SELECT COUNT(*) FROM pmb_peminat x WHERE x.mitra_id = m.id AND x.periode_id = ?) AS peminat,
          (SELECT COUNT(*) FROM pmb_pendaftar p WHERE p.periode_id = ? AND (p.asal_sekolah = m.nama OR p.peminat_id IN (SELECT id FROM pmb_peminat y WHERE y.mitra_id = m.id))) AS pendaftar
        FROM pmb_mitra m HAVING surat > 0 OR peminat > 0 OR pendaftar > 0 ORDER BY pendaftar DESC, peminat DESC, surat DESC, m.nama LIMIT " . (int) $batas,
        [$periodeId, $periodeId, $periodeId, $periodeId, $periodeId]);
}

function lap_petugas(int $periodeId): array
{
    return rows("SELECT m.petugas_id, COUNT(*) AS pegang, SUM(m.jumlah_kontak > 0) AS dihubungi, SUM(m.jumlah_kontak) AS kontak, SUM(m.status = 'mendaftar') AS mendaftar
                   FROM pmb_peminat m WHERE m.periode_id = ? AND m.petugas_id IS NOT NULL GROUP BY m.petugas_id ORDER BY mendaftar DESC, pegang DESC", [$periodeId]);
}

function lap_tes(int $periodeId): array
{
    $d = hasil_seleksi($periodeId);
    $per = [];
    foreach ($d as $p) {
        $n = prodi_nama($p['prodi_id'], '(tidak dikenali)');
        $per[$n] ??= ['prodi' => $n, 'peserta' => 0, 'tulis' => [], 'wawancara' => [], 'akhir' => [], 'lulus' => 0, 'tidak' => 0, 'cadangan' => 0];
        $per[$n]['peserta']++;
        foreach (['tulis', 'wawancara', 'akhir'] as $k) {
            if ($p[$k] !== null) {
                $per[$n][$k][] = $p[$k];
            }
        }
        if (in_array($p['status'], ['lulus', 'daftar_ulang'], true)) {
            $per[$n]['lulus']++;
        } elseif ($p['status'] === 'tidak_lulus') {
            $per[$n]['tidak']++;
        } elseif ($p['status'] === 'cadangan') {
            $per[$n]['cadangan']++;
        }
    }
    foreach ($per as &$r) {
        foreach (['tulis', 'wawancara', 'akhir'] as $k) {
            $r[$k] = $r[$k] ? round(array_sum($r[$k]) / count($r[$k]), 2) : null;
        }
    }
    unset($r);
    ksort($per);
    $kes = array_column(rows("SELECT k.hasil, COUNT(*) AS n FROM pmb_kesehatan k JOIN pmb_pendaftar p ON p.id = k.pendaftar_id WHERE p.periode_id = ? GROUP BY k.hasil", [$periodeId]), 'n', 'hasil');
    return ['prodi' => array_values($per), 'kesehatan' => $kes];
}

/** Buku kerja Excel berisi seluruh laporan. */
function laporan_lembar(array $periode): array
{
    $id = (int) $periode['id'];
    $sub = 'PMB ' . $periode['nama'] . ' · diekspor ' . tgl_indo(date('Y-m-d')) . ' ' . date('H:i');
    $r = lap_ringkasan($id);
    $lembar = [];
    $lembar[] = ekspor_lembar('Ringkasan', 'Ringkasan PMB Universitas Ibnu Sina', ['Indikator', 'Jumlah'], [
        ['Peminat', $r['peminat']], ['Peminat menjadi pendaftar', $r['konversi']], ['Pendaftar', $r['pendaftar']], ['Formulir lunas', $r['lunas']], ['Mengikuti seleksi', $r['tes']],
        ['Lulus', $r['lulus']], ['Daftar ulang', $r['ulang']], ['Mengundurkan diri', $r['mundur']], ['Penerimaan formulir (Rp)', $r['uang']], ['Surat sosialisasi', $r['surat']], ['Kunjungan terlaksana', $r['kunjungan']]], [34, 18], $sub);
    $lembar[] = ekspor_lembar('Program Studi', 'Rekap per Program Studi', ['Program Studi', 'Fakultas', 'Jenjang', 'Kuota', 'Target', 'Peminat', 'Pendaftar', 'Lunas', 'Lulus', 'Daftar Ulang', 'Capaian Target (%)'],
        array_map(static fn ($x) => [$x['prodi'], $x['fakultas'], $x['jenjang'], $x['kuota'], $x['target'], $x['peminat'], $x['pendaftar'], $x['lunas'], $x['lulus'], $x['ulang'], $x['target'] ? round($x['pendaftar'] / $x['target'] * 100, 1) : ''], lap_per_prodi($id)), [34, 30, 8], $sub);
    foreach (['jalur' => 'Jalur', 'gelombang' => 'Gelombang', 'jenjang' => 'Jenjang', 'sistem_kuliah' => 'Sistem Kuliah', 'jk' => 'Jenis Kelamin', 'asal_sekolah' => 'Asal Sekolah', 'kota' => 'Kota'] as $k => $l) {
        $lembar[] = ekspor_lembar($l, "Rekap per $l", [$l, 'Pendaftar', 'Lunas', 'Lulus', 'Daftar Ulang', 'Penerimaan (Rp)'],
            array_map(static fn ($x) => [$k === 'jk' ? (['L' => 'Laki-laki', 'P' => 'Perempuan'][$x['label']] ?? $x['label']) : $x['label'], (int) $x['pendaftar'], (int) $x['lunas'], (int) $x['lulus'], (int) $x['ulang'], (int) $x['uang']], lap_kelompok($id, $k, 1000)), [36, 12, 10, 10, 12, 16], $sub);
    }
    $lembar[] = ekspor_lembar('Tren', 'Tren Bulanan', ['Bulan', 'Peminat', 'Pendaftar'], array_map(static fn ($b, $v) => [NAMA_BULAN[(int) substr($b, 5)] . ' ' . substr($b, 0, 4), $v[0], $v[1]], array_keys(lap_tren($id)), lap_tren($id)), [20, 10, 10], $sub);
    $lembar[] = ekspor_lembar('Sumber Peminat', 'Sumber Peminat & Konversi', ['Sumber', 'Peminat', 'Dihubungi', 'Mendaftar', 'Konversi (%)'],
        array_map(static fn ($x) => [SUMBER_PEMINAT[$x['sumber']] ?? $x['sumber'], (int) $x['peminat'], (int) $x['dihubungi'], (int) $x['mendaftar'], $x['peminat'] ? round($x['mendaftar'] / $x['peminat'] * 100, 1) : 0], lap_sumber($id)), [32], $sub);
    $lembar[] = ekspor_lembar('Promosi', 'Hasil Promosi per Sekolah / Instansi', ['Nama', 'Jenis', 'Kota', 'Surat', 'Kunjungan', 'Peserta Hadir', 'Peminat', 'Pendaftar'],
        array_map(static fn ($x) => [$x['nama'], JENIS_MITRA[$x['jenis']]['label'], $x['kota'], (int) $x['surat'], (int) $x['kunjungan'], (int) $x['hadir'], (int) $x['peminat'], (int) $x['pendaftar']], lap_mitra($id, 2000)), [36, 12, 16], $sub);
    $lembar[] = ekspor_lembar('Follow-up', 'Kinerja Petugas Follow-up', ['Petugas', 'Peminat Dipegang', 'Sudah Dihubungi', 'Jumlah Kontak', 'Mendaftar', 'Konversi (%)'],
        array_map(static fn ($x) => [nama_pengguna((int) $x['petugas_id']), (int) $x['pegang'], (int) $x['dihubungi'], (int) $x['kontak'], (int) $x['mendaftar'], $x['pegang'] ? round($x['mendaftar'] / $x['pegang'] * 100, 1) : 0], lap_petugas($id)), [30], $sub);
    $lembar[] = ekspor_lembar('Seleksi', 'Rekap Seleksi per Program Studi', ['Program Studi', 'Peserta', 'Rata-rata Tulis', 'Rata-rata Wawancara', 'Rata-rata Akhir', 'Lulus', 'Cadangan', 'Tidak Lulus'],
        array_map(static fn ($x) => [$x['prodi'], $x['peserta'], $x['tulis'] ?? '', $x['wawancara'] ?? '', $x['akhir'] ?? '', $x['lulus'], $x['cadangan'], $x['tidak']], lap_tes($id)['prodi']), [34], $sub);
    return $lembar;
}

/** Baris bar horizontal untuk laporan di layar. */
function bar_baris(string $label, int $nilai, int $maks, string $warna = 'biru'): string
{
    return '<div class="pmb-bar"><span>' . e($label) . '</span>' . meter($maks ? $nilai / $maks * 100 : 0, $warna) . '<b>' . angka($nilai) . '</b></div>';
}

function grafik_tren(array $tren): string
{
    $maks = max(1, max(array_map(static fn ($v) => max($v), $tren)));
    $s = '<div class="pmb-grafik">';
    foreach ($tren as $b => [$m, $p]) {
        $s .= '<div title="' . e(NAMA_BULAN[(int) substr($b, 5)] . ' ' . substr($b, 0, 4) . ": $m peminat, $p pendaftar") . '"><b>' . ($p ?: '') . '</b>'
            . '<span style="display:flex;gap:2px;align-items:flex-end;width:100%;justify-content:center;height:100%">'
            . '<i class="pmb-t-peminat" style="height:' . round($m / $maks * 100) . '%;width:40%"></i><i class="pmb-t-pendaftar" style="height:' . round($p / $maks * 100) . '%;width:40%"></i></span>'
            . '<small>' . e(mb_substr(NAMA_BULAN[(int) substr($b, 5)], 0, 3)) . '</small></div>';
    }
    return $s . '</div><p class="kecil pmb-t-ket"><span class="pmb-t-peminat"></span> Peminat &nbsp; <span class="pmb-t-pendaftar"></span> Pendaftar</p>';
}

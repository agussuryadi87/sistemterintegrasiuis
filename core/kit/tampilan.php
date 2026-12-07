<?php
/** Tata letak modul-kit (sidebar navy bertema SIM Kinerja) + dasbor + laporan. */

/** Kunci menu → [jenis, kunci, judul, ikon]. */
function kit_menu(): array
{
    $def = K()['def'];
    $hasil = [];
    foreach ($def['menu'] ?? [] as $grup => $kunci) {
        foreach ($kunci as $k) {
            if (isset($def['entitas'][$k])) {
                if (!kit_boleh($k, 'lihat')) {
                    continue;
                }
                $hasil[$grup][] = ['e:' . $k, kit_url(['h' => 'e', 'k' => $k]), $def['entitas'][$k]['judul'], $def['entitas'][$k]['ikon'] ?? 'tabel'];
            } elseif (isset($def['laporan'][$k])) {
                $hasil[$grup][] = ['l:' . $k, kit_url(['h' => 'l', 'k' => $k]), $def['laporan'][$k]['judul'], 'laporan'];
            } elseif (isset($def['halaman'][$k]) && kit_boleh_peran($def['halaman'][$k]['peran'] ?? null)) {
                $hasil[$grup][] = ['p:' . $k, kit_url(['h' => 'p', 'k' => $k]), $def['halaman'][$k]['judul'], $def['halaman'][$k]['ikon'] ?? 'dokumen'];
            }
        }
    }
    return $hasil;
}

function kit_layout(string $judul, string $isi, string $aktif = ''): void
{
    $def = K()['def'];
    $p = pengguna();
    ?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($judul) ?> · <?= e($def['nama']) ?></title>
  <link rel="icon" href="<?= e(aset('img/favicon.png')) ?>">
  <link rel="stylesheet" href="<?= e(aset('css/portal.css')) ?>">
  <link rel="stylesheet" href="<?= e(aset('css/modul-kit.css')) ?>">
  <script src="<?= e(aset('js/portal.js')) ?>" defer></script>
</head>
<body class="kit">
  <aside class="sisi" id="sisi">
    <div class="sisi-merek">
      <img src="<?= e(aset('img/logo-uis-mark.png')) ?>" alt="">
      <div><b><?= e($def['nama']) ?></b><span><?= e(APP_INSTITUSI) ?></span></div>
    </div>
    <nav class="sisi-nav" aria-label="Menu modul">
      <a href="<?= e(kit_url()) ?>" class="<?= $aktif === '' || $aktif === 'beranda' ? 'aktif' : '' ?>"><?= ikon('beranda', 17) ?><span>Beranda</span></a>
      <?php foreach (kit_menu() as $grup => $item): ?>
        <div class="sisi-grup"><?= e($grup) ?></div>
        <?php foreach ($item as [$kunci, $href, $nama, $ik]): ?>
          <a href="<?= e($href) ?>" class="<?= $aktif === $kunci ? 'aktif' : '' ?>"><?= ikon($ik, 17) ?><span><?= e($nama) ?></span></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sisi-kaki"><?= e(APP_INSTITUSI) ?> · <?= e(APP_SINGKAT) ?> v<?= e(APP_VERSI) ?></div>
  </aside>

  <div class="kit-utama">
    <header class="atas">
      <h1><?= e($judul) ?><small><?= e(K()['def']['peran'][kit_peran()] ?? '') ?></small></h1>
      <div class="atas-aksi">
        <a class="tombol tombol-garis tombol-kecil" href="<?= e(uis_portal_url('index.php')) ?>" title="Kembali ke Daftar Modul"><?= ikon('beranda', 15) ?> Portal</a>
        <span class="chip"><span class="avatar avatar-kecil"><?= e(inisial($p['nama'])) ?></span><span><?= e($p['nama']) ?></span></span>
        <a class="tombol tombol-garis tombol-kecil" href="<?= e(kit_url(['h' => 'keluar'])) ?>"><?= ikon('keluar', 15) ?> Keluar</a>
      </div>
    </header>
    <main class="kit-isi">
      <?php foreach (ambil_flash() as $f): ?>
        <div class="notif notif-<?= e($f['tipe']) ?>" role="status"><?= ikon($f['tipe'] === 'ok' ? 'centang' : ($f['tipe'] === 'galat' ? 'silang' : 'info'), 17) ?><div><?= e($f['pesan']) ?></div></div>
      <?php endforeach; ?>
      <?= $isi ?>
    </main>
  </div>
</body>
</html>
<?php
}

/** Format nilai kartu dasbor / sel laporan. */
function kit_format($nilai, string $format = 'angka'): string
{
    if ($nilai === null || $nilai === '') {
        return '-';
    }
    switch ($format) {
        case 'uang':
            return rupiah_ringkas((float) $nilai);
        case 'rupiah':
            return rupiah((float) $nilai);
        case 'persen':
            return number_format((float) $nilai, 1, ',', '.') . '%';
        case 'tanggal':
            return tgl_indo((string) $nilai);
        case 'desimal':
            return number_format((float) $nilai, 2, ',', '.');
        case 'teks':
            return e((string) $nilai);
        default:
            return is_numeric($nilai) ? angka($nilai) : e((string) $nilai);
    }
}

function kit_dasbor(): void
{
    $def = K()['def'];
    $d = $def['dasbor'] ?? [];
    ob_start();
    echo '<div class="kit-sambut"><div><h2>' . e($def['nama']) . '</h2><p>' . e($def['deskripsi'] ?? '') . '</p></div></div>';

    if (!empty($d['kartu'])) {
        echo '<div class="kartu-angka">';
        foreach ($d['kartu'] as $kt) {
            try {
                $v = val($kt['sql'], $kt['param'] ?? [], 0);
            } catch (Throwable $ex) {
                error_log('dasbor ' . K()['kode'] . ': ' . $ex->getMessage());
                $v = null;
            }
            echo '<div class="' . e($kt['warna'] ?? '') . '"><b>' . kit_format($v, $kt['format'] ?? 'angka') . '</b><span>' . e($kt['judul']) . '</span></div>';
        }
        echo '</div>';
    }

    echo '<div class="dua-kolom">';
    foreach ($d['bar'] ?? [] as $b) {
        try {
            $baris = rows($b['sql'], $b['param'] ?? []);
        } catch (Throwable $ex) {
            error_log('dasbor bar ' . K()['kode'] . ': ' . $ex->getMessage());
            $baris = [];
        }
        $maks = max(array_map(static fn ($r) => (float) $r['nilai'], $baris) ?: [1]) ?: 1;
        echo '<section class="kotak"><h2>' . e($b['judul']) . '</h2>';
        if (!$baris) {
            echo '<p class="lemah">Belum ada data.</p>';
        }
        foreach ($baris as $r) {
            $lebar = max(2, round((float) $r['nilai'] / $maks * 100));
            echo '<div class="bar-baris"><span class="bar-label" title="' . e($r['label']) . '">' . e(mb_strimwidth((string) $r['label'], 0, 34, '…'))
               . '</span><span class="bar-jalur"><i style="width:' . $lebar . '%"></i></span><b>' . kit_format($r['nilai'], $b['format'] ?? 'angka') . '</b></div>';
        }
        echo '</section>';
    }
    echo '</div>';

    foreach ($d['tabel'] ?? [] as $t) {
        try {
            $baris = rows($t['sql'], $t['param'] ?? []);
        } catch (Throwable $ex) {
            error_log('dasbor tabel ' . K()['kode'] . ': ' . $ex->getMessage());
            $baris = [];
        }
        echo '<section class="kotak tabel-wadah"><h2>' . e($t['judul']) . '</h2>';
        echo kit_tabel_html($baris, $t['kolom']);
        echo '</section>';
    }
    kit_layout('Beranda', (string) ob_get_clean(), 'beranda');
}

/** Tabel HTML dari baris SQL. $kolom: ['Judul' => 'alias'] atau ['Judul' => ['alias', 'format']]. */
function kit_tabel_html(array $baris, array $kolom): string
{
    if (!$baris) {
        return '<p class="lemah">Tidak ada data.</p>';
    }
    $s = '<table class="tabel"><thead><tr>';
    foreach ($kolom as $judul => $_) {
        $s .= '<th>' . e($judul) . '</th>';
    }
    $s .= '</tr></thead><tbody>';
    foreach ($baris as $r) {
        $s .= '<tr>';
        foreach ($kolom as $_ => $spek) {
            [$alias, $fmt] = is_array($spek) ? [$spek[0], $spek[1] ?? 'teks'] : [$spek, 'teks'];
            $angka = in_array($fmt, ['angka', 'uang', 'rupiah', 'persen', 'desimal'], true);
            $s .= '<td' . ($angka ? ' class="angka"' : '') . '>' . kit_format($r[$alias] ?? null, $fmt) . '</td>';
        }
        $s .= '</tr>';
    }
    return $s . '</tbody></table>';
}

function kit_rute_laporan(string $k): void
{
    $lap = K()['def']['laporan'][$k] ?? null;
    if (!$lap || !kit_boleh_peran($lap['peran'] ?? null)) {
        kit_halaman_galat(404, 'Laporan tidak ditemukan', 'Laporan yang diminta tidak tersedia.');
    }
    // Parameter laporan
    $nilai = [];
    foreach ($lap['param'] ?? [] as $nama => $spek) {
        $v = get('p_' . $nama, (string) ($spek[2] ?? ''));
        $nilai[$nama] = $spek[1] === 'angka' ? (is_numeric($v) ? $v + 0 : ($spek[2] ?? 0)) : $v;
    }
    $sql = preg_replace_callback('/(?<!:):([a-z_][a-z0-9_]*)/i', static function ($m) use ($nilai, &$urut) {
        $urut[] = $nilai[$m[1]] ?? null;
        return '?';
    }, $lap['sql']);
    try {
        $baris = rows($sql, $urut ?? []);
    } catch (Throwable $ex) {
        error_log('laporan ' . K()['kode'] . '/' . $k . ': ' . $ex->getMessage());
        $baris = [];
        flash('galat', 'Laporan tidak dapat dihitung. Hubungi administrator.');
    }
    if (get('ekspor') === '1') {
        kit_csv($lap['judul'], array_keys($lap['kolom']), array_map(static function ($r) use ($lap) {
            return array_map(static fn ($spek) => $r[is_array($spek) ? $spek[0] : $spek] ?? '', array_values($lap['kolom']));
        }, $baris));
    }
    ob_start();
    echo '<div class="judul-halaman"><div><h1>' . e($lap['judul']) . '</h1><p>' . e($lap['deskripsi'] ?? '') . '</p></div>'
       . '<a class="tombol tombol-garis" href="' . e(kit_url(['h' => 'l', 'k' => $k, 'ekspor' => 1] + array_combine(array_map(static fn ($n) => 'p_' . $n, array_keys($nilai)), array_values($nilai)))) . '">'
       . ikon('unduh', 15) . ' Ekspor CSV</a></div>';
    if ($lap['param'] ?? []) {
        echo '<form method="get" class="bilah-alat"><input type="hidden" name="h" value="l"><input type="hidden" name="k" value="' . e($k) . '">';
        foreach ($lap['param'] as $nama => $spek) {
            echo '<label class="cek" style="margin:0">' . e($spek[0]) . ' <input type="' . ($spek[1] === 'angka' ? 'number' : 'text') . '" name="p_' . e($nama) . '" value="' . e($nilai[$nama]) . '" style="width:130px"></label>';
        }
        echo '<button class="tombol tombol-garis" type="submit">' . ikon('cari', 15) . ' Tampilkan</button></form>';
    }
    echo '<section class="kotak tabel-wadah" style="padding:0">' . kit_tabel_html($baris, $lap['kolom']) . '</section>';
    echo '<p class="lemah">' . count($baris) . ' baris</p>';
    kit_layout($lap['judul'], (string) ob_get_clean(), 'l:' . $k);
}

/** Kirim CSV (UTF-8 BOM) lalu hentikan. */
function kit_csv(string $nama, array $judul, array $baris): void
{
    $berkas = preg_replace('/[^A-Za-z0-9_-]+/', '-', strtolower($nama)) . '-' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $berkas . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, $judul);
    foreach ($baris as $b) {
        fputcsv($out, array_map(static fn ($v) => (string) $v, $b));
    }
    fclose($out);
    exit;
}

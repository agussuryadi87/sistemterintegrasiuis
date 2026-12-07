<?php
/**
 * CRUD generik modul-kit.
 *
 * Definisi entitas (di definisi.php modul):
 *   'pegawai' => [
 *     'judul' => 'Data Pegawai', 'tabel' => 'kepegawaian_pegawai', 'ikon' => 'pegawai',
 *     'kolom' => ['nip', 'nama', 'unit_id'],          // kolom pada daftar
 *     'cari' => ['nama', 'nip'], 'filter' => ['jenis', 'unit_id'], 'urut' => 't.nama ASC',
 *     'unit' => 'unit_id',                             // operator hanya melihat unit & turunannya
 *     'lihat' => [...peran], 'tulis' => ['admin','operator'], 'hapus' => ['admin'],
 *     'anak' => ['riwayat' => 'pegawai_id'],           // entitas anak (kunci asing) dibuka dari halaman ubah
 *     'sebelum' => function (array &$data, ?array $lama, string $aksi): ?string { ... galat | null },
 *     'sesudah' => function (int $id, array $data, string $aksi): void { ... },
 *     'field' => [ 'nama' => ['label' => 'Nama', 'tipe' => 'teks', 'wajib' => true], ... ],
 *   ]
 * Tipe field: teks, teksPanjang, angka, uang, tanggal, pilih(opsi), ref(ref), ya_tidak, email, url.
 * Opsi umum field: wajib, unik, baca (hanya-baca saat ubah), bawaan, bantu, maks, min, lebar ('penuh').
 */

function kit_ent(string $k): ?array
{
    return K()['def']['entitas'][$k] ?? null;
}

function kit_boleh(string $k, string $aksi): bool
{
    $e = kit_ent($k);
    if (!$e) {
        return false;
    }
    $bawaan = ['tulis' => ['admin', 'operator'], 'hapus' => ['admin'], 'lihat' => null];
    $izin = $e[$aksi] ?? $bawaan[$aksi] ?? null;
    return $izin === null || in_array(kit_peran(), $izin, true);
}

/** Opsi untuk field ber-tipe ref: [id => label]. */
function kit_ref_opsi(array $f): array
{
    $r = $f['ref'];
    $id = $r['id'] ?? 'id';
    $where = [];
    $param = [];
    if (!empty($r['where'])) {
        $where[] = $r['where'];
    }
    if (($r['tabel'] ?? '') === 'core_unit' && is_array($lu = kit_lingkup_unit())) {
        $where[] = $lu ? 'r.' . $id . ' IN (' . in_placeholder($lu) . ')' : '1 = 0';
        $param = $lu;
    }
    $sql = "SELECT r.$id AS i, {$r['label']} AS l FROM {$r['tabel']} r" . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . ' ORDER BY ' . ($r['urut'] ?? 'l') . ' LIMIT 4000';
    return array_column(rows($sql, $param), 'l', 'i');
}

function kit_opsi_field(array $f): array
{
    if (($f['tipe'] ?? '') === 'ya_tidak') {
        return ['1' => 'Ya', '0' => 'Tidak'];
    }
    return ($f['tipe'] ?? '') === 'ref' ? kit_ref_opsi($f) : ($f['opsi'] ?? []);
}

/** Susun WHERE dasar (lingkup unit + saringan + pencarian) untuk daftar. */
function kit_syarat(array $e): array
{
    $w = ['1 = 1'];
    $p = [];
    if (!empty($e['unit']) && is_array($lu = kit_lingkup_unit())) {
        $w[] = $lu ? 't.' . $e['unit'] . ' IN (' . in_placeholder($lu) . ')' : '1 = 0';
        $p = array_merge($p, $lu);
    }
    foreach ($e['filter'] ?? [] as $f) {
        $v = get('f_' . $f);
        if ($v !== '' && isset($e['field'][$f])) {
            $w[] = 't.' . $f . ' = ?';
            $p[] = $v;
        }
    }
    $cari = get('cari');
    if ($cari !== '' && !empty($e['cari'])) {
        $w[] = '(' . implode(' OR ', array_map(static fn ($c) => 't.' . $c . ' LIKE ?', $e['cari'])) . ')';
        $p = array_merge($p, array_fill(0, count($e['cari']), '%' . $cari . '%'));
    }
    return [implode(' AND ', $w), $p];
}

/** SELECT dengan label untuk field ref. */
function kit_select(array $e): string
{
    $s = 't.*';
    foreach ($e['field'] as $nama => $f) {
        if (($f['tipe'] ?? '') === 'ref') {
            $r = $f['ref'];
            $s .= ", (SELECT {$r['label']} FROM {$r['tabel']} r WHERE r." . ($r['id'] ?? 'id') . " = t.$nama LIMIT 1) AS {$nama}__l";
        }
    }
    return $s;
}

/** Tampilan nilai sel. */
function kit_sel(array $f, array $baris, string $nama): string
{
    $v = $baris[$nama] ?? null;
    if ($v === null || $v === '') {
        return '<span class="lemah">-</span>';
    }
    switch ($f['tipe'] ?? 'teks') {
        case 'uang':
            return rupiah($v);
        case 'angka':
            return angka($v);
        case 'tanggal':
            return e(tgl_indo($v));
        case 'ya_tidak':
            return (int) $v ? '<span class="label label-hijau">Ya</span>' : '<span class="label">Tidak</span>';
        case 'pilih':
            $lab = $f['opsi'][$v] ?? $v;
            $w = $f['warna'][$v] ?? '';
            return '<span class="label' . ($w ? ' label-' . e($w) : '') . '">' . e($lab) . '</span>';
        case 'ref':
            return e($baris[$nama . '__l'] ?? $v);
        case 'url':
            return '<a href="' . e($v) . '" target="_blank" rel="noopener">' . e(mb_strimwidth($v, 0, 32, '…')) . '</a>';
        case 'teksPanjang':
            return e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $v), 0, 90, '…'));
        default:
            return e($v);
    }
}

function kit_rute_entitas(string $k): void
{
    $e = kit_ent($k);
    if (!$e || !kit_boleh($k, 'lihat')) {
        kit_halaman_galat(404, 'Data tidak ditemukan', 'Halaman yang diminta tidak tersedia atau di luar hak akses Anda.');
    }
    if (adalah_post()) {
        csrf_cek();
        $op = post('op');
        if ($op === 'simpan') {
            kit_simpan($k, $e);
        } elseif ($op === 'hapus') {
            kit_hapus($k, $e);
        }
        redirect(kit_url(['h' => 'e', 'k' => $k]));
    }
    $aksi = get('aksi');
    if ($aksi === 'baru' || $aksi === 'ubah') {
        kit_form($k, $e, $aksi);
        return;
    }
    kit_daftar($k, $e);
}

function kit_daftar(string $k, array $e): void
{
    [$w, $p] = kit_syarat($e);
    $total = (int) val("SELECT COUNT(*) FROM {$e['tabel']} t WHERE $w", $p, 0);
    $urut = $e['urut'] ?? 't.id DESC';

    if (get('ekspor') === '1') {
        $kolomCsv = array_keys($e['field']);
        $baris = rows('SELECT ' . kit_select($e) . " FROM {$e['tabel']} t WHERE $w ORDER BY $urut LIMIT 50000", $p);
        kit_csv($e['judul'], array_map(static fn ($c) => $e['field'][$c]['label'], $kolomCsv), array_map(static function ($r) use ($e, $kolomCsv) {
            return array_map(static function ($c) use ($e, $r) {
                $f = $e['field'][$c];
                return ($f['tipe'] ?? '') === 'ref' ? ($r[$c . '__l'] ?? '') : (($f['tipe'] ?? '') === 'pilih' ? ($f['opsi'][$r[$c]] ?? $r[$c]) : ($r[$c] ?? ''));
            }, $kolomCsv);
        }, $baris));
    }

    [$offset, $batas, $hal, $jml] = paginasi($total, 25);
    $baris = rows('SELECT ' . kit_select($e) . " FROM {$e['tabel']} t WHERE $w ORDER BY $urut LIMIT $batas OFFSET $offset", $p);
    $tulis = kit_boleh($k, 'tulis');
    $hapus = kit_boleh($k, 'hapus');
    $param = ['h' => 'e', 'k' => $k, 'cari' => get('cari')];
    foreach ($e['filter'] ?? [] as $f) {
        $param['f_' . $f] = get('f_' . $f);
    }

    ob_start();
    echo '<div class="judul-halaman"><div><h1>' . e($e['judul']) . '</h1><p>' . e($e['deskripsi'] ?? '') . '</p></div><div class="bilah-alat" style="margin:0">'
       . '<a class="tombol tombol-garis" href="' . e(kit_url($param + ['ekspor' => 1])) . '">' . ikon('unduh', 15) . ' Ekspor CSV</a>'
       . ($tulis ? '<a class="tombol" href="' . e(kit_url(['h' => 'e', 'k' => $k, 'aksi' => 'baru'])) . '">' . ikon('tambah', 16) . ' Tambah</a>' : '')
       . '</div></div>';

    echo '<form method="get" class="bilah-alat"><input type="hidden" name="h" value="e"><input type="hidden" name="k" value="' . e($k) . '">';
    if (!empty($e['cari'])) {
        echo '<input type="text" name="cari" value="' . e(get('cari')) . '" placeholder="Cari ' . e(implode(', ', array_map(static fn ($c) => mb_strtolower($e['field'][$c]['label']), $e['cari']))) . '…">';
    }
    foreach ($e['filter'] ?? [] as $f) {
        $opsi = kit_opsi_field($e['field'][$f]);
        echo '<select name="f_' . e($f) . '" data-kirim-otomatis><option value="">' . e($e['field'][$f]['label']) . ': semua</option>';
        foreach ($opsi as $i => $l) {
            echo '<option value="' . e($i) . '"' . (get('f_' . $f) === (string) $i ? ' selected' : '') . '>' . e($l) . '</option>';
        }
        echo '</select>';
    }
    echo '<button class="tombol tombol-garis" type="submit">' . ikon('cari', 15) . ' Cari</button><span class="lemah">' . angka($total) . ' data</span></form>';

    echo '<div class="kotak tabel-wadah" style="padding:0"><table class="tabel"><thead><tr>';
    foreach ($e['kolom'] as $c) {
        echo '<th' . (in_array($e['field'][$c]['tipe'] ?? '', ['uang', 'angka'], true) ? ' class="angka"' : '') . '>' . e($e['field'][$c]['label']) . '</th>';
    }
    echo '<th></th></tr></thead><tbody>';
    foreach ($baris as $r) {
        echo '<tr>';
        foreach ($e['kolom'] as $i => $c) {
            $f = $e['field'][$c];
            $sel = kit_sel($f, $r, $c);
            if ($i === 0) {
                $sel = '<a href="' . e(kit_url(['h' => 'e', 'k' => $k, 'aksi' => 'ubah', 'id' => $r['id']])) . '"><b>' . $sel . '</b></a>';
            }
            echo '<td' . (in_array($f['tipe'] ?? '', ['uang', 'angka'], true) ? ' class="angka"' : '') . '>' . $sel . '</td>';
        }
        echo '<td class="aksi"><a class="tombol tombol-garis tombol-kecil" href="' . e(kit_url(['h' => 'e', 'k' => $k, 'aksi' => 'ubah', 'id' => $r['id']])) . '">'
           . ikon($tulis ? 'ubah' : 'cari', 13) . '</a>';
        if ($hapus) {
            echo ' <form method="post" style="display:inline" data-konfirmasi="Hapus data ini? Tindakan tidak dapat dibatalkan.">' . csrf_field()
               . '<input type="hidden" name="op" value="hapus"><input type="hidden" name="id" value="' . (int) $r['id'] . '">'
               . '<button class="tombol tombol-garis tombol-kecil" type="submit">' . ikon('hapus', 13) . '</button></form>';
        }
        echo '</td></tr>';
    }
    if (!$baris) {
        echo '<tr><td colspan="' . (count($e['kolom']) + 1) . '" class="lemah" style="text-align:center;padding:30px">Belum ada data.</td></tr>';
    }
    echo '</tbody></table></div>';
    echo kit_paginasi($hal, $jml, $param);
    kit_layout($e['judul'], (string) ob_get_clean(), 'e:' . $k);
}

function kit_paginasi(int $hal, int $jml, array $param): string
{
    if ($jml <= 1) {
        return '';
    }
    $s = '<nav class="paginasi">';
    $titik = false;
    for ($i = 1; $i <= $jml; $i++) {
        if ($i > 2 && $i < $jml - 1 && abs($i - $hal) > 2) {
            if (!$titik) {
                $s .= '<span class="elipsis">…</span>';
                $titik = true;
            }
            continue;
        }
        $titik = false;
        $s .= $i === $hal ? '<span class="aktif">' . $i . '</span>' : '<a href="' . e(kit_url($param + ['hal' => $i])) . '">' . $i . '</a>';
    }
    return $s . '</nav>';
}

function kit_input(string $nama, array $f, $nilai, bool $baca): string
{
    $id = 'f_' . $nama;
    $attr = ' id="' . e($id) . '" name="' . e($nama) . '"' . (!empty($f['wajib']) ? ' required' : '') . ($baca ? ' disabled' : '');
    $v = (string) ($nilai ?? '');
    switch ($f['tipe'] ?? 'teks') {
        case 'teksPanjang':
            return '<textarea' . $attr . ' maxlength="' . (int) ($f['maks'] ?? 5000) . '">' . e($v) . '</textarea>';
        case 'angka':
        case 'uang':
            return '<input type="number" step="' . (($f['tipe'] ?? '') === 'uang' ? '1' : ($f['langkah'] ?? 'any')) . '"' . (isset($f['min']) ? ' min="' . e($f['min']) . '"' : '')
                 . (isset($f['maks']) ? ' max="' . e($f['maks']) . '"' : '') . $attr . ' value="' . e($v) . '">';
        case 'tanggal':
            return '<input type="date"' . $attr . ' value="' . e($v) . '">';
        case 'email':
            return '<input type="email"' . $attr . ' maxlength="190" value="' . e($v) . '">';
        case 'url':
            return '<input type="url"' . $attr . ' maxlength="1000" placeholder="https://…" value="' . e($v) . '">';
        case 'pilih':
        case 'ref':
        case 'ya_tidak':
            $s = '<select' . $attr . '>';
            if (empty($f['wajib']) || $v === '') {
                $s .= '<option value="">—</option>';
            }
            foreach (kit_opsi_field($f) as $i => $l) {
                $s .= '<option value="' . e($i) . '"' . ((string) $i === $v ? ' selected' : '') . '>' . e(mb_strimwidth((string) $l, 0, 120, '…')) . '</option>';
            }
            return $s . '</select>';
        default:
            return '<input type="text"' . $attr . ' maxlength="' . (int) ($f['maks'] ?? 255) . '" value="' . e($v) . '">';
    }
}

function kit_form(string $k, array $e, string $aksi): void
{
    $id = (int) get('id');
    $lama = null;
    if ($aksi === 'ubah') {
        $lama = row('SELECT ' . kit_select($e) . " FROM {$e['tabel']} t WHERE t.id = ?", [$id]);
        if (!$lama || (!empty($e['unit']) && is_array($lu = kit_lingkup_unit()) && !in_array((int) $lama[$e['unit']], $lu, true))) {
            flash('galat', 'Data tidak ditemukan.');
            redirect(kit_url(['h' => 'e', 'k' => $k]));
        }
    }
    $tulis = kit_boleh($k, 'tulis');
    if ($aksi === 'baru' && !$tulis) {
        kit_halaman_galat(403, 'Akses ditolak', 'Peran Anda tidak dapat menambah data ini.');
    }
    $isian = $_SESSION['isian'] ?? null;
    unset($_SESSION['isian']);
    $nilai = static function (string $n, array $f) use ($lama, $isian) {
        if ($isian !== null && array_key_exists($n, $isian)) {
            return $isian[$n];
        }
        if ($lama !== null) {
            return $lama[$n] ?? null;
        }
        return $_GET[$n] ?? ($f['bawaan'] ?? null);
    };
    $kembali = get('kembali');

    ob_start();
    echo '<div class="judul-halaman"><div><div class="remah"><a href="' . e(kit_url()) . '">Beranda</a> / <a href="' . e(kit_url(['h' => 'e', 'k' => $k])) . '">' . e($e['judul']) . '</a> / '
       . ($aksi === 'baru' ? 'Baru' : 'Ubah') . '</div><h1>' . ($aksi === 'baru' ? 'Tambah ' : ($tulis ? 'Ubah ' : 'Rincian ')) . e($e['judul']) . '</h1></div></div>';
    echo '<section class="kotak" style="max-width:920px"><form method="post">' . csrf_field()
       . '<input type="hidden" name="op" value="simpan"><input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="kembali" value="' . e($kembali) . '">'
       . '<div class="kisi-form">';
    foreach ($e['field'] as $nama => $f) {
        if (!empty($f['sembunyi'])) {
            continue;
        }
        $baca = !$tulis || (!empty($f['baca']) && $aksi === 'ubah');
        echo '<label class="medan' . (($f['lebar'] ?? '') === 'penuh' || ($f['tipe'] ?? '') === 'teksPanjang' ? ' penuh' : '') . '"><span>' . e($f['label']) . (!empty($f['wajib']) ? ' *' : '') . '</span>'
           . kit_input($nama, $f, $nilai($nama, $f), $baca) . (!empty($f['bantu']) ? '<small class="lemah">' . e($f['bantu']) . '</small>' : '') . '</label>';
    }
    echo '</div><div class="bilah-alat" style="margin:0">';
    if ($tulis) {
        echo '<button class="tombol" type="submit">' . ikon('centang', 16) . ' Simpan</button>';
    }
    echo '<a class="tombol tombol-garis" href="' . e($kembali !== '' ? $kembali : kit_url(['h' => 'e', 'k' => $k])) . '">' . ($tulis ? 'Batal' : 'Kembali') . '</a></div></form></section>';

    // Tabel anak (hanya saat ubah)
    if ($aksi === 'ubah') {
        foreach ($e['anak'] ?? [] as $kAnak => $fk) {
            $ea = kit_ent($kAnak);
            if (!$ea || !kit_boleh($kAnak, 'lihat')) {
                continue;
            }
            $baris = rows('SELECT ' . kit_select($ea) . " FROM {$ea['tabel']} t WHERE t.$fk = ? ORDER BY " . ($ea['urut'] ?? 't.id DESC') . ' LIMIT 200', [$id]);
            $balik = kit_url(['h' => 'e', 'k' => $k, 'aksi' => 'ubah', 'id' => $id]);
            echo '<section class="kotak tabel-wadah"><div class="judul-halaman" style="margin-bottom:8px"><h2 style="margin:0">' . e($ea['judul']) . ' <span class="lemah">(' . count($baris) . ')</span></h2>';
            if (kit_boleh($kAnak, 'tulis')) {
                echo '<a class="tombol tombol-kecil" href="' . e(kit_url(['h' => 'e', 'k' => $kAnak, 'aksi' => 'baru', $fk => $id, 'kembali' => $balik])) . '">' . ikon('tambah', 14) . ' Tambah</a>';
            }
            echo '</div>';
            if ($baris) {
                echo '<table class="tabel"><thead><tr>';
                foreach ($ea['kolom'] as $c) {
                    if ($c !== $fk) {
                        echo '<th>' . e($ea['field'][$c]['label']) . '</th>';
                    }
                }
                echo '<th></th></tr></thead><tbody>';
                foreach ($baris as $r) {
                    echo '<tr>';
                    foreach ($ea['kolom'] as $c) {
                        if ($c !== $fk) {
                            echo '<td>' . kit_sel($ea['field'][$c], $r, $c) . '</td>';
                        }
                    }
                    echo '<td class="aksi"><a class="tombol tombol-garis tombol-kecil" href="' . e(kit_url(['h' => 'e', 'k' => $kAnak, 'aksi' => 'ubah', 'id' => $r['id'], 'kembali' => $balik])) . '">' . ikon('ubah', 13) . '</a></td></tr>';
                }
                echo '</tbody></table>';
            } else {
                echo '<p class="lemah">Belum ada data.</p>';
            }
            echo '</section>';
        }
    }
    kit_layout(($aksi === 'baru' ? 'Tambah ' : 'Ubah ') . $e['judul'], (string) ob_get_clean(), 'e:' . $k);
}

/** Validasi + simpan. Galat → kembali ke formulir dengan isian terjaga. */
function kit_simpan(string $k, array $e): void
{
    $id = (int) post('id');
    $aksi = $id ? 'ubah' : 'baru';
    $kembali = post('kembali');
    $urlForm = kit_url(['h' => 'e', 'k' => $k, 'aksi' => $aksi, 'id' => $id ?: null, 'kembali' => $kembali]);
    if (!kit_boleh($k, 'tulis')) {
        kit_halaman_galat(403, 'Akses ditolak', 'Peran Anda tidak dapat mengubah data ini.');
    }
    $lama = null;
    if ($id) {
        $lama = row("SELECT * FROM {$e['tabel']} WHERE id = ?", [$id]);
        if (!$lama || (!empty($e['unit']) && is_array($lu = kit_lingkup_unit()) && !in_array((int) $lama[$e['unit']], $lu, true))) {
            flash('galat', 'Data tidak ditemukan.');
            redirect(kit_url(['h' => 'e', 'k' => $k]));
        }
    }
    $data = [];
    $galat = [];
    foreach ($e['field'] as $nama => $f) {
        if (!empty($f['sembunyi'])) {
            continue;
        }
        if (!empty($f['baca']) && $lama) {
            continue;
        }
        $tipe = $f['tipe'] ?? 'teks';
        $mentah = $_POST[$nama] ?? '';
        $v = is_string($mentah) ? trim($mentah) : '';
        $label = $f['label'];
        if ($v === '') {
            if (!empty($f['wajib'])) {
                $galat[] = $label . ' wajib diisi.';
            }
            $data[$nama] = $tipe === 'ya_tidak' ? 0 : null;
            continue;
        }
        switch ($tipe) {
            case 'angka':
            case 'uang':
                $n = str_replace(',', '.', $v);
                if (!is_numeric($n)) {
                    $galat[] = $label . ' harus berupa angka.';
                    break;
                }
                $n = $n + 0;
                if (isset($f['min']) && $n < $f['min']) {
                    $galat[] = $label . ' minimal ' . $f['min'] . '.';
                }
                if (isset($f['maks']) && $n > $f['maks']) {
                    $galat[] = $label . ' maksimal ' . $f['maks'] . '.';
                }
                $data[$nama] = $n;
                break;
            case 'tanggal':
                $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
                $ok ? $data[$nama] = $v : $galat[] = $label . ' bukan tanggal yang sah.';
                break;
            case 'email':
                filter_var($v, FILTER_VALIDATE_EMAIL) ? $data[$nama] = mb_substr($v, 0, 190) : $galat[] = $label . ' bukan email yang sah.';
                break;
            case 'url':
                preg_match('~^https?://~i', $v) ? $data[$nama] = mb_substr($v, 0, 1000) : $galat[] = $label . ' harus diawali http:// atau https://.';
                break;
            case 'ya_tidak':
                $data[$nama] = $v === '1' ? 1 : 0;
                break;
            case 'pilih':
                array_key_exists($v, $f['opsi'] ?? []) ? $data[$nama] = $v : $galat[] = $label . ' tidak valid.';
                break;
            case 'ref':
                $r = $f['ref'];
                $ada = (int) val("SELECT COUNT(*) FROM {$r['tabel']} r WHERE r." . ($r['id'] ?? 'id') . ' = ?', [(int) $v], 0) > 0;
                $ada ? $data[$nama] = (int) $v : $galat[] = $label . ' tidak valid.';
                break;
            case 'teksPanjang':
                $data[$nama] = mb_substr($v, 0, (int) ($f['maks'] ?? 5000));
                break;
            default:
                $data[$nama] = mb_substr($v, 0, (int) ($f['maks'] ?? 255));
        }
        if (!empty($f['unik']) && isset($data[$nama]) && (int) val("SELECT COUNT(*) FROM {$e['tabel']} WHERE $nama = ? AND id <> ?", [$data[$nama], $id], 0) > 0) {
            $galat[] = $label . ' sudah dipakai data lain.';
        }
    }
    // Operator hanya boleh menyimpan data di unit lingkupnya
    if (!empty($e['unit']) && is_array($lu = kit_lingkup_unit()) && !$galat) {
        $u = (int) ($data[$e['unit']] ?? ($lama[$e['unit']] ?? 0));
        if (!in_array($u, $lu, true)) {
            $galat[] = 'Unit di luar lingkup Anda.';
        }
    }
    if (!$galat && isset($e['sebelum'])) {
        $pesan = $e['sebelum']($data, $lama, $aksi);
        if ($pesan) {
            $galat[] = $pesan;
        }
    }
    if ($galat) {
        $_SESSION['isian'] = $_POST;
        flash('galat', implode(' ', $galat));
        redirect($urlForm);
    }
    try {
        if ($id) {
            update($e['tabel'], $data, 'id = ?', [$id]);
        } else {
            $id = insert($e['tabel'], $data);
        }
    } catch (PDOException $ex) {
        error_log('kit simpan ' . K()['kode'] . '/' . $k . ': ' . $ex->getMessage());
        $_SESSION['isian'] = $_POST;
        $kembar = (int) ($ex->errorInfo[1] ?? 0) === 1062;
        flash('galat', $kembar ? 'Data dengan kombinasi tersebut sudah ada (duplikat).'
                               : 'Data belum tersimpan karena kendala basis data. Periksa isian atau hubungi administrator.');
        redirect($urlForm);
    }
    if (isset($e['sesudah'])) {
        $e['sesudah']($id, $data, $aksi);
    }
    catat($aksi === 'baru' ? 'tambah' : 'ubah', $k, $id, mb_substr((string) ($data[$e['kolom'][0]] ?? ''), 0, 120), K()['kode']);
    flash('ok', $e['judul'] . ' disimpan.');
    redirect($kembali !== '' && str_starts_with($kembali, base_url()) ? $kembali : kit_url(['h' => 'e', 'k' => $k]));
}

function kit_hapus(string $k, array $e): void
{
    $id = (int) post('id');
    if (!kit_boleh($k, 'hapus')) {
        kit_halaman_galat(403, 'Akses ditolak', 'Peran Anda tidak dapat menghapus data ini.');
    }
    $lama = row("SELECT * FROM {$e['tabel']} WHERE id = ?", [$id]);
    if (!$lama || (!empty($e['unit']) && is_array($lu = kit_lingkup_unit()) && !in_array((int) $lama[$e['unit']], $lu, true))) {
        flash('galat', 'Data tidak ditemukan.');
        return;
    }
    try {
        q("DELETE FROM {$e['tabel']} WHERE id = ?", [$id]);
        catat('hapus', $k, $id, mb_substr((string) ($lama[$e['kolom'][0]] ?? ''), 0, 120), K()['kode']);
        flash('ok', 'Data dihapus.');
    } catch (PDOException $ex) {
        flash('galat', 'Data tidak dapat dihapus karena masih dipakai oleh data lain.');
    }
}

/** Rujukan siap pakai untuk definisi modul. */
function kit_ref_unit(array $jenis = []): array
{
    $r = ['tabel' => 'core_unit', 'label' => 'r.nama', 'where' => 'r.aktif = 1', 'urut' => 'r.nama'];
    if ($jenis) {
        $r['where'] .= " AND r.jenis IN ('" . implode("','", array_map(static fn ($j) => preg_replace('/[^a-z_]/', '', $j), $jenis)) . "')";
    }
    return $r;
}

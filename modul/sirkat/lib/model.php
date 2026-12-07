<?php

function periode_aktif(): ?array
{
    static $p = null;
    if ($p === null) {
        $p = row("SELECT * FROM sirkat_periode WHERE status = 'aktif' ORDER BY tahun DESC LIMIT 1")
          ?: row('SELECT * FROM sirkat_periode ORDER BY tahun DESC LIMIT 1');
    }
    return $p;
}

function periode_semua(): array
{
    return rows('SELECT * FROM sirkat_periode ORDER BY tahun DESC');
}

function unit_semua(bool $hanyaAktif = true): array
{
    $sql = 'SELECT * FROM sirkat_unit' . ($hanyaAktif ? ' WHERE aktif = 1' : '') . ' ORDER BY nama';
    return rows($sql);
}

function unit_get(?int $id): ?array
{
    return $id ? row('SELECT * FROM sirkat_unit WHERE id = ?', [$id]) : null;
}

function unit_per_induk(bool $hanyaAktif = true): array
{
    $kelompok = [];
    foreach (unit_semua($hanyaAktif) as $u) {
        $induk = trim((string) ($u['induk'] ?? ''));
        if ($induk === '') { $induk = 'Lainnya'; }
        $kelompok[$induk][] = $u;
    }

    $paling_atas  = 'Rektorat & Unit Universitas';
    $paling_bawah = 'Templat Unit Fakultas (belum ditetapkan)';

    uksort($kelompok, static function (string $a, string $b) use ($paling_atas, $paling_bawah): int {
        $bobot = static fn(string $n): int => $n === $paling_atas ? 0
                                           : ($n === $paling_bawah ? 2 : 1);
        return [$bobot($a), $a] <=> [$bobot($b), $b];
    });

    return $kelompok;
}

function unit_pilihan_jenis(): array
{
    $bawaan = ['Pimpinan Universitas', 'Biro / Lembaga', 'Bidang', 'Fakultas',
               'Program Studi / UPT', 'Unit Lainnya'];
    $ada = array_column(rows(
        "SELECT DISTINCT jenis FROM sirkat_unit WHERE jenis IS NOT NULL AND jenis <> ''"), 'jenis');
    return array_values(array_unique(array_merge($bawaan, $ada)));
}

function unit_pilihan_induk(): array
{
    $ada = array_column(rows(
        "SELECT DISTINCT induk FROM sirkat_unit WHERE induk IS NOT NULL AND induk <> ''"), 'induk');
    usort($ada, 'strnatcasecmp');
    return $ada;
}

function unit_pilihan_pic(): array
{
    $hasil = [];
    foreach (rows(
        "SELECT pic, COUNT(*) AS n FROM sirkat_ref_indikator
          WHERE pic IS NOT NULL AND pic <> '' AND kode NOT LIKE 'NR.%'
          GROUP BY pic") as $r) {
        $hasil[$r['pic']] = (int) $r['n'];
    }
    uksort($hasil, 'strnatcasecmp');
    return $hasil;
}

function simpan_unit(int $id, array $masuk): array
{
    $rapi  = static fn($v): string => trim(preg_replace('/\s+/u', ' ', (string) $v));
    $nama  = $rapi($masuk['nama'] ?? '');
    $jenis = $rapi($masuk['jenis'] ?? '');
    $induk = $rapi($masuk['induk'] ?? '');
    $peran = $rapi($masuk['peran_renop'] ?? '');
    $gagal = static fn(string $p): array => ['ok' => false, 'pesan' => $p, 'id' => $id];

    $lama = $id > 0 ? unit_get($id) : null;
    if ($id > 0 && !$lama) {
        return $gagal('Unit tidak ditemukan.');
    }
    if ($nama === '') {
        return $gagal('Nama unit wajib diisi.');
    }
    if (mb_strlen($nama) > 190) {
        return $gagal('Nama unit terlalu panjang (maksimal 190 aksara).');
    }
    if (!in_array($jenis, unit_pilihan_jenis(), true)) {
        $jenis = 'Unit Lainnya';
    }
    if (mb_strlen($induk) > 120) {
        return $gagal('Nama fakultas/lembaga terlalu panjang (maksimal 120 aksara).');
    }
    if (mb_strlen($peran) > 190) {
        return $gagal('Sebutan PIC di Renop terlalu panjang (maksimal 190 aksara).');
    }
    if (val('SELECT id FROM sirkat_unit WHERE nama = ? AND id <> ?', [$nama, $id]) !== null) {
        return $gagal('Unit bernama <b>' . e($nama) . '</b> sudah ada.');
    }

    $data = [
        'nama'        => $nama,
        'jenis'       => $jenis,
        'induk'       => $induk !== '' ? $induk : null,
        'peran_renop' => $peran !== '' ? $peran : null,
    ];

    if ($id > 0) {
        update('sirkat_unit', $data, 'id = ?', [$id]);
        catat_log('ubah_unit', 'unit', $id, $lama['nama'] !== $nama ? $lama['nama'] . ' → ' . $nama : $nama);
        return ['ok' => true, 'pesan' => 'Unit <b>' . e($nama) . '</b> diperbarui.', 'id' => $id];
    }

    $data['aktif'] = 1;
    $id = insert('sirkat_unit', $data);
    // unit kerja memakai data induk yang sama dengan modul lain: unit baru langsung dihubungkan
    require_once APP_ROOT . '/../../core/induk.php';
    induk_unit_petakan('sirkat', $id);
    catat_log('tambah_unit', 'unit', $id, $nama);
    return ['ok' => true, 'pesan' => 'Unit <b>' . e($nama) . '</b> ditambahkan.', 'id' => $id];
}

function alasan_tolak_hapus_unit(int $id): ?string
{
    $program = (int) val(
        'SELECT COUNT(*) FROM sirkat_rkat_program pr JOIN sirkat_rkat r ON r.id = pr.rkat_id WHERE r.unit_id = ?',
        [$id], 0);
    if ($program > 0) {
        return 'unit ini sudah memiliki ' . $program . ' program kerja. Nonaktifkan saja bila tidak dipakai lagi.';
    }
    $akun = (int) val('SELECT COUNT(*) FROM sirkat_pengguna WHERE unit_id = ?', [$id], 0);
    if ($akun > 0) {
        return 'masih ada ' . $akun . ' akun yang terhubung ke unit ini. Hapus atau pindahkan akunnya lebih dahulu.';
    }
    return null;
}

function sandi_acak(int $panjang = 12): string
{
    $kelas = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#%*-_+='];
    $semua = implode('', $kelas);
    $aks   = [];
    foreach ($kelas as $k) {
        $aks[] = $k[random_int(0, strlen($k) - 1)];
    }
    while (count($aks) < $panjang) {
        $aks[] = $semua[random_int(0, strlen($semua) - 1)];
    }
    for ($i = count($aks) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$aks[$i], $aks[$j]] = [$aks[$j], $aks[$i]];
    }
    return implode('', $aks);
}

function buat_akun_unit(int $unitId): array
{
    $unit = unit_get($unitId);
    if (!$unit) {
        return [];
    }

    $dasar = trim(preg_replace('/[^a-z0-9]+/', '.', strtolower(
        iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $unit['nama']) ?: $unit['nama'])), '.');
    $dasar = substr($dasar !== '' ? $dasar : 'unit' . $unitId, 0, 50);

    require_once APP_ROOT . '/../../core/sinkron.php'; // akun untuk masuk dibuat di portal
    $bebas = static function (string $calon): string {
        $u = $calon;
        for ($n = 2; val('SELECT id FROM sirkat_pengguna WHERE username = ?', [$u]) !== null || sso_username_ada($u); $n++) {
            $u = $calon . '.' . $n;
        }
        return $u;
    };

    $hasil = [];
    foreach ([['pejabat', $dasar, $unit['nama']],
              ['unit', 'op.' . $dasar, 'Operator ' . $unit['nama']]] as [$peran, $calon, $nama]) {
        $username = $bebas($calon);
        $sandi    = sandi_acak();
        $pid = insert('sirkat_pengguna', [
            'username'      => $username,
            'password_hash' => password_hash($sandi, PASSWORD_DEFAULT),
            'nama'          => mb_substr($nama, 0, 190),
            'unit_id'       => $unitId,
            'role'          => $peran,
            'aktif'         => 1,
            'sandi_bawaan'  => 1,
        ]);
        sso_setel_sandi_modul('sirkat', (int) $pid, $sandi);
        catat_log('tambah_pengguna', 'pengguna', $pid, $username);
        $hasil[] = ['username' => $username, 'sandi' => $sandi, 'peran' => $peran];
    }
    return $hasil;
}

function peran_renop(array $unit): string
{
    return trim((string) ($unit['peran_renop'] ?? '')) !== ''
        ? $unit['peran_renop']
        : $unit['nama'];
}

function prioritas_program(?string $prioritasRef): string
{
    return $prioritasRef ?? 'Non-Renop';
}

function indikator_unit(?int $unitId): array
{
    $u = unit_get($unitId);
    if (!$u) {
        return [];
    }
    return rows(
        "SELECT * FROM sirkat_ref_indikator
          WHERE pic = ? OR kode LIKE 'NR.%'
          ORDER BY (kode LIKE 'NR.%'), urut_prioritas, kode",
        [peran_renop($u)]
    );
}

function rekap_penugasan(?int $unitId): array
{
    $hasil = ['P1' => 0, 'P2' => 0, 'P3' => 0, 'Rutin' => 0, 'total' => 0];
    foreach (indikator_unit($unitId) as $i) {
        if ($i['prioritas'] === 'Non-Renop') {
            continue;
        }
        $hasil[$i['prioritas']] = ($hasil[$i['prioritas']] ?? 0) + 1;
        $hasil['total']++;
    }
    return $hasil;
}

function dokumen_unit(int $periodeId, int $unitId): array
{
    $d = row('SELECT * FROM sirkat_rkat WHERE periode_id = ? AND unit_id = ?', [$periodeId, $unitId]);
    if ($d) {
        return $d;
    }
    $id = insert('sirkat_rkat', [
        'periode_id'    => $periodeId,
        'unit_id'       => $unitId,
        'status'        => 'draft',
        'tanggal_susun' => date('Y-m-d'),
        'dibuat_oleh'   => user()['id'] ?? null,
    ]);
    return row('SELECT * FROM sirkat_rkat WHERE id = ?', [$id]);
}

function dokumen_get(int $id): ?array
{
    return row(
        'SELECT r.*, u.nama AS unit_nama, p.tahun, p.ambang_nonrenop
           FROM sirkat_rkat r
           JOIN sirkat_unit u    ON u.id = r.unit_id
           JOIN sirkat_periode p ON p.id = r.periode_id
          WHERE r.id = ?',
        [$id]
    );
}

function boleh_sunting(array $dok): bool
{
    if (!can('isi_rkat')) {
        return false;
    }
    if (!can('lihat_semua_unit') && (int) $dok['unit_id'] !== (int) unit_id()) {
        return false;
    }
    if (peran() !== 'admin' && unit_terkunci((int) $dok['unit_id'])) {
        return false;
    }

    return true;
}

function berkas_kunci_unit(): string
{
    return APP_ROOT . '/data/kunci-unit.json';
}

function daftar_kunci_unit(): array
{
    $isi = @file_get_contents(berkas_kunci_unit());
    $data = $isi === false ? null : json_decode($isi, true);

    return is_array($data) ? $data : [];
}

function unit_terkunci(int $unitId): bool
{
    return isset(daftar_kunci_unit()[$unitId]);
}

function atur_kunci_unit(int $unitId, bool $kunci): bool
{
    $gagang = @fopen(berkas_kunci_unit(), 'c+');
    if (!$gagang) {
        return false;
    }
    flock($gagang, LOCK_EX);

    $data = json_decode((string) stream_get_contents($gagang), true);
    $data = is_array($data) ? $data : [];

    if ($kunci) {
        $data[$unitId] = [
            'oleh'  => (string) (user()['nama'] ?? ''),
            'waktu' => date('Y-m-d H:i:s'),
        ];
    } else {
        unset($data[$unitId]);
    }

    ftruncate($gagang, 0);
    rewind($gagang);
    $ok = fwrite($gagang, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
    fflush($gagang);
    flock($gagang, LOCK_UN);
    fclose($gagang);

    return $ok;
}

function alasan_tolak_sunting(array $dok): string
{
    if (can('isi_rkat') && unit_terkunci((int) $dok['unit_id'])) {
        return 'Unit ini dikunci oleh admin, sehingga Program Kerja dan Rincian Anggarannya tidak dapat diubah.';
    }

    return 'Dokumen berstatus <b>' . e(STATUS_DOK[$dok['status']]['label'] ?? $dok['status'])
        . '</b> sehingga tidak dapat diubah.';
}

function program_list(int $rkatId): array
{
    $data = rows(
        'SELECT pr.*,
                ri.indikator, ri.target AS target_renop, ri.pic, ri.prioritas, ri.strategis,
                COALESCE(rb.jumlah_item, 0) AS jumlah_item,
                COALESCE(rb.total, 0)       AS total_anggaran
           FROM sirkat_rkat_program pr
           LEFT JOIN sirkat_ref_indikator ri ON ri.kode = pr.kode_renop
           LEFT JOIN (
                SELECT program_id, COUNT(*) AS jumlah_item,
                       SUM(jumlah) AS total
                  FROM sirkat_rab_item GROUP BY program_id
           ) rb ON rb.program_id = pr.id
          WHERE pr.rkat_id = ?
          ORDER BY pr.urut, pr.id',
        [$rkatId]
    );

    $totalUnit = 0.0;
    foreach ($data as $r) {
        $totalUnit += (float) $r['total_anggaran'];
    }

    $ringkas = ringkas_rab_program(array_column($data, 'id'));
    $tanggal = tanggal_program(array_column($data, 'id'));

    foreach ($data as &$p) {
        $p['prioritas']      = prioritas_program($p['prioritas']);
        $p['target_tahunan'] = target_tahunan($p['tw1'], $p['tw2'], $p['tw3'], $p['tw4'], $p['cara_akumulasi']);
        $p['porsi']          = $totalUnit > 0 ? (float) $p['total_anggaran'] / $totalUnit : 0.0;
        $p['kelompok_biaya'] = $ringkas[(int) $p['id']]['kelompok'] ?? '';
        $p['item_anggaran']  = $ringkas[(int) $p['id']]['item'] ?? '';
        $p['tanggal']        = $tanggal[(int) $p['id']] ?? [];
    }
    unset($p);

    return $data;
}

function tanggal_program(array $programId): array
{
    $programId = array_values(array_unique(array_map('intval', $programId)));
    if (!$programId) {
        return [];
    }
    $tanya = implode(',', array_fill(0, count($programId), '?'));
    $hasil = [];
    foreach (rows(
        "SELECT program_id, tanggal, perkiraan
           FROM sirkat_program_tanggal
          WHERE program_id IN ($tanya)
          ORDER BY program_id, tanggal",
        $programId
    ) as $r) {
        $hasil[(int) $r['program_id']][] = [
            'tanggal'   => (string) $r['tanggal'],
            'perkiraan' => (bool) $r['perkiraan'],
        ];
    }
    return $hasil;
}

function simpan_tanggal_program(int $programId, array $tanggal): void
{
    $sah = [];
    foreach ($tanggal as $t) {
        $t = trim((string) $t);
        if ($t === '') {
            continue;
        }
        $d = DateTime::createFromFormat('Y-m-d', $t);
        if ($d && $d->format('Y-m-d') === $t) {
            $sah[$t] = true;
        }
    }
    $sah = array_keys($sah);
    sort($sah);

    $lama = array_column(
        rows('SELECT tanggal FROM sirkat_program_tanggal WHERE program_id = ?', [$programId]),
        'tanggal'
    );

    foreach (array_diff($lama, $sah) as $buang) {
        q('DELETE FROM sirkat_program_tanggal WHERE program_id = ? AND tanggal = ?', [$programId, $buang]);
    }
    foreach ($sah as $i => $t) {
        if (in_array($t, $lama, true)) {
            q('UPDATE sirkat_program_tanggal SET urut = ? WHERE program_id = ? AND tanggal = ?',
              [$i + 1, $programId, $t]);
            continue;
        }
        q('INSERT INTO sirkat_program_tanggal (program_id, tanggal, urut, perkiraan) VALUES (?, ?, ?, 0)',
          [$programId, $t, $i + 1]);
    }
}

function ringkas_rab_program(array $programId): array
{
    $programId = array_values(array_unique(array_map('intval', $programId)));
    if (!$programId) {
        return [];
    }
    $tanya = implode(',', array_fill(0, count($programId), '?'));

    $perKelompok = [];
    $perItem     = [];
    foreach (rows(
        "SELECT program_id, urut, kelompok, uraian, volume, satuan, harga_satuan,
                frekuensi, jumlah
           FROM sirkat_rab_item WHERE program_id IN ($tanya)
          ORDER BY program_id, urut, id",
        $programId
    ) as $it) {
        $pid = (int) $it['program_id'];

        $kel = trim((string) $it['kelompok']) !== '' ? $it['kelompok'] : 'Lainnya';
        $perKelompok[$pid][$kel] = ($perKelompok[$pid][$kel] ?? 0) + (float) $it['jumlah'];

        $frek = (float) $it['frekuensi'];
        $perItem[$pid][] = (count($perItem[$pid] ?? []) + 1) . '. '
            . (trim((string) $it['uraian']) !== '' ? $it['uraian'] : '(uraian kosong)')
            . ' · ' . angka($it['volume'], 0) . ' ' . $it['satuan']
            . ' × ' . rupiah($it['harga_satuan'])
            . (abs($frek - 1.0) > 0.005 ? ' × ' . angka($frek, 0) . ' kali' : '')
            . ' = ' . rupiah($it['jumlah']);
    }

    $hasil = [];
    foreach ($programId as $pid) {
        $baris = [];
        foreach ($perKelompok[$pid] ?? [] as $kel => $jml) {
            $baris[] = $kel . ' · ' . rupiah($jml);
        }
        $hasil[$pid] = [
            'kelompok' => implode("\n", $baris),
            'item'     => implode("\n", $perItem[$pid] ?? []),
        ];
    }
    return $hasil;
}

function perbarui_kode_program(int $rkatId): void
{
    $daftar = rows(
        'SELECT id, kode_renop FROM sirkat_rkat_program WHERE rkat_id = ? ORDER BY urut, id',
        [$rkatId]
    );
    $hitung = [];
    $baris  = 0;
    foreach ($daftar as $p) {
        $baris++;
        $kode = $p['kode_renop'];
        $hitung[$kode] = ($hitung[$kode] ?? 0) + 1;
        q('UPDATE sirkat_rkat_program SET urut = ?, kode_program = ? WHERE id = ?',
          [$baris, kode_program($kode, $hitung[$kode]), $p['id']]);
    }
}

function program_get(int $id): ?array
{
    return row(
        'SELECT pr.*, ri.indikator, ri.target AS target_renop, ri.pic, ri.prioritas, ri.strategis,
                r.unit_id, r.periode_id, r.status AS status_dok
           FROM sirkat_rkat_program pr
           LEFT JOIN sirkat_ref_indikator ri ON ri.kode = pr.kode_renop
           JOIN sirkat_rkat r ON r.id = pr.rkat_id
          WHERE pr.id = ?',
        [$id]
    );
}

function urut_berikutnya(int $rkatId): int
{
    return (int) val('SELECT COALESCE(MAX(urut), 0) + 1 FROM sirkat_rkat_program WHERE rkat_id = ?', [$rkatId], 1);
}

const PENANDA_KEGIATAN = '/^\[\[Kegiatan:\s*(.*?)\s*\]\][ \t]*(?:\r?\n)?/su';

function rab_pisah_catatan(?string $catatan): array
{
    $c = (string) $catatan;
    if (preg_match(PENANDA_KEGIATAN, $c, $m)) {
        return ['kegiatan' => trim($m[1]), 'catatan' => trim(substr($c, strlen($m[0])))];
    }
    return ['kegiatan' => '', 'catatan' => trim($c)];
}

function rab_nama_kegiatan(?string $nama): string
{
    $nama = trim(preg_replace('/\s+/u', ' ', str_replace(['[[', ']]'], ['[', ']'], (string) $nama)));
    return mb_substr($nama, 0, 190);
}

function rab_satukan_catatan(string $kegiatan, string $catatan): ?string
{
    $kegiatan = rab_nama_kegiatan($kegiatan);
    $catatan  = trim($catatan);
    if ($kegiatan === '') {
        return $catatan !== '' ? $catatan : null;
    }
    return '[[Kegiatan: ' . $kegiatan . ']]' . ($catatan !== '' ? "\n" . $catatan : '');
}

function rab_susunan(int $programId): array
{
    $susun = [];
    $letak = [];
    foreach (rows('SELECT id, catatan FROM sirkat_rab_item WHERE program_id = ? ORDER BY urut, id', [$programId]) as $r) {
        $k = rab_pisah_catatan($r['catatan'])['kegiatan'];
        $kunci = mb_strtolower($k);
        if (!isset($letak[$kunci])) {
            $letak[$kunci] = count($susun);
            $susun[] = ['kegiatan' => $k, 'item' => []];
        }
        $susun[$letak[$kunci]]['item'][] = (int) $r['id'];
    }
    return $susun;
}

function rab_tulis_susunan(int $programId, array $susun): void
{
    $kini = [];
    foreach (rows('SELECT id, urut FROM sirkat_rab_item WHERE program_id = ?', [$programId]) as $r) {
        $kini[(int) $r['id']] = (int) $r['urut'];
    }
    $n = 0;
    foreach ($susun as $g) {
        foreach ($g['item'] as $id) {
            $n++;
            if (isset($kini[$id]) && $kini[$id] !== $n) {
                q('UPDATE sirkat_rab_item SET urut = ? WHERE id = ?', [$n, $id]);
            }
        }
    }
}

function rab_rapikan_urut(int $programId): void
{
    rab_tulis_susunan($programId, rab_susunan($programId));
}

function rab_geser(int $programId, string $arah, ?int $itemId = null, ?string $kegiatan = null): void
{
    $susun = rab_susunan($programId);
    $d = $arah === 'naik' ? -1 : 1;

    if ($itemId !== null) {
        foreach ($susun as &$g) {
            $i = array_search($itemId, $g['item'], true);
            if ($i !== false) {
                $j = $i + $d;
                if (isset($g['item'][$j])) {
                    [$g['item'][$i], $g['item'][$j]] = [$g['item'][$j], $g['item'][$i]];
                }
                break;
            }
        }
        unset($g);
    } elseif ($kegiatan !== null) {
        $kunci = mb_strtolower(rab_nama_kegiatan($kegiatan));
        foreach ($susun as $i => $g) {
            if (mb_strtolower($g['kegiatan']) === $kunci) {
                $j = $i + $d;
                if (isset($susun[$j])) {
                    [$susun[$i], $susun[$j]] = [$susun[$j], $susun[$i]];
                }
                break;
            }
        }
    }
    rab_tulis_susunan($programId, $susun);
}

function rab_per_program(array $item): array
{
    $hasil = [];
    foreach ($item as $it) {
        $pid   = (int) $it['program_id'];
        $kunci = mb_strtolower((string) ($it['kegiatan'] ?? ''));
        $hasil[$pid]['grup'][$kunci] ??= ['nama' => (string) ($it['kegiatan'] ?? ''), 'item' => []];
        $hasil[$pid]['grup'][$kunci]['item'][] = $it;
    }
    foreach ($hasil as &$p) {
        $p['pakai_kegiatan'] = count($p['grup']) > 1 || array_key_first($p['grup']) !== '';
        $p['grup'] = array_values($p['grup']);
        $ke = 0;
        foreach ($p['grup'] as &$g) {
            $g['huruf'] = $g['nama'] !== '' ? huruf_kegiatan($ke++) : '';
        }
        unset($g);
    }
    unset($p);
    return $hasil;
}

function huruf_kegiatan(int $i): string
{
    return $i < 26 ? chr(65 + $i) : chr(64 + intdiv($i, 26)) . chr(65 + $i % 26);
}

function rab_setel_kegiatan(int $itemId, string $kegiatan): void
{
    $lama = rab_pisah_catatan((string) val('SELECT catatan FROM sirkat_rab_item WHERE id = ?', [$itemId], ''));
    q('UPDATE sirkat_rab_item SET catatan = ? WHERE id = ?',
      [rab_satukan_catatan($kegiatan, $lama['catatan']), $itemId]);
}

function rab_list(int $rkatId, ?int $programId = null): array
{
    $sql = 'SELECT ri.*, pr.kode_renop, pr.kode_program, pr.program, pr.urut,
                   s.kategori AS sbm_kategori, s.kode AS sbm_kode,
                   s.program_kegiatan AS sbm_program
              FROM sirkat_rab_item ri
              JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
              LEFT JOIN sirkat_ref_sbm s  ON s.id = ri.sbm_id
             WHERE pr.rkat_id = ?';
    $par = [$rkatId];
    if ($programId) {
        $sql .= ' AND ri.program_id = ?';
        $par[] = $programId;
    }
    $sql .= ' ORDER BY pr.urut, ri.urut, ri.id';

    $data = rows($sql, $par);
    foreach ($data as &$d) {
        $d['at_cost'] = stripos((string) $d['sbm_kategori'], 'AT COST') !== false;
        $pisah = rab_pisah_catatan($d['catatan']);
        $d['kegiatan'] = $pisah['kegiatan'];
        $d['catatan']  = $pisah['catatan'];
    }
    return $data;
}

function rekap_dokumen(int $rkatId): array
{
    $dok    = dokumen_get($rkatId);
    $ambang = (float) ($dok['ambang_nonrenop'] ?? DEFAULT_AMBANG_NONRENOP);

    $total = (float) val(
        'SELECT COALESCE(SUM(ri.jumlah), 0)
           FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
          WHERE pr.rkat_id = ?',
        [$rkatId], 0
    );

    $nonRenop = (float) val(
        "SELECT COALESCE(SUM(ri.jumlah), 0)
           FROM sirkat_rab_item ri
           JOIN sirkat_rkat_program pr    ON pr.id = ri.program_id
           LEFT JOIN sirkat_ref_indikator ind ON ind.kode = pr.kode_renop
          WHERE pr.rkat_id = ? AND COALESCE(ind.prioritas, 'Non-Renop') = 'Non-Renop'",
        [$rkatId], 0
    );

    $perTw = [];
    foreach (array_keys(TRIWULAN) as $tw) {
        $perTw[$tw] = 0.0;
    }
    $perTw['belum'] = 0.0;
    foreach (rows(
        'SELECT COALESCE(NULLIF(ri.tw_penarikan, ""), "belum") AS tw,
                SUM(ri.jumlah) AS n
           FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
          WHERE pr.rkat_id = ? GROUP BY tw',
        [$rkatId]
    ) as $r) {
        $perTw[$r['tw']] = (float) $r['n'];
    }

    $perKelompok = [];
    foreach (rows(
        'SELECT ri.kelompok, SUM(ri.jumlah) AS n
           FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
          WHERE pr.rkat_id = ? GROUP BY ri.kelompok ORDER BY n DESC',
        [$rkatId]
    ) as $r) {
        $perKelompok[$r['kelompok'] ?: 'Lainnya'] = (float) $r['n'];
    }

    $perPrioritas = [];
    foreach (rows(
        'SELECT COALESCE(ri2.prioritas, "Non-Renop") AS prioritas,
                COUNT(DISTINCT pr.id) AS jml,
                COALESCE(SUM(x.total), 0) AS n
           FROM sirkat_rkat_program pr
           LEFT JOIN sirkat_ref_indikator ri2 ON ri2.kode = pr.kode_renop
           LEFT JOIN (SELECT program_id, SUM(jumlah) AS total
                        FROM sirkat_rab_item GROUP BY program_id) x ON x.program_id = pr.id
          WHERE pr.rkat_id = ?
          GROUP BY COALESCE(ri2.prioritas, "Non-Renop")',
        [$rkatId]
    ) as $r) {
        $perPrioritas[$r['prioritas']] = ['jumlah' => (int) $r['jml'], 'anggaran' => (float) $r['n']];
    }

    $porsi = $total > 0 ? $nonRenop / $total : 0.0;

    return [
        'total'            => $total,
        'non_renop'        => $nonRenop,
        'porsi_non_renop'  => $porsi,
        'ambang'           => $ambang,
        'lewat_ambang'     => $porsi > $ambang,
        'per_tw'           => $perTw,
        'per_kelompok'     => $perKelompok,
        'per_prioritas'    => $perPrioritas,
        'jumlah_program'   => (int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE rkat_id = ?', [$rkatId], 0),
        'jumlah_item'      => (int) val(
            'SELECT COUNT(*) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id WHERE pr.rkat_id = ?',
            [$rkatId], 0
        ),
        'item_tanpa_tw'    => (int) val(
            'SELECT COUNT(*) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
              WHERE pr.rkat_id = ? AND (ri.tw_penarikan IS NULL OR ri.tw_penarikan = "")',
            [$rkatId], 0
        ),
    ];
}

function monev_list(int $rkatId): array
{
    $data = rows(
        'SELECT pr.*, ri.prioritas,
                m.realisasi_tw1, m.realisasi_tw2, m.realisasi_tw3, m.realisasi_tw4,
                m.realisasi_anggaran, m.catatan AS catatan_monev,
                COALESCE(rb.total, 0) AS total_anggaran
           FROM sirkat_rkat_program pr
           LEFT JOIN sirkat_ref_indikator ri ON ri.kode = pr.kode_renop
           LEFT JOIN sirkat_monev m          ON m.program_id = pr.id
           LEFT JOIN (SELECT program_id, SUM(jumlah) AS total
                        FROM sirkat_rab_item GROUP BY program_id) rb ON rb.program_id = pr.id
          WHERE pr.rkat_id = ?
          ORDER BY pr.urut, pr.id',
        [$rkatId]
    );

    foreach ($data as &$p) {
        $p['prioritas']      = prioritas_program($p['prioritas']);
        $p['target_tahunan'] = target_tahunan($p['tw1'], $p['tw2'], $p['tw3'], $p['tw4'], $p['cara_akumulasi']);
        $p['realisasi_sd']   = realisasi_sdtw(
            [$p['realisasi_tw1'], $p['realisasi_tw2'], $p['realisasi_tw3'], $p['realisasi_tw4']],
            $p['cara_akumulasi']
        );
        $p['capaian'] = ($p['target_tahunan'] > 0 && $p['realisasi_sd'] !== null)
            ? $p['realisasi_sd'] / $p['target_tahunan'] : null;
        $p['skor']   = skor_capaian($p['realisasi_sd'], $p['target_tahunan']);
        $p['status'] = pita_status($p['skor'] === null ? null : (float) $p['skor']);
    }
    unset($p);

    return $data;
}

function monev_nilai_unit(array $daftar): array
{
    $skor = [];
    foreach ($daftar as $p) {
        if ($p['skor'] !== null) {
            $skor[] = (int) $p['skor'];
        }
    }
    $rata = $skor ? array_sum($skor) / count($skor) : null;

    $anggaran = 0.0;
    $realisasi = 0.0;
    foreach ($daftar as $p) {
        $anggaran  += (float) $p['total_anggaran'];
        $realisasi += (float) $p['realisasi_anggaran'];
    }

    return [
        'rata_skor' => $rata,
        'status'    => pita_status($rata),
        'dinilai'   => count($skor),
        'anggaran'  => $anggaran,
        'realisasi' => $realisasi,
        'serapan'   => $anggaran > 0 ? $realisasi / $anggaran : 0.0,
    ];
}

const BUKTI_JENIS = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];

const BUKTI_TAMPIL_LANGSUNG = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

const BUKTI_MAKS_BYTE = 10 * 1024 * 1024;

const BUKTI_MAKS_PER_PROGRAM = 15;

const STATUS_PELAKSANAAN = [
    'terlaksana'  => ['label' => 'Terlaksana',          'warna' => 'hijau'],
    'tanpa_bukti' => ['label' => 'Lewat jadwal, belum ada bukti', 'warna' => 'merah'],
    'berjalan'    => ['label' => 'Sedang berjalan',     'warna' => 'kuning'],
    'terjadwal'   => ['label' => 'Terjadwal',           'warna' => 'biru'],
    'tanpa_jadwal'=> ['label' => 'Belum dijadwalkan',   'warna' => 'abu'],
];

function folder_bukti(int $programId): string
{
    return APP_ROOT . '/data/bukti-monev/' . $programId;
}

function nama_berkas_bukti_sah(string $berkas): bool
{
    return (bool) preg_match('~^\d{14}-[0-9a-f]{8}-[A-Za-z0-9._-]{1,120}\.berkas$~', $berkas);
}

function bukti_berkas(int $programId): array
{
    $folder = folder_bukti($programId);
    if (!is_dir($folder)) {
        return [];
    }
    $hasil = [];
    foreach (scandir($folder) ?: [] as $berkas) {
        if (!nama_berkas_bukti_sah($berkas) || !is_file($folder . '/' . $berkas)) {
            continue;
        }
        $nama = substr($berkas, 24, -7);
        $hasil[] = [
            'berkas' => $berkas,
            'nama'   => $nama,
            'ext'    => strtolower(pathinfo($nama, PATHINFO_EXTENSION)),
            'ukuran' => (int) filesize($folder . '/' . $berkas),
            'waktu'  => DateTime::createFromFormat('YmdHis', substr($berkas, 0, 14))->format('Y-m-d H:i:s'),
        ];
    }
    usort($hasil, static fn($a, $b) => strcmp($a['berkas'], $b['berkas']));
    return $hasil;
}

function ukuran_berkas(int $byte): string
{
    if ($byte >= 1048576) {
        return angka($byte / 1048576, 1) . ' MB';
    }
    return angka(max(1, $byte / 1024)) . ' KB';
}

function simpan_berkas_bukti(int $programId, array $f): array
{
    $asli = trim((string) ($f['name'] ?? ''));
    $kode = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($kode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'kosong' => true];
    }
    if (in_array($kode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        return ['ok' => false, 'pesan' => 'Berkas "' . $asli . '" melebihi batas ukuran server.'];
    }
    if ($kode !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
        return ['ok' => false, 'pesan' => 'Berkas "' . $asli . '" gagal diunggah, silakan ulangi.'];
    }

    $ext = strtolower(pathinfo($asli, PATHINFO_EXTENSION));
    if (!isset(BUKTI_JENIS[$ext])) {
        return ['ok' => false, 'pesan' => 'Berkas "' . $asli . '" ditolak. Jenis yang diterima: '
            . implode(', ', array_keys(BUKTI_JENIS)) . '.'];
    }
    if ((int) $f['size'] > BUKTI_MAKS_BYTE) {
        return ['ok' => false, 'pesan' => 'Berkas "' . $asli . '" lebih dari '
            . ukuran_berkas(BUKTI_MAKS_BYTE) . '.'];
    }
    if (count(bukti_berkas($programId)) >= BUKTI_MAKS_PER_PROGRAM) {
        return ['ok' => false, 'pesan' => 'Satu program paling banyak memuat '
            . BUKTI_MAKS_PER_PROGRAM . ' berkas bukti. Hapus yang tidak perlu terlebih dahulu.'];
    }

    $dasar = pathinfo($asli, PATHINFO_FILENAME);
    $dasar = preg_replace('~[^A-Za-z0-9._-]+~', '-', $dasar);
    $dasar = trim(preg_replace('~-{2,}~', '-', $dasar), '-._');
    $dasar = substr($dasar !== '' ? $dasar : 'bukti', 0, 100);

    $folder = folder_bukti($programId);
    if (!is_dir($folder) && !@mkdir($folder, 0775, true) && !is_dir($folder)) {
        return ['ok' => false, 'pesan' => 'Folder penyimpanan bukti tidak dapat dibuat di server.'];
    }

    $berkas = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '-' . $dasar . '.' . $ext . '.berkas';
    if (!move_uploaded_file((string) $f['tmp_name'], $folder . '/' . $berkas)) {
        return ['ok' => false, 'pesan' => 'Berkas "' . $asli . '" tidak dapat disimpan di server.'];
    }

    catat_log('unggah_bukti', 'rkat_program', $programId, $dasar . '.' . $ext);
    return ['ok' => true, 'berkas' => $berkas];
}

function hapus_berkas_bukti(int $programId, string $berkas): bool
{
    if (!nama_berkas_bukti_sah($berkas)) {
        return false;
    }
    $jalur = folder_bukti($programId) . '/' . $berkas;
    if (!is_file($jalur) || !@unlink($jalur)) {
        return false;
    }
    catat_log('hapus_bukti', 'rkat_program', $programId, substr($berkas, 24, -7));
    return true;
}

function status_pelaksanaan(array $tanggal, bool $adaBukti, ?string $hariIni = null): array
{
    $hariIni = $hariIni ?? date('Y-m-d');
    $daftar  = array_column($tanggal, 'tanggal');
    sort($daftar);
    $awal  = $daftar[0] ?? null;
    $akhir = $daftar ? end($daftar) : null;

    if ($adaBukti) {
        $kode = 'terlaksana';
    } elseif ($akhir === null) {
        $kode = 'tanpa_jadwal';
    } elseif ($hariIni < $awal) {
        $kode = 'terjadwal';
    } elseif ($hariIni <= $akhir) {
        $kode = 'berjalan';
    } else {
        $kode = 'tanpa_bukti';
    }

    $lewat = null;
    if ($kode === 'tanpa_bukti') {
        $lewat = (int) (new DateTimeImmutable($akhir))->diff(new DateTimeImmutable($hariIni))->format('%a');
    }

    return STATUS_PELAKSANAAN[$kode] + ['kode' => $kode, 'awal' => $awal, 'akhir' => $akhir, 'lewat' => $lewat];
}

function monev_pelaksanaan(int $rkatId): array
{
    $data = rows(
        'SELECT pr.id, pr.urut, pr.kode_renop, pr.kode_program, pr.program, pr.pic_program,
                pr.sumber_dana, pr.status_komite,
                m.realisasi_anggaran, m.catatan AS catatan_monev,
                COALESCE(rb.total, 0) AS total_anggaran
           FROM sirkat_rkat_program pr
           LEFT JOIN sirkat_monev m ON m.program_id = pr.id
           LEFT JOIN (SELECT program_id, SUM(jumlah) AS total
                        FROM sirkat_rab_item GROUP BY program_id) rb ON rb.program_id = pr.id
          WHERE pr.rkat_id = ? AND pr.status_komite <> "tolak"
          ORDER BY pr.urut, pr.id',
        [$rkatId]
    );

    $ids     = array_map('intval', array_column($data, 'id'));
    $tanggal = tanggal_program($ids);
    $laporan = laporan_program($ids);

    foreach ($data as &$p) {
        $pid           = (int) $p['id'];
        $p['tanggal']  = $tanggal[$pid] ?? [];
        $p['laporan']  = $laporan[$pid] ?? null;
        $p['tautan']   = trim((string) ($p['laporan']['tautan'] ?? ''));
        $p['berkas']   = bukti_berkas($pid);
        $p['status']   = status_pelaksanaan($p['tanggal'], $p['tautan'] !== '' || $p['berkas']);
        $p['selisih']  = selisih_dana((float) $p['total_anggaran'], (float) $p['realisasi_anggaran']);

        $unggah = trim((string) ($p['laporan']['tanggal_unggah'] ?? ''));
        $p['tanggal_lapor'] = ($unggah !== '' && $unggah !== '0000-00-00') ? $unggah : null;
        $p['telat_lapor']   = null;
        if ($p['status']['kode'] === 'terlaksana' && $p['tanggal_lapor'] && $p['status']['akhir']
            && $p['tanggal_lapor'] > $p['status']['akhir']) {
            $p['telat_lapor'] = (int) (new DateTimeImmutable($p['status']['akhir']))
                ->diff(new DateTimeImmutable($p['tanggal_lapor']))->format('%a');
        }
    }
    unset($p);

    return $data;
}

function monev_rekap_pelaksanaan(array $daftar): array
{
    $hitung = array_fill_keys(array_keys(STATUS_PELAKSANAAN), 0);
    $pagu = 0.0;
    $real = 0.0;
    $sisa = 0.0;
    $kurang = 0.0;
    $jmlKurang = 0;
    foreach ($daftar as $p) {
        $hitung[$p['status']['kode']]++;
        $pagu += (float) $p['total_anggaran'];
        $real += (float) $p['realisasi_anggaran'];
        if ($p['selisih']['kode'] === 'sisa') {
            $sisa += $p['selisih']['nilai'];
        } elseif ($p['selisih']['kode'] === 'kurang') {
            $kurang += $p['selisih']['nilai'];
            $jmlKurang++;
        }
    }
    $total = count($daftar);
    $jatuh = $hitung['terlaksana'] + $hitung['tanpa_bukti'];

    return [
        'total'         => $total,
        'per_status'    => $hitung,
        'porsi'         => $total > 0 ? $hitung['terlaksana'] / $total : 0.0,
        'jatuh_tempo'   => $jatuh,
        'porsi_tempo'   => $jatuh > 0 ? $hitung['terlaksana'] / $jatuh : null,
        'pagu'          => $pagu,
        'realisasi'     => $real,
        'serapan'       => $pagu > 0 ? $real / $pagu : 0.0,
        'selisih'       => selisih_dana($pagu, $real),
        'sisa_program'  => $sisa,
        'kurang_program'=> $kurang,
        'jml_kurang'    => $jmlKurang,
    ];
}

function simpan_monev_program(int $programId, ?float $realisasi, string $catatan, string $tautan): array
{
    $tautan  = trim($tautan);
    $catatan = trim($catatan);

    if (mb_strlen($tautan) > 1000) {
        return ['ok' => false, 'pesan' => 'Tautan terlalu panjang (maksimal 1.000 aksara).'];
    }
    if ($tautan !== '' && !preg_match('~^https?://\S+$~i', $tautan)) {
        return ['ok' => false, 'pesan' => 'Tautan dokumen harus diawali http:// atau https:// dan tanpa spasi.'];
    }
    if ($realisasi !== null && $realisasi < 0) {
        return ['ok' => false, 'pesan' => 'Realisasi biaya tidak boleh negatif.'];
    }

    $ubah = false;
    $m = row('SELECT id, realisasi_anggaran, catatan FROM sirkat_monev WHERE program_id = ?', [$programId]);
    $baruReal = $realisasi ?? 0.0;
    if (!$m) {
        if ($baruReal != 0.0 || $catatan !== '') {
            insert('sirkat_monev', ['program_id' => $programId, 'realisasi_anggaran' => $baruReal,
                             'catatan' => $catatan !== '' ? $catatan : null]);
            $ubah = true;
        }
    } elseif (abs((float) $m['realisasi_anggaran'] - $baruReal) > 0.004
              || trim((string) $m['catatan']) !== $catatan) {
        update('sirkat_monev', ['realisasi_anggaran' => $baruReal, 'catatan' => $catatan !== '' ? $catatan : null],
               'program_id = ?', [$programId]);
        $ubah = true;
    }

    $lap       = laporan_program([$programId])[$programId] ?? null;
    $lamaTaut  = trim((string) ($lap['tautan'] ?? ''));
    $lamaTgl   = trim((string) ($lap['tanggal_unggah'] ?? ''));
    if ($lamaTgl === '0000-00-00') { $lamaTgl = ''; }
    $adaBukti  = $tautan !== '' || bukti_berkas($programId);
    $tglBaru   = $adaBukti ? ($lamaTgl !== '' ? $lamaTgl : date('Y-m-d')) : '';

    if ($lap === null) {
        if ($adaBukti) {
            q('INSERT INTO sirkat_program_laporan (program_id, tautan, tanggal_unggah, dilapor_oleh) VALUES (?, ?, ?, ?)',
              [$programId, $tautan !== '' ? $tautan : null, $tglBaru, (int) user()['id']]);
            $ubah = true;
        }
    } elseif ($lamaTaut !== $tautan || $lamaTgl !== $tglBaru) {
        q('UPDATE sirkat_program_laporan SET tautan = ?, tanggal_unggah = ?, dilapor_oleh = ? WHERE program_id = ?',
          [$tautan !== '' ? $tautan : null, $tglBaru !== '' ? $tglBaru : null, (int) user()['id'], $programId]);
        $ubah = true;
    }

    return ['ok' => true, 'ubah' => $ubah];
}

function baca_rupiah(string $teks): ?float
{
    $teks = preg_replace('~[^0-9.,-]~', '', $teks);
    if ($teks === '' || $teks === '-') {
        return null;
    }
    if (strpos($teks, ',') !== false) {
        $teks = str_replace(['.', ','], ['', '.'], $teks);
    } elseif (preg_match('~^-?\d{1,3}(\.\d{3})+$~', $teks)) {
        $teks = str_replace('.', '', $teks);
    }
    return is_numeric($teks) ? (float) $teks : null;
}

function tulis_rupiah_isian(float $n): string
{
    $desimal = abs($n - round($n)) > 0.004 ? 2 : 0;
    return number_format($n, $desimal, ',', '.');
}

function selisih_dana(float $pagu, float $realisasi): array
{
    $sisa = $pagu - $realisasi;
    if ($realisasi <= 0) {
        return ['kode' => 'belum', 'label' => 'Sisa dana', 'nilai' => $sisa, 'warna' => 'abu'];
    }
    if (abs($sisa) < 0.005) {
        return ['kode' => 'pas', 'label' => 'Sesuai pagu', 'nilai' => 0.0, 'warna' => 'biru'];
    }
    if ($sisa > 0) {
        return ['kode' => 'sisa', 'label' => 'Sisa dana', 'nilai' => $sisa, 'warna' => 'hijau'];
    }
    return ['kode' => 'kurang', 'label' => 'Kekurangan dana', 'nilai' => -$sisa, 'warna' => 'merah'];
}

function program_untuk_bukti(int $programId): ?array
{
    return row(
        'SELECT pr.id, r.unit_id
           FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r ON r.id = pr.rkat_id
          WHERE pr.id = ?',
        [$programId]
    );
}

function periksa_dokumen(int $rkatId): array
{
    $temuan   = [];
    $program  = program_list($rkatId);
    $rekap    = rekap_dokumen($rkatId);
    $dok      = dokumen_get($rkatId);

    $catat = function (string $tingkat, string $kode, string $subjek, string $pesan) use (&$temuan): void {
        $temuan[] = [
            'tingkat' => $tingkat,
            'kode'    => $kode,
            'subjek'  => $subjek,
            'pesan'   => ($subjek !== '' ? $subjek . ': ' : '') . $pesan,
            'ringkas' => $pesan,
        ];
    };

    if (!$program) {
        $catat('galat', 'kosong', '', 'Belum ada satu pun program kerja yang diusulkan.');
        return $temuan;
    }

    foreach ($program as $p) {
        $no = 'Program #' . $p['urut'] . ' (' . $p['kode_renop'] . ')';

        if (trim((string) $p['program']) === '') {
            $catat('galat', 'nama', $no, 'nama program kerja masih kosong.');
        }
        if (!is_non_renop($p['kode_renop']) && mb_strlen(trim((string) $p['justifikasi'])) < 40) {
            $catat('peringatan', 'justifikasi', $no,
                   'kolom Deskripsi Kegiatan terlalu singkat: sebutkan capaian saat ini, '
                   . 'target Renop, dan penyebab jaraknya.');
        }
        if ($p['indikator'] === null && !is_non_renop((string) $p['kode_renop'])) {
            $catat('galat', 'kode_asing', $no,
                   'kode Renop tidak dikenal pada basis data indikator: perbaiki kodenya '
                   . 'atau pindahkan ke slot Non-Renop NR.01–NR.10.');
        }
        if (trim((string) $p['indikator_keluaran']) === '') {
            $catat('galat', 'keluaran', $no, 'indikator keluaran belum dirumuskan.');
        }
        if ($p['target_tahunan'] === null) {
            $catat('galat', 'target', $no,
                   'target triwulanan belum diisi: triwulan tanpa target pun harus ditulis angka 0.');
        }
        require_once __DIR__ . '/../../../core/telusur.php';
        if (tls_target_beda($p)) {
            $catat('peringatan', 'target_beda', $no,
                   'angka target pada kolom TW1–TW4 berbeda dari yang tertulis di indikator keluaran: '
                   . 'samakan, karena capaian Monitoring & Evaluasi dihitung dari kolom TW.');
        }
        if (tls_cara_keliru($p)) {
            $catat('peringatan', 'cara_akumulasi', $no,
                   'cara akumulasi membuat target tahunan berbeda dari yang tertulis di indikator keluaran: '
                   . 'angka berupa posisi akhir (mis. persentase 25–50–75–100) memakai "Kumulatif (posisi akhir)", '
                   . 'angka yang ditambahkan tiap triwulan memakai "Jumlah (akumulasi TW)".');
        }
        if ((int) $p['jumlah_item'] === 0) {
            $catat('peringatan', 'tanpa_rab', $no, 'belum memiliki satu pun item RAB.');
        }
        if (is_non_renop($p['kode_renop']) && mb_strlen(trim((string) $p['justifikasi'])) < 80) {
            $catat('galat', 'nr_justifikasi', $no,
                   'usulan Non-Renop wajib menyebutkan dasar usulan dan konsekuensi bila tidak '
                   . 'dilaksanakan pada kolom Deskripsi Kegiatan, sekurangnya 80 aksara.');
        }
    }

    if ($rekap['item_tanpa_tw'] > 0) {
        $catat('galat', 'item_tw', '',
               $rekap['item_tanpa_tw'] . ' item RAB belum ditetapkan triwulan penarikan dananya.');
    }
    if ($rekap['lewat_ambang']) {
        $catat('peringatan', 'ambang', '',
               'Porsi Non-Renop ' . persen($rekap['porsi_non_renop'])
               . ' melampaui ambang ' . persen($rekap['ambang'])
               . ', usulan memerlukan persetujuan pimpinan.');
    }

    $kodeDipakai = array_column($program, 'kode_renop');
    foreach (indikator_unit((int) $dok['unit_id']) as $i) {
        if ($i['prioritas'] === 'P1' && !in_array($i['kode'], $kodeDipakai, true)) {
            $catat('peringatan', 'p1_kosong', 'Indikator ' . $i['kode'],
                   'indikator P1 (Kritis) ini belum diusulkan programnya: lapisan P1 wajib dianggarkan lebih dahulu.');
        }
    }

    foreach (rab_list($rkatId) as $it) {
        if ($it['at_cost'] && trim((string) $it['catatan']) === '') {
            $uraian = trim((string) $it['uraian']);
            $catat('galat', 'at_cost',
                   'Item "' . mb_strimwidth($uraian !== '' ? $uraian : '(uraian kosong)', 0, 52, '…') . '"',
                   'item AT COST belum menyebutkan dasar harga pada kolom catatan.');
        }
    }

    return $temuan;
}

function kelompok_temuan(array $temuan): array
{
    $grup = [];
    foreach ($temuan as $t) {
        $kode = $t['kode'] ?? 'lain';
        if (!isset($grup[$kode])) {
            $grup[$kode] = [
                'tingkat' => $t['tingkat'],
                'kode'    => $kode,
                'pesan'   => $t['ringkas'] ?? $t['pesan'],
                'jumlah'  => 0,
                'subjek'  => [],
            ];
        }
        $grup[$kode]['jumlah']++;
        if (($t['subjek'] ?? '') !== '') {
            $grup[$kode]['subjek'][] = $t['subjek'];
        }
    }

    $hasil = array_values($grup);
    usort($hasil, static function ($a, $b) {
        if ($a['tingkat'] !== $b['tingkat']) {
            return $a['tingkat'] === 'galat' ? -1 : 1;
        }
        return $b['jumlah'] <=> $a['jumlah'];
    });
    return $hasil;
}

function rekap_komite(int $rkatId): array
{
    $h = array_fill_keys(array_keys(STATUS_KOMITE), 0);
    foreach (rows(
        'SELECT status_komite, COUNT(*) AS n
           FROM sirkat_rkat_program WHERE rkat_id = ? GROUP BY status_komite',
        [$rkatId]
    ) as $r) {
        $h[$r['status_komite']] = (int) $r['n'];
    }
    $h['total'] = array_sum($h);
    $h['temuan_rab'] = (int) val(
        'SELECT COUNT(*) FROM sirkat_rab_item ri
           JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
          WHERE pr.rkat_id = ? AND ri.temuan IS NOT NULL',
        [$rkatId], 0
    );

    $h['siap'] = $h['total'] > 0 && $h['menunggu'] === 0 && $h['tolak'] === 0;

    return $h;
}

function penghalang_pengesahan(int $rkatId): array
{
    $k = rekap_komite($rkatId);
    $alasan = [];
    if ($k['total'] === 0) {
        $alasan[] = 'Dokumen belum memuat satu pun program kerja.';
    }
    if ($k['menunggu'] > 0) {
        $alasan[] = $k['menunggu'] . ' program masih menunggu keputusan komite.';
    }
    if ($k['tolak'] > 0) {
        $alasan[] = $k['tolak'] . ' program ditolak komite dan harus dikeluarkan '
                  . 'atau diperbaiki lebih dahulu.';
    }
    return $alasan;
}

function putuskan_program(int $programId, string $status, string $catatan, int $olehId): bool
{
    if (!isset(STATUS_KOMITE[$status])) {
        return false;
    }
    q(
        'UPDATE sirkat_rkat_program
            SET status_komite = ?, catatan_komite = ?, komite_id = ?, diputus_pada = NOW()
          WHERE id = ?',
        [$status, $catatan !== '' ? $catatan : null, $olehId, $programId]
    );
    return true;
}

function simpan_telaah_komite(
    int $programId,
    string $analisis,
    string $rekomendasi,
    ?string $catatan = null
): bool {
    if ($programId <= 0 || val('SELECT id FROM sirkat_rkat_program WHERE id = ?', [$programId]) === null) {
        return false;
    }

    $set = 'analisis_komite = ?, rekomendasi = ?';
    $par = [$analisis !== '' ? $analisis : null, $rekomendasi !== '' ? $rekomendasi : null];

    if ($catatan !== null) {
        $set .= ', catatan_komite = ?';
        $par[] = $catatan !== '' ? $catatan : null;
    }

    $par[] = $programId;
    q('UPDATE sirkat_rkat_program SET ' . $set . ' WHERE id = ?', $par);
    return true;
}

function laporan_program(array $programId): array
{
    $programId = array_values(array_unique(array_map('intval', $programId)));
    if (!$programId) {
        return [];
    }
    $isi  = implode(',', array_fill(0, count($programId), '?'));
    $per  = [];
    foreach (rows(
        'SELECT l.*, p.nama AS pelapor
           FROM sirkat_program_laporan l
           LEFT JOIN sirkat_pengguna p ON p.id = l.dilapor_oleh
          WHERE l.program_id IN (' . $isi . ')',
        $programId
    ) as $r) {
        $per[(int) $r['program_id']] = $r;
    }
    return $per;
}

function status_laporan(?array $laporan, array $tanggal): array
{
    $batas = $tanggal ? (string) end($tanggal)['tanggal'] : null;
    $unggah = trim((string) ($laporan['tanggal_unggah'] ?? ''));

    if ($unggah === '' || $unggah === '0000-00-00') {
        return ['kode' => 'belum', 'label' => 'Belum dilaporkan', 'warna' => 'abu',
                'batas' => $batas, 'selisih' => null];
    }
    if ($batas === null) {
        return ['kode' => 'tanpa_acuan', 'label' => 'Tanpa acuan tanggal', 'warna' => 'biru',
                'batas' => null, 'selisih' => null];
    }

    $a = new DateTimeImmutable($batas);
    $b = new DateTimeImmutable($unggah);
    $selisih = (int) $a->diff($b)->format('%r%a');

    if ($selisih <= 0) {
        return ['kode' => 'tepat', 'label' => 'Tepat waktu', 'warna' => 'hijau',
                'batas' => $batas, 'selisih' => $selisih];
    }
    return ['kode' => 'terlambat', 'label' => 'Terlambat ' . $selisih . ' hari',
            'warna' => 'merah', 'batas' => $batas, 'selisih' => $selisih];
}

function boleh_lapor(array $dok): bool
{
    if (!can('isi_rkat')) {
        return false;
    }
    return can('lihat_semua_unit') || (int) $dok['unit_id'] === (int) unit_id();
}

function simpan_laporan_program(int $programId, string $tautan, string $akar): array
{
    $dok = dokumen_pemilik_program($programId);
    if (!$dok) {
        return ['ok' => false, 'pesan' => 'Program tidak ditemukan pada periode aktif.'];
    }
    if (!boleh_lapor($dok)) {
        return ['ok' => false, 'pesan' => 'Anda tidak berwenang mengisi dokumen laporan unit ini.'];
    }

    $tautan = trim($tautan);
    $akar   = trim($akar);

    if (mb_strlen($tautan) > 1000) {
        return ['ok' => false, 'pesan' => 'Tautan terlalu panjang (maksimal 1.000 aksara).'];
    }
    if ($tautan !== '' && !preg_match('~^https?://~i', $tautan)) {
        return ['ok' => false, 'pesan' => 'Tautan harus diawali http:// atau https://.'];
    }
    if (mb_strlen($akar) > MAKS_AKAR_MASALAH) {
        return ['ok' => false, 'pesan' => 'Akar masalah terlalu panjang (maksimal '
            . number_format(MAKS_AKAR_MASALAH, 0, ',', '.') . ' aksara).'];
    }

    $lama        = laporan_program([$programId])[$programId] ?? null;
    $lamaTanggal = trim((string) ($lama['tanggal_unggah'] ?? ''));
    if ($lamaTanggal === '0000-00-00') { $lamaTanggal = ''; }

    if ($tautan === '') {
        $tanggal = '';
    } elseif ($lamaTanggal !== '') {
        $tanggal = $lamaTanggal;
    } else {
        $tanggal = date('Y-m-d');
    }

    $tanggalProgram = tanggal_program([$programId])[$programId] ?? [];
    $status = status_laporan(['tanggal_unggah' => $tanggal], $tanggalProgram);

    if ($status['kode'] === 'terlambat' && $akar === '') {
        return ['ok' => false, 'pesan' => 'Laporan ini terlambat ' . $status['selisih']
            . ' hari dari tanggal pelaksanaan terakhir ('
            . tanggal_id($status['batas']) . '). Akar masalahnya wajib diuraikan.'];
    }

    q('INSERT INTO sirkat_program_laporan (program_id, tautan, tanggal_unggah, akar_masalah, dilapor_oleh)
            VALUES (?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE tautan = VALUES(tautan),
                               tanggal_unggah = VALUES(tanggal_unggah),
                               akar_masalah = VALUES(akar_masalah),
                               dilapor_oleh = VALUES(dilapor_oleh)',
      [$programId, $tautan !== '' ? $tautan : null, $tanggal !== '' ? $tanggal : null,
       $akar !== '' ? $akar : null, (int) user()['id']]);

    catat_log('laporan_program', 'rkat_program', $programId, $status['label']);

    $baris = laporan_program([$programId])[$programId] ?? [];
    return ['ok' => true, 'pesan' => 'Dokumen laporan tersimpan.',
            'status' => status_laporan($baris, $tanggalProgram), 'laporan' => $baris];
}

function menunggu_komite_global(): int
{
    return (int) val(
        'SELECT COUNT(*) FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r    ON r.id = pr.rkat_id
           JOIN sirkat_periode p ON p.id = r.periode_id AND p.status = "aktif"
          WHERE pr.status_komite = "menunggu"',
        [], 0
    );
}

function putus_komite_cepat(int $programId, string $status, ?string $catatan = null): array
{
    $tolak = static fn(string $pesan): array => [
        'ok'    => false, 'pesan' => $pesan,
        'status' => '', 'label' => '', 'warna' => '',
        'menunggu' => menunggu_komite_global(),
    ];

    if (!can('periksa_komite')) {
        return $tolak('Anda tidak berwenang mengetuk keputusan komite.');
    }
    if (!isset(STATUS_KOMITE[$status])) {
        return $tolak('Keputusan tidak dikenal.');
    }

    $p = row(
        'SELECT pr.id, pr.catatan_komite
           FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r    ON r.id = pr.rkat_id
           JOIN sirkat_periode p ON p.id = r.periode_id AND p.status = "aktif"
          WHERE pr.id = ?',
        [$programId]
    );
    if (!$p) {
        return $tolak('Program tidak ditemukan pada periode aktif.');
    }

    $alasan = $catatan !== null && trim($catatan) !== ''
        ? trim($catatan)
        : trim((string) ($p['catatan_komite'] ?? ''));

    if ($status === 'tolak' && $alasan === '') {
        return $tolak('Alasan wajib diisi saat menolak sebuah program.');
    }

    putuskan_program($programId, $status, $alasan, (int) user()['id']);
    catat_log('putus_program', 'rkat_program', $programId, STATUS_KOMITE[$status]['label']);

    return [
        'ok'       => true,
        'pesan'    => 'Keputusan <b>' . e(STATUS_KOMITE[$status]['label']) . '</b> tersimpan.',
        'status'   => $status,
        'label'    => STATUS_KOMITE[$status]['label'],
        'warna'    => STATUS_KOMITE[$status]['warna'],
        'menunggu' => menunggu_komite_global(),
        'catatan'  => $alasan,
    ];
}

function dokumen_pemilik_program(int $programId): ?array
{
    return row(
        'SELECT r.id, r.unit_id, r.status
           FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r    ON r.id = pr.rkat_id
           JOIN sirkat_periode p ON p.id = r.periode_id AND p.status = "aktif"
          WHERE pr.id = ?',
        [$programId]
    );
}

function simpan_narasi_program(int $programId, array $medan): array
{
    $dok = dokumen_pemilik_program($programId);
    if (!$dok) {
        return ['ok' => false, 'pesan' => 'Program tidak ditemukan pada periode aktif.'];
    }
    if (!boleh_sunting($dok)) {
        return ['ok' => false, 'pesan' => strip_tags(alasan_tolak_sunting($dok))];
    }

    $boleh = ['program', 'baseline', 'mekanisme', 'kpi', 'pic_program'];
    $set = [];
    $par = [];
    $hasil = [];

    foreach ($boleh as $m) {
        if (!array_key_exists($m, $medan)) {
            continue;
        }
        $isi = trim((string) $medan[$m]);
        if (mb_strlen($isi) > MAKS_NARASI[$m]) {
            return ['ok' => false, 'pesan' => 'Isi medan ' . $m . ' melebihi '
                . number_format(MAKS_NARASI[$m], 0, ',', '.') . ' aksara.'];
        }
        $set[] = "$m = ?";
        $par[] = ($isi === '' && $m !== 'program') ? null : $isi;
        $hasil[$m] = $isi;
    }

    if (!$set) {
        return ['ok' => false, 'pesan' => 'Tidak ada medan yang dikirim.'];
    }

    $par[] = $programId;
    q('UPDATE sirkat_rkat_program SET ' . implode(', ', $set) . ' WHERE id = ?', $par);
    catat_log('sunting_narasi', 'rkat_program', $programId, implode(', ', array_keys($hasil)));

    return ['ok' => true, 'pesan' => 'Narasi program tersimpan.', 'medan' => $hasil];
}

function simpan_aktivitas_item(int $itemId, string $teks): array
{
    $programId = (int) val('SELECT program_id FROM sirkat_rab_item WHERE id = ?', [$itemId], 0);
    if (!$programId) {
        return ['ok' => false, 'pesan' => 'Item RAB tidak ditemukan.'];
    }
    $dok = dokumen_pemilik_program($programId);
    if (!$dok) {
        return ['ok' => false, 'pesan' => 'Item tidak berada pada periode aktif.'];
    }
    if (!boleh_sunting($dok)) {
        return ['ok' => false, 'pesan' => strip_tags(alasan_tolak_sunting($dok))];
    }

    $teks = trim($teks);
    if ($teks === '') {
        return ['ok' => false, 'pesan' => 'Uraian aktivitas tidak boleh kosong.'];
    }
    if (mb_strlen($teks) > MAKS_NARASI['uraian']) {
        return ['ok' => false, 'pesan' => 'Uraian melebihi '
            . number_format(MAKS_NARASI['uraian'], 0, ',', '.') . ' aksara.'];
    }

    q('UPDATE sirkat_rab_item SET uraian = ? WHERE id = ?', [$teks, $itemId]);
    catat_log('sunting_aktivitas', 'rab_item', $itemId, mb_substr($teks, 0, 120));

    return ['ok' => true, 'pesan' => 'Aktivitas tersimpan.', 'teks' => $teks];
}

function simpan_saran_komite(int $programId, string $teks): array
{
    if (!can('periksa_komite')) {
        return ['ok' => false, 'pesan' => 'Anda tidak berwenang menulis saran perbaikan.'];
    }

    $ada = val(
        'SELECT pr.id FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r    ON r.id = pr.rkat_id
           JOIN sirkat_periode p ON p.id = r.periode_id AND p.status = "aktif"
          WHERE pr.id = ?',
        [$programId]
    );
    if ($ada === null) {
        return ['ok' => false, 'pesan' => 'Program tidak ditemukan pada periode aktif.'];
    }

    $teks = trim($teks);
    if (mb_strlen($teks) > MAKS_SARAN) {
        return ['ok' => false, 'pesan' => 'Saran perbaikan terlalu panjang (maksimal '
                                        . number_format(MAKS_SARAN, 0, ',', '.') . ' aksara).'];
    }

    q('UPDATE sirkat_rkat_program SET rekomendasi = ? WHERE id = ?',
      [$teks !== '' ? $teks : null, $programId]);
    catat_log('saran_komite', 'rkat_program', $programId, mb_substr($teks, 0, 120));

    return ['ok' => true, 'pesan' => 'Saran perbaikan tersimpan.', 'teks' => $teks];
}

function simpan_catatan_keputusan(int $programId, string $teks): array
{
    if (!can('periksa_komite')) {
        return ['ok' => false, 'pesan' => 'Anda tidak berwenang menulis catatan keputusan.'];
    }

    $status = val(
        'SELECT pr.status_komite FROM sirkat_rkat_program pr
           JOIN sirkat_rkat r    ON r.id = pr.rkat_id
           JOIN sirkat_periode p ON p.id = r.periode_id AND p.status = "aktif"
          WHERE pr.id = ?',
        [$programId]
    );
    if ($status === null) {
        return ['ok' => false, 'pesan' => 'Program tidak ditemukan pada periode aktif.'];
    }

    $teks = trim($teks);
    if ($teks === '' && $status === 'tolak') {
        return ['ok' => false, 'pesan' => 'Program ini ditolak, jadi alasannya wajib diisi.'];
    }
    if (mb_strlen($teks) > MAKS_CATATAN_KEPUTUSAN) {
        return ['ok' => false, 'pesan' => 'Catatan keputusan terlalu panjang (maksimal '
                                        . number_format(MAKS_CATATAN_KEPUTUSAN, 0, ',', '.') . ' aksara).'];
    }

    q('UPDATE sirkat_rkat_program SET catatan_komite = ? WHERE id = ?',
      [$teks !== '' ? $teks : null, $programId]);
    catat_log('catatan_keputusan', 'rkat_program', $programId, mb_substr($teks, 0, 120));

    return ['ok' => true, 'pesan' => 'Catatan keputusan tersimpan.', 'teks' => $teks];
}

function tangani_putus_komite(string $kembali): void
{
    if (($_POST['op'] ?? '') !== 'putus_komite') {
        return;
    }
    csrf_check();
    [$id, $status] = array_pad(explode(':', (string) ($_POST['putus'] ?? ''), 2), 2, '');
    $hasil = putus_komite_cepat((int) $id, $status, $_POST['catatan'] ?? null);
    flash($hasil['pesan'], $hasil['ok'] ? 'ok' : 'galat');
    redirect($kembali);
}

function putuskan_item(int $itemId, string $status, string $catatan): bool
{
    if (!isset(STATUS_KOMITE[$status])) {
        return false;
    }
    q(
        'UPDATE sirkat_rab_item SET status_komite = ?, catatan_komite = ? WHERE id = ?',
        [$status, $catatan !== '' ? $catatan : null, $itemId]
    );
    return true;
}

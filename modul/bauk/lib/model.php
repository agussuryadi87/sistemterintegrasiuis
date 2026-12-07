<?php

/** Akses data pegawai & unit BAUK (tabel bauk_pengguna, bauk_unit). */

function pegawai_get(int $id): ?array
{
    return row(
        'SELECT p.*, un.nama AS unit_nama, un.kode AS unit_kode, pr.nama AS peran_nama, at.nama AS atasan_nama
           FROM bauk_pengguna p
           JOIN bauk_peran pr ON pr.id = p.peran_id
           LEFT JOIN bauk_unit un ON un.id = p.unit_id
           LEFT JOIN bauk_pengguna at ON at.id = p.atasan_id
          WHERE p.id = ?',
        [$id]
    );
}

function unit_semua(bool $hanyaAktif = false): array
{
    $baris = rows('SELECT * FROM bauk_unit' . ($hanyaAktif ? ' WHERE aktif = 1' : '') . ' ORDER BY urut, nama');
    $anak = [];
    foreach ($baris as $r) {
        $anak[(int) ($r['induk_id'] ?? 0)][] = $r;
    }
    $hasil = [];
    $susun = static function (int $induk, int $tingkat) use (&$susun, &$hasil, $anak) {
        foreach ($anak[$induk] ?? [] as $r) {
            $r['tingkat'] = $tingkat;
            $hasil[] = $r;
            $susun((int) $r['id'], $tingkat + 1);
        }
    };
    $susun(0, 0);
    $ada = array_column($hasil, 'id');
    foreach ($baris as $r) {
        if (!in_array($r['id'], $ada, true)) {
            $r['tingkat'] = 0;
            $hasil[] = $r;
        }
    }
    return $hasil;
}

function opsi_unit($terpilih, string $kosong = 'Tanpa unit'): string
{
    $h = '<option value="">' . e($kosong) . '</option>';
    $nomor = [];
    $jorok = [];
    foreach (unit_semua() as $un) {
        $t = (int) $un['tingkat'];
        $nomor[$t] = ($nomor[$t] ?? 0) + 1;
        $nomor = array_slice($nomor, 0, $t + 1, true); // reset penomoran tingkat di bawahnya
        $label = implode('.', array_slice($nomor, 0, $t + 1));
        // Anak dijorok tepat sebesar lebar "nomor. " induknya, sehingga nomor anak sejajar dengan awal teks induk.
        $jorok[$t] = $jorok[$t] ?? '';
        $h .= '<option value="' . (int) $un['id'] . '"' . ((int) $terpilih === (int) $un['id'] ? ' selected' : '') . '>'
            . $jorok[$t] . e($label) . '. ' . e($un['nama']) . '</option>';
        $jorok[$t + 1] = $jorok[$t] . strtr($label . '. ', ['.' => '&#8200;', ' ' => '&nbsp;', '0' => '&#8199;', '1' => '&#8199;', '2' => '&#8199;', '3' => '&#8199;', '4' => '&#8199;', '5' => '&#8199;', '6' => '&#8199;', '7' => '&#8199;', '8' => '&#8199;', '9' => '&#8199;']);
    }
    return $h;
}

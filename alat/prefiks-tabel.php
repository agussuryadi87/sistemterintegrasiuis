<?php
/**
 * Alat migrasi satu kali: menambahkan awalan (prefiks) nama tabel pada kode sebuah modul.
 *
 * Latar: setiap modul di Sistem Terintegrasi UIS menyimpan tabelnya di SATU database
 * bersama, dibedakan dengan awalan (kinerja_*, sirkat_*, ...). Kode modul lama masih
 * menulis nama tabel tanpa awalan; alat ini menulis ulang nama tabel HANYA di dalam
 * literal string PHP (SQL), memakai tokenizer PHP agar identitas PHP lain tidak tersentuh.
 *
 * Pola yang ditangani:
 *   - FROM / JOIN / INTO / UPDATE / TABLE [IF [NOT] EXISTS] <tabel>  (huruf besar, seperti gaya kode)
 *   - insert('<tabel>', ...) dan update('<tabel>', ...)              (helper lib/db.php)
 * Pola dinamis (nama tabel di variabel) TIDAK ditangani: alat mencetak daftar sisa
 * kecurigaan agar diperbaiki manual.
 *
 * Pemakaian (CLI):
 *   php alat/prefiks-tabel.php <folder-modul> <prefiks> <tabel1,tabel2,...> [--tulis]
 * Tanpa --tulis alat hanya menampilkan ringkasan (dry-run).
 */

if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}

[$skrip, $folder, $prefiks, $daftar] = array_pad($argv, 4, null);
$tulis = in_array('--tulis', $argv, true);
if (!$folder || !$prefiks || !$daftar || !is_dir($folder)) {
    exit("Pemakaian: php prefiks-tabel.php <folder> <prefiks> <tabel,...> [--tulis]\n");
}

$tabel = array_values(array_filter(array_map('trim', explode(',', $daftar))));
usort($tabel, static fn ($a, $b) => strlen($b) <=> strlen($a));
$alt = implode('|', array_map('preg_quote', $tabel));

$polaSql = '/(?<!KEY )\b(FROM|JOIN|INTO|UPDATE|TABLE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?)(\s+)(`?)(' . $alt . ')\b(?![(\w])(`?)/';

$total = 0;
$berkasBerubah = 0;
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));

foreach ($iter as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    }
    $path = $f->getPathname();
    $asli = file_get_contents($path);
    $token = token_get_all($asli);
    $hasil = '';
    $jumlah = 0;
    $n = count($token);

    for ($i = 0; $i < $n; $i++) {
        $t = $token[$i];
        if (!is_array($t)) {
            $hasil .= $t;
            continue;
        }
        [$id, $teks] = $t;
        if ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE) {
            // insert('tabel' / update('tabel'
            if ($id === T_CONSTANT_ENCAPSED_STRING && preg_match('/^([\'"])(' . $alt . ')\1$/', $teks, $m)) {
                $j = $i - 1;
                while ($j >= 0 && is_array($token[$j]) && $token[$j][0] === T_WHITESPACE) {
                    $j--;
                }
                $k = $j - 1;
                while ($k >= 0 && is_array($token[$k]) && $token[$k][0] === T_WHITESPACE) {
                    $k--;
                }
                if ($j >= 0 && $token[$j] === '(' && $k >= 0 && is_array($token[$k])
                    && $token[$k][0] === T_STRING && in_array($token[$k][1], ['insert', 'update'], true)) {
                    $hasil .= $m[1] . $prefiks . $m[2] . $m[1];
                    $jumlah++;
                    continue;
                }
            }
            $baru = preg_replace_callback($polaSql, static function ($m) use ($prefiks, &$jumlah) {
                $jumlah++;
                return $m[1] . $m[2] . $m[3] . $prefiks . $m[4] . $m[5];
            }, $teks);
            $hasil .= $baru;
            continue;
        }
        $hasil .= $teks;
    }

    if ($jumlah > 0) {
        $total += $jumlah;
        $berkasBerubah++;
        echo str_pad((string) $jumlah, 5, ' ', STR_PAD_LEFT) . '  ' . $path . "\n";
        if ($tulis) {
            file_put_contents($path, $hasil);
        }
    }
}

echo "\nTotal penggantian: $total di $berkasBerubah berkas" . ($tulis ? ' (ditulis)' : ' (dry-run)') . "\n";

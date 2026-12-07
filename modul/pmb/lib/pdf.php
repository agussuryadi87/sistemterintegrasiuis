<?php
/**
 * Penulis PDF sederhana (A4, satuan point, titik 0,0 di kiri atas) memakai font inti PDF.
 * Cukup untuk surat: teks, paragraf rata kanan-kiri, garis, dan gambar PNG/JPG (tanpa GD).
 */
require_once __DIR__ . '/pdf_lebar.php';

final class Pdf
{
    public const L = 595.28;
    public const T = 841.89;

    private array $halaman = [];
    private array $gambar = [];
    private string $isi = '';
    private string $font = 'Helvetica';
    private float $ukuran = 11;
    private array $fontDipakai = [];

    public function halamanBaru(): void
    {
        if ($this->isi !== '') {
            $this->halaman[] = $this->isi;
        }
        $this->isi = "0 0 0 rg 0 0 0 RG\n";
    }

    public function font(string $nama, float $ukuran): void
    {
        $this->font = isset(PDF_LEBAR[$nama]) ? $nama : 'Helvetica';
        $this->ukuran = $ukuran;
        $this->fontDipakai[$this->font] = true;
    }

    public function warna(float $r, float $g, float $b): void
    {
        $this->isi .= sprintf("%.3F %.3F %.3F rg %.3F %.3F %.3F RG\n", $r, $g, $b, $r, $g, $b);
    }

    private static function ansi(string $s): string
    {
        $s = str_replace(["\r", "\n", "\t"], ' ', $s);
        return (string) mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }

    public function lebar(string $teks, ?string $font = null, ?float $ukuran = null): float
    {
        $w = PDF_LEBAR[$font ?? $this->font] ?? PDF_LEBAR['Helvetica'];
        $a = self::ansi($teks);
        $n = 0;
        for ($i = 0, $p = strlen($a); $i < $p; $i++) {
            $c = ord($a[$i]);
            $n += $c >= 32 ? $w[$c - 32] : 0;
        }
        return $n * ($ukuran ?? $this->ukuran) / 1000;
    }

    private function nomorFont(string $nama): int
    {
        return array_search($nama, array_keys(PDF_LEBAR), true) + 1;
    }

    private function tulisMentah(float $x, float $y, string $teks, float $tambahSpasi = 0): void
    {
        $s = strtr(self::ansi($teks), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $this->isi .= sprintf("BT /F%d %.2F Tf %.3F Tw %.2F %.2F Td (%s) Tj ET\n",
            $this->nomorFont($this->font), $this->ukuran, $tambahSpasi, $x, self::T - $y, $s);
    }

    /** $rata: kiri | tengah (x = titik tengah) | kanan (x = tepi kanan) */
    public function teks(float $x, float $y, string $teks, string $rata = 'kiri', bool $garisBawah = false): float
    {
        $w = $this->lebar($teks);
        if ($rata === 'tengah') {
            $x -= $w / 2;
        } elseif ($rata === 'kanan') {
            $x -= $w;
        }
        $this->fontDipakai[$this->font] = true;
        $this->tulisMentah($x, $y, $teks);
        if ($garisBawah) {
            $this->garis($x, $y + $this->ukuran * 0.13, $x + $w, $y + $this->ukuran * 0.13, $this->ukuran * 0.065);
        }
        return $w;
    }

    /** Pecah teks menjadi baris selebar $lebar. $indent = ruang yang terpakai di baris pertama. */
    public function bungkus(string $teks, float $lebar, float $indent = 0): array
    {
        $baris = [];
        foreach (preg_split('/\r\n|\n|\r/', $teks) as $bagian) {
            $kata = preg_split('/\s+/u', trim($bagian), -1, PREG_SPLIT_NO_EMPTY);
            $kini = '';
            foreach ($kata as $k) {
                $coba = $kini === '' ? $k : "$kini $k";
                $batas = $lebar - ($baris ? 0 : $indent);
                if ($kini !== '' && $this->lebar($coba) > $batas) {
                    $baris[] = [$kini, false];
                    $kini = $k;
                } else {
                    $kini = $coba;
                }
                // kata yang lebih panjang dari baris dipotong paksa
                while ($this->lebar($kini) > $lebar && mb_strlen($kini) > 1) {
                    $n = mb_strlen($kini) - 1;
                    while ($n > 1 && $this->lebar(mb_substr($kini, 0, $n)) > $lebar) {
                        $n--;
                    }
                    $baris[] = [mb_substr($kini, 0, $n), true];
                    $kini = mb_substr($kini, $n);
                }
            }
            $baris[] = [$kini, true]; // baris akhir paragraf tidak diregangkan
        }
        return $baris;
    }

    /** Tulis paragraf; kembalikan posisi y baris berikutnya. $y = garis dasar baris pertama. */
    public function paragraf(float $x, float $y, float $lebar, string $teks, float $tinggi, bool $rataKananKiri = true, float $indent = 0): float
    {
        foreach ($this->bungkus($teks, $lebar, $indent) as $i => [$b, $akhir]) {
            $geser = $i === 0 ? $indent : 0;
            $spasi = 0;
            $jml = substr_count($b, ' ');
            if ($rataKananKiri && !$akhir && $jml > 0) {
                $spasi = max(0, ($lebar - $geser - $this->lebar($b)) / $jml);
            }
            if ($b !== '') {
                $this->fontDipakai[$this->font] = true;
                $this->tulisMentah($x + $geser, $y, $b, $spasi);
            }
            $y += $tinggi;
        }
        return $y;
    }

    public function garis(float $x1, float $y1, float $x2, float $y2, float $tebal = 0.6): void
    {
        $this->isi .= sprintf("%.2F w %.2F %.2F m %.2F %.2F l S\n", $tebal, $x1, self::T - $y1, $x2, self::T - $y2);
    }

    public function kotak(float $x, float $y, float $w, float $h, float $tebal = 0.6, bool $isi = false): void
    {
        $this->isi .= sprintf("%.2F w %.2F %.2F %.2F %.2F re %s\n", $tebal, $x, self::T - $y - $h, $w, $h, $isi ? 'f' : 'S');
    }

    /** Tempel gambar PNG/JPG. Bila $h = 0 dihitung dari rasio. Kembalikan false bila format tidak didukung. */
    public function gambar(string $berkas, float $x, float $y, float $w, float $h = 0): bool
    {
        if (!isset($this->gambar[$berkas])) {
            $g = self::muatGambar($berkas);
            if (!$g) {
                return false;
            }
            $g['no'] = count($this->gambar) + 1;
            $this->gambar[$berkas] = $g;
        }
        $g = $this->gambar[$berkas];
        if ($h <= 0) {
            $h = $w * $g['t'] / $g['l'];
        }
        $this->isi .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /I%d Do Q\n", $w, $h, $x, self::T - $y - $h, $g['no']);
        return true;
    }

    private static function muatGambar(string $berkas): ?array
    {
        $d = @file_get_contents($berkas);
        if ($d === false) {
            return null;
        }
        if (substr($d, 0, 2) === "\xFF\xD8") {
            $i = @getimagesizefromstring($d);
            if (!$i) {
                return null;
            }
            $ruang = ($i['channels'] ?? 3) === 1 ? 'DeviceGray' : (($i['channels'] ?? 3) === 4 ? 'DeviceCMYK' : 'DeviceRGB');
            return ['l' => $i[0], 't' => $i[1], 'ruang' => $ruang, 'saring' => 'DCTDecode', 'data' => $d, 'alfa' => null];
        }
        return self::muatPng($d);
    }

    private static function muatPng(string $d): ?array
    {
        if (substr($d, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return null;
        }
        $o = 8;
        $idat = $plte = $trns = '';
        $l = $t = $bit = $tipe = $selang = 0;
        while ($o + 8 <= strlen($d)) {
            $n = unpack('N', substr($d, $o, 4))[1];
            $jenis = substr($d, $o + 4, 4);
            $isi = substr($d, $o + 8, $n);
            if ($jenis === 'IHDR') {
                ['l' => $l, 't' => $t, 'bit' => $bit, 'tipe' => $tipe, 'selang' => $selang] = unpack('Nl/Nt/Cbit/Ctipe/Ca/Cb/Cselang', $isi);
            } elseif ($jenis === 'PLTE') {
                $plte = $isi;
            } elseif ($jenis === 'tRNS') {
                $trns = $isi;
            } elseif ($jenis === 'IDAT') {
                $idat .= $isi;
            } elseif ($jenis === 'IEND') {
                break;
            }
            $o += 12 + $n;
        }
        if ($bit !== 8 || $selang !== 0 || !in_array($tipe, [0, 2, 3, 4, 6], true) || $l < 1 || $l > 2500 || $t < 1 || $t > 2500) {
            return null;
        }
        $bpp = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$tipe];
        $mentah = @gzuncompress($idat);
        $per = $l * $bpp;
        if ($mentah === false || strlen($mentah) < ($per + 1) * $t) {
            return null;
        }
        $sebelum = array_fill(0, $per, 0);
        $warna = $alfa = '';
        $adaAlfa = $tipe === 4 || $tipe === 6 || ($tipe === 3 && $trns !== '');
        for ($y = 0; $y < $t; $y++) {
            $awal = $y * ($per + 1);
            $f = ord($mentah[$awal]);
            $b = array_values(unpack('C*', substr($mentah, $awal + 1, $per)));
            for ($i = 0; $i < $per; $i++) {
                $a = $i >= $bpp ? $b[$i - $bpp] : 0;
                $u = $sebelum[$i];
                if ($f === 1) {
                    $b[$i] = ($b[$i] + $a) & 255;
                } elseif ($f === 2) {
                    $b[$i] = ($b[$i] + $u) & 255;
                } elseif ($f === 3) {
                    $b[$i] = ($b[$i] + (($a + $u) >> 1)) & 255;
                } elseif ($f === 4) {
                    $c = $i >= $bpp ? $sebelum[$i - $bpp] : 0;
                    $p = $a + $u - $c;
                    $pa = abs($p - $a);
                    $pb = abs($p - $u);
                    $pc = abs($p - $c);
                    $b[$i] = ($b[$i] + ($pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $u : $c))) & 255;
                }
            }
            $sebelum = $b;
            for ($x = 0; $x < $per; $x += $bpp) {
                if ($tipe === 6) {
                    $warna .= pack('C3', $b[$x], $b[$x + 1], $b[$x + 2]);
                    $alfa .= chr($b[$x + 3]);
                } elseif ($tipe === 4) {
                    $warna .= chr($b[$x]);
                    $alfa .= chr($b[$x + 1]);
                } elseif ($tipe === 3) {
                    $warna .= substr($plte, $b[$x] * 3, 3);
                    if ($adaAlfa) {
                        $alfa .= $b[$x] < strlen($trns) ? $trns[$b[$x]] : "\xFF";
                    }
                } else {
                    $warna .= pack('C*', ...array_slice($b, $x, $bpp));
                }
            }
        }
        return ['l' => $l, 't' => $t, 'ruang' => $tipe === 0 || $tipe === 4 ? 'DeviceGray' : 'DeviceRGB', 'saring' => 'FlateDecode',
            'data' => gzcompress($warna), 'alfa' => $adaAlfa ? gzcompress($alfa) : null];
    }

    public function keluaran(string $judul = ''): string
    {
        if ($this->isi !== '') {
            $this->halaman[] = $this->isi;
            $this->isi = '';
        }
        $obj = [];
        $tambah = static function (string $isi) use (&$obj): int {
            $obj[] = $isi;
            return count($obj);
        };
        $tambah('');   // 1: katalog
        $tambah('');   // 2: daftar halaman
        $font = [];
        foreach (array_keys(PDF_LEBAR) as $i => $nama) {
            if (isset($this->fontDipakai[$nama])) {
                $font[$i + 1] = $tambah("<< /Type /Font /Subtype /Type1 /BaseFont /$nama /Encoding /WinAnsiEncoding >>");
            }
        }
        $gambar = [];
        foreach ($this->gambar as $g) {
            $masker = '';
            if ($g['alfa'] !== null) {
                $m = $tambah("<< /Type /XObject /Subtype /Image /Width {$g['l']} /Height {$g['t']} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length "
                    . strlen($g['alfa']) . " >>\nstream\n{$g['alfa']}\nendstream");
                $masker = " /SMask $m 0 R";
            }
            $balik = $g['ruang'] === 'DeviceCMYK' ? ' /Decode [1 0 1 0 1 0 1 0]' : '';
            $gambar[$g['no']] = $tambah("<< /Type /XObject /Subtype /Image /Width {$g['l']} /Height {$g['t']} /ColorSpace /{$g['ruang']} /BitsPerComponent 8 /Filter /{$g['saring']}$balik$masker /Length "
                . strlen($g['data']) . " >>\nstream\n{$g['data']}\nendstream");
        }
        $sumber = '<< /Font <<';
        foreach ($font as $no => $id) {
            $sumber .= " /F$no $id 0 R";
        }
        $sumber .= ' >> /XObject <<';
        foreach ($gambar as $no => $id) {
            $sumber .= " /I$no $id 0 R";
        }
        $sumber .= ' >> >>';
        $anak = [];
        foreach ($this->halaman as $h) {
            $c = gzcompress($h);
            $isiId = $tambah('<< /Filter /FlateDecode /Length ' . strlen($c) . " >>\nstream\n$c\nendstream");
            $anak[] = $tambah('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::L . ' ' . self::T . "] /Resources $sumber /Contents $isiId 0 R >>") . ' 0 R';
        }
        $obj[0] = '<< /Type /Catalog /Pages 2 0 R >>';
        $obj[1] = '<< /Type /Pages /Count ' . count($anak) . ' /Kids [' . implode(' ', $anak) . '] >>';
        $info = $tambah('<< /Title <FEFF' . bin2hex((string) mb_convert_encoding($judul, 'UTF-16BE', 'UTF-8')) . '> /Producer (SIM PMB UIS) >>');
        $o = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $posisi = [];
        foreach ($obj as $i => $isi) {
            $posisi[] = strlen($o);
            $o .= ($i + 1) . " 0 obj\n$isi\nendobj\n";
        }
        $xref = strlen($o);
        $o .= "xref\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($posisi as $p) {
            $o .= sprintf("%010d 00000 n \n", $p);
        }
        return $o . "trailer\n<< /Size " . (count($obj) + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF";
    }

    public static function kirim(string $isi, string $namaBerkas, bool $unduh = true): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($unduh ? 'attachment' : 'inline') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $namaBerkas) . '"');
        header('Content-Length: ' . strlen($isi));
        header('Cache-Control: private, no-store');
        echo $isi;
        exit;
    }
}

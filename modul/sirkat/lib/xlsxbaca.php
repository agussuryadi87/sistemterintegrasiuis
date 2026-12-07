<?php

final class XlsxBaca
{
    private array $berkas = [];
    private array $teksBersama = [];

    public function __construct(string $jalur)
    {
        $data = @file_get_contents($jalur);
        if ($data === false || strlen($data) < 22) {
            throw new RuntimeException('Berkas tidak dapat dibaca.');
        }
        $this->bacaZip($data);
        if (!isset($this->berkas['xl/workbook.xml'])) {
            throw new RuntimeException('Berkas ini bukan buku kerja Excel (.xlsx).');
        }
        $this->bacaTeksBersama();
    }

    private function bacaZip(string $data): void
    {
        $cari = substr($data, -min(strlen($data), 65557));
        $pos  = strrpos($cari, "PK\x05\x06");
        if ($pos === false) {
            throw new RuntimeException('Berkas bukan arsip .xlsx yang sah.');
        }
        $eocd   = unpack('vdisk/vdiskcd/ventri/vtotal/Vukuran/Voffset', substr($cari, $pos + 4, 16));
        $offset = $eocd['offset'];
        $jumlah = $eocd['total'];
        if ($jumlah > 300) {
            throw new RuntimeException('Arsip .xlsx memuat terlalu banyak berkas.');
        }
        $total = 0;

        for ($i = 0; $i < $jumlah; $i++) {
            if (substr($data, $offset, 4) !== "PK\x01\x02") {
                throw new RuntimeException('Direktori arsip rusak.');
            }
            $h = unpack('vdibuat/vperlu/vbendera/vmetode/vjam/vtgl/Vcrc/Vpadat/Vasli/vnama/vextra/vkomentar/vdisk/vintern/Vekstern/Vlokal',
                        substr($data, $offset + 4, 42));
            $nama = substr($data, $offset + 46, $h['nama']);
            $offset += 46 + $h['nama'] + $h['extra'] + $h['komentar'];

            $lokal = unpack('vnama/vextra', substr($data, $h['lokal'] + 26, 4));
            $mulai = $h['lokal'] + 30 + $lokal['nama'] + $lokal['extra'];
            $isi   = substr($data, $mulai, $h['padat']);

            if ($h['metode'] === 8) {
                $isi = @gzinflate($isi, 40 * 1024 * 1024);
                if ($isi === false) {
                    throw new RuntimeException('Isi berkas Excel tidak dapat dibuka atau terlalu besar (' . $nama . ').');
                }
                $total += strlen($isi);
                if ($total > 120 * 1024 * 1024) {
                    throw new RuntimeException('Isi arsip .xlsx melebihi batas yang diizinkan.');
                }
            } elseif ($h['metode'] !== 0) {
                continue;
            }
            $this->berkas[str_replace('\\', '/', $nama)] = $isi;
        }
    }

    private function xml(string $nama): ?SimpleXMLElement
    {
        if (!isset($this->berkas[$nama])) {
            return null;
        }
        $lama = libxml_use_internal_errors(true);
        $x = simplexml_load_string($this->berkas[$nama], 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);
        return $x === false ? null : $x;
    }

    private function bacaTeksBersama(): void
    {
        $x = $this->xml('xl/sharedStrings.xml');
        if (!$x) {
            return;
        }
        foreach ($x->si as $si) {
            $this->teksBersama[] = self::teksDari($si);
        }
    }

    private static function teksDari(SimpleXMLElement $el): string
    {
        if (isset($el->t)) {
            return (string) $el->t;
        }
        $s = '';
        foreach ($el->r as $r) {
            $s .= (string) $r->t;
        }
        return $s;
    }

    public function daftarLembar(): array
    {
        $wb   = $this->xml('xl/workbook.xml');
        $rels = $this->xml('xl/_rels/workbook.xml.rels');
        $target = [];
        if ($rels) {
            foreach ($rels->Relationship as $r) {
                $t = (string) $r['Target'];
                $t = ltrim(str_starts_with($t, '/') ? substr($t, 1) : 'xl/' . $t, '/');
                $target[(string) $r['Id']] = $t;
            }
        }
        $hasil = [];
        foreach ($wb->sheets->sheet as $sh) {
            $rid = (string) $sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (isset($target[$rid])) {
                $hasil[] = ['nama' => (string) $sh['name'], 'berkas' => $target[$rid]];
            }
        }
        return $hasil;
    }

    public function bacaLembar(string $berkas): array
    {
        $x = $this->xml($berkas);
        if (!$x || !isset($x->sheetData)) {
            return [];
        }
        $hasil = [];
        foreach ($x->sheetData->row as $row) {
            $b = (int) $row['r'];
            $kolomBerikut = 1;
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $k = $ref !== '' ? self::nomorKolom($ref) : $kolomBerikut;
                $kolomBerikut = $k + 1;
                $t = (string) $c['t'];

                if ($t === 'inlineStr') {
                    $v = isset($c->is) ? self::teksDari($c->is) : '';
                } elseif (!isset($c->v)) {
                    continue;
                } elseif ($t === 's') {
                    $v = $this->teksBersama[(int) $c->v] ?? '';
                } elseif ($t === 'str' || $t === 'e') {
                    $v = (string) $c->v;
                } elseif ($t === 'b') {
                    $v = ((string) $c->v) === '1' ? 'TRUE' : 'FALSE';
                } else {
                    $mentah = (string) $c->v;
                    $v = is_numeric($mentah) ? (float) $mentah : $mentah;
                }
                if ($v === '' ) {
                    continue;
                }
                $hasil[$b][$k] = $v;
            }
        }
        ksort($hasil);
        return $hasil;
    }

    public static function nomorKolom(string $ref): int
    {
        $n = 0;
        $huruf = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        for ($i = 0, $p = strlen($huruf); $i < $p; $i++) {
            $n = $n * 26 + (ord($huruf[$i]) - 64);
        }
        return $n;
    }

    public static function tanggalSeri(float $seri): ?string
    {
        if ($seri < 1 || $seri > 2958465) {
            return null;
        }
        $t = (new DateTime('1899-12-30'))->modify('+' . (int) floor($seri) . ' days');
        return $t->format('Y-m-d');
    }
}

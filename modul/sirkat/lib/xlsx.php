<?php

require_once __DIR__ . '/zipwriter.php';

final class XlsxSheet
{
    public string $nama;
    public array $sel = [];
    public array $lebar = [];
    public array $gabung = [];
    public ?int $bekuBaris = null;
    public bool $lanskap = true;
    public int  $skalaMuat = 1;
    public ?array $ulangBaris = null;
    public array $tinggi = [];
    public int $maksBaris = 0;
    public int $maksKolom = 0;

    public function tinggiBaris(int $baris, float $tinggi): void
    {
        $this->tinggi[$baris] = $tinggi;
        $this->maksBaris = max($this->maksBaris, $baris);
    }

    public function __construct(string $nama)
    {
        $this->nama = mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], '-', $nama), 0, 31);
    }

    public function rumus(int $baris, int $kolom, string $rumus, $nilai, int $gaya = 0): void
    {
        $this->sel[$baris][$kolom] = ['v' => $nilai, 's' => $gaya, 't' => 'f', 'f' => ltrim($rumus, '=')];
        $this->maksBaris = max($this->maksBaris, $baris);
        $this->maksKolom = max($this->maksKolom, $kolom);
    }

    public function set(int $baris, int $kolom, $nilai, int $gaya = 0, string $t = 'auto'): void
    {
        if ($t === 'auto') {
            $t = (is_int($nilai) || is_float($nilai)) ? 'n' : 's';
        }
        $this->sel[$baris][$kolom] = ['v' => $nilai, 's' => $gaya, 't' => $t];
        $this->maksBaris = max($this->maksBaris, $baris);
        $this->maksKolom = max($this->maksKolom, $kolom);
    }

    public function baris(int $baris, array $nilai, int $gayaBawaan = 0, int $mulaiKolom = 1): void
    {
        $k = $mulaiKolom;
        foreach ($nilai as $n) {
            if (is_array($n)) {
                $this->set($baris, $k, $n[0], $n[1] ?? $gayaBawaan, $n[2] ?? 'auto');
            } else {
                $this->set($baris, $k, $n, $gayaBawaan);
            }
            $k++;
        }
    }

    public function gabungkan(int $b1, int $k1, int $b2, int $k2): void
    {
        $this->gabung[] = Xlsx::sel($b1, $k1) . ':' . Xlsx::sel($b2, $k2);
    }

    public function lebarKolom(array $peta): void
    {
        foreach ($peta as $k => $w) {
            $this->lebar[(int) $k] = (float) $w;
        }
    }
}

final class Xlsx
{
    public const NORMAL        = 0;
    public const JUDUL         = 1;
    public const SUBJUDUL      = 2;
    public const KEPALA_GRUP   = 3;
    public const KEPALA_KOLOM  = 4;
    public const TEKS          = 5;
    public const TEKS_TENGAH   = 6;
    public const ANGKA         = 7;
    public const UANG          = 8;
    public const TOTAL_LABEL   = 9;
    public const TOTAL_UANG    = 10;
    public const LABEL         = 11;
    public const NILAI         = 12;
    public const PERSEN        = 13;
    public const TANGGAL       = 14;
    public const SOROT         = 15;
    public const TEKS_TEBAL    = 16;
    public const SEKSI         = 17;
    public const TEKS_KECIL    = 18;
    public const TOTAL_TEKS    = 19;
    public const UANG_SOROT    = 20;
    public const BARIS_PROGRAM  = 21;
    public const BARIS_KEGIATAN = 22;
    public const UANG_PROGRAM   = 23;
    public const UANG_KEGIATAN  = 24;
    public const TEKS_OTOMATIS  = 25;
    public const ANGKA_OTOMATIS = 26;
    public const UANG_OTOMATIS  = 27;
    public const TOTAL_ANGKA    = 28;
    public const TOTAL_SERAPAN  = 29;
    public const PERSEN_OTOMATIS = 30;
    public const TEKS_TENGAH_ATAS = 31;
    public const ANGKA_ATAS       = 32;

    private array $lembar = [];

    public function tambahLembar(string $nama): XlsxSheet
    {
        $s = new XlsxSheet($nama);
        $this->lembar[] = $s;
        return $s;
    }

    public static function kolom(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $sisa = ($n - 1) % 26;
            $s = chr(65 + $sisa) . $s;
            $n = intdiv($n - 1, 26);
        }
        return $s;
    }

    public static function sel(int $baris, int $kolom): string
    {
        return self::kolom($kolom) . $baris;
    }

    private static function x(string $s): string
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public function keluarkan(): string
    {
        $zip = new ZipWriter();
        $n   = count($this->lembar);

        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $n; $i++) {
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml"'
                 . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $ct .= '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
             . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
             . '</Types>';
        $zip->tambah('[Content_Types].xml', $ct);

        $zip->tambah('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
          . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
          . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
          . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
          . '</Relationships>');

        $waktu = gmdate('Y-m-d\TH:i:s\Z');
        $zip->tambah('docProps/core.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
          . ' xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"'
          . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
          . '<dc:creator>' . self::x(APP_NAME) . '</dc:creator>'
          . '<cp:lastModifiedBy>' . self::x(APP_NAME) . '</cp:lastModifiedBy>'
          . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $waktu . '</dcterms:created>'
          . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $waktu . '</dcterms:modified>'
          . '</cp:coreProperties>');

        $zip->tambah('docProps/app.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"'
          . ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
          . '<Application>' . self::x(APP_NAME) . '</Application>'
          . '<Company>' . self::x(APP_INST) . '</Company>'
          . '</Properties>');

        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
              . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $definedNames = '';

        foreach ($this->lembar as $i => $s) {
            $idx = $i + 1;
            $wb   .= '<sheet name="' . self::x($s->nama) . '" sheetId="' . $idx . '" r:id="rId' . $idx . '"/>';
            $rels .= '<Relationship Id="rId' . $idx . '"'
                   . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
                   . ' Target="worksheets/sheet' . $idx . '.xml"/>';

            if ($s->ulangBaris) {
                $definedNames .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . $i . '">'
                               . '\'' . str_replace("'", "''", $s->nama) . '\'!$'
                               . $s->ulangBaris[0] . ':$' . $s->ulangBaris[1]
                               . '</definedName>';
            }
        }
        $wb .= '</sheets>'
             . ($definedNames !== '' ? '<definedNames>' . $definedNames . '</definedNames>' : '')
             . '<calcPr calcId="191029" fullCalcOnLoad="1"/>'
             . '</workbook>';

        $rels .= '<Relationship Id="rId' . ($n + 1) . '"'
               . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"'
               . ' Target="styles.xml"/></Relationships>';

        $zip->tambah('xl/workbook.xml', $wb);
        $zip->tambah('xl/_rels/workbook.xml.rels', $rels);
        $zip->tambah('xl/styles.xml', $this->styles());

        foreach ($this->lembar as $i => $s) {
            $zip->tambah('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->lembarXml($s));
        }

        return $zip->keluarkan();
    }

    public function unduh(string $namaBerkas): void
    {
        $isi = $this->keluarkan();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $namaBerkas . '"');
        header('Content-Length: ' . strlen($isi));
        header('Cache-Control: max-age=0, must-revalidate');
        header('Pragma: public');
        echo $isi;
        exit;
    }

    private function styles(): string
    {
        $hijauTua  = 'FF1C5649';
        $hijau     = 'FF2A6B5C';
        $hijauMuda = 'FFD6E5DE';
        $tinta     = 'FF0F332B';
        $abu       = 'FFF7F8F6';
        $garis     = 'FFCCD3CE';

        $emasMuda  = 'FFFAF3E2';

        $fonts = [
            '<font><sz val="11"/><name val="Calibri"/></font>',
            '<font><b/><sz val="15"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>',
            '<font><i/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>',
            '<font><b/><sz val="9"/><color rgb="' . $tinta . '"/><name val="Calibri"/></font>',
            '<font><sz val="9"/><name val="Calibri"/></font>',
            '<font><b/><sz val="9"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="' . $tinta . '"/><name val="Calibri"/></font>',
            '<font><sz val="8"/><color rgb="FF656E69"/><name val="Calibri"/></font>',
        ];

        $fills = [
            '<fill><patternFill patternType="none"/></fill>',
            '<fill><patternFill patternType="gray125"/></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="' . $hijauTua . '"/><bgColor indexed="64"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="' . $hijau . '"/><bgColor indexed="64"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="' . $hijauMuda . '"/><bgColor indexed="64"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="' . $emasMuda . '"/><bgColor indexed="64"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="' . $abu . '"/><bgColor indexed="64"/></patternFill></fill>',
        ];

        $tepi = '<left style="thin"><color rgb="' . $garis . '"/></left>'
              . '<right style="thin"><color rgb="' . $garis . '"/></right>'
              . '<top style="thin"><color rgb="' . $garis . '"/></top>'
              . '<bottom style="thin"><color rgb="' . $garis . '"/></bottom>';

        $borders = [
            '<border><left/><right/><top/><bottom/><diagonal/></border>',
            '<border>' . $tepi . '<diagonal/></border>',
        ];

        $numFmts = [
            '<numFmt numFmtId="164" formatCode="&quot;Rp&quot;\ #,##0"/>',
            '<numFmt numFmtId="165" formatCode="0.0%"/>',
            '<numFmt numFmtId="166" formatCode="General"/>',
            '<numFmt numFmtId="167" formatCode="dd/mm/yyyy"/>',
            '<numFmt numFmtId="168" formatCode="&quot;Serapan anggaran: &quot;0.0%"/>',
        ];

        $xf = [
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>',
            '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>',
            '<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="166" fontId="5" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="164" fontId="5" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="6" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="164" fontId="6" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="7" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="5" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="165" fontId="5" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="167" fontId="5" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="6" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>',
            '<xf numFmtId="0" fontId="7" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="8" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>',
            '<xf numFmtId="0" fontId="6" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="164" fontId="6" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="7" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="0" fontId="6" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>',
            '<xf numFmtId="164" fontId="7" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="164" fontId="6" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="8" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>',
            '<xf numFmtId="166" fontId="6" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="164" fontId="6" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="2" fontId="6" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>',
            '<xf numFmtId="168" fontId="6" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>',
            '<xf numFmtId="165" fontId="6" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>',
            '<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top" wrapText="1"/></xf>',
            '<xf numFmtId="166" fontId="5" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="top"/></xf>',
        ];

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="' . count($numFmts) . '">' . implode('', $numFmts) . '</numFmts>'
            . '<fonts count="' . count($fonts) . '">' . implode('', $fonts) . '</fonts>'
            . '<fills count="' . count($fills) . '">' . implode('', $fills) . '</fills>'
            . '<borders count="' . count($borders) . '">' . implode('', $borders) . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . count($xf) . '">' . implode('', $xf) . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function lembarXml(XlsxSheet $s): string
    {
        $maksB = max(1, $s->maksBaris);
        $maksK = max(1, $s->maksKolom);

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . ($s->skalaMuat > 0 ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '')
             . '<dimension ref="A1:' . self::sel($maksB, $maksK) . '"/>';

        $xml .= '<sheetViews><sheetView workbookViewId="0" showGridLines="0"';
        $xml .= ($s === $this->lembar[0]) ? ' tabSelected="1"' : '';
        $xml .= '>';
        if ($s->bekuBaris !== null) {
            $ref = 'A' . ($s->bekuBaris + 1);
            $xml .= '<pane ySplit="' . $s->bekuBaris . '" topLeftCell="' . $ref . '"'
                  . ' activePane="bottomLeft" state="frozen"/>'
                  . '<selection pane="bottomLeft" activeCell="' . $ref . '" sqref="' . $ref . '"/>';
        }
        $xml .= '</sheetView></sheetViews>';

        $xml .= '<sheetFormatPr defaultRowHeight="15"/>';

        if ($s->lebar) {
            $xml .= '<cols>';
            foreach ($s->lebar as $k => $w) {
                $xml .= '<col min="' . $k . '" max="' . $k . '" width="' . $w . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        $nomorBaris = array_unique(array_merge(array_keys($s->sel), array_keys($s->tinggi)));
        sort($nomorBaris);
        foreach ($nomorBaris as $b) {
            $kolom = $s->sel[$b] ?? [];
            ksort($kolom);
            $ht = isset($s->tinggi[$b])
                ? ' ht="' . $s->tinggi[$b] . '" customHeight="1"'
                : '';
            $xml .= '<row r="' . $b . '"' . $ht . '>';
            foreach ($kolom as $k => $sel) {
                $ref  = self::sel($b, $k);
                $gaya = $sel['s'] > 0 ? ' s="' . $sel['s'] . '"' : '';

                if ($sel['t'] === 'f') {
                    if (is_int($sel['v']) || is_float($sel['v'])) {
                        $xml .= '<c r="' . $ref . '"' . $gaya . '><f>' . self::x($sel['f']) . '</f><v>'
                              . rtrim(rtrim(number_format((float) $sel['v'], 6, '.', ''), '0'), '.') . '</v></c>';
                    } else {
                        $xml .= '<c r="' . $ref . '"' . $gaya . ' t="str"><f>' . self::x($sel['f']) . '</f><v>'
                              . self::x((string) $sel['v']) . '</v></c>';
                    }
                    continue;
                }
                if ($sel['v'] === null || $sel['v'] === '') {
                    $xml .= '<c r="' . $ref . '"' . $gaya . '/>';
                    continue;
                }
                if ($sel['t'] === 'n') {
                    $xml .= '<c r="' . $ref . '"' . $gaya . '><v>'
                          . rtrim(rtrim(number_format((float) $sel['v'], 6, '.', ''), '0'), '.')
                          . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '"' . $gaya . ' t="inlineStr"><is><t xml:space="preserve">'
                          . self::x((string) $sel['v']) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        if ($s->gabung) {
            $xml .= '<mergeCells count="' . count($s->gabung) . '">';
            foreach ($s->gabung as $g) {
                $xml .= '<mergeCell ref="' . $g . '"/>';
            }
            $xml .= '</mergeCells>';
        }

        $xml .= '<printOptions horizontalCentered="1"/>'
              . '<pageMargins left="0.3" right="0.3" top="0.45" bottom="0.45" header="0.2" footer="0.2"/>'
              . '<pageSetup paperSize="9" orientation="' . ($s->lanskap ? 'landscape' : 'portrait') . '"'
              . ($s->skalaMuat > 0 ? ' fitToWidth="' . $s->skalaMuat . '" fitToHeight="0"' : '')
              . '/>';

        return $xml . '</worksheet>';
    }
}

<?php

require_once __DIR__ . '/xlsx.php';
require_once __DIR__ . '/xlsxbaca.php';

const XL_KOLOM_PROGRAM = [
    1  => ['no',                 'No',                                 5,  true],
    2  => ['kode_renop',         'Kode Renop',                         16, false],
    3  => ['indikator',          'Indikator Renop',                    40, true],
    4  => ['target_renop',       'Target Renop',                       22, true],
    5  => ['pic',                'PIC / Unit Pengampu',                22, true],
    6  => ['prioritas',          'Skala Prioritas',                    12, true],
    7  => ['program',            'Program yang Diusulkan',             42, false],
    8  => ['baseline',           'Baseline',                           28, false],
    9  => ['justifikasi',        'Deskripsi Kegiatan',                 40, false],
    10 => ['mekanisme',          'Tahapan Kegiatan',                   36, false],
    11 => ['analisis_risiko',    'Analisis Risiko',                    32, false],
    12 => ['status_program',     'Status',                             14, false],
    13 => ['indikator_keluaran', 'Indikator Keluaran Program',         34, false],
    14 => ['kpi',                'Key Performance Indicator (KPI)',    30, false],
    15 => ['satuan',             'Satuan',                             12, false],
    16 => ['tw1',                "TW1\nSep–Nov",                       9,  false],
    17 => ['tw2',                "TW2\nDes–Feb",                       9,  false],
    18 => ['tw3',                "TW3\nMar–Mei",                       9,  false],
    19 => ['tw4',                "TW4\nJun–Agu",                       9,  false],
    20 => ['target_tahunan',     "Target\nTahunan",                    11, true],
    21 => ['lama_jam',           "Lama Pekerjaan\n(satuan jam)",       13, false],
    22 => ['tanggal',            'Tanggal Pelaksanaan',                22, false],
    23 => ['kode_program',       'Kode Program',                       18, false],
];

const XL_GRUP_PROGRAM = [
    [2, 6,   'A. IDENTITAS INDIKATOR RENOP'],
    [7, 12,  'B. PROGRAM KERJA YANG DIUSULKAN'],
    [13, 21, 'C. TARGET TERUKUR'],
    [22, 22, 'D. JADWAL PELAKSANAAN'],
    [23, 23, 'PENAUT KE RINCIAN ANGGARAN'],
];

const XL_KOLOM_RAB = [
    1 => ['no',           'No',                6,  false],
    2 => ['kelompok',     'Kelompok Biaya',    26, false],
    3 => ['uraian',       'Uraian Item Biaya', 52, false],
    4 => ['volume',       'Volume',            9,  false],
    5 => ['satuan',       'Satuan',            10, false],
    6 => ['harga_satuan', 'Harga Satuan',      15, false],
    7 => ['frekuensi',    'Frekuensi',         10, false],
    8 => ['jumlah',       'Jumlah',            17, true],
    9 => ['tw_penarikan', 'TW Tarik',          10, false],
];

const XL_TANDA_KEGIATAN  = 'KEGIATAN';
const XL_TANPA_KEGIATAN  = '(Belum dimasukkan ke kegiatan)';

const XL_LEMBAR_PROGRAM     = 'Program Kerja';
const XL_LEMBAR_RAB         = 'Rincian Anggaran';
const XL_BARIS_AWAL_PROGRAM = 7;

function xl_norm($s): string
{
    $s = mb_strtolower(trim((string) $s));
    return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
}

function xl_tulis_program(XlsxSheet $s, array $dok, string $sebutanPeriode, array $program, array $rekap, array $letakRab): void
{
    $lebar = [];
    foreach (XL_KOLOM_PROGRAM as $k => $def) { $lebar[$k] = $def[2]; }
    $s->lebarKolom($lebar);
    $akhir = max(array_keys(XL_KOLOM_PROGRAM));
    $selTotalRab = "'" . XL_LEMBAR_RAB . "'!" . Xlsx::sel($letakRab['total'], 8);

    $s->set(1, 1, 'PROGRAM KERJA · RKAT ' . mb_strtoupper($sebutanPeriode), Xlsx::JUDUL);
    for ($k = 2; $k <= $akhir; $k++) { $s->set(1, $k, '', Xlsx::JUDUL); }
    $s->gabungkan(1, 1, 1, $akhir);
    $s->tinggiBaris(1, 26);

    $s->set(2, 1, 'Unit Perencana', Xlsx::LABEL);
    $s->set(2, 3, $dok['unit_nama'], Xlsx::NILAI);
    $s->gabungkan(2, 3, 2, 6);
    $s->set(2, 7, 'Periode', Xlsx::LABEL);
    $s->set(2, 8, $sebutanPeriode, Xlsx::NILAI);
    $s->set(2, 9, 'Total usulan anggaran unit', Xlsx::LABEL);
    $s->rumus(2, 10, $selTotalRab, (float) $rekap['total'], Xlsx::UANG);

    $s->set(3, 1, 'Kolom berlatar abu terisi otomatis (rumus atau basis data Renop) dan diabaikan saat diimpor. '
        . 'Baris program BARU: isi Kode Renop dan beri Kode Program bebas yang unik (mis. BARU-1), '
        . 'lalu pakai kode yang sama pada lembar Rincian Anggaran. Lihat lembar "Petunjuk".', Xlsx::TEKS_KECIL);
    $s->gabungkan(3, 1, 3, 14);
    $s->tinggiBaris(3, 26);

    $s->set(5, 1, '', Xlsx::KEPALA_GRUP);
    foreach (XL_GRUP_PROGRAM as [$k1, $k2, $judul]) {
        $s->set(5, $k1, $judul, Xlsx::KEPALA_GRUP);
        for ($k = $k1 + 1; $k <= $k2; $k++) { $s->set(5, $k, '', Xlsx::KEPALA_GRUP); }
        if ($k2 > $k1) { $s->gabungkan(5, $k1, 5, $k2); }
    }
    $s->tinggiBaris(5, 20);
    foreach (XL_KOLOM_PROGRAM as $k => $def) {
        $s->set(6, $k, $def[1] . ($def[3] && $def[0] !== 'no' ? "\n(otomatis)" : ''), Xlsx::KEPALA_KOLOM);
    }
    $s->tinggiBaris(6, 44);
    $s->bekuBaris  = 6;
    $s->ulangBaris = [5, 6];
    $s->skalaMuat  = 1;

    $b = XL_BARIS_AWAL_PROGRAM;
    foreach ($program as $p) {
        $nr = is_non_renop((string) $p['kode_renop']);
        foreach (XL_KOLOM_PROGRAM as $k => [$kunci, , , $oto]) {
            switch ($kunci) {
                case 'no':
                    $s->set($b, $k, (int) $p['urut'], Xlsx::TEKS_TENGAH);
                    break;
                case 'indikator':
                    $s->set($b, $k, $nr ? 'Usulan di luar Renop, rumusan ditulis sendiri oleh unit'
                                        : (string) $p['indikator'], Xlsx::TEKS_OTOMATIS);
                    break;
                case 'target_renop':
                    $s->set($b, $k, $nr ? 'ditetapkan unit' : (string) $p['target_renop'], Xlsx::TEKS_OTOMATIS);
                    break;
                case 'pic':
                    $s->set($b, $k, $nr ? '(semua unit)' : (string) $p['pic'], Xlsx::TEKS_OTOMATIS);
                    break;
                case 'prioritas':
                    $s->set($b, $k, (string) $p['prioritas'], Xlsx::TEKS_OTOMATIS);
                    break;
                case 'tw1': case 'tw2': case 'tw3': case 'tw4': case 'lama_jam':
                    $s->set($b, $k, $p[$kunci] === null ? '' : (float) $p[$kunci], Xlsx::ANGKA, 'n');
                    break;
                case 'target_tahunan':
                    $rentang = Xlsx::sel($b, 16) . ':' . Xlsx::sel($b, 19);
                    $kum = stripos((string) ($p['cara_akumulasi'] ?? ''), 'kumulatif') === 0;
                    $s->rumus($b, $k, 'IF(COUNT(' . $rentang . ')=0,"",' . ($kum ? 'MAX(' : 'SUM(') . $rentang . '))',
                              $p['target_tahunan'] === null ? '' : (float) $p['target_tahunan'], Xlsx::ANGKA_OTOMATIS);
                    break;
                case 'tanggal':
                    $s->set($b, $k, implode("\n", array_map(
                        static fn(array $t): string => tanggal_id($t['tanggal']) . ($t['perkiraan'] ? ' (perkiraan)' : ''),
                        $p['tanggal'] ?? []
                    )), Xlsx::TEKS);
                    break;
                case 'kode_renop':
                case 'kode_program':
                    $s->set($b, $k, (string) $p[$kunci], Xlsx::TEKS_TEBAL);
                    break;
                case 'status_program':
                case 'satuan':
                    $s->set($b, $k, (string) $p[$kunci], Xlsx::TEKS_TENGAH);
                    break;
                default:
                    $s->set($b, $k, (string) ($p[$kunci] ?? ''), $oto ? Xlsx::TEKS_OTOMATIS : Xlsx::TEKS);
            }
        }
        $b++;
    }

    $s->set($b, 1, '', Xlsx::TOTAL_TEKS);
    $s->set($b, 2, 'TOTAL USULAN ANGGARAN UNIT', Xlsx::TOTAL_TEKS);
    for ($k = 3; $k <= 6; $k++) { $s->set($b, $k, '', Xlsx::TOTAL_TEKS); }
    $s->gabungkan($b, 2, $b, 6);
    $s->rumus($b, 7, $selTotalRab, (float) $rekap['total'], Xlsx::TOTAL_UANG);
    for ($k = 8; $k <= $akhir; $k++) { $s->set($b, $k, '', Xlsx::TOTAL_LABEL); }
}

function xl_tulis_rab(XlsxSheet $r, array $dok, string $sebutanPeriode, array $program, array $rab, array $rekap): array
{
    $lebar = [];
    foreach (XL_KOLOM_RAB as $k => $def) { $lebar[$k] = $def[2]; }
    $r->lebarKolom($lebar);

    $r->set(1, 1, 'RINCIAN ANGGARAN BIAYA · RKAT ' . mb_strtoupper($sebutanPeriode), Xlsx::JUDUL);
    for ($k = 2; $k <= 9; $k++) { $r->set(1, $k, '', Xlsx::JUDUL); }
    $r->gabungkan(1, 1, 1, 9);
    $r->tinggiBaris(1, 26);

    $r->set(2, 1, 'Unit Perencana', Xlsx::LABEL);
    $r->set(2, 3, $dok['unit_nama'], Xlsx::NILAI);
    $r->set(3, 1, 'Baris hijau = Program (kolom Kelompok Biaya berisi Kode Program). Baris abu bertanda '
        . XL_TANDA_KEGIATAN . ' = Kegiatan. Baris di bawahnya = uraian item. Jumlah, subtotal, total, dan rekap berupa rumus.',
        Xlsx::TEKS_KECIL);
    $r->gabungkan(3, 1, 3, 9);
    $r->tinggiBaris(3, 26);

    foreach (XL_KOLOM_RAB as $k => $def) {
        $r->set(5, $k, $def[1], Xlsx::KEPALA_KOLOM);
    }
    $r->tinggiBaris(5, 30);
    $r->bekuBaris  = 5;
    $r->ulangBaris = [5, 5];
    $r->skalaMuat  = 1;

    $petaProgram = [];
    foreach ($program as $p) { $petaProgram[(int) $p['id']] = $p; }

    $kepalaProgram = function (int $b, ?array $p) use ($r): void {
        $r->set($b, 1, (string) ($p['prioritas'] ?? ''), Xlsx::BARIS_PROGRAM);
        $r->set($b, 2, (string) ($p['kode_program'] ?? ''), Xlsx::BARIS_PROGRAM);
        $r->set($b, 3, nama_program((string) ($p['program'] ?? '(tanpa nama)')), Xlsx::BARIS_PROGRAM);
        for ($k = 4; $k <= 7; $k++) { $r->set($b, $k, '', Xlsx::BARIS_PROGRAM); }
        $r->gabungkan($b, 3, $b, 7);
        $r->set($b, 9, '', Xlsx::BARIS_PROGRAM);
    };

    $b = 6;
    $awalData = $b;
    $barisProgramSemua = [];
    foreach (rab_per_program($rab) as $pid => $susun) {
        $barisProgram = $b++;
        $nilaiProgram = 0.0;
        $kepalaProgram($barisProgram, $petaProgram[$pid] ?? null);

        foreach ($susun['grup'] as $grup) {
            $barisKegiatan = null;
            if ($susun['pakai_kegiatan']) {
                $barisKegiatan = $b++;
                $r->set($barisKegiatan, 1, $grup['huruf'], Xlsx::BARIS_KEGIATAN);
                $r->set($barisKegiatan, 2, XL_TANDA_KEGIATAN, Xlsx::BARIS_KEGIATAN);
                $r->set($barisKegiatan, 3, $grup['nama'] !== '' ? $grup['nama'] : XL_TANPA_KEGIATAN, Xlsx::BARIS_KEGIATAN);
                for ($k = 4; $k <= 7; $k++) { $r->set($barisKegiatan, $k, '', Xlsx::BARIS_KEGIATAN); }
                $r->gabungkan($barisKegiatan, 3, $barisKegiatan, 7);
                $r->set($barisKegiatan, 9, '', Xlsx::BARIS_KEGIATAN);
            }
            $awalItem = $b;
            $nilaiKegiatan = 0.0;
            $n = 0;
            foreach ($grup['item'] as $it) {
                $n++;
                $D = Xlsx::sel($b, 4); $F = Xlsx::sel($b, 6); $G = Xlsx::sel($b, 7);
                $r->set($b, 1, $n, Xlsx::TEKS_TENGAH);
                $r->set($b, 2, (string) $it['kelompok'], Xlsx::TEKS);
                $r->set($b, 3, (string) $it['uraian'], Xlsx::TEKS);
                $r->set($b, 4, (float) $it['volume'], Xlsx::ANGKA, 'n');
                $r->set($b, 5, (string) $it['satuan'], Xlsx::TEKS_TENGAH);
                $r->set($b, 6, (float) $it['harga_satuan'], $it['at_cost'] ? Xlsx::UANG_SOROT : Xlsx::UANG, 'n');
                $r->set($b, 7, (float) $it['frekuensi'], Xlsx::ANGKA, 'n');
                $r->rumus($b, 8, 'IF(' . $D . '="",1,' . $D . ')*' . $F . '*IF(' . $G . '="",1,' . $G . ')',
                          (float) $it['jumlah'], Xlsx::UANG_OTOMATIS);
                $r->set($b, 9, (string) $it['tw_penarikan'], Xlsx::TEKS_TENGAH);
                $nilaiKegiatan += (float) $it['jumlah'];
                $b++;
            }
            if ($barisKegiatan !== null) {
                $r->rumus($barisKegiatan, 8,
                          $b > $awalItem ? 'SUM(' . Xlsx::sel($awalItem, 8) . ':' . Xlsx::sel($b - 1, 8) . ')' : '0',
                          $nilaiKegiatan, Xlsx::UANG_KEGIATAN);
            }
            $nilaiProgram += $nilaiKegiatan;
        }

        $s1 = $barisProgram + 1; $s2 = $b - 1;
        $r->rumus($barisProgram, 8,
                  'SUMIF(' . Xlsx::sel($s1, 2) . ':' . Xlsx::sel($s2, 2) . ',"<>' . XL_TANDA_KEGIATAN . '",'
                  . Xlsx::sel($s1, 8) . ':' . Xlsx::sel($s2, 8) . ')',
                  $nilaiProgram, Xlsx::UANG_PROGRAM);
        $barisProgramSemua[$pid] = $barisProgram;
    }

    $punyaItem = array_flip(array_map('intval', array_column($rab, 'program_id')));
    foreach ($program as $p) {
        if (isset($punyaItem[(int) $p['id']])) { continue; }
        $kepalaProgram($b, $p);
        $r->set($b, 8, 0, Xlsx::UANG_PROGRAM, 'n');
        $barisProgramSemua[(int) $p['id']] = $b;
        $b++;
    }
    $akhirData = $b - 1;

    $barisTotal = $b;
    $r->set($b, 1, 'TOTAL RINCIAN ANGGARAN UNIT', Xlsx::TOTAL_LABEL);
    for ($k = 2; $k <= 7; $k++) { $r->set($b, $k, '', Xlsx::TOTAL_LABEL); }
    $r->gabungkan($b, 1, $b, 7);
    $r->rumus($b, 8, xl_rumus_jumlah(array_map(static fn($x) => Xlsx::sel($x, 8), array_values($barisProgramSemua))),
              (float) $rekap['total'], Xlsx::TOTAL_UANG);
    $r->set($b, 9, '', Xlsx::TOTAL_LABEL);
    $selTotal = Xlsx::sel($barisTotal, 8);

    $rgB = '$B$' . $awalData . ':$B$' . max($awalData, $akhirData);
    $rgH = '$H$' . $awalData . ':$H$' . max($awalData, $akhirData);
    $rgI = '$I$' . $awalData . ':$I$' . max($awalData, $akhirData);

    $b += 2;
    $r->set($b, 2, 'REKAP PENARIKAN DANA PER TRIWULAN', Xlsx::SEKSI);
    $r->set($b, 3, '', Xlsx::SEKSI);
    $r->gabungkan($b, 2, $b, 3);
    $b++;
    $selTw = [];
    foreach (TRIWULAN as $kode => $nama) {
        $r->set($b, 2, $nama, Xlsx::TEKS);
        $r->rumus($b, 3, 'SUMIF(' . $rgI . ',"' . $kode . '",' . $rgH . ')', (float) ($rekap['per_tw'][$kode] ?? 0), Xlsx::UANG);
        $selTw[] = Xlsx::sel($b, 3);
        $b++;
    }
    $r->set($b, 2, 'Belum ditetapkan triwulannya', Xlsx::TEKS);
    $r->rumus($b, 3, $selTotal . '-SUM(' . $selTw[0] . ':' . end($selTw) . ')', (float) ($rekap['per_tw']['belum'] ?? 0), Xlsx::UANG);
    $b++;
    $r->set($b, 2, 'Total', Xlsx::TOTAL_LABEL);
    $r->rumus($b, 3, 'SUM(' . $selTw[0] . ':' . Xlsx::sel($b - 1, 3) . ')', (float) $rekap['total'], Xlsx::TOTAL_UANG);

    $b += 2;
    $r->set($b, 2, 'REKAP PER KELOMPOK BIAYA', Xlsx::SEKSI);
    $r->set($b, 3, '', Xlsx::SEKSI);
    $r->gabungkan($b, 2, $b, 3);
    $b++;
    $awalKel = $b;
    foreach ($rekap['per_kelompok'] as $kel => $jml) {
        $r->set($b, 2, $kel, Xlsx::TEKS);
        $r->rumus($b, 3, 'SUMIF(' . $rgB . ',' . Xlsx::sel($b, 2) . ',' . $rgH . ')', (float) $jml, Xlsx::UANG);
        $b++;
    }
    $r->set($b, 2, 'Total', Xlsx::TOTAL_LABEL);
    $r->rumus($b, 3, $b > $awalKel ? 'SUM(' . Xlsx::sel($awalKel, 3) . ':' . Xlsx::sel($b - 1, 3) . ')' : '0',
              (float) $rekap['total'], Xlsx::TOTAL_UANG);

    return ['program' => $barisProgramSemua, 'total' => $barisTotal];
}

function xl_rumus_jumlah(array $sel): string
{
    if (!$sel) {
        return '0';
    }
    $potong = array_map(static fn(array $p) => 'SUM(' . implode(',', $p) . ')', array_chunk($sel, 200));
    return implode('+', $potong);
}

function xl_tulis_petunjuk(Xlsx $buku, int $unitId): void
{
    $s = $buku->tambahLembar('Petunjuk');
    $s->lebarKolom([1 => 4, 2 => 22, 3 => 70, 4 => 22, 5 => 14]);
    $s->set(1, 1, 'PETUNJUK MENGISI & MENGIMPOR', Xlsx::JUDUL);
    for ($k = 2; $k <= 5; $k++) { $s->set(1, $k, '', Xlsx::JUDUL); }
    $s->gabungkan(1, 1, 1, 5);

    $langkah = [
        'Isi atau sunting lembar "Program Kerja" dan "Rincian Anggaran". Jangan mengubah baris judul kolom.',
        'Kolom berlatar abu (Indikator, Target, PIC, Prioritas, Target Tahunan, Jumlah) terisi otomatis dan diabaikan saat diimpor.',
        'Program lama dikenali dari Kode Program-nya. Program BARU: isi Kode Renop (lihat daftar di bawah) dan beri Kode Program bebas yang unik, mis. BARU-1, BARU-2.',
        'Pada lembar Rincian Anggaran: baris program = Kode Program di kolom Kelompok Biaya; baris kegiatan = tulisan KEGIATAN di kolom Kelompok Biaya dan nama kegiatan di kolom Uraian; selebihnya baris item.',
        'Item biaya sebuah program pada berkas MENGGANTIKAN item program itu di sistem. Program yang tidak dicantumkan di lembar Rincian Anggaran tidak diubah item-nya.',
        'Tanggal Pelaksanaan boleh lebih dari satu, satu tanggal per baris di dalam sel (Alt+Enter), mis. 15 Januari 2027 atau 2027-01-15.',
        'Unggah lewat menu Program Kerja → Impor Excel. Sistem menampilkan pratinjau lebih dahulu; data baru tersimpan setelah Anda menekan Terapkan.',
    ];
    $b = 3;
    foreach ($langkah as $i => $t) {
        $s->set($b, 1, $i + 1, Xlsx::TEKS_TENGAH);
        $s->set($b, 2, $t, Xlsx::TEKS);
        $s->gabungkan($b, 2, $b, 5);
        $s->tinggiBaris($b, 30);
        $b++;
    }

    $b++;
    $s->set($b, 2, 'KODE RENOP YANG SAH UNTUK UNIT INI', Xlsx::SEKSI);
    for ($k = 3; $k <= 5; $k++) { $s->set($b, $k, '', Xlsx::SEKSI); }
    $s->gabungkan($b, 2, $b, 5);
    $b++;
    $s->baris($b, ['Kode Renop', 'Indikator', 'PIC', 'Prioritas'], Xlsx::KEPALA_KOLOM, 2);
    $b++;
    foreach (indikator_unit($unitId) as $i) {
        $s->set($b, 2, $i['kode'], Xlsx::TEKS_TEBAL);
        $s->set($b, 3, (string) $i['indikator'], Xlsx::TEKS);
        $s->set($b, 4, (string) $i['pic'], Xlsx::TEKS);
        $s->set($b, 5, (string) $i['prioritas'], Xlsx::TEKS_TENGAH);
        $b++;
    }

    $b++;
    $daftar = [
        'Status'         => implode(' | ', STATUS_PROGRAM),
        'Satuan'         => implode(' | ', SATUAN_TARGET),
        'TW Tarik'       => 'TW1 | TW2 | TW3 | TW4',
        'Kelompok Biaya' => implode(' | ', array_column(rows(
            'SELECT DISTINCT kelompok FROM sirkat_ref_sbm WHERE kelompok <> "" ORDER BY kelompok'), 'kelompok')),
    ];
    $s->set($b, 2, 'PILIHAN YANG SAH', Xlsx::SEKSI);
    for ($k = 3; $k <= 5; $k++) { $s->set($b, $k, '', Xlsx::SEKSI); }
    $s->gabungkan($b, 2, $b, 5);
    $b++;
    foreach ($daftar as $judul => $isi) {
        $s->set($b, 2, $judul, Xlsx::TEKS_TEBAL);
        $s->set($b, 3, $isi, Xlsx::TEKS);
        $s->gabungkan($b, 3, $b, 5);
        $s->tinggiBaris($b, 30);
        $b++;
    }
}

function xl_angka($v): ?float
{
    if (is_float($v) || is_int($v)) {
        return (float) $v;
    }
    $s = trim(str_ireplace(['rp', ' ', "\u{00A0}"], '', (string) $v));
    if ($s === '' || $s === '-' || $s === '—') {
        return null;
    }
    if (str_contains($s, ',') && str_contains($s, '.')) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    } elseif (str_contains($s, ',')) {
        $s = str_replace(',', '.', $s);
    } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
        $s = str_replace('.', '', $s);
    }
    return is_numeric($s) ? (float) $s : null;
}

function xl_tanggal($v): array
{
    if (is_float($v) || is_int($v)) {
        $t = XlsxBaca::tanggalSeri((float) $v);
        return ['sah' => $t ? [$t] : [], 'gagal' => $t ? [] : [(string) $v]];
    }
    $bulan = ['januari' => 1, 'jan' => 1, 'februari' => 2, 'feb' => 2, 'pebruari' => 2, 'maret' => 3, 'mar' => 3,
              'april' => 4, 'apr' => 4, 'mei' => 5, 'may' => 5, 'juni' => 6, 'jun' => 6, 'juli' => 7, 'jul' => 7,
              'agustus' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8, 'september' => 9, 'sep' => 9, 'sept' => 9,
              'oktober' => 10, 'okt' => 10, 'oct' => 10, 'november' => 11, 'nov' => 11, 'nop' => 11,
              'desember' => 12, 'des' => 12, 'dec' => 12, 'january' => 1, 'february' => 2, 'march' => 3,
              'june' => 6, 'july' => 7, 'august' => 8, 'october' => 10, 'december' => 12];
    $sah = []; $gagal = [];
    foreach (preg_split('/[\r\n;]+/', (string) $v) as $bagian) {
        $t = trim(preg_replace('/\(.*?\)/', '', $bagian));
        if ($t === '') { continue; }
        $hasil = null;
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $t, $m)) {
            $hasil = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $t, $m)) {
            $hasil = [(int) $m[3], (int) $m[2], (int) $m[1]];
        } elseif (preg_match('/^(\d{1,2})\s+([a-z]+)\.?\s+(\d{4})$/i', $t, $m) && isset($bulan[strtolower($m[2])])) {
            $hasil = [(int) $m[3], $bulan[strtolower($m[2])], (int) $m[1]];
        }
        if ($hasil && checkdate($hasil[1], $hasil[2], $hasil[0])) {
            $sah[] = sprintf('%04d-%02d-%02d', $hasil[0], $hasil[1], $hasil[2]);
        } else {
            $gagal[] = $t;
        }
    }
    return ['sah' => $sah, 'gagal' => $gagal];
}

function xl_cari_kepala(array $lembar, array $wajib): ?int
{
    foreach ($lembar as $b => $sel) {
        $isi = array_map('xl_norm', $sel);
        $ada = true;
        foreach ($wajib as $w) {
            $temu = false;
            foreach ($isi as $x) {
                if (str_starts_with($x, $w)) { $temu = true; break; }
            }
            if (!$temu) { $ada = false; break; }
        }
        if ($ada) { return $b; }
    }
    return null;
}

function xl_peta_kolom(array $selKepala, array $definisi, array $alias = []): array
{
    $judul = [];
    foreach ($definisi as [$kunci, $teks]) {
        $judul[xl_norm($teks)] = $kunci;
    }
    foreach ($alias as $teks => $kunci) {
        $judul[xl_norm($teks)] = $kunci;
    }
    $peta = [];
    foreach ($selKepala as $k => $teks) {
        $n = preg_replace('/otomatis$/', '', xl_norm($teks));
        if (isset($judul[$n]) && !isset($peta[$judul[$n]])) {
            $peta[$judul[$n]] = $k;
            continue;
        }
        if (preg_match('/^tw([1-4])/', $n, $m) && !isset($peta['tw' . $m[1]]) && !str_contains($n, 'tarik')) {
            $peta['tw' . $m[1]] = $k;
        }
    }
    return $peta;
}

function xl_impor_baca(string $jalur, array $dok, array $kodeSah): array
{
    $buku = new XlsxBaca($jalur);
    $lembarProgram = $lembarRab = null;
    $unitBerkas = '';

    foreach ($buku->daftarLembar() as $info) {
        $isi = $buku->bacaLembar($info['berkas']);
        if ($lembarProgram === null && xl_cari_kepala($isi, ['koderenop', 'programyangdiusulkan']) !== null) {
            $lembarProgram = $isi;
        } elseif ($lembarRab === null && xl_cari_kepala($isi, ['kelompokbiaya', 'uraianitembiaya']) !== null) {
            $lembarRab = $isi;
        }
    }
    if ($lembarProgram === null && $lembarRab === null) {
        throw new RuntimeException('Tidak ditemukan lembar Program Kerja maupun Rincian Anggaran. '
            . 'Gunakan berkas hasil tombol Ekspor Excel sebagai format isian.');
    }

    $peringatan = [];
    $ditolak    = [];

    $lama = [];
    foreach (rows('SELECT * FROM sirkat_rkat_program WHERE rkat_id = ? ORDER BY urut, id', [(int) $dok['id']]) as $p) {
        $lama[mb_strtoupper(trim((string) $p['kode_program']))] = $p;
    }
    $tanggalLama = tanggal_program(array_column($lama, 'id'));

    $program = [];
    if ($lembarProgram !== null) {
        $bKepala = xl_cari_kepala($lembarProgram, ['koderenop', 'programyangdiusulkan']);
        foreach ($lembarProgram as $b => $sel) {
            if ($b >= $bKepala) { break; }
            $sesudahLabel = false;
            foreach ($sel as $v) {
                if ($sesudahLabel && trim((string) $v) !== '') { $unitBerkas = trim((string) $v); break 2; }
                if (in_array(xl_norm($v), ['unitperencana', 'namaunitperencana'], true)) { $sesudahLabel = true; }
            }
        }
        $peta = xl_peta_kolom($lembarProgram[$bKepala], XL_KOLOM_PROGRAM, [
            'Capaian Tahun Sebelumnya (baseline)' => 'baseline',
            'Status Program'                      => 'status_program',
            'Program Kerja'                       => 'program',
        ]);
        if (!isset($peta['kode_renop'], $peta['program'])) {
            throw new RuntimeException('Kolom "Kode Renop" atau "Program yang Diusulkan" tidak ditemukan pada lembar Program Kerja.');
        }

        $ke = 0;
        foreach ($lembarProgram as $b => $sel) {
            if ($b <= $bKepala) { continue; }
            $ambil = static fn(string $kunci) => isset($peta[$kunci]) ? ($sel[$peta[$kunci]] ?? '') : '';
            $teks  = static fn(string $kunci) => trim((string) $ambil($kunci));

            $gabung = mb_strtoupper(implode(' ', array_map('strval', $sel)));
            if (str_contains($gabung, 'TOTAL USULAN ANGGARAN')) { break; }

            $kodeRenop = mb_strtoupper($teks('kode_renop'));
            $namaProg  = $teks('program');
            if ($kodeRenop === '' && $namaProg === '') { continue; }

            $ke++;
            $kunci = mb_strtoupper($teks('kode_program'));
            $label = 'Program Kerja baris ' . $b;
            $ada   = $kunci !== '' ? ($lama[$kunci] ?? null) : null;

            if ($kunci !== '' && isset($program[$kunci])) {
                $ditolak[] = "$label: Kode Program <b>" . e($kunci) . '</b> dipakai lebih dari sekali.';
                continue;
            }
            $sahKode = in_array($kodeRenop, array_map('mb_strtoupper', $kodeSah), true)
                    || ($ada && mb_strtoupper((string) $ada['kode_renop']) === $kodeRenop);
            if (!$sahKode) {
                $ditolak[] = "$label: Kode Renop <b>" . e($kodeRenop ?: '(kosong)') . '</b> bukan penugasan unit ini.';
                continue;
            }
            foreach ($kodeSah as $ks) { if (mb_strtoupper($ks) === $kodeRenop) { $kodeRenop = $ks; break; } }
            if ($ada && mb_strtoupper((string) $ada['kode_renop']) === mb_strtoupper($kodeRenop)) {
                $kodeRenop = $ada['kode_renop'];
            }

            $data = ['kode_renop' => $kodeRenop, 'program' => $namaProg];
            foreach (['baseline', 'justifikasi', 'mekanisme', 'analisis_risiko', 'indikator_keluaran', 'kpi'] as $f) {
                if (isset($peta[$f])) { $data[$f] = $teks($f); }
            }
            if (isset($peta['status_program'])) {
                $status = 'Program Baru';
                if ($teks('status_program') !== '') {
                    $cocok = array_values(array_filter(STATUS_PROGRAM,
                        static fn($s) => xl_norm($s) === xl_norm($teks('status_program'))));
                    if ($cocok) { $status = $cocok[0]; }
                    else { $peringatan[] = "$label: Status \"" . e($teks('status_program')) . '" tidak dikenal, dipakai "Program Baru".'; }
                }
                $data['status_program'] = $status;
            }
            if (isset($peta['satuan'])) {
                $satuan = '';
                if ($teks('satuan') !== '') {
                    $cocok = array_values(array_filter(SATUAN_TARGET,
                        static fn($s) => xl_norm($s) === xl_norm($teks('satuan'))));
                    if ($cocok) { $satuan = $cocok[0]; }
                    else { $peringatan[] = "$label: Satuan \"" . e($teks('satuan')) . '" tidak ada di daftar, dikosongkan.'; }
                }
                $data['satuan'] = $satuan;
            }
            foreach (['tw1', 'tw2', 'tw3', 'tw4', 'lama_jam'] as $f) {
                if (!isset($peta[$f])) { continue; }
                $n = xl_angka($ambil($f));
                if ($n === null && trim((string) $ambil($f)) !== '') {
                    $peringatan[] = "$label: nilai " . strtoupper($f) . ' "' . e((string) $ambil($f)) . '" bukan angka, dikosongkan.';
                }
                $data[$f] = ($f === 'lama_jam' && $n !== null && $n < 0) ? null : $n;
            }

            $tanggal = null;
            if (isset($peta['tanggal'])) {
                $t = xl_tanggal($ambil('tanggal'));
                $tanggal = $t['sah'];
                if ($t['gagal']) {
                    $peringatan[] = "$label: tanggal \"" . e(implode('", "', $t['gagal'])) . '" tidak terbaca dan diabaikan.';
                }
            }

            $aksi = 'tambah';
            if ($ada) {
                $aksi = 'tetap';
                foreach ($data as $f => $v) {
                    $lamaV = $ada[$f];
                    $sama = in_array($f, ['tw1', 'tw2', 'tw3', 'tw4', 'lama_jam'], true)
                        ? (($lamaV === null && $v === null) || ($lamaV !== null && $v !== null && abs((float) $lamaV - $v) < 1e-9))
                        : str_replace("\r\n", "\n", trim((string) $lamaV)) === str_replace("\r\n", "\n", trim((string) $v));
                    if (!$sama) { $aksi = 'ubah'; break; }
                }
                if ($aksi === 'tetap' && $tanggal !== null) {
                    $tl = array_column($tanggalLama[(int) $ada['id']] ?? [], 'tanggal');
                    $tb = array_values(array_unique($tanggal));
                    sort($tl); sort($tb);
                    if ($tl !== $tb) { $aksi = 'ubah'; }
                }
            }

            $kunciRencana = $kunci !== '' ? $kunci : '#BARIS' . $b;
            $program[$kunciRencana] = [
                'kunci'   => $kunci,
                'id'      => $ada ? (int) $ada['id'] : null,
                'baris'   => $b,
                'aksi'    => $aksi,
                'data'    => $data,
                'tanggal' => $tanggal,
            ];
        }
    }

    $rab = [];
    if ($lembarRab !== null) {
        $bKepala = xl_cari_kepala($lembarRab, ['kelompokbiaya', 'uraianitembiaya']);
        $peta = xl_peta_kolom($lembarRab[$bKepala], XL_KOLOM_RAB, [
            'Uraian Item Biaya (rincian perhitungan)' => 'uraian',
            'Harga Satuan (Rp)'                       => 'harga_satuan',
            'TW Penarikan Dana'                       => 'tw_penarikan',
            'TW'                                      => 'tw_penarikan',
            'Kode Program'                            => 'kode_program',
        ]);
        if (!isset($peta['uraian'], $peta['kelompok'])) {
            throw new RuntimeException('Kolom "Kelompok Biaya" atau "Uraian Item Biaya" tidak ditemukan pada lembar Rincian Anggaran.');
        }
        $kunciDikenal = array_merge(array_keys($lama), array_filter(array_column($program, 'kunci')));
        $kunciDikenal = array_flip(array_map('mb_strtoupper', $kunciDikenal));

        $kini = null;
        $kegiatan = '';
        foreach ($lembarRab as $b => $sel) {
            if ($b <= $bKepala) { continue; }
            $ambil = static fn(string $kunci) => isset($peta[$kunci]) ? ($sel[$peta[$kunci]] ?? '') : '';
            $teks  = static fn(string $kunci) => trim((string) $ambil($kunci));

            $gabung = mb_strtoupper(implode(' ', array_map('strval', $sel)));
            if (str_contains($gabung, 'TOTAL RINCIAN ANGGARAN')) { break; }

            $kol2 = mb_strtoupper($teks('kelompok'));
            $kodeBaris = isset($peta['kode_program']) ? mb_strtoupper($teks('kode_program')) : '';

            $tanpaAngka = $teks('volume') === '' && $teks('harga_satuan') === '';
            $kodeDikenal = $kol2 !== '' && isset($kunciDikenal[$kol2]) && $tanpaAngka;
            $rupaKode = $kodeDikenal || ($kol2 !== '' && !preg_match('/\s/', $kol2)
                     && preg_match('/[0-9]/', $kol2) && $tanpaAngka);
            if ($rupaKode && xl_norm($kol2) !== xl_norm(XL_TANDA_KEGIATAN)) {
                $kegiatan = '';
                if (isset($kunciDikenal[$kol2])) {
                    $kini = $kol2;
                    $rab[$kini] ??= ['item' => []];
                } else {
                    $kini = false;
                    $ditolak[] = "Rincian Anggaran baris $b: Kode Program <b>" . e($kol2)
                        . '</b> tidak ada pada lembar Program Kerja maupun di sistem; item di bawahnya dilewati.';
                }
                continue;
            }
            if (xl_norm($kol2) === xl_norm(XL_TANDA_KEGIATAN)) {
                $nama = $teks('uraian');
                $kegiatan = (xl_norm($nama) === xl_norm(XL_TANPA_KEGIATAN)) ? '' : rab_nama_kegiatan($nama);
                continue;
            }
            if ($teks('uraian') === '') { continue; }

            if ($kodeBaris !== '') {
                if (!isset($kunciDikenal[$kodeBaris])) {
                    $ditolak[] = "Rincian Anggaran baris $b: Kode Program <b>" . e($kodeBaris) . '</b> tidak dikenal.';
                    continue;
                }
                if ($kini !== $kodeBaris) { $kini = $kodeBaris; $kegiatan = ''; }
                $rab[$kini] ??= ['item' => []];
            }
            if ($kini === false) {
                continue;
            }
            if ($kini === null) {
                $ditolak[] = "Rincian Anggaran baris $b: item \"" . e(mb_strimwidth($teks('uraian'), 0, 50, '…'))
                    . '" tidak berada di bawah baris program mana pun.';
                continue;
            }

            $vol  = xl_angka($ambil('volume'));
            $hrg  = xl_angka($ambil('harga_satuan'));
            $frek = xl_angka($ambil('frekuensi'));
            if ($hrg === null) {
                $peringatan[] = "Rincian Anggaran baris $b: Harga Satuan kosong atau bukan angka, dipakai Rp 0.";
            }
            $tw = '';
            if ($teks('tw_penarikan') !== '') {
                if (preg_match('/([1-4])/', $teks('tw_penarikan'), $m)) { $tw = 'TW' . $m[1]; }
                else { $peringatan[] = "Rincian Anggaran baris $b: TW Tarik \"" . e($teks('tw_penarikan')) . '" tidak dikenal, dikosongkan.'; }
            }
            $rab[$kini]['item'][] = [
                'baris'        => $b,
                'kegiatan'     => $kegiatan,
                'kelompok'     => mb_substr($teks('kelompok'), 0, 80),
                'uraian'       => $teks('uraian'),
                'volume'       => $vol === null ? 1.0 : max(0.0, $vol),
                'satuan'       => mb_substr($teks('satuan'), 0, 60),
                'harga_satuan' => max(0.0, (float) $hrg),
                'frekuensi'    => $frek === null ? 1.0 : max(0.0, $frek),
                'tw_penarikan' => $tw,
            ];
        }
    }

    $jmlProgramBaru = count(array_filter($program, static fn($p) => $p['aksi'] === 'tambah'));
    $jmlProgramAda  = (int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE rkat_id = ?', [(int) $dok['id']], 0);
    if ($jmlProgramAda + $jmlProgramBaru > MAX_PROGRAM_PER_UNIT) {
        throw new RuntimeException('Jumlah program akan melebihi batas ' . MAX_PROGRAM_PER_UNIT . ' per unit.');
    }

    $ringkasRab = [];
    foreach ($rab as $kunci => $r) {
        $lamaP = $lama[$kunci] ?? null;
        $itemLama = $lamaP ? rab_list((int) $dok['id'], (int) $lamaP['id']) : [];
        $cocok = xl_cocokkan_item($itemLama, $r['item']);
        $ringkasRab[$kunci] = [
            'tambah' => count(array_filter($cocok['pasangan'], static fn($x) => $x === null)),
            'ubah'   => $cocok['ubah'],
            'tetap'  => $cocok['tetap'],
            'hapus'  => count($cocok['hapus']),
            'jumlah' => array_sum(array_map(static fn($i) => $i['volume'] * $i['harga_satuan'] * $i['frekuensi'], $r['item'])),
            'lama'   => array_sum(array_map(static fn($i) => (float) $i['jumlah'], $itemLama)),
            'nama'   => $program[$kunci]['data']['program'] ?? ($lamaP['program'] ?? $kunci),
        ];
    }
    $totalItem = (int) val('SELECT COUNT(*) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
                             WHERE pr.rkat_id = ?', [(int) $dok['id']], 0)
               + array_sum(array_column($ringkasRab, 'tambah')) - array_sum(array_column($ringkasRab, 'hapus'));
    if ($totalItem > MAX_RAB_PER_UNIT) {
        throw new RuntimeException('Jumlah item biaya akan melebihi batas ' . MAX_RAB_PER_UNIT . ' per unit.');
    }

    return [
        'dok_id'     => (int) $dok['id'],
        'unit'       => $dok['unit_nama'],
        'unit_berkas'=> $unitBerkas,
        'program'    => $program,
        'rab'        => $rab,
        'ringkas_rab'=> $ringkasRab,
        'peringatan' => $peringatan,
        'ditolak'    => $ditolak,
        'dibuat'     => time(),
    ];
}

function xl_cocokkan_item(array $itemLama, array $itemBaru): array
{
    $sisa = [];
    foreach ($itemLama as $it) {
        $sisa[xl_norm($it['uraian'])][] = $it;
    }
    $pasangan = [];
    $ubah = 0; $tetap = 0;
    foreach ($itemBaru as $i => $baru) {
        $kunci = xl_norm($baru['uraian']);
        $lama = !empty($sisa[$kunci]) ? array_shift($sisa[$kunci]) : null;
        $pasangan[$i] = $lama;
        if ($lama) {
            $sama = abs((float) $lama['volume'] - $baru['volume']) < 1e-9
                 && abs((float) $lama['harga_satuan'] - $baru['harga_satuan']) < 1e-6
                 && abs((float) $lama['frekuensi'] - $baru['frekuensi']) < 1e-9
                 && trim((string) $lama['satuan']) === $baru['satuan']
                 && trim((string) $lama['kelompok']) === $baru['kelompok']
                 && (string) $lama['tw_penarikan'] === $baru['tw_penarikan']
                 && mb_strtolower($lama['kegiatan']) === mb_strtolower($baru['kegiatan']);
            $sama ? $tetap++ : $ubah++;
        }
    }
    $hapus = [];
    foreach ($sisa as $daftar) {
        foreach ($daftar as $it) { $hapus[] = (int) $it['id']; }
    }
    return ['pasangan' => $pasangan, 'hapus' => $hapus, 'ubah' => $ubah, 'tetap' => $tetap];
}

function xl_impor_terapkan(array $rencana, array $dok): array
{
    $dokId = (int) $dok['id'];

    $folder = APP_ROOT . '/data/impor-cadangan';
    if (!is_dir($folder)) { @mkdir($folder, 0775, true); }
    $programLama = rows('SELECT * FROM sirkat_rkat_program WHERE rkat_id = ?', [$dokId]);
    $ids = array_map('intval', array_column($programLama, 'id'));
    $salinan = [
        'waktu'   => date('c'),
        'dok_id'  => $dokId,
        'unit'    => $dok['unit_nama'],
        'program' => $programLama,
        'tanggal' => $ids ? rows('SELECT * FROM sirkat_program_tanggal WHERE program_id IN (' . implode(',', $ids) . ')') : [],
        'rab'     => $ids ? rows('SELECT id, program_id, urut, sbm_id, kelompok, uraian, volume, satuan, harga_satuan,
                                         frekuensi, tw_penarikan, catatan, acuan_sbm, temuan, status_komite, catatan_komite
                                    FROM sirkat_rab_item WHERE program_id IN (' . implode(',', $ids) . ')') : [],
    ];
    $berkasCadangan = $folder . '/rkat-' . $dokId . '-' . date('Ymd-His') . '.json';
    @file_put_contents($berkasCadangan, json_encode($salinan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    $hasil = ['program_tambah' => 0, 'program_ubah' => 0, 'item_tambah' => 0, 'item_ubah' => 0, 'item_hapus' => 0,
              'cadangan' => basename($berkasCadangan)];
    $idProgram = [];

    db()->beginTransaction();
    try {
        foreach ($rencana['program'] as $kunciRencana => $p) {
            if ($p['id']) {
                $milik = (int) val('SELECT rkat_id FROM sirkat_rkat_program WHERE id = ?', [$p['id']], 0);
                if ($milik !== $dokId) { continue; }
                if ($p['aksi'] === 'ubah') {
                    update('sirkat_rkat_program', $p['data'], 'id = ?', [$p['id']]);
                    $hasil['program_ubah']++;
                }
                $id = (int) $p['id'];
            } else {
                $data = $p['data'] + ['rkat_id' => $dokId, 'urut' => urut_berikutnya($dokId)];
                $id = insert('sirkat_rkat_program', $data);
                $hasil['program_tambah']++;
            }
            if ($p['tanggal'] !== null) {
                simpan_tanggal_program($id, $p['tanggal']);
            }
            $idProgram[$kunciRencana] = $id;
            if ($p['kunci'] !== '') { $idProgram[mb_strtoupper($p['kunci'])] = $id; }
        }

        foreach ($rencana['rab'] as $kunci => $r) {
            $pid = $idProgram[$kunci] ?? (int) val(
                'SELECT id FROM sirkat_rkat_program WHERE rkat_id = ? AND UPPER(kode_program) = ?', [$dokId, $kunci], 0);
            if (!$pid) { continue; }

            $itemLama = rab_list($dokId, $pid);
            $cocok = xl_cocokkan_item($itemLama, $r['item']);
            $hasil['item_ubah'] += $cocok['ubah'];
            if ($cocok['hapus']) {
                q('DELETE FROM sirkat_rab_item WHERE program_id = ? AND id IN (' . implode(',', $cocok['hapus']) . ')', [$pid]);
                $hasil['item_hapus'] += count($cocok['hapus']);
            }
            $urut = 0;
            foreach ($r['item'] as $i => $baru) {
                $urut++;
                $lama = $cocok['pasangan'][$i];
                $data = [
                    'kelompok'     => $baru['kelompok'],
                    'uraian'       => $baru['uraian'],
                    'volume'       => $baru['volume'],
                    'satuan'       => $baru['satuan'],
                    'harga_satuan' => $baru['harga_satuan'],
                    'frekuensi'    => $baru['frekuensi'],
                    'tw_penarikan' => $baru['tw_penarikan'],
                    'urut'         => $urut,
                ];
                if ($lama) {
                    $data['catatan'] = rab_satukan_catatan($baru['kegiatan'], (string) $lama['catatan']);
                    update('sirkat_rab_item', $data, 'id = ?', [(int) $lama['id']]);
                } else {
                    $data['program_id'] = $pid;
                    $data['catatan']    = rab_satukan_catatan($baru['kegiatan'], '');
                    insert('sirkat_rab_item', $data);
                    $hasil['item_tambah']++;
                }
            }
            rab_rapikan_urut($pid);
        }

        perbarui_kode_program($dokId);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }

    catat_log('impor_excel', 'rkat', $dokId, sprintf(
        'program +%d ~%d | item +%d ~%d -%d | cadangan %s',
        $hasil['program_tambah'], $hasil['program_ubah'],
        $hasil['item_tambah'], $hasil['item_ubah'], $hasil['item_hapus'], $hasil['cadangan']));
    return $hasil;
}

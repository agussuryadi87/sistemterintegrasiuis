<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/model.php';
require __DIR__ . '/../lib/integrasi.php';
require __DIR__ . '/../lib/rekap.php';
require __DIR__ . '/../lib/xlsx.php';

mulai_sesi();
wajib_masuk();

$rkatId = (int) ($_GET['rkat'] ?? 0);
$dok    = $rkatId ? dokumen_get($rkatId) : null;

if (!$dok) {
    http_response_code(404);
    exit('Dokumen RKAT tidak ditemukan.');
}
if (!can('lihat_semua_unit') && (int) $dok['unit_id'] !== (int) unit_id()) {
    http_response_code(403);
    exit('Anda tidak berhak mengunduh ringkasan unit lain.');
}

$periode = row('SELECT * FROM sirkat_periode WHERE id = ?', [(int) $dok['periode_id']])
    ?: ['tahun' => (int) $dok['tahun']];
$tahun       = rentang_periode($periode);
$tahunBerkas = rentang_periode($periode, '-');

$data = ringkasan_data($rkatId, $_GET);
$blok = ringkasan_blok($rkatId, $data);

$saringan = [];
if ($data['cari']   !== '') { $saringan[] = 'pencarian "' . $data['cari'] . '"'; }
if ($data['dari']   !== '') { $saringan[] = 'dari ' . tanggal_id($data['dari']); }
if ($data['sampai'] !== '') { $saringan[] = 'sampai ' . tanggal_id($data['sampai']); }
$ketSaringan = $saringan
    ? implode(', ', $saringan) . ' — ' . count($data['program']) . ' dari ' . $data['semula'] . ' program'
    : 'tanpa saringan — seluruh ' . $data['semula'] . ' program unit ini';

catat_log('unduh_ringkasan_xlsx', 'rkat', $rkatId, $dok['unit_nama']);

$buku = new Xlsx();
$s    = $buku->tambahLembar('Ringkasan');

const K_NO = 1;  const K_KODE = 2;  const K_NAMA = 3;  const K_BASELINE = 4;
const K_TAHAPAN = 5;  const K_KPI = 6;  const K_PIC = 7;  const K_JWD = 8;
const K_WAKTU = 9;  const K_URAIAN = 10;  const K_VOL = 11;  const K_SATUAN = 12;
const K_HARGA = 13;  const K_FREK = 14;  const K_JUMLAH = 15;  const K_SARAN = 16;
const K_CATATAN = 17;  const K_PUTUS = 18;
const KOL = 18;

$lebar = [
    K_NO => 5, K_KODE => 16, K_NAMA => 34, K_BASELINE => 18, K_TAHAPAN => 30,
    K_KPI => 20, K_PIC => 14, K_JWD => 8, K_WAKTU => 16, K_URAIAN => 40,
    K_VOL => 8, K_SATUAN => 10, K_HARGA => 14, K_FREK => 10, K_JUMLAH => 16,
    K_SARAN => 44, K_CATATAN => 34, K_PUTUS => 13,
];
$s->lebarKolom($lebar);
$s->bekuBaris  = 8;
$s->ulangBaris = [8, 8];
$s->skalaMuat  = 1;

$seksi = static function (XlsxSheet $s, int $b, string $teks, int $gaya): void {
    $s->set($b, 1, $teks, $gaya);
    for ($k = 2; $k <= KOL; $k++) { $s->set($b, $k, '', $gaya); }
    $s->gabungkan($b, 1, $b, KOL);
};

$tinggiTeks = static function (string $teks, float $lebar, float $padat): float {
    $teks = trim($teks);
    if ($teks === '') {
        return 0.0;
    }
    $muat  = max(1, (int) floor($lebar * $padat));
    $baris = 0;
    foreach (preg_split('/\R/u', $teks) as $par) {
        $baris += max(1, (int) ceil(mb_strlen($par) / $muat));
    }
    return $baris * 12.0 + 3.0;
};
$lebarRinci = $lebar[K_URAIAN] + $lebar[K_VOL] + $lebar[K_SATUAN] + $lebar[K_HARGA] + $lebar[K_FREK];

$seksi($s, 1, 'RINGKASAN PROGRAM KERJA & ANGGARAN ' . $tahun . ' · ' . APP_INST, Xlsx::JUDUL);
$s->tinggiBaris(1, 24);
$seksi($s, 2, $dok['unit_nama'], Xlsx::SUBJUDUL);

$s->set(4, 1, 'Saringan', Xlsx::LABEL);
$s->set(4, 3, $ketSaringan, Xlsx::NILAI);
$s->gabungkan(4, 3, 4, KOL);
$s->set(5, 1, 'Dicetak', Xlsx::LABEL);
$s->set(5, 3, tanggal_id(date('Y-m-d')) . ' pukul ' . date('H:i')
            . ' oleh ' . (user()['nama'] ?? '—'), Xlsx::NILAI);
$s->gabungkan(5, 3, 5, KOL);

$seksi($s, 7, 'SATU BLOK = SATU PROGRAM · RINCIAN BIAYA BERTINGKAT KEGIATAN → ITEM SEPERTI RINCIAN ANGGARAN · '
            . 'JUMLAH, SUBTOTAL, DAN TOTAL BERUPA RUMUS', Xlsx::SEKSI);

$s->baris(8, ringkasan_kolom(), Xlsx::KEPALA_KOLOM);
$s->tinggiBaris(8, 30);

$b = 9;
$selTotalProgram = [];

foreach ($blok as $bk) {
    $p     = $bk['program'];
    $awal  = $b;
    $tinggiRinci = 0.0;

    $selKegiatan = [];
    $awalItem = null; $akhirItem = null;
    $barisKegiatan = null; $awalItemKeg = null;
    $nilaiProgram = 0.0;

    $tutupKegiatan = static function () use (&$barisKegiatan, &$awalItemKeg, &$b, $s): void {
        if ($barisKegiatan === null) { return; }
        $f = $awalItemKeg !== null && $b - 1 >= $awalItemKeg
            ? 'SUM(' . Xlsx::sel($awalItemKeg, K_JUMLAH) . ':' . Xlsx::sel($b - 1, K_JUMLAH) . ')'
            : '0';
        $s->sel[$barisKegiatan][K_JUMLAH]['f'] = $f;
        $barisKegiatan = null;
        $awalItemKeg = null;
    };

    foreach ($bk['baris'] as $r) {
        switch ($r['jenis']) {
            case 'kegiatan':
                $tutupKegiatan();
                $label = $r['nama'] !== ''
                    ? $r['huruf'] . '.  KEGIATAN: ' . $r['nama']
                    : 'Belum dimasukkan ke kegiatan';
                $s->set($b, K_URAIAN, $label . '  · ' . $r['item'] . ' item', Xlsx::BARIS_KEGIATAN);
                for ($k = K_URAIAN + 1; $k < K_JUMLAH; $k++) { $s->set($b, $k, '', Xlsx::BARIS_KEGIATAN); }
                $s->gabungkan($b, K_URAIAN, $b, K_FREK);
                $s->rumus($b, K_JUMLAH, '0', (float) $r['subtotal'], Xlsx::UANG_KEGIATAN);
                $selKegiatan[] = Xlsx::sel($b, K_JUMLAH);
                $barisKegiatan = $b;
                $t = max(15.0, $tinggiTeks($label . '  · ' . $r['item'] . ' item', $lebarRinci, 1.3));
                $s->tinggiBaris($b, $t);
                $tinggiRinci += $t;
                break;

            case 'item':
                $it = $r['it'];
                if ($barisKegiatan !== null && $awalItemKeg === null) { $awalItemKeg = $b; }
                $awalItem ??= $b;
                $akhirItem = $b;
                $uraian = ($bk['pakai_kegiatan'] ? '    ' : '') . $r['no'] . '. ' . $it['uraian']
                        . ($it['at_cost'] ? '  [AT COST]' : '');
                $s->set($b, K_URAIAN, $uraian, Xlsx::TEKS);
                $s->set($b, K_VOL, (float) $it['volume'], Xlsx::ANGKA, 'n');
                $s->set($b, K_SATUAN, (string) $it['satuan'], Xlsx::TEKS_TENGAH);
                $s->set($b, K_HARGA, (float) $it['harga_satuan'], $it['at_cost'] ? Xlsx::UANG_SOROT : Xlsx::UANG, 'n');
                $s->set($b, K_FREK, (float) $it['frekuensi'], Xlsx::ANGKA, 'n');
                $V = Xlsx::sel($b, K_VOL); $H = Xlsx::sel($b, K_HARGA); $F = Xlsx::sel($b, K_FREK);
                $s->rumus($b, K_JUMLAH, 'IF(' . $V . '="",1,' . $V . ')*' . $H . '*IF(' . $F . '="",1,' . $F . ')',
                          (float) $it['jumlah'], Xlsx::UANG_OTOMATIS);
                $nilaiProgram += (float) $it['jumlah'];
                $tinggiRinci += max(12.0, $tinggiTeks($uraian, $lebar[K_URAIAN], 1.7));
                break;

            case 'kosong':
                $s->set($b, K_URAIAN, 'Belum ada rincian item biaya', Xlsx::TEKS);
                for ($k = K_URAIAN + 1; $k < K_JUMLAH; $k++) { $s->set($b, $k, '', Xlsx::TEKS); }
                $s->gabungkan($b, K_URAIAN, $b, K_FREK);
                $s->set($b, K_JUMLAH, '', Xlsx::TEKS);
                $s->tinggiBaris($b, 15);
                $tinggiRinci += 15;
                break;

            case 'total':
                $tutupKegiatan();
                $s->set($b, K_URAIAN, 'Total biaya program'
                    . ($bk['tolak'] ? ' (ditolak — tidak dihitung pada TOTAL)' : ''), Xlsx::TOTAL_LABEL);
                for ($k = K_URAIAN + 1; $k < K_JUMLAH; $k++) { $s->set($b, $k, '', Xlsx::TOTAL_LABEL); }
                $s->gabungkan($b, K_URAIAN, $b, K_FREK);
                if ($selKegiatan) {
                    $f = 'SUM(' . implode(',', $selKegiatan) . ')';
                } elseif ($awalItem !== null) {
                    $f = 'SUM(' . Xlsx::sel($awalItem, K_JUMLAH) . ':' . Xlsx::sel($akhirItem, K_JUMLAH) . ')';
                } else {
                    $f = '0';
                }
                $s->rumus($b, K_JUMLAH, $f, $nilaiProgram, Xlsx::TOTAL_UANG);
                if (!$bk['tolak']) { $selTotalProgram[] = Xlsx::sel($b, K_JUMLAH); }
                $s->tinggiBaris($b, 16);
                $tinggiRinci += 16;
                break;
        }
        $b++;
    }

    $kode = (string) $p['kode_renop']
          . (trim((string) $p['kode_program']) !== '' ? "\n" . $p['kode_program'] : '');
    $tanggal = implode("\n", ringkasan_tanggal($bk['tanggal']));
    $stK  = STATUS_KOMITE[$p['status_komite'] ?? 'menunggu'] ?? STATUS_KOMITE['menunggu'];
    $isi  = [
        K_NO       => [$bk['label'], Xlsx::TEKS_TENGAH_ATAS],
        K_KODE     => [$kode, Xlsx::TEKS],
        K_NAMA     => [nama_program((string) $p['program']), Xlsx::TEKS],
        K_BASELINE => [(string) ($p['baseline'] ?? ''), Xlsx::TEKS],
        K_TAHAPAN  => [(string) ($p['mekanisme'] ?? ''), Xlsx::TEKS],
        K_KPI      => [(string) ($p['kpi'] ?? ''), Xlsx::TEKS],
        K_PIC      => [pic_tampil($p), Xlsx::TEKS],
        K_WAKTU    => [$tanggal, Xlsx::TEKS],
        K_SARAN    => [(string) ($p['rekomendasi'] ?? ''), Xlsx::TEKS],
        K_CATATAN  => [(string) ($p['catatan_komite'] ?? ''), Xlsx::TEKS],
        K_PUTUS    => [$stK['label'], Xlsx::TEKS_TENGAH_ATAS],
    ];
    $perlu = 0.0;
    foreach ($isi as $k => [$teks]) {
        $perlu = max($perlu, $tinggiTeks((string) $teks, $lebar[$k], 1.3));
    }
    if ($perlu > $tinggiRinci + 2) {
        for ($k = K_URAIAN; $k <= K_JUMLAH; $k++) { $s->set($b, $k, '', Xlsx::TEKS); }
        $s->gabungkan($b, K_URAIAN, $b, K_JUMLAH);
        $s->tinggiBaris($b, round($perlu - $tinggiRinci, 1));
        $b++;
    }
    $akhir = $b - 1;

    foreach ($isi as $k => [$teks, $gaya]) {
        $s->set($awal, $k, $teks, $gaya);
        for ($x = $awal + 1; $x <= $akhir; $x++) { $s->set($x, $k, '', $gaya); }
        if ($akhir > $awal) { $s->gabungkan($awal, $k, $akhir, $k); }
    }
    if ($p['lama_jam'] !== null) {
        $s->set($awal, K_JWD, (float) $p['lama_jam'], Xlsx::TEKS_TENGAH_ATAS, 'n');
    } else {
        $s->set($awal, K_JWD, '', Xlsx::TEKS_TENGAH_ATAS);
    }
    for ($x = $awal + 1; $x <= $akhir; $x++) { $s->set($x, K_JWD, '', Xlsx::TEKS_TENGAH_ATAS); }
    if ($akhir > $awal) { $s->gabungkan($awal, K_JWD, $akhir, K_JWD); }
}

$s->set($b, 1, 'TOTAL' . ($data['tersaring'] ? ' (hasil saringan)' : '')
    . (($data['ditolak'] ?? 0) > 0
        ? ' — di luar ' . angka($data['ditolak']) . ' program ditolak senilai '
          . rupiah($data['nilai_tolak'])
        : ''), Xlsx::TOTAL_LABEL);
for ($k = 2; $k < K_JUMLAH; $k++) { $s->set($b, $k, '', Xlsx::TOTAL_LABEL); }
$s->gabungkan($b, 1, $b, K_FREK);
$potong = array_map(static fn(array $x) => 'SUM(' . implode(',', $x) . ')', array_chunk($selTotalProgram, 200));
$s->rumus($b, K_JUMLAH, $potong ? implode('+', $potong) : '0', (float) $data['total'], Xlsx::TOTAL_UANG);
for ($k = K_JUMLAH + 1; $k <= KOL; $k++) { $s->set($b, $k, '', Xlsx::TOTAL_LABEL); }
$s->tinggiBaris($b, 18);

$b += 2;
$s->set($b, 1, 'Tanggal bertanda * masih perkiraan hasil alih dari jadwal triwulan, '
             . 'belum tanggal kegiatan yang ditetapkan unit.', Xlsx::LABEL);
$s->gabungkan($b, 1, $b, KOL);

$namaBerkas = 'Ringkasan-' . preg_replace('/[^A-Za-z0-9]+/', '-', $dok['unit_nama'])
            . '-' . $tahunBerkas . '-' . date('Ymd-Hi') . '.xlsx';
$buku->unduh($namaBerkas);

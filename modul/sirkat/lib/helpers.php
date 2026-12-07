<?php

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function rupiah($n, bool $simbol = true): string
{
    $n = (float) $n;
    return ($simbol ? 'Rp ' : '') . number_format($n, 0, ',', '.');
}

function rupiah_ringkas($n): string
{
    $n = (float) $n;
    if ($n >= 1_000_000_000) return 'Rp ' . number_format($n / 1_000_000_000, 2, ',', '.') . ' M';
    if ($n >= 1_000_000)     return 'Rp ' . number_format($n / 1_000_000, 1, ',', '.') . ' jt';
    if ($n >= 1_000)         return 'Rp ' . number_format($n / 1_000, 0, ',', '.') . ' rb';
    return rupiah($n);
}

function angka($n, int $desimal = 0): string
{
    return number_format((float) $n, $desimal, ',', '.');
}

function angka_target($n, int $desimalMaks = 2): string
{
    $v = round((float) $n, $desimalMaks);
    if (abs($v - round($v)) < 0.0000001) {
        return number_format($v, 0, ',', '.');
    }
    return rtrim(rtrim(number_format($v, $desimalMaks, ',', '.'), '0'), ',');
}

function persen($n, int $desimal = 1): string
{
    return number_format((float) $n * 100, $desimal, ',', '.') . '%';
}

function tanggal_id(?string $tgl): string
{
    if (!$tgl) return '—';
    $ts = strtotime($tgl);
    if (!$ts) return '—';
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
              'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function redirect(string $url): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $url = str_replace(["\r", "\n", "\0"], '', trim($url));
    if (preg_match('~^(//|/\\\\|\\\\)~', $url)) {
        $url = base_url('index.php');
    } elseif (preg_match('~^([a-z][a-z0-9+.-]*):~i', $url, $m)) {
        $tuan = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
        $tujuan = parse_url($url, PHP_URL_HOST);
        if (!in_array(strtolower($m[1]), ['http', 'https'], true) || !$tujuan || !$tuan || strcasecmp($tujuan, $tuan) !== 0) {
            $url = base_url('index.php');
        }
    }
    header('Location: ' . $url);
    exit;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $kirim = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) $kirim)) {
        http_response_code(403);
        exit('<p style="font-family:Segoe UI,sans-serif;padding:40px;line-height:1.6">'
           . 'Sesi Anda sudah kedaluwarsa atau halaman dibuka terlalu lama. '
           . '<a href="javascript:history.back()">Kembali</a>, muat ulang halaman, lalu ulangi.</p>');
    }
}

function flash(string $pesan, string $tipe = 'ok'): void
{
    $_SESSION['flash'][] = ['pesan' => $pesan, 'tipe' => $tipe];
}

function ambil_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function target_tahunan($tw1, $tw2, $tw3, $tw4, string $cara): ?float
{
    $nilai = [];
    foreach ([$tw1, $tw2, $tw3, $tw4] as $t) {
        if ($t !== null && $t !== '') {
            $nilai[] = (float) $t;
        }
    }
    if (!$nilai) {
        return null;
    }
    return str_starts_with(strtolower($cara), 'kumulatif') ? max($nilai) : array_sum($nilai);
}

function realisasi_sdtw(array $realisasi, string $cara, int $sampaiTw = 4): ?float
{
    $nilai = [];
    for ($i = 0; $i < min($sampaiTw, 4); $i++) {
        $r = $realisasi[$i] ?? null;
        if ($r !== null && $r !== '') {
            $nilai[] = (float) $r;
        }
    }
    if (!$nilai) {
        return null;
    }
    return str_starts_with(strtolower($cara), 'kumulatif') ? max($nilai) : array_sum($nilai);
}

function skor_capaian(?float $realisasi, ?float $target): ?int
{
    if ($target === null || $target <= 0 || $realisasi === null) {
        return null;
    }
    $p = $realisasi / $target;
    if ($p >= 1.00) return 4;
    if ($p >= 0.75) return 3;
    if ($p >= 0.50) return 2;
    if ($p >= 0.25) return 1;
    return 0;
}

function pita_status(?float $skor): array
{
    if ($skor === null) {
        return ['label' => 'Belum dinilai', 'warna' => 'abu', 'tindak' => 'Realisasi belum diisi.'];
    }
    if ($skor >= 3.50) return ['label' => 'Sangat Baik', 'warna' => 'hijau', 'tindak' => 'Pertahankan capaian.'];
    if ($skor >= 2.50) return ['label' => 'Baik',        'warna' => 'biru',  'tindak' => 'Sempurnakan program yang tertinggal.'];
    if ($skor >= 1.50) return ['label' => 'Cukup',       'warna' => 'kuning','tindak' => 'Evaluasi mendalam dan realokasi anggaran.'];
    return ['label' => 'Kurang', 'warna' => 'merah',
            'tindak' => 'Intervensi prioritas: LPMI menerbitkan nota pengendalian dalam 5 hari kerja.'];
}

function kelas_prioritas(string $p): string
{
    return 'pri-' . (PRIORITAS[$p]['warna'] ?? 'p3');
}

function is_non_renop(string $kode): bool
{
    return str_starts_with(strtoupper($kode), 'NR.');
}

function label_periode(?array $p, bool $awalanRkat = false): string
{
    $rentang = rentang_periode($p);
    if ($rentang === '') { return ''; }

    $teks = 'Tahun Akademik ' . $rentang;
    return $awalanRkat ? 'RKAT ' . $teks : $teks;
}

function rentang_periode(?array $p, string $pemisah = '/'): string
{
    if (!$p) { return ''; }

    $mulai   = (int) substr((string) ($p['mulai'] ?? ''), 0, 4);
    $selesai = (int) substr((string) ($p['selesai'] ?? ''), 0, 4);
    $tahun   = (int) ($p['tahun'] ?? 0);

    if ($mulai > 0 && $selesai > 0) {
        return $mulai === $selesai ? (string) $mulai : $mulai . $pemisah . $selesai;
    }
    if ($tahun > 0) { return ($tahun - 1) . $pemisah . $tahun; }
    return '';
}

function acuan_tanpa_kode(?string $teks): string
{
    $t = trim((string) $teks);
    if ($t === '') { return ''; }
    $t = preg_replace('/^SBM\.\d+\s*[,:\x{2014}\x{2013}-]?\s*/u', '', $t);
    return trim((string) $t);
}

function is_at_cost(?array $sbm): bool
{
    return $sbm !== null && stripos($sbm['kategori'] ?? '', 'AT COST') !== false;
}

function nama_program(?string $program, string $kosong = '(tanpa nama)'): string
{
    $nama = trim(preg_replace('/^\s*\[[^\]]*\]\s*/u', '', (string) $program));
    return $nama !== '' ? $nama : $kosong;
}

function kode_program(string $kodeRenop, int $urut): string
{
    return $kodeRenop . '-' . $urut;
}

function sel_putus_komite(array $p, bool $lencana = true): string
{
    $id   = (int) ($p['id'] ?? 0);
    $kini = (string) ($p['status_komite'] ?? 'menunggu');
    if (!isset(STATUS_KOMITE[$kini])) {
        $kini = 'menunggu';
    }

    $catatan = trim((string) ($p['catatan_komite'] ?? ''));

    $h = '<span class="putus" data-program="' . $id . '" data-status="' . e($kini) . '"'
       . ($catatan !== '' ? ' data-catatan="' . e($catatan) . '"' : '') . '>';

    if ($lencana) {
        $h .= '<span class="lc lc-' . e(STATUS_KOMITE[$kini]['warna']) . ' putus-lencana">'
            . e(STATUS_KOMITE[$kini]['label']) . '</span>';
    }

    if (can('periksa_komite')) {
        $gaya = ['terima' => 'btn-terima', 'revisi' => 'btn-revisi', 'tolak' => 'btn-bahaya'];
        $h .= '<span class="putus-tombol">';
        foreach ($gaya as $status => $kelas) {
            $h .= '<button type="submit" form="formPutus" name="putus"'
                . ' value="' . $id . ':' . $status . '"'
                . ' class="btn btn-kecil ' . $kelas . ($kini === $status ? ' aktif' : '') . '"'
                . ' data-status="' . $status . '"'
                . ' aria-pressed="' . ($kini === $status ? 'true' : 'false') . '"'
                . ' title="' . e(STATUS_KOMITE[$status]['label']) . '"'
                . ' aria-label="' . e(STATUS_KOMITE[$status]['label']) . '">'
                . ikon(STATUS_KOMITE[$status]['ikon'], 13)
                . '</button>';
        }
        $h .= '</span>';
    }

    return $h . '</span>';
}

function sel_saran_komite(array $p, int $rkatId): string
{
    $id   = (int) ($p['id'] ?? 0);
    $teks = trim((string) ($p['rekomendasi'] ?? ''));

    $h = '<span class="saran" data-program="' . $id . '"'
       . ' data-nama="' . e(mb_strimwidth(trim((string) ($p['program'] ?? '')), 0, 160, '…')) . '">'
       . '<span class="saran-teks"' . ($teks !== '' ? ' title="' . e($teks) . '"' : '') . '>'
       . ($teks !== '' ? e($teks) : '<span class="lemah">belum ada saran</span>')
       . '</span>';

    if (can('periksa_komite')) {
        $h .= '<a class="saran-sunting" href="'
            . e(base_url('index.php?h=komite&unit=' . $rkatId . '&f=semua#p' . $id)) . '"'
            . ' title="Sunting saran perbaikan"'
            . ' aria-label="Sunting saran perbaikan">' . ikon('sunting', 13) . '</a>';
    }

    return $h . '</span>';
}

function sel_catatan_keputusan(array $p, int $rkatId = 0): string
{
    $id   = (int) ($p['id'] ?? 0);
    $teks = trim((string) ($p['catatan_komite'] ?? ''));

    $h = '<span class="catatan-kep" data-program="' . $id . '"'
       . ' data-nama="' . e(mb_strimwidth(trim((string) ($p['program'] ?? '')), 0, 160, '…')) . '">'
       . '<span class="saran-teks" data-keputusan="' . $id . '"'
       . ($teks !== '' ? ' title="' . e($teks) . '"' : '') . '>'
       . ($teks !== '' ? e($teks) : '<span class="lemah">belum ada catatan</span>')
       . '</span>';

    if (can('periksa_komite')) {
        $h .= '<a class="catatan-sunting" href="'
            . e(base_url('index.php?h=komite' . ($rkatId ? '&unit=' . $rkatId . '&f=semua' : '') . '#p' . $id)) . '"'
            . ' title="Sunting catatan keputusan"'
            . ' aria-label="Sunting catatan keputusan">' . ikon('sunting', 13) . '</a>';
    }

    return $h . '</span>';
}

const MAKS_CATATAN_KEPUTUSAN = 2000;

function modal_catatan_keputusan(): string
{
    if (!can('periksa_komite')) {
        return '';
    }
    return '<div class="tirai" id="tiraiCatKep">'
      . '<div class="modal sempit">'
      . '<div class="modal-kepala">'
      . '<h2>Catatan keputusan</h2>'
      . '<button type="button" class="tutup" id="catKepTutup" aria-label="Tutup">&times;</button>'
      . '</div>'
      . '<div class="modal-isi">'
      . '<p class="ket" id="catKepProgram" style="margin:0 0 10px"></p>'
      . '<textarea id="catKepTeks" rows="7" class="isi-unit" maxlength="' . MAKS_CATATAN_KEPUTUSAN . '"'
      . ' placeholder="Catatan atau alasan keputusan komite untuk unit. Wajib diisi bila program ditolak."></textarea>'
      . '<p class="bantuan mb0"><span id="catKepCacah">0</span> / '
      . number_format(MAKS_CATATAN_KEPUTUSAN, 0, ',', '.') . ' aksara · tersimpan ke kotak '
      . '<b>3 · Keputusan</b> yang sama dengan kartu Pemeriksaan Komite. '
      . 'Status keputusannya tidak berubah.</p>'
      . '</div>'
      . '<div class="modal-kaki">'
      . '<button type="button" class="btn btn-garis" id="catKepBatal">Batal</button>'
      . '<button type="button" class="btn btn-utama" id="catKepSimpan">Simpan</button>'
      . '</div>'
      . '</div></div>';
}

function modal_saran_komite(): string
{
    if (!can('periksa_komite')) {
        return '';
    }
    return '<div class="tirai" id="tiraiSaran">'
      . '<div class="modal sempit">'
      . '<div class="modal-kepala">'
      . '<h2>Saran perbaikan</h2>'
      . '<button type="button" class="tutup" id="saranTutup" aria-label="Tutup">&times;</button>'
      . '</div>'
      . '<div class="modal-isi">'
      . '<p class="ket" id="saranProgram" style="margin:0 0 10px"></p>'
      . '<textarea id="saranTeks" rows="9" class="isi-unit" maxlength="' . MAKS_SARAN . '"'
      . ' placeholder="Apa yang harus diperbaiki unit, atau alasan usulan ini layak diterima.'
      . ' Tulis bernomor bila lebih dari satu hal."></textarea>'
      . '<p class="bantuan mb0"><span id="saranCacah">0</span> / '
      . number_format(MAKS_SARAN, 0, ',', '.') . ' aksara · tersimpan ke medan '
      . '<b>Rekomendasi</b> yang sama dengan kartu Pemeriksaan Komite</p>'
      . '</div>'
      . '<div class="modal-kaki">'
      . '<button type="button" class="btn btn-garis" id="saranBatal">Batal</button>'
      . '<button type="button" class="btn btn-utama" id="saranSimpan">Simpan</button>'
      . '</div>'
      . '</div></div>';
}

function tombol_narasi(array $p): string
{
    $id = (int) ($p['id'] ?? 0);

    $data = '';
    foreach (['program', 'baseline', 'mekanisme', 'kpi', 'pic_program'] as $m) {
        $data .= ' data-f-' . str_replace('_', '-', $m) . '="'
               . e(trim((string) ($p[$m] ?? ''))) . '"';
    }
    return '<a class="sunting-narasi" data-program-id="' . $id . '"' . $data
         . ' href="' . e(base_url('index.php?h=rkat&aksi=form&id=' . $id)) . '"'
         . ' title="Sunting narasi: nama program, baseline, tahapan aktivitas, KPI, PIC"'
         . ' aria-label="Sunting narasi program">'
         . ikon('sunting', 13) . '</a>';
}

function tombol_aktivitas(array $it, int $programId): string
{
    return '<a class="sunting-aktivitas" data-item="' . (int) ($it['id'] ?? 0) . '"'
         . ' href="' . e(base_url('index.php?h=rab&program=' . $programId)) . '"'
         . ' title="Sunting aktivitas" aria-label="Sunting aktivitas">'
         . ikon('sunting', 12) . '</a>';
}

function notif_status_sunting(array $dok, bool $bolehEdit): string
{
    if ($bolehEdit) {
        return '';
    }

    $status = (string) ($dok['status'] ?? '');
    $label  = STATUS_DOK[$status]['label'] ?? $status;

    if (can('isi_rkat') && unit_terkunci((int) ($dok['unit_id'] ?? 0))) {
        $kunci = daftar_kunci_unit()[(int) $dok['unit_id']] ?? [];
        $sejak = !empty($kunci['waktu']) ? ' sejak ' . tanggal_id(substr($kunci['waktu'], 0, 10)) : '';
        return '<div class="notif notif-warn"><div><b>Unit ini dikunci oleh admin' . $sejak . '.</b> '
             . 'Program Kerja dan Rincian Anggaran hanya dapat dibaca. Hubungi admin bila perlu perubahan.'
             . '</div></div>';
    }

    $sebab  = can('isi_rkat')
        ? 'Dokumen ini milik unit lain'
        : 'Peran Anda menelaah dan memutuskan, bukan mengisi formulir unit';

    return '<div class="notif notif-info"><div>'
         . $sebab . ', sehingga isinya <b>hanya dapat dibaca</b>. '
         . 'Dokumen berstatus <b>' . e($label) . '</b>.'
         . '</div></div>';
}

function modal_narasi(): string
{
    $kotak = static function (string $id, string $label, int $baris, int $maks,
                              string $petunjuk, string $bantuan = ''): string {
        return '<div class="form-baris">'
             . '<label class="fl" for="' . $id . '">' . e($label) . '</label>'
             . '<textarea id="' . $id . '" rows="' . $baris . '" class="isi-unit"'
             . ' maxlength="' . $maks . '" placeholder="' . e($petunjuk) . '"></textarea>'
             . ($bantuan !== '' ? '<p class="bantuan mb0">' . $bantuan . '</p>' : '')
             . '</div>';
    };

    return csrf_field()
      . '<div class="tirai" id="tiraiNarasi"><div class="modal">'
      . '<div class="modal-kepala"><h2>Sunting narasi program</h2>'
      . '<button type="button" class="tutup" id="narasiTutup" aria-label="Tutup">&times;</button>'
      . '</div>'
      . '<div class="modal-isi">'
      . $kotak('nrProgram', 'Nama Program', 3, MAKS_NARASI['program'],
               'Nama program kerja sebagaimana diusulkan unit')
      . $kotak('nrBaseline', 'Baseline — capaian tahun sebelumnya', 3, MAKS_NARASI['baseline'],
               'Capaian faktual tahun sebelumnya, lalu tautan dokumen buktinya.',
               'Boleh dikosongkan bila memang belum ada capaian. Tetapi <b>bila diisi, '
             . 'wajib disertai tautan dokumen bukti</b> — laporan, berita acara, '
             . 'sertifikat, atau tangkapan layar sistem — yang menunjukkan capaian itu '
             . 'benar-benar ada.')
      . $kotak('nrMekanisme', 'Tahapan Aktivitas', 5, MAKS_NARASI['mekanisme'],
               'Urutan langkah pelaksanaan kegiatan')
      . $kotak('nrKpi', 'Key Performance Indicator (KPI)', 3, MAKS_NARASI['kpi'],
               'Ukuran keberhasilan program')
      . $kotak('nrPic', 'PIC Penanggung Jawab', 2, MAKS_NARASI['pic_program'],
               'Jabatan atau nama penanggung jawab')
      . '<p class="bantuan mb0">Tersimpan ke medan yang sama dengan lembar Program Kerja; '
      . 'kolom Saran Perbaikan tidak tersentuh dari sini.</p>'
      . '</div>'
      . '<div class="modal-kaki">'
      . '<button type="button" class="btn btn-garis" id="narasiBatal">Batal</button>'
      . '<button type="button" class="btn btn-utama" id="narasiSimpan">Simpan</button>'
      . '</div></div></div>'

      . '<div class="tirai" id="tiraiAktivitas"><div class="modal sempit">'
      . '<div class="modal-kepala"><h2>Sunting aktivitas</h2>'
      . '<button type="button" class="tutup" id="aktTutup" aria-label="Tutup">&times;</button>'
      . '</div>'
      . '<div class="modal-isi">'
      . '<p class="ket" id="aktProgram" style="margin:0 0 10px"></p>'
      . $kotak('aktTeks', 'Uraian aktivitas', 5, MAKS_NARASI['uraian'],
               'Tulis rincian perhitungan di dalam kurung, misalnya (2 orang x 2 jam x 2 angkatan).')
      . '<p class="bantuan mb0">Medan yang sama dengan kolom '
      . '<b>Uraian Item Biaya</b> pada lembar Rincian Anggaran.</p>'
      . '</div>'
      . '<div class="modal-kaki">'
      . '<button type="button" class="btn btn-garis" id="aktBatal">Batal</button>'
      . '<button type="button" class="btn btn-utama" id="aktSimpan">Simpan</button>'
      . '</div></div></div>';
}

function tombol_laporan(array $p, ?array $laporan, array $tanggal, bool $boleh): string
{
    $id = (int) ($p['id'] ?? 0);
    $st = status_laporan($laporan, $tanggal);

    $data = ' data-program="' . $id . '"'
          . ' data-nama="' . e(mb_strimwidth(trim((string) ($p['program'] ?? '')), 0, 160, '…')) . '"'
          . ' data-batas="' . e((string) ($st['batas'] ?? '')) . '"'
          . ' data-tautan="' . e((string) ($laporan['tautan'] ?? '')) . '"'
          . ' data-unggah="' . e((string) ($laporan['tanggal_unggah'] ?? '')) . '"'
          . ' data-akar="' . e((string) ($laporan['akar_masalah'] ?? '')) . '"'
          . ' data-boleh="' . ($boleh ? '1' : '0') . '"';

    $h = '<span class="laporan"' . $data . '>'
       . '<button type="button" class="btn btn-garis btn-kecil laporan-buka"'
       . ' title="Dokumen laporan pelaksanaan program ini">'
       . ikon('simpan', 13) . ' Dokumen Laporan</button>'
       . '<span class="lc lc-' . e($st['warna']) . ' laporan-status">' . e($st['label']) . '</span>';

    if (trim((string) ($laporan['tautan'] ?? '')) !== '') {
        $h .= '<a class="laporan-tautan kecil" target="_blank" rel="noopener"'
            . ' href="' . e((string) $laporan['tautan']) . '">buka berkas</a>';
    }

    return $h . '</span>';
}

function modal_laporan(): string
{
    return '<div class="tirai" id="tiraiLaporan" data-hari-ini="' . date('Y-m-d') . '">'
      . '<div class="modal sempit">'
      . '<div class="modal-kepala"><h2>Dokumen Laporan</h2>'
      . '<button type="button" class="tutup" id="lapTutup" aria-label="Tutup">&times;</button>'
      . '</div>'
      . '<div class="modal-isi">'
      . '<p class="ket" id="lapProgram" style="margin:0 0 12px"></p>'

      . '<div class="form-baris">'
      . '<label class="fl" for="lapTautan">Tautan dokumen laporan</label>'
      . '<input type="url" id="lapTautan" class="isi-unit" maxlength="1000"'
      . ' placeholder="https://drive.google.com/… atau tautan penyimpanan kampus">'
      . '<p class="bantuan mb0">Yang disimpan hanya tautannya, bukan berkasnya. '
      . 'Pastikan berkas itu dapat dibuka pemeriksa.</p>'
      . '</div>'

      . '<div class="form-baris mt12">'
      . '<label class="fl" for="lapTanggal">Tanggal unggah laporan</label>'
      . '<input type="text" id="lapTanggal" class="isi-auto terkunci" readonly'
      . ' tabindex="-1" aria-readonly="true">'
      . '<p class="bantuan mb0" id="lapTanggalKet"></p>'
      . '<p class="bantuan mb0" id="lapAcuan"></p>'
      . '</div>'

      . '<div class="lap-status mt12" id="lapStatusKotak">'
      . '<span class="lc" id="lapStatus">Belum dilaporkan</span>'
      . '<span class="kecil lemah" id="lapStatusKet"></span>'
      . '</div>'

      . '<div class="form-baris mt12" id="lapAkarBaris" hidden>'
      . '<label class="fl" for="lapAkar">Akar masalah keterlambatan <span class="wajib">*</span></label>'
      . '<textarea id="lapAkar" rows="5" class="isi-unit" maxlength="' . MAKS_AKAR_MASALAH . '"'
      . ' placeholder="Mengapa laporan ini terlambat? Sebutkan sebabnya, bukan akibatnya —'
      . ' misalnya menunggu tanda tangan, berkas pendukung belum lengkap, atau kegiatan digeser."></textarea>'
      . '<p class="bantuan mb0">Wajib diisi selama laporannya terlambat. '
      . 'Inilah yang ditelaah komite, bukan tanggalnya saja.</p>'
      . '</div>'
      . '</div>'
      . '<div class="modal-kaki">'
      . '<button type="button" class="btn btn-garis" id="lapBatal">Batal</button>'
      . '<button type="button" class="btn btn-utama" id="lapSimpan">Simpan</button>'
      . '</div>'
      . '</div></div>';
}

function form_putus_komite(): string
{
    if (!can('periksa_komite')) {
        return '';
    }
    return '<form method="post" id="formPutus" style="display:none">'
         . csrf_field()
         . '<input type="hidden" name="op" value="putus_komite">'
         . '<input type="hidden" name="catatan" value="">'
         . '</form>';
}

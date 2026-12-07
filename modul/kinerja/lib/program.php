<?php
/**
 * PROGRAM RKAT DI SIM KINERJA
 *
 * Program kerja dibaca langsung dari SIRKAT (hanya baca). Yang dikelola SIM Kinerja hanya pembagian
 * pekerjaannya (kinerja_tugas_program) dan tautan catatan harian (int_tautan_program).
 *
 * Pemilik program = pimpinan unit penyusun RKAT (termasuk sub-unit yang belum punya pimpinan dan unit
 * rangkapnya), atau pengguna yang akun SIRKAT-nya tercatat sebagai pembuat dokumen RKAT. Administrator
 * melihat semuanya. Penerima tugas melihat program yang dibagikan kepadanya.
 */

const PERAN_PEMILIK_RKAT = ['rektor', 'warek1', 'warek2', 'warek3', 'kabiro', 'dekan', 'wadek1', 'wadek2', 'kaprodi', 'kabid'];

const STATUS_TUGAS_PROGRAM = [
    'baru'       => ['label' => 'Baru', 'warna' => 'emas'],
    'dikerjakan' => ['label' => 'Dikerjakan', 'warna' => 'biru'],
    'selesai'    => ['label' => 'Selesai', 'warna' => 'hijau'],
];

const STATUS_KOMITE_PROGRAM = [
    'terima'   => ['label' => 'Disetujui komite', 'warna' => 'hijau'],
    'menunggu' => ['label' => 'Menunggu komite', 'warna' => 'abu'],
    'revisi'   => ['label' => 'Perlu revisi', 'warna' => 'emas'],
    'tolak'    => ['label' => 'Ditolak', 'warna' => 'merah'],
];

function program_aktif(): bool
{
    static $aktif = null;
    if ($aktif === null) {
        $aktif = integrasi_aktif() && (int) val("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = 'kinerja_tugas_program'", [], 0) === 1;
    }
    return $aktif;
}

function program_periode(): ?array
{
    return row("SELECT * FROM sirkat_periode WHERE status = 'aktif' ORDER BY tahun DESC LIMIT 1");
}

function program_admin(): bool
{
    return (string) (user()['peran_kode'] ?? '') === 'admin';
}

/** Unit SIM Kinerja yang dipimpin pengguna. */
function program_unit_dipimpin(): array
{
    $u = user();
    if (!$u || !in_array((string) $u['peran_kode'], PERAN_PEMILIK_RKAT, true)) {
        return [];
    }
    $awal = $u['unit_id'] ? [(int) $u['unit_id']] : [];
    foreach (rows('SELECT unit_id FROM kinerja_unit_tambahan WHERE pengguna_id = ?', [uid()]) as $r) {
        $awal[] = (int) $r['unit_id'];
    }
    // sub-unit tanpa pimpinan ikut dikelola pimpinan unit di atasnya
    $berpimpinan = array_map('intval', array_column(rows(
        'SELECT DISTINCT p.unit_id FROM kinerja_pengguna p JOIN kinerja_peran r ON r.id = p.peran_id
          WHERE p.aktif = 1 AND p.unit_id IS NOT NULL AND r.kode IN (' . in_placeholder(PERAN_PEMILIK_RKAT) . ')
          UNION SELECT unit_id FROM kinerja_unit_tambahan', PERAN_PEMILIK_RKAT), 'unit_id'));
    $anak = [];
    foreach (rows('SELECT id, induk_id FROM kinerja_unit WHERE aktif = 1') as $r) {
        $anak[(int) ($r['induk_id'] ?? 0)][] = (int) $r['id'];
    }
    $hasil = array_values(array_unique($awal));
    $antre = $hasil;
    while ($antre) {
        foreach ($anak[array_shift($antre)] ?? [] as $a) {
            if (!in_array($a, $hasil, true) && !in_array($a, $berpimpinan, true)) {
                $hasil[] = $a;
                $antre[] = $a;
            }
        }
    }
    return $hasil;
}

/** Unit SIRKAT yang programnya dimiliki pengguna (hanya yang benar-benar punya program periode aktif). */
function program_unit_sirkat(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $periode = program_periode();
    if (!$periode || !program_aktif()) {
        return $cache = [];
    }
    $dasar = 'SELECT DISTINCT su.id, su.nama FROM sirkat_unit su
                JOIN sirkat_rkat r ON r.unit_id = su.id AND r.periode_id = ?
                JOIN sirkat_rkat_program rp ON rp.rkat_id = r.id';
    $per = (int) $periode['id'];
    if (program_admin()) {
        return $cache = array_column(rows("$dasar ORDER BY su.nama", [$per]), 'nama', 'id');
    }
    $syarat = [];
    $param = [$per];
    $unit = program_unit_dipimpin();
    if ($unit) {
        $syarat[] = 'su.id IN (SELECT s.unit_modul_id FROM int_peta_unit k
                        JOIN int_peta_unit s ON s.core_unit_id = k.core_unit_id AND s.modul_kode = \'sirkat\'
                       WHERE k.modul_kode = \'kinerja\' AND k.unit_modul_id IN (' . in_placeholder($unit) . '))';
        $param = array_merge($param, $unit);
    }
    // akun SIRKAT milik orang yang sama yang tercatat sebagai pembuat RKAT
    $syarat[] = 'r.dibuat_oleh IN (SELECT b.akun_modul_id FROM core_akses_modul a
                    JOIN core_modul ma ON ma.id = a.modul_id AND ma.kode = \'kinerja\'
                    JOIN core_akses_modul b ON b.pengguna_id = a.pengguna_id
                    JOIN core_modul mb ON mb.id = b.modul_id AND mb.kode = \'sirkat\'
                   WHERE a.akun_modul_id = ?)';
    $param[] = uid();
    return $cache = array_column(rows("$dasar WHERE " . implode(' OR ', $syarat) . ' ORDER BY su.nama', $param), 'nama', 'id');
}

/**
 * Unit milik pengguna dikelompokkan menurut induknya, urutannya sama dengan pilihan unit di SIRKAT:
 * Rektorat paling atas, templat fakultas paling bawah. [induk => [id => nama]]
 */
function program_unit_per_induk(array $unit): array
{
    if (!$unit) {
        return [];
    }
    $kelompok = [];
    foreach (rows('SELECT id, nama, induk FROM sirkat_unit WHERE id IN (' . in_placeholder(array_keys($unit)) . ') ORDER BY nama', array_keys($unit)) as $u) {
        $kelompok[trim((string) $u['induk']) ?: 'Lainnya'][(int) $u['id']] = $u['nama'];
    }
    $bobot = static fn(string $n): int => $n === 'Rektorat & Unit Universitas' ? 0 : ($n === 'Templat Unit Fakultas (belum ditetapkan)' ? 2 : 1);
    uksort($kelompok, static fn($a, $b): int => [$bobot((string) $a), $a] <=> [$bobot((string) $b), $b]);
    return $kelompok;
}

/** Program periode aktif menurut syarat tambahan, lengkap dengan tanggal pelaksanaan. */
function program_rows(string $syarat, array $param): array
{
    $periode = program_periode();
    if (!$periode) {
        return [];
    }
    return rows(
        "SELECT rp.id, rp.urut, COALESCE(NULLIF(rp.kode_program, ''), rp.kode_renop) AS kode, rp.program,
                rp.indikator_keluaran, rp.status_komite, rp.jadwal, r.unit_id AS sirkat_unit_id, su.nama AS unit_nama,
                rp.kode_renop, rp.kode_program, rp.baseline, rp.mekanisme, rp.kpi, rp.pic_program, rp.lama_jam,
                rp.rekomendasi, rp.catatan_komite, t.mulai, t.selesai, t.perkiraan, t.tanggal_semua, t.tanggal_tanda
           FROM sirkat_rkat_program rp
           JOIN sirkat_rkat r ON r.id = rp.rkat_id AND r.periode_id = ?
           JOIN sirkat_unit su ON su.id = r.unit_id
           LEFT JOIN (SELECT program_id, MIN(tanggal) AS mulai, MAX(tanggal) AS selesai, MAX(perkiraan) AS perkiraan,
                             GROUP_CONCAT(tanggal ORDER BY tanggal) AS tanggal_semua,
                             GROUP_CONCAT(CONCAT(tanggal, IF(perkiraan, '*', '')) ORDER BY tanggal) AS tanggal_tanda
                        FROM sirkat_program_tanggal GROUP BY program_id) t ON t.program_id = rp.id
          WHERE $syarat ORDER BY su.nama, rp.urut, rp.id",
        array_merge([(int) $periode['id']], $param)
    );
}

/**
 * Rincian biaya (RAB) per program seperti menu Ringkasan SIRKAT, dikelompokkan menurut kegiatan.
 * [program_id => ['total'=>, 'pakai_kegiatan'=>, 'grup'=>[['huruf'=>, 'nama'=>, 'item'=>[...]]]]]
 */
function program_rincian(array $programIds): array
{
    if (!$programIds) {
        return [];
    }
    $hasil = [];
    foreach (rows(
        'SELECT ri.program_id, ri.uraian, ri.volume, ri.satuan, ri.harga_satuan, ri.frekuensi, ri.jumlah, ri.catatan,
                s.kategori AS sbm_kategori
           FROM sirkat_rab_item ri LEFT JOIN sirkat_ref_sbm s ON s.id = ri.sbm_id
          WHERE ri.program_id IN (' . in_placeholder($programIds) . ')
          ORDER BY ri.program_id, ri.urut, ri.id', $programIds
    ) as $it) {
        $pid = (int) $it['program_id'];
        // nama kegiatan disimpan SIRKAT di awal catatan item: [[Kegiatan: ...]]
        $nama = preg_match('/^\[\[Kegiatan:\s*(.*?)\s*\]\]/su', (string) $it['catatan'], $m) ? trim($m[1]) : '';
        $it['at_cost'] = stripos((string) $it['sbm_kategori'], 'AT COST') !== false;
        $hasil[$pid] ??= ['total' => 0.0, 'grup' => []];
        $hasil[$pid]['total'] += (float) $it['jumlah'];
        $kunci = mb_strtolower($nama);
        $hasil[$pid]['grup'][$kunci] ??= ['nama' => $nama, 'item' => []];
        $hasil[$pid]['grup'][$kunci]['item'][] = $it;
    }
    foreach ($hasil as &$p) {
        $p['pakai_kegiatan'] = count($p['grup']) > 1 || array_key_first($p['grup']) !== '';
        $p['grup'] = array_values($p['grup']);
        $ke = 0;
        foreach ($p['grup'] as &$g) {
            $g['huruf'] = $g['nama'] !== '' ? chr(65 + $ke++ % 26) : '';
        }
        unset($g);
    }
    unset($p);
    return $hasil;
}

function program_dimiliki(int $unitSirkat = 0): array
{
    $unit = array_keys(program_unit_sirkat());
    if ($unitSirkat && in_array($unitSirkat, $unit, true)) {
        $unit = [$unitSirkat];
    }
    return $unit ? program_rows('r.unit_id IN (' . in_placeholder($unit) . ')', $unit) : [];
}

/** Pekerjaan yang dibagikan kepada pengguna. */
function program_tugas_saya(): array
{
    if (!program_aktif()) {
        return [];
    }
    return rows(
        "SELECT tg.*, COALESCE(NULLIF(rp.kode_program, ''), rp.kode_renop) AS kode, rp.program, rp.indikator_keluaran,
                p.nama AS pemberi_nama,
                (SELECT COUNT(*) FROM int_tautan_program it JOIN kinerja_kegiatan k ON k.id = it.objek_id
                  WHERE it.objek = 'kegiatan' AND it.sirkat_program_id = tg.sirkat_program_id AND k.pengguna_id = tg.penerima_id) AS jml_kerja
           FROM kinerja_tugas_program tg
           JOIN sirkat_rkat_program rp ON rp.id = tg.sirkat_program_id
           JOIN kinerja_pengguna p ON p.id = tg.pemberi_id
          WHERE tg.penerima_id = ?
          ORDER BY (tg.status = 'selesai'), tg.tenggat IS NULL, tg.tenggat, tg.id DESC",
        [uid()]
    );
}

/** Pekerjaan yang diterima, dalam bentuk butir lonceng notifikasi. 'baru' = belum dilihat penerimanya. */
function program_notifikasi(int $penggunaId): array
{
    if (!program_aktif() || $penggunaId <= 0) {
        return [];
    }
    $hasil = [];
    foreach (rows(
        "SELECT tg.id, tg.uraian, tg.tenggat, tg.dilihat_pada, COALESCE(tg.diubah, tg.dibuat) AS waktu,
                p.nama AS pemberi_nama, rp.program
           FROM kinerja_tugas_program tg
           JOIN sirkat_rkat_program rp ON rp.id = tg.sirkat_program_id
           JOIN kinerja_pengguna p ON p.id = tg.pemberi_id
          WHERE tg.penerima_id = ? AND tg.pemberi_id <> tg.penerima_id AND (tg.dilihat_pada IS NULL OR tg.status <> 'selesai')
          ORDER BY (tg.dilihat_pada IS NULL) DESC, tg.id DESC LIMIT 5",
        [$penggunaId]
    ) as $r) {
        $hasil[] = [
            // waktu ikut dalam id agar pembagian ulang diumumkan lagi
            'id'     => 'tg-' . $r['id'] . '-' . strtotime($r['waktu']),
            'judul'  => 'Pekerjaan: ' . mb_strimwidth($r['uraian'], 0, 70, '…') . ' — ' . mb_strimwidth($r['program'], 0, 70, '…'),
            'waktu'  => tanggal_pendek(substr($r['waktu'], 0, 10)) . ' · ' . substr($r['waktu'], 11, 5),
            'tempat' => 'dari ' . $r['pemberi_nama'] . ($r['tenggat'] ? ' · tenggat ' . tanggal_pendek($r['tenggat']) : ''),
            'baru'   => $r['dilihat_pada'] === null,
            'url'    => url('program'),
            'jenis'  => 'tugas',
        ];
    }
    return $hasil;
}

function program_tandai_dilihat(int $penggunaId): void
{
    if (program_aktif()) {
        q('UPDATE kinerja_tugas_program SET dilihat_pada = NOW() WHERE penerima_id = ? AND dilihat_pada IS NULL', [$penggunaId]);
    }
}

/** [program_id => daftar penugasan] */
function program_pembagian(array $programIds): array
{
    if (!$programIds) {
        return [];
    }
    $hasil = [];
    foreach (rows(
        'SELECT tg.*, p.nama AS penerima_nama FROM kinerja_tugas_program tg JOIN kinerja_pengguna p ON p.id = tg.penerima_id
          WHERE tg.sirkat_program_id IN (' . in_placeholder($programIds) . ') ORDER BY p.nama', $programIds
    ) as $r) {
        $hasil[(int) $r['sirkat_program_id']][] = $r;
    }
    return $hasil;
}

/** [program_id => daftar catatan harian yang ditautkan] (draft tidak disertakan). */
function program_pekerjaan(array $programIds): array
{
    if (!$programIds) {
        return [];
    }
    $hasil = [];
    foreach (rows(
        "SELECT it.sirkat_program_id, k.id, k.tanggal, k.judul, k.status, k.jam_mulai, k.jam_selesai, k.pengguna_id, k.tautan_bukti, p.nama
           FROM int_tautan_program it
           JOIN kinerja_kegiatan k ON k.id = it.objek_id
           JOIN kinerja_pengguna p ON p.id = k.pengguna_id
          WHERE it.objek = 'kegiatan' AND it.sirkat_program_id IN (" . in_placeholder($programIds) . ')' . sql_bukan_draft('k.id') . '
          ORDER BY k.tanggal DESC, k.id DESC', $programIds
    ) as $r) {
        $hasil[(int) $r['sirkat_program_id']][] = $r;
    }
    return $hasil;
}

/** Tautan dokumen dari catatan harian yang sudah diverifikasi atasan (alamat yang sama hanya sekali). */
function program_dokumen(array $catatan): array
{
    $hasil = [];
    foreach ($catatan as $k) {
        $url = trim((string) $k['tautan_bukti']);
        if ($k['status'] === 'disetujui' && $url !== '' && tautan_sah($url)) {
            $hasil[$url] ??= $k;
        }
    }
    return $hasil;
}

/** Isi dua sel tabel Program RKAT: [status selesai, link dokumen]. Link tampil setelah statusnya Selesai. */
function program_sel_selesai(array $penugasan, array $catatan): array
{
    $st = program_status_pelaksanaan($penugasan, $catatan);
    if ($st !== 'selesai') {
        return [$st === 'menunggu' ? lencana_dari(STATUS_PELAKSANAAN, $st) : '<span class="lemah">-</span>', '<span class="lemah">-</span>'];
    }
    $taut = '';
    $no = 0;
    foreach (program_dokumen($catatan) as $url => $k) {
        $taut .= '<div class="rk-dok"><a href="' . e($url) . '" target="_blank" rel="noopener noreferrer" title="'
            . e(tanggal_pendek($k['tanggal']) . ' · ' . $k['nama'] . ' · ' . $k['judul']) . '">' . ikon('tautan', 13) . ' Dokumen ' . (++$no) . '</a></div>';
    }
    return [lencana_dari(STATUS_PELAKSANAAN, $st), $taut !== '' ? $taut : '<span class="lemah">Tidak ada tautan</span>'];
}

const STATUS_PELAKSANAAN = [
    'selesai'  => ['label' => 'Selesai', 'warna' => 'hijau'],
    'menunggu' => ['label' => 'Menunggu verifikasi', 'warna' => 'emas'],
    'jalan'    => ['label' => 'Sedang dikerjakan', 'warna' => 'biru'],
    'belum'    => ['label' => 'Belum dikerjakan', 'warna' => 'abu'],
    'kosong'   => ['label' => 'Belum dibagikan', 'warna' => 'abu'],
];

/**
 * Status pelaksanaan satu program dari penugasan dan catatan harian (tidak mengubah apa pun di SIRKAT).
 * Selesai = semua orang yang ditugaskan menandai selesai DAN masing-masing punya catatan yang sudah
 * diverifikasi atasan, tanpa catatan mereka yang masih menunggu atau diminta revisi. Selama verifikasi
 * belum lengkap statusnya "Menunggu verifikasi".
 */
function program_status_pelaksanaan(array $penugasan, array $catatan): string
{
    $status = array_column($penugasan, 'status');
    if ($status && count(array_keys($status, 'selesai', true)) === count($status)) {
        foreach ($penugasan as $t) {
            $milik = array_filter($catatan, static fn(array $k): bool => (int) $k['pengguna_id'] === (int) $t['penerima_id']);
            $s = array_column($milik, 'status');
            if (!in_array('disetujui', $s, true) || array_diff($s, ['disetujui'])) {
                return 'menunggu';
            }
        }
        return 'selesai';
    }
    if ($catatan || array_intersect($status, ['dikerjakan', 'selesai'])) {
        return 'jalan';
    }
    return $status ? 'belum' : 'kosong';
}

/** Program yang status pekerjaannya boleh ditandai pengguna: yang ditugaskan kepadanya atau milik unit yang dipimpinnya. */
function program_bisa_ditandai(): array
{
    if (!program_aktif()) {
        return ['boleh' => [], 'selesai' => []];
    }
    $tugas = program_tugas_saya();
    $boleh = array_map('intval', array_column($tugas, 'sirkat_program_id'));
    $selesai = [];
    foreach ($tugas as $t) {
        if ($t['status'] === 'selesai') {
            $selesai[] = (int) $t['sirkat_program_id'];
        }
    }
    $unit = array_keys(program_unit_sirkat());
    $periode = program_periode();
    if ($unit && $periode) {
        $boleh = array_merge($boleh, array_map('intval', array_column(rows(
            'SELECT rp.id FROM sirkat_rkat_program rp JOIN sirkat_rkat r ON r.id = rp.rkat_id
              WHERE r.periode_id = ? AND r.unit_id IN (' . in_placeholder($unit) . ')',
            array_merge([(int) $periode['id']], $unit)
        ), 'id')));
    }
    return ['boleh' => array_values(array_unique($boleh)), 'selesai' => $selesai];
}

/**
 * Dipanggil setelah catatan harian yang tertaut program dikirim (bukan draft). Penerima tugas: status naik ke
 * "dikerjakan" atau "selesai". Pimpinan unit yang mengerjakan sendiri dicatat sebagai pelaksananya.
 */
function program_catat_status(int $programId, bool $selesai, string $uraian): void
{
    if (!program_aktif() || $programId <= 0) {
        return;
    }
    $saya = uid();
    $tg = row('SELECT id, status FROM kinerja_tugas_program WHERE sirkat_program_id = ? AND penerima_id = ?', [$programId, $saya]);
    if ($tg) {
        $baru = $selesai ? 'selesai' : ($tg['status'] === 'baru' ? 'dikerjakan' : $tg['status']);
        if ($baru !== $tg['status']) {
            q('UPDATE kinerja_tugas_program SET status = ?, diubah = NOW(), dilihat_pada = COALESCE(dilihat_pada, NOW()) WHERE id = ?', [$baru, $tg['id']]);
            catat_log('status_program', 'program', $programId, $baru);
        }
        return;
    }
    $p = program_rows('rp.id = ?', [$programId])[0] ?? null;
    if (!$p || !isset(program_unit_sirkat()[(int) $p['sirkat_unit_id']])) {
        return; // bukan pelaksana resmi: catatannya tetap menjadi bukti, tanpa menandai status
    }
    q('INSERT INTO kinerja_tugas_program (sirkat_program_id, pemberi_id, penerima_id, uraian, status, dilihat_pada) VALUES (?, ?, ?, ?, ?, NOW())',
      [$programId, $saya, $saya, mb_substr($uraian !== '' ? $uraian : 'Dikerjakan sendiri', 0, 1000), $selesai ? 'selesai' : 'dikerjakan']);
    catat_log('status_program', 'program', $programId, $selesai ? 'selesai' : 'dikerjakan');
}

function program_punya_menu(): bool
{
    static $punya = null;
    if ($punya === null) {
        $punya = program_aktif() && uid() && (program_unit_sirkat()
            || (int) val('SELECT COUNT(*) FROM kinerja_tugas_program WHERE penerima_id = ?', [uid()], 0) > 0);
    }
    return $punya;
}

/** Bawahan yang boleh diberi pekerjaan. */
function program_calon_penerima(): array
{
    $ids = tim_ids();
    if (!$ids) {
        return [];
    }
    return rows(
        "SELECT p.id, p.nama, p.jabatan, un.nama AS unit_nama
           FROM kinerja_pengguna p JOIN kinerja_peran r ON r.id = p.peran_id LEFT JOIN kinerja_unit un ON un.id = p.unit_id
          WHERE p.aktif = 1 AND r.kode <> 'admin' AND p.id IN (" . in_placeholder($ids) . ')
          ORDER BY un.urut, un.nama, p.nama', $ids
    );
}

/** Boleh membagikan program: pemilik programnya, atau penerima tugas yang meneruskannya ke bawahan. */
function program_boleh_bagikan(int $programId): bool
{
    if (!program_aktif() || $programId <= 0) {
        return false;
    }
    $p = program_rows('rp.id = ?', [$programId])[0] ?? null;
    if (!$p || $p['status_komite'] === 'tolak') {
        return false;
    }
    return isset(program_unit_sirkat()[(int) $p['sirkat_unit_id']])
        || (int) val('SELECT COUNT(*) FROM kinerja_tugas_program WHERE sirkat_program_id = ? AND penerima_id = ?', [$programId, uid()], 0) > 0;
}

/**
 * Dipanggil setelah catatan harian dihapus atau tidak lagi terkait program. Bila pengguna itu tidak punya
 * catatan lain pada program tersebut, status penugasannya kembali "Baru" (pelaksana mandiri dihapus).
 */
function program_selaraskan_status(int $programId, int $penggunaId): void
{
    if (!program_aktif() || $programId <= 0 || $penggunaId <= 0) {
        return;
    }
    $ada = (int) val("SELECT COUNT(*) FROM int_tautan_program t JOIN kinerja_kegiatan k ON k.id = t.objek_id
                       WHERE t.objek = 'kegiatan' AND t.sirkat_program_id = ? AND k.pengguna_id = ?" . sql_bukan_draft('k.id'),
                     [$programId, $penggunaId], 0);
    if ($ada > 0) {
        return;
    }
    q('DELETE FROM kinerja_tugas_program WHERE sirkat_program_id = ? AND penerima_id = ? AND pemberi_id = penerima_id', [$programId, $penggunaId]);
    q("UPDATE kinerja_tugas_program SET status = 'baru', diubah = NOW() WHERE sirkat_program_id = ? AND penerima_id = ? AND status <> 'baru'", [$programId, $penggunaId]);
}

/** Hapus satu catatan harian beserta semua yang terkait dengannya (dipakai pegawai maupun atasan). */
function hapus_kegiatan_lengkap(array $kegiatan): void
{
    $id = (int) $kegiatan['id'];
    $programId = integrasi_program_kegiatan($id);
    q('DELETE FROM kinerja_kegiatan WHERE id = ?', [$id]);
    integrasi_hapus_kegiatan($id);
    hapus_foto_kegiatan($id);
    atur_kegiatan_draft($id, false);
    program_selaraskan_status($programId, (int) $kegiatan['pengguna_id']);
}

/** Pengingat muncul sekian hari (kalender) sebelum tanggal pelaksanaan. */
const PROGRAM_PENGINGAT_HARI = 3;

/**
 * Program yang perlu diingatkan kepada pengguna: tanggal "Waktu Pelaksanaan" tinggal paling lama 3 hari
 * atau sudah lewat, sedangkan statusnya belum Selesai. Sasarannya penerima penugasan (yang belum menandai
 * selesai) dan pimpinan unit pemilik program. Administrator hanya diingatkan untuk tugasnya sendiri.
 * [program_id => ['kode','program','unit','tanggal','selisih','perkiraan','status']]
 */
function program_pengingat(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $periode = program_aktif() && uid() ? program_periode() : null;
    if (!$periode) {
        return $cache = [];
    }
    $sudahSaya = [];
    $ids = [];
    foreach (program_tugas_saya() as $t) {
        $id = (int) $t['sirkat_program_id'];
        if ($t['status'] === 'selesai') {
            $sudahSaya[$id] = true;
        } else {
            $ids[$id] = $id;
        }
    }
    $unit = program_admin() ? [] : array_keys(program_unit_sirkat());
    if ($unit) {
        foreach (rows('SELECT rp.id FROM sirkat_rkat_program rp JOIN sirkat_rkat r ON r.id = rp.rkat_id
                        WHERE r.periode_id = ? AND r.unit_id IN (' . in_placeholder($unit) . ')', array_merge([(int) $periode['id']], $unit)) as $r) {
            $ids[(int) $r['id']] = (int) $r['id'];
        }
    }
    if (!$ids) {
        return $cache = [];
    }
    $ids = array_values($ids);
    $hariIni = new DateTimeImmutable('today');
    $batas = $hariIni->modify('+' . PROGRAM_PENGINGAT_HARI . ' days')->format('Y-m-d');
    $calon = [];
    foreach (program_rows('rp.id IN (' . in_placeholder($ids) . ") AND rp.status_komite <> 'tolak'", $ids) as $p) {
        $akanDatang = null;
        $lewat = null;
        foreach (array_filter(explode(',', (string) $p['tanggal_tanda'])) as $tanda) {
            $tgl = rtrim($tanda, '*');
            if ($tgl < $periode['mulai'] || $tgl > $batas) {
                continue;
            }
            if ($tgl >= $hariIni->format('Y-m-d')) {
                $akanDatang ??= $tanda;
            } else {
                $lewat = $tanda;
            }
        }
        $pilih = $akanDatang ?? $lewat;
        if ($pilih !== null) {
            $calon[(int) $p['id']] = $p + ['jatuh' => $pilih];
        }
    }
    if (!$calon) {
        return $cache = [];
    }
    $pembagian = program_pembagian(array_keys($calon));
    $pekerjaan = program_pekerjaan(array_keys($calon));
    $hasil = [];
    foreach ($calon as $id => $p) {
        $status = program_status_pelaksanaan($pembagian[$id] ?? [], $pekerjaan[$id] ?? []);
        $milikUnit = in_array((int) $p['sirkat_unit_id'], $unit, true);
        if ($status === 'selesai' || (!$milikUnit && isset($sudahSaya[$id]))) {
            continue;
        }
        $tgl = rtrim($p['jatuh'], '*');
        $hasil[$id] = [
            'kode'      => (string) $p['kode'],
            'program'   => (string) $p['program'],
            'unit'      => (string) $p['unit_nama'],
            'tanggal'   => $tgl,
            'selisih'   => (int) $hariIni->diff(new DateTimeImmutable($tgl))->format('%r%a'),
            'perkiraan' => substr($p['jatuh'], -1) === '*',
            'status'    => $status,
        ];
    }
    uasort($hasil, static fn($a, $b) => [$a['selisih'] < 0, abs($a['selisih'])] <=> [$b['selisih'] < 0, abs($b['selisih'])]);
    return $cache = $hasil;
}

/** "H-3", "Hari ini", atau "Lewat 5 hari". */
function program_label_sisa(int $selisih): string
{
    return $selisih > 0 ? 'H-' . $selisih : ($selisih === 0 ? 'Hari ini' : 'Lewat ' . abs($selisih) . ' hari');
}

/** Butir ringkas di lonceng notifikasi (alarm ditangani kotak pengingat, bukan bunyi lonceng). */
function program_pengingat_lonceng(): array
{
    $daftar = program_pengingat();
    if (!$daftar) {
        return [];
    }
    $pertama = reset($daftar);
    return [[
        'id' => 'pr-' . date('Ymd'), 'judul' => count($daftar) . ' program RKAT harap segera diselesaikan',
        'waktu' => program_label_sisa($pertama['selisih']) . ' · ' . tanggal_pendek($pertama['tanggal']),
        'tempat' => mb_strimwidth($pertama['program'], 0, 60, '…'), 'baru' => false, 'url' => url('program'), 'jenis' => 'pengingat',
    ]];
}

/** Kotak pengingat + alarm, disisipkan di setiap halaman modul. */
function program_pengingat_html(): string
{
    $daftar = program_pengingat();
    if (!$daftar) {
        return '';
    }
    $s = '<div class="pr-latar no-cetak" id="pengingatRkat" hidden><div class="pr-kotak" role="alertdialog" aria-labelledby="prJudul">'
        . '<div class="pr-kepala">' . ikon('lonceng', 22) . '<div><h2 id="prJudul">Pengingat program RKAT</h2>'
        . '<p>' . count($daftar) . ' program belum selesai. Harap program ini dapat diselesaikan.</p></div></div><ul class="pr-daftar">';
    foreach (array_slice($daftar, 0, 8, true) as $p) {
        $s .= '<li><span class="pr-sisa' . ($p['selisih'] < 0 ? ' lewat' : '') . '">' . e(program_label_sisa($p['selisih'])) . '</span>'
            . '<div><b>' . e($p['program']) . '</b><small>' . e($p['kode']) . ' · ' . e($p['unit']) . ' · ' . e(tanggal_id($p['tanggal']))
            . ($p['perkiraan'] ? ' (perkiraan)' : '') . ' · ' . e(STATUS_PELAKSANAAN[$p['status']]['label']) . '</small></div></li>';
    }
    $s .= '</ul>';
    if (count($daftar) > 8) {
        $s .= '<p class="pr-lain">dan ' . (count($daftar) - 8) . ' program lainnya di menu Program RKAT.</p>';
    }
    $s .= '<p class="pr-petunjuk" data-pengingat="petunjuk" hidden>Klik di mana saja pada kotak ini untuk membunyikan alarm.</p>'
        . '<div class="pr-aksi"><button type="button" class="btn btn-garis" data-pengingat="diam">Matikan alarm</button>'
        . '<button type="button" class="btn btn-garis" data-pengingat="tunda">Ingatkan 1 jam lagi</button>'
        . '<button type="button" class="btn btn-garis" data-pengingat="mengerti">Sudah saya lihat</button>'
        . '<a class="btn btn-utama" data-pengingat="buka" href="' . e(url('program')) . '">Buka Program RKAT</a></div></div></div>';
    $data = ['pengguna' => uid(), 'tanda' => implode('-', array_keys($daftar))];
    return $s . '<script type="application/json" id="dataPengingat">' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
        . '<script src="' . e(aset('assets/js/pengingat.js')) . '"></script>';
}

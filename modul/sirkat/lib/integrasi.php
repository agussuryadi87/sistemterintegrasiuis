<?php
/**
 * INTEGRASI SIRKAT ⇄ SIM KINERJA (Sistem Terintegrasi UIS) — sisi SIRKAT, hanya MEMBACA.
 *
 * Bukti kinerja program = catatan kegiatan harian pegawai (kinerja_kegiatan) yang ditautkan ke program
 * lewat tabel lintas modul int_tautan_program (objek = 'kegiatan'). SIRKAT tidak menulis tabel SIM Kinerja.
 * Aman dipanggil walau modul kinerja / tabel integrasi tidak ada (hasil kosong).
 */

function bukti_kinerja_aktif(): bool
{
    static $aktif = null;
    if ($aktif === null) {
        try {
            $aktif = (int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                                 AND table_name IN ('int_tautan_program', 'kinerja_kegiatan', 'kinerja_pengguna')", [], 0) === 3;
        } catch (Throwable $e) {
            $aktif = false;
        }
    }
    return $aktif;
}

/** Syarat SQL: catatan yang masih draft di SIM Kinerja (belum dikirim) bukan bukti kinerja. Hanya membaca. */
function bukti_tanpa_draft(): string
{
    $berkas = dirname(__DIR__, 2) . '/kinerja/uploads/kegiatan/draft.json';
    $isi = is_file($berkas) ? json_decode((string) @file_get_contents($berkas), true) : null;
    $ids = is_array($isi) ? array_filter(array_map('intval', array_keys($isi))) : [];
    return $ids ? ' AND k.id NOT IN (' . implode(',', $ids) . ')' : '';
}

/**
 * Ringkasan bukti kinerja per program: [program_id => ['total'=>, 'disetujui'=>, 'jam'=>, 'pegawai'=>, 'tw'=>[1=>n..4=>n]]].
 * Triwulan dihitung dari tanggal kegiatan relatif terhadap awal periode (TW1 = 3 bulan pertama, dst).
 */
function bukti_kinerja_ringkas(array $programIds, string $mulaiPeriode): array
{
    $programIds = array_values(array_filter(array_map('intval', $programIds)));
    if (!bukti_kinerja_aktif() || !$programIds) {
        return [];
    }
    $hasil = [];
    $pegawai = [];
    foreach (rows(
        'SELECT t.sirkat_program_id AS pid, k.pengguna_id, k.status, k.tanggal,
                TIME_TO_SEC(TIMEDIFF(k.jam_selesai, k.jam_mulai)) / 3600 AS jam
           FROM int_tautan_program t JOIN kinerja_kegiatan k ON k.id = t.objek_id
          WHERE t.objek = \'kegiatan\' AND t.sirkat_program_id IN (' . implode(',', array_fill(0, count($programIds), '?')) . ')' . bukti_tanpa_draft(),
        $programIds
    ) as $r) {
        $p = (int) $r['pid'];
        $hasil[$p] ??= ['total' => 0, 'disetujui' => 0, 'jam' => 0.0, 'pegawai' => 0, 'tw' => [1 => 0, 2 => 0, 3 => 0, 4 => 0]];
        $hasil[$p]['total']++;
        $hasil[$p]['disetujui'] += $r['status'] === 'disetujui' ? 1 : 0;
        $hasil[$p]['jam'] += max(0, (float) $r['jam']);
        $pegawai[$p][(int) $r['pengguna_id']] = true;
        $bulan = (int) ((strtotime($r['tanggal']) - strtotime($mulaiPeriode)) / (86400 * 30.4));
        $hasil[$p]['tw'][min(4, max(1, intdiv(max(0, $bulan), 3) + 1))]++;
    }
    foreach ($pegawai as $p => $ids) {
        $hasil[$p]['pegawai'] = count($ids);
    }
    return $hasil;
}

/** Kegiatan terbaru yang menjadi bukti sebuah program. */
function bukti_kinerja_daftar(int $programId, int $batas = 8): array
{
    if (!bukti_kinerja_aktif() || $programId <= 0) {
        return [];
    }
    return rows(
        'SELECT k.tanggal, k.judul, k.status, p.nama FROM int_tautan_program t
           JOIN kinerja_kegiatan k ON k.id = t.objek_id JOIN kinerja_pengguna p ON p.id = k.pengguna_id
          WHERE t.objek = \'kegiatan\' AND t.sirkat_program_id = ?' . bukti_tanpa_draft() . ' ORDER BY k.tanggal DESC, k.id DESC LIMIT ' . (int) $batas,
        [$programId]
    );
}

/** Blok HTML ringkas di bawah nama program pada tabel Monev. */
function bukti_kinerja_html(?array $r, int $programId): string
{
    if (!$r) {
        return '<div class="kecil lemah" title="Pegawai dapat memilih program ini saat mencatat kegiatan di SIM Kinerja">'
             . 'Bukti kinerja: belum ada</div>';
    }
    $tw = [];
    foreach ($r['tw'] as $no => $n) {
        $tw[] = 'TW' . $no . ': ' . $n;
    }
    $isi = '';
    foreach (bukti_kinerja_daftar($programId) as $k) {
        $isi .= '<li>' . e(date('d/m/Y', strtotime($k['tanggal']))) . ' — ' . e(mb_strimwidth($k['judul'], 0, 70, '…'))
              . ' <span class="lemah">(' . e($k['nama']) . ')</span></li>';
    }
    return '<details class="kecil" style="margin-top:4px"><summary style="cursor:pointer;color:#8a6a20;font-weight:600">'
         . 'Bukti kinerja: ' . (int) $r['total'] . ' kegiatan · ' . (int) $r['pegawai'] . ' pegawai · '
         . rtrim(rtrim(number_format($r['jam'], 1, ',', '.'), '0'), ',') . ' jam</summary>'
         . '<div class="lemah" style="margin:4px 0">' . e(implode(' · ', $tw)) . ' · terverifikasi ' . (int) $r['disetujui'] . '</div>'
         . '<ul style="margin:0 0 0 16px;padding:0">' . $isi . '</ul></details>';
}

/**
 * PIC dari SIM Kinerja: orang yang dipilih pada "Dibagikan kepada" (kinerja_tugas_program).
 * Hanya dibaca saat tampil; kolom pic_program yang diketik di SIRKAT tidak diubah.
 */
function pic_pembagian(int $programId): array
{
    static $peta = null;
    if ($peta === null) {
        $peta = [];
        try {
            foreach (rows('SELECT t.sirkat_program_id AS pid, p.nama FROM kinerja_tugas_program t
                             JOIN kinerja_pengguna p ON p.id = t.penerima_id ORDER BY p.nama') as $r) {
                $peta[(int) $r['pid']][] = (string) $r['nama'];
            }
        } catch (Throwable $e) {
            $peta = []; // modul kinerja tidak ada
        }
    }
    return $peta[$programId] ?? [];
}

/** Nama dari pembagian yang belum tertulis pada isian PIC SIRKAT. */
function pic_tambahan(array $p): array
{
    $isian = mb_strtolower((string) ($p['pic_program'] ?? ''));
    return array_values(array_filter(pic_pembagian((int) ($p['id'] ?? 0)),
        static fn(string $n): bool => $isian === '' || !str_contains($isian, mb_strtolower($n))));
}

/** PIC lengkap dalam satu teks: isian SIRKAT lalu penerima pembagian (dipisah titik koma). */
function pic_tampil(array $p): string
{
    return implode('; ', array_filter(array_merge([trim((string) ($p['pic_program'] ?? ''))], pic_tambahan($p)), 'strlen'));
}

<?php
/**
 * INTEGRASI SIM KINERJA ⇄ SIRKAT (Sistem Terintegrasi UIS)
 *
 * Pegawai memilih "Program RKAT terkait" saat mencatat kegiatan harian. Pilihan disimpan di tabel
 * lintas modul int_tautan_program (objek = 'kegiatan'), BUKAN di tabel SIRKAT maupun kolom baru
 * kinerja_kegiatan — sesuai aturan: modul tidak menulis tabel modul lain.
 *
 * Program yang ditawarkan = program RKAT unit pegawai pada periode SIRKAT yang mencakup tanggal kegiatan,
 * diperluas ke unit induk (mis. program Biro untuk staf bidang) dan sub-unit (untuk kepala biro).
 * Pemetaan unit memakai int_peta_unit → core_unit.
 *
 * Semua fungsi aman dipanggil walau tabel integrasi belum ada (mengembalikan nilai kosong).
 */

function integrasi_aktif(): bool
{
    static $aktif = null;
    if ($aktif === null) {
        try {
            $aktif = (int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                                 AND table_name IN ('int_tautan_program', 'int_peta_unit', 'sirkat_rkat_program', 'core_unit')", [], 0) === 4;
        } catch (Throwable $e) {
            $aktif = false;
        }
    }
    return $aktif;
}

/** Id unit inti (core_unit) yang relevan bagi unit SIM Kinerja: unit itu + induknya + turunannya (tanpa akar universitas). */
function integrasi_unit_inti(int $unitKinerjaId): array
{
    static $cache = [];
    if (isset($cache[$unitKinerjaId])) {
        return $cache[$unitKinerjaId];
    }
    $inti = (int) val("SELECT core_unit_id FROM int_peta_unit WHERE modul_kode = 'kinerja' AND unit_modul_id = ?", [$unitKinerjaId], 0);
    if (!$inti) {
        return $cache[$unitKinerjaId] = [];
    }
    $semua = rows('SELECT id, induk_id, jenis FROM core_unit WHERE aktif = 1');
    $induk = array_column($semua, 'induk_id', 'id');
    $jenis = array_column($semua, 'jenis', 'id');
    $hasil = [$inti];
    for ($u = (int) ($induk[$inti] ?? 0); $u && ($jenis[$u] ?? '') !== 'universitas'; $u = (int) ($induk[$u] ?? 0)) {
        $hasil[] = $u;
    }
    $antrean = [$inti];
    while ($antrean) {
        $u = array_shift($antrean);
        foreach ($induk as $id => $ind) {
            if ((int) $ind === $u && !in_array((int) $id, $hasil, true)) {
                $hasil[] = (int) $id;
                $antrean[] = (int) $id;
            }
        }
    }
    return $cache[$unitKinerjaId] = $hasil;
}

/** Posisi tiap unit inti menurut pohon unit SIM Kinerja (Rektorat → Lembaga → Biro → Fakultas): [core_unit_id => urutan]. */
function integrasi_peringkat_unit(): array
{
    static $hasil = null;
    if ($hasil !== null) {
        return $hasil;
    }
    $posisi = [];
    foreach (unit_semua() as $i => $u) {
        $posisi[(int) $u['id']] = $i;
    }
    $hasil = [];
    foreach (rows("SELECT unit_modul_id, core_unit_id FROM int_peta_unit WHERE modul_kode = 'kinerja'") as $r) {
        $c = (int) $r['core_unit_id'];
        $hasil[$c] = min($hasil[$c] ?? 9999, $posisi[(int) $r['unit_modul_id']] ?? 9999);
    }
    // unit inti tanpa padanan di SIM Kinerja mengikuti induknya
    $induk = array_column(rows('SELECT id, induk_id FROM core_unit'), 'induk_id', 'id');
    foreach ($induk as $id => $ind) {
        for ($u = (int) $ind, $n = 0; !isset($hasil[(int) $id]) && $u && $n < 10; $u = (int) ($induk[$u] ?? 0), $n++) {
            if (isset($hasil[$u])) {
                $hasil[(int) $id] = $hasil[$u];
            }
        }
    }
    return $hasil;
}

/**
 * Program RKAT yang boleh dipilih pegawai, dikelompokkan per unit SIRKAT.
 * @return array<string, array<int, array{id:int, kode:string, program:string}>>
 */
function integrasi_program_pilihan(int $unitKinerjaId, ?string $tanggal = null): array
{
    $grup = integrasi_program_pilihan_unit($unitKinerjaId, $tanggal);
    // program yang pekerjaannya dibagikan atasan kepada pengguna, walau milik unit lain
    $tugas = function_exists('program_tugas_saya') ? program_tugas_saya() : [];
    $ada = [];
    foreach ($grup as $daftar) {
        $ada += array_column($daftar, null, 'id');
    }
    foreach ($tugas as $t) {
        $id = (int) $t['sirkat_program_id'];
        if (!isset($ada[$id])) {
            $grup['Dibagikan oleh atasan'][] = $ada[$id] = ['id' => $id, 'kode' => (string) $t['kode'], 'program' => (string) $t['program']];
        }
    }
    return $grup;
}

function integrasi_program_pilihan_unit(int $unitKinerjaId, ?string $tanggal = null): array
{
    if (!integrasi_aktif() || $unitKinerjaId <= 0) {
        return [];
    }
    $unit = integrasi_unit_inti($unitKinerjaId);
    if (!$unit) {
        return [];
    }
    $tanggal = $tanggal && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) ? $tanggal : date('Y-m-d');
    $periode = (int) val("SELECT id FROM sirkat_periode WHERE ? BETWEEN mulai AND selesai ORDER BY tahun DESC LIMIT 1", [$tanggal], 0)
            ?: (int) val("SELECT id FROM sirkat_periode WHERE status = 'aktif' ORDER BY tahun DESC LIMIT 1", [], 0);
    if (!$periode) {
        return [];
    }
    $daftar = rows(
        'SELECT rp.id, COALESCE(NULLIF(rp.kode_program, \'\'), rp.kode_renop) AS kode, rp.program, cu.nama AS unit, cu.id AS core_id
           FROM sirkat_rkat_program rp
           JOIN sirkat_rkat r     ON r.id = rp.rkat_id AND r.periode_id = ?
           JOIN int_peta_unit p   ON p.modul_kode = \'sirkat\' AND p.unit_modul_id = r.unit_id
           JOIN core_unit cu      ON cu.id = p.core_unit_id
          WHERE p.core_unit_id IN (' . in_placeholder($unit) . ') AND rp.status_komite <> \'tolak\'
          ORDER BY cu.nama, rp.urut, rp.id',
        array_merge([$periode], $unit)
    );
    // urutan unit: Rektorat, Lembaga, Biro, Fakultas, lalu unit di bawahnya (usort stabil, urutan program tetap)
    $peringkat = integrasi_peringkat_unit();
    usort($daftar, static fn($a, $b) => [$peringkat[(int) $a['core_id']] ?? 9999, $a['unit']] <=> [$peringkat[(int) $b['core_id']] ?? 9999, $b['unit']]);
    $grup = [];
    foreach ($daftar as $d) {
        $grup[$d['unit']][] = ['id' => (int) $d['id'], 'kode' => (string) $d['kode'], 'program' => (string) $d['program']];
    }
    return $grup;
}

/** Program yang saat ini tertaut ke sebuah kegiatan (atau 0). */
function integrasi_program_kegiatan(int $kegiatanId): int
{
    if (!integrasi_aktif() || $kegiatanId <= 0) {
        return 0;
    }
    return (int) val("SELECT sirkat_program_id FROM int_tautan_program WHERE objek = 'kegiatan' AND objek_id = ? ORDER BY id LIMIT 1",
                     [$kegiatanId], 0);
}

/** Program tertaut untuk banyak kegiatan sekaligus: [kegiatan_id => ['kode' =>, 'program' =>]]. */
function integrasi_program_banyak(array $kegiatanIds): array
{
    $kegiatanIds = array_values(array_filter(array_map('intval', $kegiatanIds)));
    if (!integrasi_aktif() || !$kegiatanIds) {
        return [];
    }
    $hasil = [];
    foreach (rows('SELECT t.objek_id, COALESCE(NULLIF(rp.kode_program, \'\'), rp.kode_renop) AS kode, rp.program
                     FROM int_tautan_program t JOIN sirkat_rkat_program rp ON rp.id = t.sirkat_program_id
                    WHERE t.objek = \'kegiatan\' AND t.objek_id IN (' . in_placeholder($kegiatanIds) . ')', $kegiatanIds) as $r) {
        $hasil[(int) $r['objek_id']] = ['kode' => $r['kode'], 'program' => $r['program']];
    }
    return $hasil;
}

/**
 * Simpan / lepas tautan kegiatan → program. Program hanya diterima bila memang ada dalam pilihan unit pegawai.
 * @return bool false bila program yang dikirim tidak sah (tautan lama tetap dilepas)
 */
function integrasi_simpan_kegiatan(int $kegiatanId, int $programId, int $unitKinerjaId, string $tanggal, int $olehId): bool
{
    if (!integrasi_aktif() || $kegiatanId <= 0) {
        return true;
    }
    q("DELETE FROM int_tautan_program WHERE objek = 'kegiatan' AND objek_id = ?", [$kegiatanId]);
    if ($programId <= 0) {
        return true;
    }
    // program milik unit yang dipimpin atau yang ditugaskan (daftar menu Program RKAT) selalu sah
    $sah = function_exists('program_bisa_ditandai') && in_array($programId, program_bisa_ditandai()['boleh'], true);
    foreach ($sah ? [] : integrasi_program_pilihan($unitKinerjaId, $tanggal) as $daftar) {
        foreach ($daftar as $p) {
            if ($p['id'] === $programId) {
                $sah = true;
                break 2;
            }
        }
    }
    if (!$sah) {
        return false;
    }
    insert('int_tautan_program', [
        'sirkat_program_id' => $programId,
        'objek'             => 'kegiatan',
        'objek_id'          => $kegiatanId,
        'catatan'           => 'Dipilih pegawai saat mencatat kegiatan',
        'dibuat_oleh'       => null, // kolom merujuk core_pengguna; pencatat ada di kinerja_kegiatan.pengguna_id
    ]);
    return true;
}

function integrasi_hapus_kegiatan(int $kegiatanId): void
{
    if (integrasi_aktif() && $kegiatanId > 0) {
        q("DELETE FROM int_tautan_program WHERE objek = 'kegiatan' AND objek_id = ?", [$kegiatanId]);
    }
}

/** Medan formulir "Program RKAT terkait". Kosong (tidak tampil) bila unit pegawai belum punya program. */
function medan_program_rkat(string $idMedan, int $terpilih, int $unitKinerjaId, ?string $tanggal = null): string
{
    $grup = integrasi_program_pilihan($unitKinerjaId, $tanggal);
    if (!$grup) {
        return '';
    }
    $s = '<div class="form-baris">'
       . '<label class="fl" for="' . e($idMedan) . '">Program RKAT terkait <span class="lemah">(opsional)</span></label>'
       . '<select id="' . e($idMedan) . '" name="sirkat_program_id"><option value="">— Tidak terkait program RKAT —</option>';
    foreach ($grup as $unit => $daftar) {
        $s .= '<optgroup label="' . e($unit) . '">';
        foreach ($daftar as $p) {
            $teks = $p['kode'] . ' — ' . mb_strimwidth(preg_replace('/\s+/u', ' ', $p['program']), 0, 95, '…');
            $s .= '<option value="' . $p['id'] . '"' . ($p['id'] === $terpilih ? ' selected' : '') . '>' . e($teks) . '</option>';
        }
        $s .= '</optgroup>';
    }
    $s .= '</select><span class="bantu" style="display:block;font-size:.78rem;color:var(--teks-3);margin-top:4px">'
        . 'Menjadi bukti pelaksanaan program kerja unit di SIRKAT (monitoring &amp; evaluasi).</span>';
    // centang penyelesaian: hanya tampil untuk program yang ditugaskan kepada pengguna atau milik unit yang dipimpinnya
    $tanda = function_exists('program_bisa_ditandai') ? program_bisa_ditandai() : ['boleh' => [], 'selesai' => []];
    if ($tanda['boleh']) {
        $s .= '<label class="cek" id="' . e($idMedan) . 'Wadah" hidden style="margin-top:8px"><input type="checkbox" id="' . e($idMedan) . 'Selesai" name="program_selesai" value="1">'
            . '<span><b>Pekerjaan program ini sudah selesai</b><small id="' . e($idMedan) . 'Ket" style="display:block"></small></span></label>'
            . '<script nonce="' . e(csp_nonce()) . '">(function(){var s=document.getElementById(' . json_encode($idMedan) . '),w=document.getElementById(' . json_encode($idMedan . 'Wadah') . '),'
            . 'c=document.getElementById(' . json_encode($idMedan . 'Selesai') . '),k=document.getElementById(' . json_encode($idMedan . 'Ket') . '),'
            . 'boleh=' . json_encode($tanda['boleh']) . ',sudah=' . json_encode($tanda['selesai']) . ';'
            . 'function atur(){var id=parseInt(s.value,10)||0,ya=sudah.indexOf(id)>-1;w.hidden=boleh.indexOf(id)<0;c.checked=ya;c.disabled=ya||w.hidden;'
            . 'k.textContent=ya?"Sudah ditandai selesai. Statusnya dapat diubah di menu Program RKAT.":"Biarkan kosong bila masih berjalan. Program tercatat Selesai setelah atasan memverifikasi catatan.";}'
            . 's.addEventListener("change",atur);atur();})();</script>';
    }
    return $s . '</div>';
}

/**
 * Isian khusus jenis pekerjaan "Program RKAT": pilihan program persis seperti isi menu Program RKAT
 * (ditugaskan kepada pengguna atau milik unit yang dipimpinnya) beserta ringkasan programnya.
 */
function medan_program_kerja(string $idMedan, int $terpilih, string $idJudul): string
{
    if (!function_exists('program_bisa_ditandai')) {
        return '';
    }
    $tanda = program_bisa_ditandai();
    if (!$tanda['boleh']) {
        return '';
    }
    $tugas = [];
    foreach (program_tugas_saya() as $t) {
        $tugas[(int) $t['sirkat_program_id']] = $t;
    }
    $rincian = program_rincian($tanda['boleh']);
    $data = [];
    $grup = [];
    $urutGrup = [];
    $peringkat = integrasi_peringkat_unit();
    $inti = array_column(rows("SELECT unit_modul_id, core_unit_id FROM int_peta_unit WHERE modul_kode = 'sirkat'"), 'core_unit_id', 'unit_modul_id');
    foreach (program_rows('rp.id IN (' . in_placeholder($tanda['boleh']) . ") AND rp.status_komite <> 'tolak'", $tanda['boleh']) as $p) {
        $id = (int) $p['id'];
        $t = $tugas[$id] ?? null;
        $jadwal = $p['mulai'] ? tanggal_id($p['mulai']) . ($p['selesai'] !== $p['mulai'] ? ' s.d. ' . tanggal_id($p['selesai']) : '') : 'Belum dijadwalkan';
        $data[$id] = [
            'kode'      => (string) $p['kode'],
            'nama'      => (string) $p['program'],
            'unit'      => (string) $p['unit_nama'],
            'keluaran'  => trim((string) $p['indikator_keluaran']),
            'jadwal'    => $jadwal,
            'tugas'     => $t ? (string) $t['uraian'] : '',
            'pemberi'   => $t ? ((int) $t['pemberi_id'] === uid() ? 'Dikerjakan sendiri' : (string) $t['pemberi_nama']) : '',
            'tenggat'   => $t && $t['tenggat'] ? tanggal_id($t['tenggat']) : '',
            'tahapan'   => array_values(array_filter(array_map(static fn($g) => $g['nama'], $rincian[$id]['grup'] ?? []), 'strlen')),
            'selesai'   => in_array($id, $tanda['selesai'], true),
        ];
        $judulGrup = $t ? 'Ditugaskan kepada saya' : $p['unit_nama'];
        $grup[$judulGrup][] = $id;
        $urutGrup[$judulGrup] = $t ? -1 : ($peringkat[(int) ($inti[$p['sirkat_unit_id']] ?? 0)] ?? 9999);
    }
    if (!$data) {
        return '';
    }
    uksort($grup, static fn($a, $b) => [$urutGrup[$a], $a] <=> [$urutGrup[$b], $b]);

    $s = '<div class="rkat-blok" data-jenis="rkat" id="' . e($idMedan) . 'Blok">'
       . '<div class="form-baris"><label class="fl" for="' . e($idMedan) . '">Program kerja RKAT <span class="wajib">*</span></label>'
       . '<select id="' . e($idMedan) . '" name="sirkat_program_id" required><option value="">— Pilih program —</option>';
    foreach ($grup as $judul => $ids) {
        $s .= '<optgroup label="' . e($judul) . '">';
        foreach ($ids as $id) {
            $s .= '<option value="' . $id . '"' . ($id === $terpilih ? ' selected' : '') . '>' . e($data[$id]['kode'] . ' — ' . mb_strimwidth(preg_replace('/\s+/u', ' ', $data[$id]['nama']), 0, 90, '…')) . '</option>';
        }
        $s .= '</optgroup>';
    }
    $s .= '</select></div>'
        . '<div class="rkat-kartu" data-rkat-kartu hidden>'
        . '<div class="rkat-kepala"><code data-rkat="kode"></code><span data-rkat="unit"></span></div>'
        . '<p class="rkat-nama" data-rkat="nama"></p>'
        . '<dl class="rkat-rinci"><dt>Indikator keluaran</dt><dd data-rkat="keluaran"></dd><dt>Jadwal pelaksanaan</dt><dd data-rkat="jadwal"></dd>'
        . '<dt data-rkat-tugas>Penugasan</dt><dd data-rkat-tugas data-rkat="tugas"></dd></dl></div>'
        . '<datalist id="' . e($idMedan) . 'Tahapan"></datalist>'
        . '<label class="cek rkat-selesai"><input type="checkbox" name="program_selesai" value="1" data-rkat-selesai>'
        . '<span><b>Pekerjaan program ini sudah selesai</b><small data-rkat-ket>Biarkan kosong bila masih berjalan. Program tercatat Selesai setelah atasan memverifikasi catatan.</small></span></label>'
        . '</div>'
        . '<script nonce="' . e(csp_nonce()) . '">(function(){var D=' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
        . 'var s=document.getElementById(' . json_encode($idMedan) . '),w=document.getElementById(' . json_encode($idMedan . 'Blok') . '),'
        . 'kartu=w.querySelector("[data-rkat-kartu]"),dl=document.getElementById(' . json_encode($idMedan . 'Tahapan') . '),c=w.querySelector("[data-rkat-selesai]"),ket=w.querySelector("[data-rkat-ket]"),'
        . 'judul=document.getElementById(' . json_encode($idJudul) . ');if(judul){judul.setAttribute("list",dl.id);}'
        . 'function isi(){var p=D[s.value];kartu.hidden=!p;dl.textContent="";if(!p){c.checked=false;return;}'
        . '["kode","unit","nama","jadwal"].forEach(function(k){w.querySelector("[data-rkat="+k+"]").textContent=p[k];});'
        . 'w.querySelector("[data-rkat=keluaran]").textContent=p.keluaran||"-";'
        . 'var t=p.tugas?p.tugas+" — "+p.pemberi+(p.tenggat?", tenggat "+p.tenggat:""):"";w.querySelector("[data-rkat=tugas]").textContent=t;'
        . 'Array.prototype.forEach.call(w.querySelectorAll("[data-rkat-tugas]"),function(e){e.hidden=!t;});'
        . 'p.tahapan.forEach(function(n){var o=document.createElement("option");o.value=n;dl.appendChild(o);});'
        . 'c.checked=p.selesai;if(p.selesai){ket.textContent="Sudah ditandai selesai. Statusnya dapat diubah di menu Program RKAT.";}'
        . 'else{ket.textContent="Biarkan kosong bila masih berjalan. Program tercatat Selesai setelah atasan memverifikasi catatan.";}}'
        . 's.addEventListener("change",isi);isi();})();</script>';
    return $s;
}

/** Lencana kecil di daftar kegiatan. */
function lencana_program_rkat(?array $p): string
{
    if (!$p) {
        return '';
    }
    return '<span class="sub" title="' . e($p['program']) . '" style="color:var(--emas-600)">'
         . ikon('tautan', 13) . ' Program RKAT: <b>' . e($p['kode']) . '</b> · '
         . e(mb_strimwidth(preg_replace('/\s+/u', ' ', $p['program']), 0, 70, '…')) . '</span>';
}

/**
 * Kontribusi seorang pegawai pada program RKAT dalam rentang tanggal (mis. satu triwulan),
 * dari kegiatan harian yang ditautkan ke program. Hanya informasi pendamping evaluasi — tidak mengubah nilai.
 * @return array<int, array{kode:string, program:string, total:int, disetujui:int, jam:float}>
 */
function integrasi_kontribusi_pegawai(int $pegawaiId, string $mulai, string $selesai): array
{
    if (!integrasi_aktif() || $pegawaiId <= 0) {
        return [];
    }
    return rows(
        'SELECT rp.id, COALESCE(NULLIF(rp.kode_program, \'\'), rp.kode_renop) AS kode, rp.program,
                COUNT(*) AS total, SUM(k.status = \'disetujui\') AS disetujui,
                COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(k.jam_selesai, k.jam_mulai)) / 3600), 0) AS jam
           FROM int_tautan_program t
           JOIN kinerja_kegiatan k       ON k.id = t.objek_id AND k.pengguna_id = ? AND k.tanggal BETWEEN ? AND ?
           JOIN sirkat_rkat_program rp   ON rp.id = t.sirkat_program_id
          WHERE t.objek = \'kegiatan\'
          GROUP BY rp.id, kode, rp.program ORDER BY total DESC, rp.id',
        [$pegawaiId, $mulai, $selesai]
    );
}

/** Kartu "Kontribusi pada Program RKAT" untuk halaman Evaluasi Kinerja (kosong bila belum ada tautan). */
function kartu_kontribusi_program(int $pegawaiId, string $mulai, string $selesai, int $tw): string
{
    $daftar = integrasi_kontribusi_pegawai($pegawaiId, $mulai, $selesai);
    if (!$daftar) {
        return '';
    }
    $s = '<div class="kartu"><div class="kartu-kepala" style="background:#fafbf9"><div><h2>' . ikon('tautan', 18)
       . ' Kontribusi pada Program RKAT TW' . $tw . '</h2><p class="ket">Dari kegiatan harian yang ditautkan ke program kerja unit (SIRKAT) · '
       . 'informasi pendamping, tidak memengaruhi nilai</p></div></div><div class="tabel-bungkus"><table class="tabel"><thead><tr>'
       . '<th>Program</th><th class="angka">Kegiatan</th><th class="angka">Terverifikasi</th><th class="angka">Jam</th></tr></thead><tbody>';
    foreach ($daftar as $d) {
        $s .= '<tr><td><b>' . e($d['kode']) . '</b><span class="sub">' . e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $d['program']), 0, 130, '…'))
            . '</span></td><td class="angka">' . (int) $d['total'] . '</td><td class="angka">' . (int) $d['disetujui']
            . '</td><td class="angka">' . angka_ringkas((float) $d['jam'], 1) . '</td></tr>';
    }
    return $s . '</tbody></table></div></div>';
}

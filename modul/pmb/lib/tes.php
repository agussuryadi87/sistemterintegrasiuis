<?php
/** Seksi Tes: komponen nilai, perhitungan hasil seleksi, keputusan, dan surat keterangan hasil. */

function komponen_semua(): array
{
    static $d = null;
    return $d ??= rows('SELECT * FROM pmb_komponen ORDER BY jenis, urut, id');
}

function komponen_aktif(string $jenis): array
{
    return array_values(array_filter(komponen_semua(), static fn ($k) => $k['jenis'] === $jenis && $k['aktif']));
}

/** Bobot nilai akhir: [tulis, wawancara] dalam persen. */
function bobot_akhir(): array
{
    return [(float) pengaturan('bobot_tulis', '60'), (float) pengaturan('bobot_wawancara', '40')];
}

function simpan_nilai(int $pendaftarId, int $komponenId, ?float $nilai): void
{
    if ($nilai === null) {
        q('DELETE FROM pmb_nilai WHERE pendaftar_id = ? AND komponen_id = ?', [$pendaftarId, $komponenId]);
        return;
    }
    q('INSERT INTO pmb_nilai (pendaftar_id, komponen_id, nilai, oleh) VALUES (?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), oleh = VALUES(oleh), waktu = NOW()', [$pendaftarId, $komponenId, round($nilai, 2), pid()]);
}

/** Simpan sebagian kolom hasil wawancara / kesehatan (baris dibuat bila belum ada). */
function simpan_baris_tes(string $tabel, int $pendaftarId, array $data): void
{
    if (!in_array($tabel, ['pmb_wawancara', 'pmb_kesehatan'], true)) {
        return;
    }
    q("INSERT IGNORE INTO $tabel (pendaftar_id) VALUES (?)", [$pendaftarId]);
    update($tabel, $data + ['oleh' => pid()], 'pendaftar_id = ?', [$pendaftarId]);
}

/** Pendaftar yang sudah punya hasil tes berpindah ke tahap seleksi (keputusan resmi tidak diubah). */
function tandai_proses_tes(int $pendaftarId): void
{
    q("UPDATE pmb_pendaftar SET status = 'tes' WHERE id = ? AND status IN ('daftar','verifikasi') AND diputuskan IS NULL", [$pendaftarId]);
}

/** Nilai berbobot dari komponen aktif; null bila ada komponen yang belum diisi. */
function nilai_berbobot(array $nilai, string $jenis): ?float
{
    $jml = $bobot = 0.0;
    $komp = komponen_aktif($jenis);
    foreach ($komp as $k) {
        if (!isset($nilai[$k['id']])) {
            return null;
        }
        $jml += (float) $nilai[$k['id']] * (float) $k['bobot'];
        $bobot += (float) $k['bobot'];
    }
    if (!$komp) {
        return null;
    }
    return $bobot > 0 ? round($jml / $bobot, 2) : round(array_sum(array_intersect_key($nilai, array_flip(array_column($komp, 'id')))) / count($komp), 2);
}

function nilai_pendaftar(array $ids): array
{
    $h = [];
    if ($ids) {
        foreach (rows('SELECT pendaftar_id, komponen_id, nilai FROM pmb_nilai WHERE pendaftar_id IN (' . in_placeholder($ids) . ')', array_values($ids)) as $r) {
            $h[(int) $r['pendaftar_id']][(int) $r['komponen_id']] = (float) $r['nilai'];
        }
    }
    return $h;
}

/**
 * Hasil seleksi satu periode: nilai, kesehatan, peringkat per prodi, dan rekomendasi sistem.
 * Rekomendasi hanya saran; keputusan resmi ditetapkan petugas.
 */
function hasil_seleksi(int $periodeId): array
{
    $daftar = rows("SELECT p.*, k.hasil AS kesehatan, k.buta_warna, w.rekomendasi AS rek_wawancara,
                           (SELECT COUNT(*) FROM pmb_peserta s WHERE s.pendaftar_id = p.id) AS jadwal
                      FROM pmb_pendaftar p
                      LEFT JOIN pmb_kesehatan k ON k.pendaftar_id = p.id
                      LEFT JOIN pmb_wawancara w ON w.pendaftar_id = p.id
                     WHERE p.periode_id = ? AND p.status <> 'mundur'
                       AND (p.status IN ('tes','lulus','cadangan','tidak_lulus','daftar_ulang')
                            OR EXISTS (SELECT 1 FROM pmb_nilai n WHERE n.pendaftar_id = p.id)
                            OR k.pendaftar_id IS NOT NULL OR EXISTS (SELECT 1 FROM pmb_peserta s WHERE s.pendaftar_id = p.id))
                     ORDER BY p.nama", [$periodeId]);
    $nilai = nilai_pendaftar(array_column($daftar, 'id'));
    $prodi = prodi_peta();
    [$bt, $bw] = bobot_akhir();
    foreach ($daftar as &$p) {
        $n = $nilai[(int) $p['id']] ?? [];
        $p['tulis'] = nilai_berbobot($n, 'tulis');
        $p['wawancara'] = nilai_berbobot($n, 'wawancara');
        $p['akhir'] = $p['tulis'] !== null && $p['wawancara'] !== null && $bt + $bw > 0 ? round(($p['tulis'] * $bt + $p['wawancara'] * $bw) / ($bt + $bw), 2) : null;
    }
    unset($p);
    // peringkat per prodi pilihan 1 menurut nilai akhir
    usort($daftar, static fn ($a, $b) => [(int) $a['prodi_id'], $b['akhir'] ?? -1, $a['nama']] <=> [(int) $b['prodi_id'], $a['akhir'] ?? -1, $b['nama']]);
    $urut = [];
    $terisi = [];
    foreach ($daftar as $p) {
        if (in_array($p['status'], ['lulus', 'daftar_ulang'], true) && $p['prodi_lulus_id']) {
            $terisi[(int) $p['prodi_lulus_id']] = ($terisi[(int) $p['prodi_lulus_id']] ?? 0) + 1;
        }
    }
    foreach ($daftar as &$p) {
        $pr = $prodi[(int) $p['prodi_id']] ?? null;
        $p['peringkat'] = $p['akhir'] !== null ? ($urut[(int) $p['prodi_id']] = ($urut[(int) $p['prodi_id']] ?? 0) + 1) : null;
        $kurang = [];
        if ($p['tulis'] === null) {
            $kurang[] = 'tes tulis';
        }
        if ($p['wawancara'] === null) {
            $kurang[] = 'wawancara';
        }
        if (!$p['kesehatan']) {
            $kurang[] = 'kesehatan';
        }
        if ($p['kesehatan'] === 'tidak_memenuhi') {
            [$p['saran'], $p['alasan']] = ['tidak_lulus', 'Tidak memenuhi syarat kesehatan'];
        } elseif ($pr && $pr['syarat_warna'] && in_array($p['buta_warna'], ['parsial', 'total'], true)) {
            [$p['saran'], $p['alasan']] = ['tidak_lulus', 'Program studi mensyaratkan tidak buta warna'];
        } elseif ($kurang) {
            [$p['saran'], $p['alasan']] = ['belum', 'Belum ada: ' . implode(', ', $kurang)];
        } elseif (!$pr) {
            [$p['saran'], $p['alasan']] = ['belum', 'Program studi pilihan belum dikenali'];
        } elseif ($p['akhir'] < (float) $pr['nilai_min']) {
            [$p['saran'], $p['alasan']] = ['tidak_lulus', 'Nilai di bawah batas ' . nilai_teks($pr['nilai_min'])];
        } elseif ((int) $pr['kuota'] > 0 && !$p['diputuskan'] && ($terisi[(int) $pr['id']] ?? 0) >= (int) $pr['kuota']) {
            [$p['saran'], $p['alasan']] = ['cadangan', 'Kuota ' . $pr['kuota'] . ' sudah terisi'];
        } else {
            [$p['saran'], $p['alasan']] = ['lulus', 'Memenuhi syarat'];
            if (!$p['diputuskan']) {
                $terisi[(int) $pr['id']] = ($terisi[(int) $pr['id']] ?? 0) + 1;
            }
        }
    }
    unset($p);
    if (!boleh_kesehatan()) { // hasil kesehatan hanya untuk Seksi Tes dan administrator
        foreach ($daftar as &$p) {
            if ($p['kesehatan'] === 'tidak_memenuhi' || str_contains($p['alasan'], 'buta warna')) {
                $p['alasan'] = 'Tidak memenuhi persyaratan program studi';
            }
            $p['kesehatan'] = $p['buta_warna'] = null;
        }
        unset($p);
    }
    return $daftar;
}

function putuskan(int $pendaftarId, string $status, ?int $prodiLulus, string $catatan = ''): void
{
    if (!in_array($status, ['lulus', 'cadangan', 'tidak_lulus'], true)) {
        return;
    }
    $n = nilai_pendaftar([$pendaftarId])[$pendaftarId] ?? [];
    $t = nilai_berbobot($n, 'tulis');
    $w = nilai_berbobot($n, 'wawancara');
    [$bt, $bw] = bobot_akhir();
    update('pmb_pendaftar', [
        'status' => $status, 'prodi_lulus_id' => $status === 'tidak_lulus' ? null : $prodiLulus,
        'nilai_akhir' => $t !== null && $w !== null && $bt + $bw > 0 ? round(($t * $bt + $w * $bw) / ($bt + $bw), 2) : null,
        'diputuskan' => date('Y-m-d H:i:s'), 'diputuskan_oleh' => pid(), 'catatan_keputusan' => mb_substr($catatan, 0, 500),
    ], "id = ? AND status <> 'daftar_ulang'", [$pendaftarId]);
}

/** Surat keterangan hasil seleksi (satu halaman per pendaftar). */
function skl_pdf(array $daftar, array $periode): string
{
    $u = surat_umum();
    $pdf = new Pdf();
    foreach ($daftar as $p) {
        $pdf->halamanBaru();
        pdf_kop($pdf, $u);
        $pdf->font('Helvetica-Bold', 13);
        $pdf->teks(297, 150, 'SURAT KETERANGAN HASIL SELEKSI', 'tengah', true);
        $pdf->font('Helvetica', 11);
        $pdf->teks(297, 167, 'Nomor: ' . $p['no_daftar'] . '/UIS/PAN.PMB/SKH/' . date('Y', strtotime((string) ($p['diputuskan'] ?: 'now'))), 'tengah');
        $y = $pdf->paragraf(72, 200, 451, 'Berdasarkan hasil seleksi Penerimaan Mahasiswa Baru Universitas Ibnu Sina Tahun Akademik '
            . $periode['tahun_akademik'] . ', Panitia Penerimaan Mahasiswa Baru menerangkan bahwa:', 14) + 8;
        $baris = [
            'Nama' => $p['nama'], 'Nomor Pendaftaran' => $p['no_daftar'], 'Asal Sekolah' => $p['asal_sekolah'] ?: '-',
            'Jalur / Gelombang' => trim($p['jalur'] . ' / ' . $p['gelombang'], ' /') ?: '-',
            'Program Studi Pilihan' => prodi_nama($p['prodi_id'], $p['prodi_teks'] ?: '-'),
        ];
        foreach ($baris as $label => $isi) {
            $pdf->font('Helvetica', 11);
            $pdf->teks(95, $y, $label);
            $pdf->teks(230, $y, ':');
            $y = $pdf->paragraf(240, $y, 280, (string) $isi, 14, false) + 2;
        }
        $hasil = ['lulus' => 'LULUS', 'daftar_ulang' => 'LULUS', 'cadangan' => 'CADANGAN', 'tidak_lulus' => 'TIDAK LULUS'][$p['status']] ?? 'DALAM PROSES';
        $y += 22;
        $pdf->font('Helvetica', 11);
        $pdf->teks(297, $y, 'dinyatakan', 'tengah');
        $y += 24;
        $pdf->font('Helvetica-Bold', 20);
        $pdf->teks(297, $y, $hasil, 'tengah');
        if (in_array($p['status'], ['lulus', 'daftar_ulang', 'cadangan'], true)) {
            $y += 20;
            $pdf->font('Helvetica-Bold', 12);
            $pdf->teks(297, $y, 'pada Program Studi ' . prodi_nama($p['prodi_lulus_id'] ?: $p['prodi_id']), 'tengah');
        }
        $y += 32;
        $pdf->font('Helvetica', 11);
        $catatan = $p['status'] === 'tidak_lulus' ? 'Terima kasih atas minat Saudara untuk melanjutkan studi di Universitas Ibnu Sina.'
            : ($p['status'] === 'cadangan' ? 'Saudara berada pada daftar cadangan. Panitia akan menghubungi bila tersedia tempat.'
                : pengaturan('skl_catatan', 'Selanjutnya Saudara diharapkan melakukan daftar ulang sesuai jadwal yang ditetapkan. Surat keterangan ini dipakai sebagai salah satu syarat daftar ulang.'));
        $y = $pdf->paragraf(72, $y, 451, $catatan, 14) + 30;
        $pdf->teks(330, $y, $u['kota'] . ', ' . tgl_indo(substr((string) ($p['diputuskan'] ?: date('Y-m-d')), 0, 10)));
        $ty = $y + 15;
        foreach (array_filter(array_map('trim', explode("\n", strtr($u['kanan_jabatan'], ['{tahun_akademik}' => $periode['tahun_akademik']])))) as $b) {
            $pdf->teks(330, $ty, $b);
            $ty += 13;
        }
        if (pengaturan('ttd_otomatis') === '1') {
            foreach ([['stempel_kanan', 322, 100], ['ttd_kanan', 380, 90]] as [$nama, $x, $w]) {
                $f = surat_berkas_ttd($nama);
                if ($f && ($uk = @getimagesize($f))) {
                    $tg = min(60, $w * $uk[1] / $uk[0]);
                    $pdf->gambar($f, $x, $ty + 22 - $tg / 2, $tg * $uk[0] / $uk[1], $tg);
                }
            }
        }
        $pdf->font('Helvetica-Bold', 11);
        $pdf->teks(330, $ty + 55, $u['kanan_nama'], 'kiri', true);
        $pdf->font('Helvetica', 11);
        $pdf->teks(330, $ty + 69, $u['kanan_nomor']);
    }
    return $pdf->keluaran('Surat Keterangan Hasil Seleksi');
}

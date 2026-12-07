<?php
/** Pusat Impor & Ekspor: wizard impor Excel (unggah → petakan kolom → proses) dan seluruh unduhan Excel. */
$periode = periode_pilih();
$jenis = get('jenis');
$skema = impor_skema($jenis);

/* ================= EKSPOR ================= */
$eks = get('ekspor');
if ($eks !== '') {
    $hak = ['mitra' => 'promosi', 'surat' => 'promosi', 'biodata' => 'promosi', 'peminat' => 'followup', 'kontak' => 'followup',
        'pendaftar' => 'pendaftar', 'olah' => 'pendaftar', 'wa' => 'siaran', 'siaran' => 'siaran', 'nilai' => 'tes', 'wawancara' => 'tes',
        'kesehatan' => 'tes', 'kelulusan' => 'tes', 'jadwal' => 'tes', 'laporan' => 'laporan'];
    if (!isset($hak[$eks]) || !boleh_lihat($hak[$eks]) || ($eks === 'kesehatan' && !boleh_kesehatan())) {
        pmb_tolak();
    }
    $tgl = date('Ymd');
    $lbl = 'PMB ' . $periode['nama'];
    pmb_catat('ekspor', $eks, 0, $lbl);
    $nm = static fn ($id) => prodi_nama($id, '');
    if ($eks === 'mitra') {
        $j = isset(JENIS_MITRA[get('jenis')]) ? get('jenis') : '';
        $d = rows('SELECT * FROM pmb_mitra' . ($j ? ' WHERE jenis = ?' : '') . ' ORDER BY jenis, kota, nama', $j ? [$j] : []);
        $kepala = array_values(array_map(static fn ($k) => $k['label'], impor_skema('mitra')['kolom']));
        $baris = array_map(static fn ($m) => [JENIS_MITRA[$m['jenis']]['label'], $m['nama'], $m['kategori'], $m['sebutan'], $m['nama_pimpinan'], $m['alamat'], $m['kecamatan'], $m['kota'], $m['kontak_nama'], $m['kontak_hp'] ? tampil_hp($m['kontak_hp']) : '', $m['kontak_email'], $m['catatan']], $d);
        xlsx_kirim("sekolah-instansi-$tgl.xlsx", [ekspor_lembar('Data', 'Data Sekolah, Pemerintah & Industri', $kepala, $baris, [14, 34, 12, 18, 22, 40, 16, 14, 20, 16, 24, 30])]);
    }
    if ($eks === 'surat') {
        $d = rows('SELECT * FROM pmb_surat WHERE periode_id = ? OR periode_id IS NULL ORDER BY tahun, urutan', [$periode['id']]);
        $baris = [];
        foreach ($d as $i => $s) {
            $baris[] = [$i + 1, $s['nomor'], tgl_indo($s['tanggal']), JENIS_MITRA[$s['jenis']]['label'], $s['tujuan_sebutan'], $s['tujuan_nama'], $s['tujuan_alamat'], $s['perihal'], STATUS_SURAT[$s['status']]['label'], $s['jadwal_kunjungan'] ? tgl_indo($s['jadwal_kunjungan']) : '', $s['petugas'], $s['jumlah_hadir'] === null ? '' : (int) $s['jumlah_hadir'], $s['hasil'], nama_pengguna((int) $s['dibuat_oleh'])];
        }
        xlsx_kirim("register-surat-pmb-$tgl.xlsx", [ekspor_lembar('Register', "Register Surat Sosialisasi · $lbl", ['No', 'Nomor Surat', 'Tanggal', 'Jenis', 'Kepada', 'Nama Tujuan', 'Alamat', 'Perihal', 'Status', 'Jadwal Kunjungan', 'Petugas', 'Hadir', 'Hasil', 'Dibuat Oleh'], $baris, [5, 30, 18, 12, 20, 34, 34, 34, 13, 18, 22, 8, 30, 20])]);
    }
    if (in_array($eks, ['biodata', 'peminat'], true)) {
        $f = ['cari' => get('cari'), 'status' => get('status'), 'suhu' => get('suhu'), 'sumber' => get('sumber'), 'prodi' => get('prodi'), 'mitra' => get('mitra'), 'tautan' => get('tautan'), 'petugas' => get('petugas')];
        [$w, $v] = saring_peminat($f, (int) $periode['id']);
        if ($eks === 'biodata') {
            $w .= ' AND m.tautan_id IS NOT NULL';
        }
        $d = rows("SELECT m.*, x.nama AS mitra, t.nama AS tautan FROM pmb_peminat m LEFT JOIN pmb_mitra x ON x.id = m.mitra_id LEFT JOIN pmb_tautan t ON t.id = m.tautan_id WHERE $w ORDER BY m.dibuat DESC", $v);
        $baris = [];
        foreach ($d as $i => $m) {
            $baris[] = [$i + 1, $m['nama'], $m['hp'] ? tampil_hp($m['hp']) : '', $m['email'], $m['asal'] ?: $m['mitra'], $m['jurusan_asal'], $m['kelas'], $nm($m['prodi_id']), $m['tahun_masuk'] ? (int) $m['tahun_masuk'] : '',
                SUMBER_PEMINAT[$m['sumber']] ?? $m['sumber'], $m['tautan'], STATUS_PEMINAT[$m['status']]['label'], SUHU_PEMINAT[$m['suhu']]['label'], $m['petugas_id'] ? nama_pengguna((int) $m['petugas_id']) : '', (int) $m['jumlah_kontak'], $m['terakhir_kontak'] ? tgl_indo($m['terakhir_kontak'], true) : '', $m['tindak_lanjut'] ? tgl_indo($m['tindak_lanjut']) : '', $m['setuju'] ? 'Ya' : 'Tidak', tgl_indo($m['dibuat'], true), $m['catatan']];
        }
        xlsx_kirim(($eks === 'biodata' ? 'biodata-siswa' : 'peminat') . "-pmb-$tgl.xlsx", [ekspor_lembar('Peminat', ($eks === 'biodata' ? 'Biodata Siswa dari Link Sosialisasi' : 'Data Peminat') . " · $lbl",
            ['No', 'Nama', 'No. HP/WA', 'Email', 'Asal Sekolah/Instansi', 'Jurusan', 'Kelas', 'Prodi Diminati', 'Tahun Masuk', 'Sumber', 'Link', 'Status', 'Suhu', 'Petugas', 'Jml Kontak', 'Terakhir Kontak', 'Tindak Lanjut', 'Bersedia Dihubungi', 'Waktu Masuk', 'Catatan'], $baris, [5, 28, 16, 28, 30, 18, 7, 28, 10, 24, 24, 16, 9, 20, 9, 20, 15, 10, 20, 30])]);
    }
    if ($eks === 'kontak') {
        $d = rows('SELECT k.*, m.nama AS peminat, m.hp AS hp_m, p.nama AS pendaftar, p.hp AS hp_p FROM pmb_kontak k LEFT JOIN pmb_peminat m ON m.id = k.peminat_id LEFT JOIN pmb_pendaftar p ON p.id = k.pendaftar_id
                    WHERE (m.periode_id = ? OR p.periode_id = ?) ORDER BY k.waktu DESC LIMIT 20000', [$periode['id'], $periode['id']]);
        $baris = array_map(static fn ($k) => [tgl_indo($k['waktu'], true), nama_pengguna((int) $k['petugas_id']), $k['peminat'] ?: $k['pendaftar'], tampil_hp((string) ($k['hp_m'] ?: $k['hp_p'])), ucfirst($k['kanal']), str_replace('_', ' ', $k['hasil']), $k['status_baru'] ? (STATUS_PEMINAT[$k['status_baru']]['label'] ?? $k['status_baru']) : '', $k['catatan'], $k['berikutnya'] ? tgl_indo($k['berikutnya']) : ''], $d);
        xlsx_kirim("log-followup-$tgl.xlsx", [ekspor_lembar('Kontak', "Log Tindak Lanjut · $lbl", ['Waktu', 'Petugas', 'Nama', 'No. HP', 'Kanal', 'Hasil', 'Status Baru', 'Catatan', 'Tindak Lanjut Berikutnya'], $baris, [20, 22, 28, 16, 11, 16, 16, 40, 16])]);
    }
    if (in_array($eks, ['pendaftar', 'olah', 'wa'], true)) {
        $f = ['cari' => get('cari'), 'status' => get('status'), 'prodi' => get('prodi'), 'jalur' => get('jalur'), 'gelombang' => get('gelombang'), 'lunas' => get('lunas')];
        [$w, $v] = saring_pendaftar($f, (int) $periode['id']);
        if ($eks === 'wa') {
            if (get('sumber') === 'peminat') {
                [$w2, $v2] = saring_peminat(['status' => get('status')], (int) $periode['id']);
                $d = rows("SELECT m.nama, m.hp, m.email, m.prodi_id, m.status FROM pmb_peminat m WHERE $w2 AND m.hp <> '' AND m.setuju = 1 ORDER BY m.nama", $v2);
                $st = static fn ($s) => STATUS_PEMINAT[$s]['label'] ?? $s;
            } else {
                $d = rows("SELECT p.nama, p.hp, p.email, p.prodi_id, p.status FROM pmb_pendaftar p WHERE $w AND p.hp <> '' ORDER BY p.nama", $v);
                $st = static fn ($s) => STATUS_PENDAFTAR[$s]['label'] ?? $s;
            }
            $baris = array_map(static fn ($p) => [$p['nama'], $p['hp'], tampil_hp($p['hp']), $p['email'], $nm($p['prodi_id']), $st($p['status'])], $d);
            xlsx_kirim("nomor-wa-pmb-$tgl.xlsx", [ekspor_lembar('Nomor WA', "Daftar Nomor WhatsApp · $lbl", ['Nama', 'Nomor WA (62)', 'Nomor (08)', 'Email', 'Program Studi', 'Status'], $baris, [30, 18, 18, 28, 30, 18])]);
        }
        $d = rows("SELECT p.* FROM pmb_pendaftar p WHERE $w ORDER BY p.prodi_id, p.nama", $v);
        $kepala = ['No', 'No. Pendaftaran', 'Nama', 'NIK', 'JK', 'Tempat Lahir', 'Tanggal Lahir', 'No. HP/WA', 'Email', 'Alamat', 'Kota', 'Asal Sekolah', 'Jurusan', 'Tahun Lulus', 'Jalur', 'Gelombang', 'Sistem Kuliah', 'Jenjang', 'Prodi Pilihan 1', 'Prodi Pilihan 2', 'Tanggal Daftar', 'Pembayaran', 'Status', 'NIM'];
        $dasar = static fn (int $i, array $p): array => [$i + 1, $p['no_daftar'], $p['nama'], $p['nik'], $p['jk'], $p['tempat_lahir'], $p['tgl_lahir'] ?? '', $p['hp'] ? tampil_hp($p['hp']) : '', $p['email'], $p['alamat'], $p['kota'], $p['asal_sekolah'], $p['jurusan_asal'], $p['tahun_lulus'] ? (int) $p['tahun_lulus'] : '', $p['jalur'], $p['gelombang'], $p['sistem_kuliah'], $p['jenjang'], $nm($p['prodi_id']) ?: $p['prodi_teks'], $nm($p['prodi2_id']), $p['tgl_daftar'] ?? '', $p['lunas'] ? 'Lunas' : 'Belum', STATUS_PENDAFTAR[$p['status']]['label'], $p['nim']];
        if ($eks === 'pendaftar') {
            $baris = [];
            foreach ($d as $i => $p) {
                $baris[] = $dasar($i, $p);
            }
            xlsx_kirim("pendaftar-pmb-$tgl.xlsx", [ekspor_lembar('Pendaftar', "Data Pendaftar · $lbl", $kepala, $baris, [5, 16, 28, 18, 5, 14, 12, 16, 26, 34, 14, 28, 18, 8, 16, 18, 12, 7, 28, 24, 12, 10, 16, 14])]);
        }
        // ekspor olahan: data + seluruh hasil tes + sumber peminat + kolom asli berkas Sevima
        $nilai = nilai_pendaftar(array_column($d, 'id'));
        $kes = $waw = $pem = [];
        if ($d) {
            $ids = array_column($d, 'id');
            $kes = array_column(rows('SELECT * FROM pmb_kesehatan WHERE pendaftar_id IN (' . in_placeholder($ids) . ')', $ids), null, 'pendaftar_id');
            $waw = array_column(rows('SELECT * FROM pmb_wawancara WHERE pendaftar_id IN (' . in_placeholder($ids) . ')', $ids), null, 'pendaftar_id');
            $pem = array_column(rows('SELECT m.pendaftar_id, m.sumber, x.nama AS mitra FROM pmb_peminat m LEFT JOIN pmb_mitra x ON x.id = m.mitra_id WHERE m.pendaftar_id IN (' . in_placeholder($ids) . ')', $ids), null, 'pendaftar_id');
        }
        $komp = array_merge(komponen_aktif('tulis'), komponen_aktif('wawancara'));
        $asliKunci = [];
        foreach ($d as $p) {
            $asliKunci += array_fill_keys(array_keys((array) json_decode((string) $p['data_asli'], true)), true);
        }
        $asliKunci = array_slice(array_keys($asliKunci), 0, 80);
        $sehat = boleh_kesehatan(); // kolom kesehatan hanya untuk Seksi Tes dan administrator
        $kepala = array_merge($kepala, array_map(static fn ($k) => $k['nama'], $komp), ['Nilai Tes Tulis', 'Nilai Wawancara', 'Nilai Akhir', 'Rekomendasi Wawancara'], $sehat ? ['Hasil Kesehatan'] : [], ['Keputusan Prodi', 'Tanggal Keputusan', 'Sumber Peminat', 'Sekolah/Instansi Peminat'], array_map(static fn ($k) => "Asli: $k", $asliKunci));
        $baris = [];
        [$bt, $bw] = bobot_akhir();
        foreach ($d as $i => $p) {
            $n = $nilai[(int) $p['id']] ?? [];
            $t = nilai_berbobot($n, 'tulis');
            $wc = nilai_berbobot($n, 'wawancara');
            $akhir = $p['nilai_akhir'] ?? ($t !== null && $wc !== null && $bt + $bw > 0 ? round(($t * $bt + $wc * $bw) / ($bt + $bw), 2) : null);
            $b = $dasar($i, $p);
            foreach ($komp as $k) {
                $b[] = isset($n[$k['id']]) ? (float) $n[$k['id']] : '';
            }
            array_push($b, $t ?? '', $wc ?? '', $akhir === null ? '' : (float) $akhir, REKOMENDASI_WAWANCARA[$waw[$p['id']]['rekomendasi'] ?? ''] ?? '');
            if ($sehat) {
                $b[] = HASIL_KESEHATAN[$kes[$p['id']]['hasil'] ?? '']['label'];
            }
            array_push($b, $p['prodi_lulus_id'] ? $nm($p['prodi_lulus_id']) : '', $p['diputuskan'] ?? '',
                isset($pem[$p['id']]) ? (SUMBER_PEMINAT[$pem[$p['id']]['sumber']] ?? '') : '', $pem[$p['id']]['mitra'] ?? '');
            $asli = (array) json_decode((string) $p['data_asli'], true);
            foreach ($asliKunci as $k) {
                $b[] = (string) ($asli[$k] ?? '');
            }
            $baris[] = $b;
        }
        xlsx_kirim("olahan-pendaftar-pmb-$tgl.xlsx", [ekspor_lembar('Olahan', "Data Olahan Pendaftar & Hasil Seleksi · $lbl", $kepala, $baris)]);
    }
    if (in_array($eks, ['nilai', 'wawancara', 'kesehatan', 'kelulusan'], true)) {
        $d = hasil_seleksi((int) $periode['id']);
        $ids = array_column($d, 'id');
        $nilai = nilai_pendaftar($ids);
        if ($eks === 'nilai') {
            $komp = komponen_aktif('tulis');
            $baris = [];
            foreach ($d as $i => $p) {
                $b = [$i + 1, $p['no_daftar'], $p['nama'], $nm($p['prodi_id'])];
                foreach ($komp as $k) {
                    $b[] = isset($nilai[$p['id']][$k['id']]) ? (float) $nilai[$p['id']][$k['id']] : '';
                }
                $b[] = $p['tulis'] ?? '';
                $baris[] = $b;
            }
            xlsx_kirim("nilai-tes-tulis-$tgl.xlsx", [ekspor_lembar('Tes Tulis', "Nilai Tes Tulis · $lbl", array_merge(['No', 'No. Pendaftaran', 'Nama', 'Program Studi'], array_column($komp, 'nama'), ['Nilai Tulis']), $baris, [5, 16, 28, 28])]);
        }
        if ($eks === 'wawancara') {
            $komp = komponen_aktif('wawancara');
            $waw = $ids ? array_column(rows('SELECT * FROM pmb_wawancara WHERE pendaftar_id IN (' . in_placeholder($ids) . ')', $ids), null, 'pendaftar_id') : [];
            $baris = [];
            foreach ($d as $i => $p) {
                $b = [$i + 1, $p['no_daftar'], $p['nama'], $nm($p['prodi_id'])];
                foreach ($komp as $k) {
                    $b[] = isset($nilai[$p['id']][$k['id']]) ? (float) $nilai[$p['id']][$k['id']] : '';
                }
                $w = $waw[$p['id']] ?? [];
                array_push($b, $p['wawancara'] ?? '', REKOMENDASI_WAWANCARA[$w['rekomendasi'] ?? ''], $w['pewawancara'] ?? '', $w['catatan'] ?? '', $w['tanggal'] ?? '');
                $baris[] = $b;
            }
            xlsx_kirim("hasil-wawancara-$tgl.xlsx", [ekspor_lembar('Wawancara', "Hasil Wawancara · $lbl", array_merge(['No', 'No. Pendaftaran', 'Nama', 'Program Studi'], array_column($komp, 'nama'), ['Nilai Wawancara', 'Rekomendasi', 'Pewawancara', 'Catatan', 'Tanggal']), $baris, [5, 16, 28, 28])]);
        }
        if ($eks === 'kesehatan') {
            $kes = $ids ? array_column(rows('SELECT * FROM pmb_kesehatan WHERE pendaftar_id IN (' . in_placeholder($ids) . ')', $ids), null, 'pendaftar_id') : [];
            $baris = [];
            foreach ($d as $i => $p) {
                $k = $kes[$p['id']] ?? [];
                $baris[] = [$i + 1, $p['no_daftar'], $p['nama'], $nm($p['prodi_id']), $k['tinggi'] ?? '', $k['berat'] ?? '', $k['tensi'] ?? '', BUTA_WARNA[$k['buta_warna'] ?? ''], $k['penglihatan'] ?? '', $k['riwayat'] ?? '', HASIL_KESEHATAN[$k['hasil'] ?? '']['label'], $k['catatan'] ?? '', $k['pemeriksa'] ?? '', $k['tanggal'] ?? ''];
            }
            xlsx_kirim("tes-kesehatan-$tgl.xlsx", [ekspor_lembar('Kesehatan', "Hasil Tes Kesehatan (RAHASIA) · $lbl", ['No', 'No. Pendaftaran', 'Nama', 'Program Studi', 'Tinggi (cm)', 'Berat (kg)', 'Tekanan Darah', 'Buta Warna', 'Penglihatan', 'Riwayat Penyakit', 'Hasil', 'Catatan', 'Pemeriksa', 'Tanggal'], $baris, [5, 16, 28, 28])]);
        }
        $baris = [];
        $sehat = boleh_kesehatan();
        foreach ($d as $i => $p) {
            $baris[] = array_merge([$i + 1, $p['no_daftar'], $p['nama'], $nm($p['prodi_id']), $p['tulis'] ?? '', $p['wawancara'] ?? '', $p['akhir'] ?? '', $p['peringkat'] ?? ''],
                $sehat ? [HASIL_KESEHATAN[(string) $p['kesehatan']]['label']] : [],
                [['lulus' => 'Lulus', 'cadangan' => 'Cadangan', 'tidak_lulus' => 'Tidak lulus', 'belum' => 'Belum lengkap'][$p['saran']], $p['alasan'], STATUS_PENDAFTAR[$p['status']]['label'], $p['prodi_lulus_id'] ? $nm($p['prodi_lulus_id']) : '', $p['hp'] ? tampil_hp($p['hp']) : '']);
        }
        xlsx_kirim("hasil-seleksi-$tgl.xlsx", [ekspor_lembar('Hasil Seleksi', "Rekap Hasil Seleksi · $lbl",
            array_merge(['No', 'No. Pendaftaran', 'Nama', 'Program Studi Pilihan', 'Tes Tulis', 'Wawancara', 'Nilai Akhir', 'Peringkat'], $sehat ? ['Kesehatan'] : [], ['Saran Sistem', 'Alasan', 'Status/Keputusan', 'Diterima di', 'No. HP']),
            $baris, array_merge([5, 16, 28, 28, 9, 10, 10, 9], $sehat ? [22] : [], [14, 34, 16, 28, 16]))]);
    }
    if ($eks === 'jadwal') {
        $j = row('SELECT * FROM pmb_jadwal WHERE id = ?', [(int) get('id')]);
        if ($j) {
            $d = rows('SELECT p.no_daftar, p.nama, p.prodi_id, p.asal_sekolah, p.hp, s.hadir FROM pmb_peserta s JOIN pmb_pendaftar p ON p.id = s.pendaftar_id WHERE s.jadwal_id = ? ORDER BY p.nama', [$j['id']]);
            $baris = [];
            foreach ($d as $i => $p) {
                $baris[] = [$i + 1, $p['no_daftar'], $p['nama'], $nm($p['prodi_id']), $p['asal_sekolah'], $p['hp'] ? tampil_hp($p['hp']) : '', $p['hadir'] === null ? '' : ($p['hadir'] ? 'Hadir' : 'Tidak hadir'), ''];
            }
            xlsx_kirim("peserta-" . $j['jenis'] . "-" . $j['tanggal'] . ".xlsx", [ekspor_lembar('Peserta', $j['nama'] . ' · ' . tgl_indo($j['tanggal']) . ($j['lokasi'] ? ' · ' . $j['lokasi'] : ''), ['No', 'No. Pendaftaran', 'Nama', 'Program Studi', 'Asal Sekolah', 'No. HP', 'Kehadiran', 'Tanda Tangan'], $baris, [5, 16, 28, 28, 28, 16, 12, 20])]);
        }
    }
    if ($eks === 'siaran') {
        $s = row('SELECT * FROM pmb_siaran WHERE id = ?', [(int) get('id')]);
        if ($s) {
            $d = rows('SELECT * FROM pmb_siaran_penerima WHERE siaran_id = ? ORDER BY id', [$s['id']]);
            $baris = array_map(static fn ($p) => [$p['nama'], $p['hp'], $p['status'], $p['waktu'] ?? '', $p['keterangan'], $p['pesan']], $d);
            xlsx_kirim("siaran-wa-" . $s['id'] . "-$tgl.xlsx", [ekspor_lembar('Penerima', 'Siaran WhatsApp: ' . $s['judul'], ['Nama', 'Nomor WA', 'Status', 'Waktu Kirim', 'Keterangan', 'Pesan'], $baris, [28, 18, 10, 20, 26, 80])]);
        }
    }
    if ($eks === 'laporan') {
        xlsx_kirim("laporan-pmb-$tgl.xlsx", laporan_lembar($periode));
    }
    flash('galat', 'Data ekspor tidak ditemukan.');
    ke('impor');
}

/* ================= TEMPLAT ================= */
if (get('templat') !== '') {
    $jt = get('templat');
    $s = impor_skema($jt);
    if (!$s || !boleh_lihat($s['seksi'])) {
        pmb_tolak();
    }
    $isian = [];
    if (in_array($jt, ['nilai', 'wawancara', 'kesehatan', 'keputusan'], true)) {
        $jadwal = (int) get('jadwal');
        $d = $jadwal
            ? rows('SELECT p.no_daftar, p.nama FROM pmb_peserta s JOIN pmb_pendaftar p ON p.id = s.pendaftar_id WHERE s.jadwal_id = ? ORDER BY p.nama', [$jadwal])
            : rows("SELECT no_daftar, nama FROM pmb_pendaftar WHERE periode_id = ? AND status IN ('daftar','verifikasi','tes') ORDER BY nama LIMIT 3000", [$periode['id']]);
        foreach ($d as $p) {
            $isian[] = [$p['no_daftar'], $p['nama']];
        }
        $isian = $isian ?: [['', '']];
    }
    xlsx_kirim("templat-impor-$jt.xlsx", impor_templat($jt, $isian));
}

/* ================= IMPOR ================= */
if (adalah_post()) {
    $op = post('op');
    if ($op === 'batalkan') {
        csrf_cek();
        $imp = row('SELECT * FROM pmb_impor WHERE id = ? AND dibatalkan IS NULL', [(int) post('id')]);
        $s = $imp ? impor_skema($imp['jenis']) : null;
        if (!$s || !boleh_ubah($s['seksi'])) {
            pmb_tolak();
        }
        $n = 0;
        if ($imp['jenis'] === 'pendaftar') {
            // hanya data yang belum diproses sama sekali (belum diputuskan, dijadwalkan, dinilai, atau dihubungi)
            $syarat = 'impor_id = ? AND diputuskan IS NULL';
            foreach (['pmb_peserta', 'pmb_nilai', 'pmb_wawancara', 'pmb_kesehatan', 'pmb_kontak'] as $t) {
                $syarat .= " AND NOT EXISTS (SELECT 1 FROM $t x WHERE x.pendaftar_id = pmb_pendaftar.id)";
            }
            $asal = array_column(rows("SELECT id FROM pmb_peminat WHERE status = 'mendaftar' AND pendaftar_id IN (SELECT id FROM pmb_pendaftar WHERE $syarat)", [$imp['id']]), 'id');
            $n = q("DELETE FROM pmb_pendaftar WHERE $syarat", [$imp['id']])->rowCount();
            if ($asal) { // peminat yang pendaftarannya ikut terhapus kembali menjadi "Tertarik"
                q("UPDATE pmb_peminat SET status = 'tertarik' WHERE pendaftar_id IS NULL AND id IN (" . in_placeholder($asal) . ')', $asal);
            }
        } elseif ($imp['jenis'] === 'peminat') {
            $n = q('DELETE FROM pmb_peminat WHERE impor_id = ? AND jumlah_kontak = 0 AND pendaftar_id IS NULL', [$imp['id']])->rowCount();
        }
        update('pmb_impor', ['dibatalkan' => date('Y-m-d H:i:s')], 'id = ?', [$imp['id']]);
        pmb_catat('batal_impor', 'impor', (int) $imp['id'], "$n data");
        flash('ok', "Impor dibatalkan: $n data baru dihapus (data yang sudah diproses dipertahankan).");
        ke('impor');
    }
    if (!$skema) {
        ke('impor');
    }
    wajib_ubah($skema['seksi']);
    $periodeImpor = (int) post('periode_id') ?: (int) $periode['id'];
    if ($op === 'unggah') {
        $b = impor_baca_unggahan($_FILES['berkas'] ?? []);
        if (isset($b['galat'])) {
            flash('galat', $b['galat']);
            ke('impor', ['jenis' => $jenis]);
        }
        $data = $b['data'];
        $kepalaR = impor_cari_kepala($data, $skema);
        $kepala = array_filter(array_map('trim', array_map('strval', $data[$kepalaR] ?? [])), static fn ($v) => $v !== '');
        $baris = [];
        foreach ($data as $r => $sel) {
            if ($r > $kepalaR && implode('', array_map('trim', array_map('strval', $sel))) !== '') {
                $baris[] = $sel;
            }
        }
        if (!$kepala || !$baris) {
            flash('galat', 'Baris judul kolom atau data tidak ditemukan pada berkas.');
            ke('impor', ['jenis' => $jenis]);
        }
        if (count($baris) > 20000) {
            flash('galat', 'Maksimal 20.000 baris per impor.');
            ke('impor', ['jenis' => $jenis]);
        }
        $token = impor_simpan_sementara(['jenis' => $jenis, 'periode' => $periodeImpor, 'berkas' => mb_substr(basename((string) $_FILES['berkas']['name']), 0, 190),
            'kepala' => $kepala, 'baris' => $baris, 'oleh' => pid(),
            'sumber' => isset(SUMBER_PEMINAT[post('sumber')]) ? post('sumber') : 'impor', 'setuju' => post('setuju') === '1' ? 1 : 0,
            'jenis_mitra' => isset(JENIS_MITRA[post('jenis_mitra')]) ? post('jenis_mitra') : 'sekolah']);
        ke('impor', ['jenis' => $jenis, 't' => $token]);
    }
    if ($op === 'proses') {
        $tmp = impor_ambil_sementara(post('t'));
        if (!$tmp || $tmp['jenis'] !== $jenis) {
            flash('galat', 'Berkas sementara tidak ditemukan. Unggah ulang.');
            ke('impor', ['jenis' => $jenis]);
        }
        $peta = [];
        foreach ($skema['kolom'] as $k => $def) {
            $kol = (string) ($_POST['peta'][$k] ?? '');
            if (isset($tmp['kepala'][$kol])) {
                $peta[$k] = $kol;
            }
        }
        $kurang = [];
        foreach ($skema['kolom'] as $k => $def) {
            if (!empty($def['wajib']) && !isset($peta[$k])) {
                $kurang[] = $def['label'];
            }
        }
        if ($kurang) {
            flash('galat', 'Petakan dulu kolom wajib: ' . implode(', ', $kurang));
            ke('impor', ['jenis' => $jenis, 't' => post('t')]);
        }
        set_time_limit(300);
        $imporId = insert('pmb_impor', ['jenis' => $jenis, 'berkas' => $tmp['berkas'], 'periode_id' => $tmp['periode'], 'baris' => count($tmp['baris']), 'oleh' => pid()]);
        $ktx = ['periode' => $tmp['periode'], 'impor_id' => $imporId, 'cocok' => 0, 'peringatan' => [], 'sumber' => $tmp['sumber'], 'setuju' => $tmp['setuju'], 'jenis_mitra' => $tmp['jenis_mitra']];
        $hit = ['baru' => 0, 'perbarui' => 0, 'lewati' => 0];
        $galat = [];
        db()->beginTransaction();
        try {
            foreach ($tmp['baris'] as $n => $sel) {
                $d = [];
                foreach ($peta as $k => $kol) {
                    $d[$k] = (string) ($sel[$kol] ?? '');
                }
                $asli = [];
                foreach ($tmp['kepala'] as $kol => $judul) {
                    $asli[$judul] = (string) ($sel[$kol] ?? '');
                }
                [$st, $pesan] = impor_baris($jenis, $d, $asli, $ktx);
                $hit[$st]++;
                if ($st === 'lewati' && count($galat) < 500) {
                    $galat[] = [$n + 1, $d['no_daftar'] ?? '', $d['nama'] ?? '', $pesan];
                }
            }
            update('pmb_impor', ['baru' => $hit['baru'], 'diperbarui' => $hit['perbarui'], 'dilewati' => $hit['lewati'],
                'catatan' => json_encode(['cocok' => $ktx['cocok'], 'peringatan' => array_slice(array_keys($ktx['peringatan']), 0, 50), 'galat' => $galat], JSON_UNESCAPED_UNICODE)], 'id = ?', [$imporId]);
            db()->commit();
        } catch (Throwable $ex) {
            db()->rollBack();
            q('DELETE FROM pmb_impor WHERE id = ?', [$imporId]);
            error_log('Impor gagal: ' . $ex->getMessage());
            flash('galat', 'Impor dibatalkan karena kesalahan penyimpanan. Tidak ada data yang berubah.');
            ke('impor', ['jenis' => $jenis]);
        }
        $ingat = [];
        foreach ($peta as $k => $kol) {
            $ingat[$k] = xlsx_teks_banding($tmp['kepala'][$kol]);
        }
        simpan_pengaturan('peta_impor_' . $jenis, json_encode($ingat));
        @unlink(impor_folder() . '/' . post('t') . '.json');
        pmb_catat('impor', $jenis, $imporId, "baru {$hit['baru']}, diperbarui {$hit['perbarui']}, dilewati {$hit['lewati']}");
        ke('impor', ['hasil' => $imporId]);
    }
    ke('impor', ['jenis' => $jenis]);
}

/* ================= TAMPILAN ================= */
// rincian dan riwayat impor hanya untuk yang berhak melihat data seksinya
$bolehRincian = static function (string $j): bool {
    $s = impor_skema($j);
    return $s && boleh_lihat($s['seksi']) && ($j !== 'kesehatan' || boleh_kesehatan());
};
if (get('hasil') !== '') {
    $imp = row('SELECT * FROM pmb_impor WHERE id = ?', [(int) get('hasil')]);
    if (!$imp) {
        ke('impor');
    }
    $c = (array) json_decode((string) $imp['catatan'], true);
    $s = impor_skema($imp['jenis']);
    if (!$bolehRincian($imp['jenis'])) {
        pmb_tolak('Rincian impor ini hanya untuk seksi terkait.');
    }
    if (get('unduh') === 'galat' && !empty($c['galat'])) {
        xlsx_kirim('baris-dilewati-' . $imp['id'] . '.xlsx', [ekspor_lembar('Dilewati', 'Baris yang dilewati · ' . $imp['berkas'], ['Baris data ke-', 'No. Pendaftaran', 'Nama', 'Alasan'], $c['galat'], [14, 18, 30, 60])]);
    }
    $tujuan = ['pendaftar' => 'pendaftar', 'peminat' => 'peminat', 'mitra' => 'mitra', 'nilai' => 'nilai', 'wawancara' => 'wawancara', 'kesehatan' => 'kesehatan', 'keputusan' => 'kelulusan'][$imp['jenis']] ?? 'beranda';
    $subjudul = 'Hasil impor ' . ($s['judul'] ?? '');
    ?>
    <div class="grid-stat">
      <div class="stat toska"><span class="ik"><?= pmb_ikon('tambah', 22) ?></span><div><div class="label">Data baru</div><div class="nilai"><?= angka($imp['baru']) ?></div></div></div>
      <div class="stat biru"><span class="ik"><?= pmb_ikon('ulang', 22) ?></span><div><div class="label">Diperbarui</div><div class="nilai"><?= angka($imp['diperbarui']) ?></div></div></div>
      <div class="stat emas"><span class="ik"><?= pmb_ikon('seru', 22) ?></span><div><div class="label">Dilewati</div><div class="nilai"><?= angka($imp['dilewati']) ?></div></div></div>
      <?php if (!empty($c['cocok'])): ?><div class="stat"><span class="ik"><?= pmb_ikon('target', 22) ?></span><div><div class="label">Cocok dengan peminat</div><div class="nilai"><?= angka($c['cocok']) ?></div><div class="ket">otomatis menjadi “Mendaftar”</div></div></div><?php endif; ?>
    </div>
    <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('dokumen', 18) ?> <?= e($imp['berkas']) ?></h2><p class="ket"><?= angka($imp['baris']) ?> baris · <?= e(tgl_indo($imp['waktu'], true)) ?></p></div>
      <div class="aksi"><a class="btn btn-utama btn-kecil" href="<?= e(pmb_url($tujuan)) ?>">Lihat data</a> <a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('impor', ['jenis' => $imp['jenis']])) ?>">Impor lagi</a></div></div>
      <div class="kartu-isi">
        <?php if (!empty($c['peringatan'])): ?><div class="notif notif-warn"><?= pmb_ikon('seru', 17) ?><div><?= implode('<br>', array_map('e', $c['peringatan'])) ?><br>Tambahkan nama prodi itu di Referensi bila perlu, lalu impor ulang (data akan diperbarui).</div></div><?php endif; ?>
        <?php if (empty($c['galat'])): ?><p>Semua baris berhasil diproses.</p><?php else: ?>
          <p><a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('impor', ['hasil' => $imp['id'], 'unduh' => 'galat'])) ?>"><?= pmb_ikon('unduh', 14) ?> Unduh daftar baris dilewati</a></p>
          <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Baris</th><th>No. daftar</th><th>Nama</th><th>Alasan</th></tr></thead><tbody>
          <?php foreach (array_slice($c['galat'], 0, 100) as $g): ?><tr><td><?= e($g[0]) ?></td><td><?= e($g[1]) ?></td><td><?= e($g[2]) ?></td><td><?= e($g[3]) ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
      </div></div>
    <?php
    return;
}

if ($skema) {
    if (!boleh_ubah($skema['seksi'])) {
        pmb_tolak('Impor ' . $skema['judul'] . ' hanya untuk seksi terkait.');
    }
    $subjudul = 'Impor ' . $skema['judul'];
    $aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('impor')) . '">' . pmb_ikon('kiri', 15) . ' Pusat Impor &amp; Ekspor</a>'
        . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['templat' => $jenis] + (get('jadwal') ? ['jadwal' => get('jadwal')] : []))) . '">' . pmb_ikon('unduh', 15) . ' Unduh templat Excel</a>';
    $tmp = get('t') !== '' ? impor_ambil_sementara(get('t')) : null;
    ?>
    <div class="pmb-langkah no-cetak"><span<?= $tmp ? '' : ' class="aktif"' ?>>1. Unggah berkas</span><span<?= $tmp ? ' class="aktif"' : '' ?>>2. Petakan kolom &amp; periksa</span><span>3. Proses</span></div>
    <?php if (!$tmp): ?>
    <form method="post" enctype="multipart/form-data" class="kartu">
      <?= csrf_field() ?><input type="hidden" name="op" value="unggah">
      <div class="kartu-kepala"><div><h2><?= pmb_ikon('impor', 18) ?> <?= e($skema['judul']) ?></h2><p class="ket">Berkas .xlsx, .csv, atau .xls hasil ekspor web. Judul kolom bebas — dipetakan di langkah berikutnya.</p></div></div>
      <div class="kartu-isi">
        <div class="form-grid">
          <div class="form-baris penuh"><label class="fl">Berkas Excel <span class="wajib">*</span></label><input type="file" name="berkas" required accept=".xlsx,.xls,.csv"></div>
          <?php if ($skema['periode']): ?><div class="form-baris"><label class="fl">Periode PMB tujuan</label><select name="periode_id"><?php foreach (periode_semua() as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $periode['id'] ? 'selected' : '' ?>><?= e($p['nama']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
          <?php if ($jenis === 'peminat'): ?>
            <div class="form-baris"><label class="fl">Sumber peminat</label><select name="sumber"><?= opsi(SUMBER_PEMINAT, 'impor') ?></select></div>
            <div class="form-baris penuh"><label class="cek"><input type="checkbox" name="setuju" value="1"> <span>Orang pada berkas ini sudah bersedia dihubungi (hanya yang bersedia yang bisa dikirimi siaran WhatsApp)</span></label></div>
          <?php endif; ?>
          <?php if ($jenis === 'mitra'): ?><div class="form-baris"><label class="fl">Jenis bila kolom jenis kosong</label><select name="jenis_mitra"><?= opsi(JENIS_MITRA, 'sekolah') ?></select></div><?php endif; ?>
        </div>
        <div class="pmb-aksi-form"><button class="btn btn-utama" type="submit"><?= pmb_ikon('unggah', 15) ?> Unggah &amp; lanjut</button></div>
        <p class="kecil lemah">Kolom yang dikenali: <?= e(implode(', ', array_map(static fn ($k) => $k['label'] . (!empty($k['wajib']) ? '*' : ''), $skema['kolom']))) ?></p>
      </div>
    </form>
    <?php else:
        $peta = impor_tebak_peta($jenis, $skema, $tmp['kepala']);
    ?>
    <form method="post" class="kartu">
      <?= csrf_field() ?><input type="hidden" name="op" value="proses"><input type="hidden" name="t" value="<?= e(get('t')) ?>">
      <div class="kartu-kepala"><div><h2><?= pmb_ikon('tabel', 18) ?> <?= e($tmp['berkas']) ?></h2><p class="ket"><?= angka(count($tmp['baris'])) ?> baris data · <?= count($peta) ?> kolom dikenali otomatis<?php if ($skema['periode']): ?> · periode <b><?php foreach (periode_semua() as $p) { echo (int) $p['id'] === (int) $tmp['periode'] ? e($p['nama']) : ''; } ?></b><?php endif; ?></p></div></div>
      <div class="kartu-isi">
        <div class="pmb-peta">
          <?php foreach ($skema['kolom'] as $k => $def): ?>
            <div class="form-baris mb0"><label class="fl"><?= e($def['label']) ?><?= !empty($def['wajib']) ? ' <span class="wajib">*</span>' : '' ?></label>
              <select name="peta[<?= e($k) ?>]"><?= opsi($tmp['kepala'], $peta[$k] ?? '', '— tidak diimpor —') ?></select></div>
          <?php endforeach; ?>
        </div>
        <h3 style="margin:18px 0 8px">Contoh 6 baris pertama</h3>
        <div class="tabel-bungkus"><table class="tabel"><thead><tr><?php foreach ($tmp['kepala'] as $h2): ?><th><?= e($h2) ?></th><?php endforeach; ?></tr></thead><tbody>
          <?php foreach (array_slice($tmp['baris'], 0, 6) as $sel): ?><tr><?php foreach ($tmp['kepala'] as $kol => $h2): ?><td><?= e(mb_strimwidth((string) ($sel[$kol] ?? ''), 0, 40, '…')) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        </tbody></table></div>
        <div class="pmb-aksi-form"><a class="btn btn-garis" href="<?= e(pmb_url('impor', ['jenis' => $jenis])) ?>">Ganti berkas</a><button class="btn btn-utama" type="submit" data-konfirmasi="Proses <?= angka(count($tmp['baris'])) ?> baris? Data dengan nomor yang sama akan diperbarui, bukan digandakan." data-gaya="utama"><?= pmb_ikon('centang', 15) ?> Proses impor</button></div>
      </div>
    </form>
    <?php endif;
    return;
}

$kartu = [
    ['pendaftar', 'Data Pendaftar (Sevima)', 'Impor data pendaftar hasil ekspor Sevima; ekspor kembali apa adanya atau olahan lengkap dengan hasil seleksi.', 'grup', ['pendaftar' => 'Data pendaftar', 'olah' => 'Olahan + hasil tes', 'wa' => 'Nomor WA']],
    ['peminat', 'Peminat & Follow-up', 'Peminat dari pameran, website, atau daftar sekolah; ekspor peminat dan log tindak lanjut.', 'target', ['peminat' => 'Peminat', 'biodata' => 'Biodata siswa', 'kontak' => 'Log follow-up']],
    ['mitra', 'Sekolah, Pemerintah & Industri', 'Daftar sasaran promosi untuk surat massal; ekspor register surat.', 'gedung', ['mitra' => 'Daftar tujuan', 'surat' => 'Register surat']],
    ['nilai', 'Nilai Tes Tulis', 'Unduh templat berisi daftar peserta, isi nilai, lalu impor.', 'ubah', ['nilai' => 'Nilai tulis']],
    ['wawancara', 'Hasil Wawancara', 'Nilai aspek wawancara, rekomendasi, dan catatan.', 'pesan', ['wawancara' => 'Wawancara']],
    ['kesehatan', 'Hasil Tes Kesehatan', 'Tinggi, berat, tensi, buta warna, dan kesimpulan.', 'medis', ['kesehatan' => 'Kesehatan']],
    ['keputusan', 'Keputusan Kelulusan', 'Tetapkan lulus / cadangan / tidak lulus dari daftar yang diputuskan di luar sistem.', 'topi', ['kelulusan' => 'Rekap hasil seleksi']],
];
$hakKartu = ['pendaftar' => 'pendaftar', 'peminat' => 'followup', 'mitra' => 'promosi', 'nilai' => 'tes', 'wawancara' => 'tes', 'kesehatan' => 'tes', 'keputusan' => 'tes'];
$jenisBoleh = array_values(array_filter(['pendaftar', 'peminat', 'mitra', 'nilai', 'wawancara', 'kesehatan', 'keputusan'], $bolehRincian));
$riwayat = $jenisBoleh ? rows('SELECT * FROM pmb_impor WHERE jenis IN (' . in_placeholder($jenisBoleh) . ') ORDER BY id DESC LIMIT 20', $jenisBoleh) : [];
$subjudul = 'Semua unggahan & unduhan Excel dalam satu tempat';
?>
<div class="pmb-grid-menu">
  <?php foreach ($kartu as [$k, $judul2, $ket, $ik, $ekspor]):
      $lihat = $k === 'kesehatan' ? boleh_kesehatan() : boleh_lihat($hakKartu[$k]);
      if (!$lihat) { continue; } ?>
    <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon($ik, 18) ?> <?= e($judul2) ?></h2></div>
      <div class="kartu-isi"><p><?= e($ket) ?></p>
        <?php if (boleh_ubah($hakKartu[$k])): ?><div class="pmb-tombol-baris"><a class="btn btn-utama btn-kecil" href="<?= e(pmb_url('impor', ['jenis' => $k])) ?>"><?= pmb_ikon('impor', 14) ?> Impor</a><a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('impor', ['templat' => $k])) ?>"><?= pmb_ikon('unduh', 14) ?> Templat</a></div><?php endif; ?>
        <div class="pmb-tombol-baris"><?php foreach ($ekspor as $ek => $lb): if ($ek === 'wa' && !boleh_lihat('siaran')) { continue; } ?><a class="btn btn-garis btn-kecil" href="<?= e(pmb_url('impor', ['ekspor' => $ek])) ?>"><?= pmb_ikon('ekspor', 14) ?> <?= e($lb) ?></a><?php endforeach; ?></div>
      </div></div>
  <?php endforeach; ?>
  <div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('grafik', 18) ?> Laporan Lengkap</h2></div><div class="kartu-isi"><p>Satu berkas Excel berisi seluruh rekap: prodi, jalur, gelombang, sekolah asal, kota, tren, promosi, dan follow-up.</p>
    <div class="pmb-tombol-baris"><a class="btn btn-utama btn-kecil" href="<?= e(pmb_url('impor', ['ekspor' => 'laporan'])) ?>"><?= pmb_ikon('ekspor', 14) ?> Unduh laporan PMB <?= e($periode['nama']) ?></a></div></div></div>
</div>
<div class="kartu">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('jam', 18) ?> Riwayat impor</h2></div></div>
  <?php if (!$riwayat): ?><?= sel_kosong('Belum pernah mengimpor') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Waktu</th><th>Jenis</th><th>Berkas</th><th class="tengah">Baru</th><th class="tengah">Diperbarui</th><th class="tengah">Dilewati</th><th>Oleh</th><th class="no-cetak kolom-aksi">Aksi</th></tr></thead><tbody>
  <?php foreach ($riwayat as $r): $s = impor_skema($r['jenis']); ?><tr<?= $r['dibatalkan'] ? ' class="pmb-pudar"' : '' ?>>
    <td class="nowrap"><?= e(tgl_indo($r['waktu'], true)) ?></td><td><?= e($s['judul'] ?? $r['jenis']) ?></td><td><?= e($r['berkas']) ?><?= $r['dibatalkan'] ? ' <span class="lc lc-abu">dibatalkan</span>' : '' ?></td>
    <td class="tengah"><?= angka($r['baru']) ?></td><td class="tengah"><?= angka($r['diperbarui']) ?></td><td class="tengah"><?= angka($r['dilewati']) ?></td><td><?= e(nama_pengguna((int) $r['oleh'])) ?></td>
    <td class="no-cetak"><div class="aksi-baris"><a class="btn btn-hantu btn-ikon" href="<?= e(pmb_url('impor', ['hasil' => $r['id']])) ?>" title="Rincian"><?= pmb_ikon('mata', 15) ?></a>
      <?php if (!$r['dibatalkan'] && in_array($r['jenis'], ['pendaftar', 'peminat'], true) && $r['baru'] > 0 && $s && boleh_ubah($s['seksi'])): ?><form method="post" data-konfirmasi="Hapus <?= angka($r['baru']) ?> data baru dari impor ini? Data yang sudah diproses (dihubungi, dijadwalkan, dinilai, atau diputuskan) tidak ikut dihapus."><?= csrf_field() ?><input type="hidden" name="op" value="batalkan"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-hantu btn-ikon" type="submit" title="Batalkan impor"><?= pmb_ikon('hapus', 15) ?></button></form><?php endif; ?></div></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

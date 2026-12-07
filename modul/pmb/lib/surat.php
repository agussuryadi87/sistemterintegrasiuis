<?php
/** Surat permohonan sosialisasi: templat, penomoran otomatis, dan pembuatan PDF. */

const BULAN_ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
const KODE_JENIS_SURAT = ['sekolah' => 'SKL', 'pemerintah' => 'PEM', 'industri' => 'IND'];

/** Bagian yang dipakai semua jenis surat (kop, penandatangan, narahubung, tembusan). Bawaan dari surat resmi PMB. */
function surat_umum_bawaan(): array
{
    return [
        'kop1' => 'YAYASAN PENDIDIKAN IBNU SINA BATAM (YAPISTA)',
        'kop2' => 'UNIVERSITAS IBNU SINA (UIS)',
        'kop3' => 'PANITIA PENERIMAAN MAHASISWA BARU (PMB)',
        'kop_alamat' => 'Jalan Teuku Umar, Lubuk Baja, Kota Batam-Indonesia, Telp. 0778 – 408 3113',
        'kop_kontak' => 'Email : info@uis.ac.id / uibnusina@gmail.com Website : uis.ac.id',
        'kota' => 'Batam',
        'kiri_jabatan' => "Mengetahui,\nRektor Universitas Ibnu Sina",
        'kiri_nama' => 'Assoc.Prof.Dr. Ir. Larisang, M.T., IPU',
        'kiri_nomor' => 'NIP. 196505132005011001',
        'kanan_jabatan' => "Ketua Pelaksana PMB\nTahun Akademik {tahun_akademik}",
        'kanan_nama' => 'Andi Akbar, SE., MM',
        'kanan_nomor' => 'NUP. 777 0707 688',
        'narahubung' => "Rahmat | 081277700044\nAgus Sutiandi | 085703988906",
        'tembusan' => "Wakil Rektor I, II dan III Universitas Ibnu Sina\nDekan se-Lingkungan Universitas Ibnu Sina",
    ];
}

function surat_templat_bawaan(string $jenis): array
{
    $salam = ['salam' => 'Assalaamu ‘alaikum Warahmatullaahi Wabarakaatuh', 'pembuka' => 'Dengan hormat,', 'salam_penutup' => 'Wassalaamu ‘alaikum Warahmatullaahi Wabarakaatuh'];
    $doa = 'Teriring salam dan doa semoga kita semua senantiasa diberikan kesehatan dan keselamatan oleh Allah SWT, dalam menjalankan aktifitas sehari-hari, aammiin';
    $tutup = 'Demikian surat permohonan ini kami sampaikan. Atas perhatian dan kerja sama yang baik, kami ucapkan terima kasih.';
    if ($jenis === 'pemerintah') {
        return $salam + [
            'perihal' => 'Permohonan Izin Sosialisasi PMB', 'sebutan' => 'Kepala Dinas',
            'paragraf' => implode("\n\n", [
                $doa,
                'Sehubungan dengan dibukanya Pendaftaran Mahasiswa Baru Tahun Akademik {tahun_akademik} Universitas Ibnu Sina (UIS), kami bermaksud untuk melakukan sosialisasi mengenai Sistem Penerimaan Mahasiswa Baru kepada Aparatur Sipil Negara dan pegawai di lingkungan instansi Bapak/Ibu, termasuk informasi kelas bagi yang sudah bekerja serta jalur Rekognisi Pembelajaran Lampau (RPL).',
                'Untuk itu, kami mengajukan permohonan kepada Bapak/Ibu untuk memberikan kesempatan kepada tim kami melakukan sosialisasi tentang Penerimaan Mahasiswa Baru. Kami siap menyesuaikan waktu pelaksanaan dengan jadwal yang tersedia.',
                $tutup,
            ]),
        ];
    }
    if ($jenis === 'industri') {
        return $salam + [
            'perihal' => 'Permohonan Izin Sosialisasi PMB kepada Karyawan', 'sebutan' => 'Pimpinan Perusahaan',
            'paragraf' => implode("\n\n", [
                $doa,
                'Sehubungan dengan dibukanya Pendaftaran Mahasiswa Baru Tahun Akademik {tahun_akademik} Universitas Ibnu Sina (UIS), kami bermaksud untuk melakukan sosialisasi mengenai program studi dan kelas karyawan kepada karyawan di perusahaan Bapak/Ibu yang ingin melanjutkan studi ke jenjang Perguruan Tinggi, termasuk jalur Rekognisi Pembelajaran Lampau (RPL).',
                'Untuk itu, kami mengajukan permohonan kepada Bapak/Ibu Pimpinan untuk memberikan kesempatan kepada tim kami melakukan sosialisasi tentang Penerimaan Mahasiswa Baru. Kami siap menyesuaikan waktu pelaksanaan dengan jadwal yang tersedia.',
                $tutup,
            ]),
        ];
    }
    return $salam + [
        'perihal' => 'Permohonan Izin Sosialisasi PMB', 'sebutan' => 'Kepala Sekolah',
        'paragraf' => implode("\n\n", [
            $doa,
            'Sehubungan dengan dibukanya Pendaftaran Mahasiswa Baru Tahun Akademik {tahun_akademik} Universitas Ibnu Sina (UIS), kami bermaksud untuk melakukan sosialisasi mengenai Sistem Penerimaan Mahasiswa Baru kepada siswa-siswi di sekolah Bapak/Ibu, khususnya bagi kelas tiga yang merupakan calon mahasiswa yang akan melanjutkan studi ke jenjang Perguruan Tinggi.',
            'Untuk itu, kami mengajukan permohonan kepada Bapak/Ibu Kepala Sekolah untuk memberikan kesempatan kepada tim kami melakukan sosialisasi tentang Penerimaan Mahasiswa Baru. Kami siap menyesuaikan waktu pelaksanaan dengan jadwal yang tersedia.',
            $tutup,
        ]),
    ];
}

function surat_umum(): array
{
    $d = json_decode(pengaturan('surat_umum', ''), true);
    return array_merge(surat_umum_bawaan(), is_array($d) ? $d : []);
}

function surat_templat(string $jenis): array
{
    $d = json_decode(pengaturan('surat_templat_' . $jenis, ''), true);
    return array_merge(surat_templat_bawaan($jenis), is_array($d) ? $d : []);
}

function surat_cfg_nomor(): array
{
    return [
        'format' => pengaturan('nomor_format', '{nomor}/UIS/PAN.PMB/{bulan}/{tahun}'),
        'digit'  => max(1, min(6, (int) pengaturan('nomor_digit', '3'))),
        'gabung' => pengaturan('nomor_gabung', '1') === '1',
        'awal'   => max(1, (int) pengaturan('nomor_awal', '1')),
    ];
}

function surat_kunci_urut(string $jenis): string
{
    return surat_cfg_nomor()['gabung'] ? 'surat' : 'surat_' . $jenis;
}

function surat_format_nomor(int $urutan, string $jenis, string $tanggal): string
{
    $c = surat_cfg_nomor();
    $t = strtotime($tanggal);
    return strtr($c['format'], [
        '{nomor}'       => str_pad((string) $urutan, $c['digit'], '0', STR_PAD_LEFT),
        '{bulan}'       => BULAN_ROMAWI[(int) date('n', $t)],
        '{bulan_angka}' => date('m', $t),
        '{tahun}'       => date('Y', $t),
        '{jenis}'       => KODE_JENIS_SURAT[$jenis] ?? 'UMUM',
    ]);
}

/** Perkiraan nomor berikutnya (hanya untuk ditampilkan; nomor pasti diambil saat surat disimpan). */
function surat_nomor_berikut(string $jenis, string $tanggal): string
{
    $tahun = (int) substr($tanggal, 0, 4);
    $t = val('SELECT terakhir FROM pmb_nomor WHERE kunci = ? AND tahun = ?', [surat_kunci_urut($jenis), $tahun]);
    $n = $t === null ? surat_cfg_nomor()['awal'] : (int) $t + 1;
    while (val('SELECT 1 FROM pmb_surat WHERE nomor = ?', [surat_format_nomor($n, $jenis, $tanggal)])) {
        $n++;
    }
    return surat_format_nomor($n, $jenis, $tanggal);
}

/** Salinan seluruh isi surat saat diterbitkan, agar perubahan templat tidak mengubah surat lama. */
function surat_isi(string $jenis, string $perihal, string $lampiran, ?array $periode): array
{
    $isi = surat_umum() + surat_templat($jenis);
    $isi['perihal'] = $perihal;
    $isi['lampiran'] = $lampiran;
    $isi['tahun_akademik'] = (string) ($periode['tahun_akademik'] ?? '');
    $isi['ttd'] = pengaturan('ttd_otomatis') === '1';
    return $isi;
}

/**
 * Terbitkan surat baru dengan nomor urut otomatis (aman bila dua orang membuat bersamaan).
 * @return int id surat
 */
function surat_buat(array $d): int
{
    $periode = null;
    foreach (periode_semua() as $p) {
        if ((int) $p['id'] === (int) $d['periode_id']) {
            $periode = $p;
        }
    }
    $kunci = surat_kunci_urut($d['jenis']);
    $tahun = (int) substr($d['tanggal'], 0, 4);
    db()->beginTransaction();
    try {
        q('INSERT IGNORE INTO pmb_nomor (kunci, tahun, terakhir) VALUES (?, ?, ?)', [$kunci, $tahun, surat_cfg_nomor()['awal'] - 1]);
        $n = (int) val('SELECT terakhir FROM pmb_nomor WHERE kunci = ? AND tahun = ? FOR UPDATE', [$kunci, $tahun]);
        do {
            $nomor = surat_format_nomor(++$n, $d['jenis'], $d['tanggal']);
        } while (val('SELECT 1 FROM pmb_surat WHERE nomor = ?', [$nomor]));
        q('UPDATE pmb_nomor SET terakhir = ? WHERE kunci = ? AND tahun = ?', [$n, $kunci, $tahun]);
        $id = insert('pmb_surat', [
            'jenis' => $d['jenis'], 'mitra_id' => $d['mitra_id'] ?: null, 'periode_id' => $periode['id'] ?? null,
            'urutan' => $n, 'tahun' => $tahun, 'nomor' => $nomor, 'tanggal' => $d['tanggal'], 'perihal' => $d['perihal'],
            'tujuan_sebutan' => $d['tujuan_sebutan'], 'tujuan_nama' => $d['tujuan_nama'], 'tujuan_alamat' => $d['tujuan_alamat'],
            'isi' => json_encode(surat_isi($d['jenis'], $d['perihal'], $d['lampiran'], $periode), JSON_UNESCAPED_UNICODE),
            'jadwal_kunjungan' => $d['jadwal_kunjungan'] ?: null, 'petugas' => $d['petugas'], 'dibuat_oleh' => pid(),
        ]);
        db()->commit();
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }
    pmb_catat('buat_surat', 'surat', $id, $nomor . ' — ' . $d['tujuan_nama']);
    return $id;
}

function surat_ambil(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    return $ids ? rows('SELECT * FROM pmb_surat WHERE id IN (' . in_placeholder($ids) . ') ORDER BY tahun, urutan', $ids) : [];
}

function surat_berkas_ttd(string $nama): ?string
{
    foreach (['png', 'jpg'] as $x) {
        $f = PMB_ROOT . "/uploads/ttd/$nama.$x";
        if (is_file($f)) {
            return $f;
        }
    }
    return null;
}

function pdf_kop(Pdf $pdf, array $u, bool $denganLogo = true): void
{
    if ($denganLogo) {
        $pdf->gambar(PMB_ROOT . '/assets/img/logo-uis.png', 66, 20, 76);
    }
    $tengah = 345;
    $pdf->warna(0.06, 0.45, 0.2);
    foreach ([[36, $u['kop1'], 13.7], [58, $u['kop2'], 19.8], [78, $u['kop3'], 13.7]] as [$y, $teks, $uk]) {
        $pdf->font('Times-Bold', $uk);
        while ($pdf->lebar($teks) > 410 && $uk > 9) {
            $pdf->font('Times-Bold', $uk -= 0.5);
        }
        $pdf->teks($tengah, $y, $teks, 'tengah');
    }
    $pdf->warna(0, 0, 0);
    $pdf->font('Times-Roman', 9.1);
    $pdf->teks($tengah, 90, $u['kop_alamat'], 'tengah');
    $pdf->teks($tengah, 101, $u['kop_kontak'], 'tengah');
    $pdf->warna(0.09, 0.35, 0.15);
    $pdf->garis(22, 111, 573, 111, 2.8);
    $pdf->garis(22, 114.6, 573, 114.6, 0.8);
    $pdf->warna(0, 0, 0);
}

/** Gambar satu halaman surat; kembalikan posisi bawah isi (untuk memilih ukuran huruf). */
function surat_halaman(Pdf $pdf, array $s, float $fs, bool $gambar = true): float
{
    $u = array_merge(surat_umum_bawaan(), surat_templat_bawaan($s['jenis']), (array) json_decode((string) $s['isi'], true));
    $ganti = [
        '{tahun_akademik}' => (string) ($u['tahun_akademik'] ?? ''), '{tujuan_nama}' => $s['tujuan_nama'],
        '{tujuan_sebutan}' => $s['tujuan_sebutan'], '{kota}' => $u['kota'], '{universitas}' => 'Universitas Ibnu Sina',
    ];
    $t = static fn (string $x): string => strtr($x, $ganti);
    $h = $fs * 1.16;
    $kiri = 72.0;
    $lebar = 451.0;
    $pdf->halamanBaru();
    pdf_kop($pdf, $u, $gambar);

    $pdf->font('Helvetica', $fs);
    $y = 134.0;
    foreach (['Nomor' => $s['nomor'], 'Lampiran' => (string) ($u['lampiran'] ?? ''), 'Perihal' => $s['perihal']] as $label => $nilai) {
        $pdf->font('Helvetica', $fs);
        $pdf->teks($kiri, $y, $label);
        $pdf->teks(122, $y, ':');
        if ($label === 'Nomor') {
            $tgl = $u['kota'] . ', ' . tgl_indo($s['tanggal']);
            $pdf->teks(min(378, 522 - $pdf->lebar($tgl)), $y, $tgl);
        }
        $pdf->font($label === 'Perihal' ? 'Helvetica-Bold' : 'Helvetica', $fs);
        $y = $nilai === '' ? $y + $h : $pdf->paragraf(128, $y, 380, $nilai, $h, false);
    }
    $y += $h * 0.9;
    $pdf->font('Helvetica', $fs);
    $pdf->teks($kiri, $y, 'Kepada Yth.');
    $y += $h;
    $pdf->font('Helvetica-Bold', $fs);
    $y = $pdf->paragraf($kiri, $y, 320, $s['tujuan_sebutan'], $h, false);
    $y = $pdf->paragraf($kiri, $y, 320, $s['tujuan_nama'], $h, false);
    $pdf->font('Helvetica', $fs);
    $pdf->teks($kiri, $y, 'di');
    $y += $h;
    $pdf->teks(87, $y, '-');
    $y = $pdf->paragraf(105, $y, 300, trim($s['tujuan_alamat']) !== '' ? $s['tujuan_alamat'] : 'Tempat', $h, false);

    $y += $h * 1.8;
    $pdf->font('Helvetica-Oblique', $fs);
    $pdf->teks($kiri, $y, $u['salam']);
    $y += $h;
    $pdf->font('Helvetica', $fs);
    $pdf->teks($kiri, $y, $u['pembuka']);
    $y += $h * 1.65;
    foreach (preg_split('/\n\s*\n/', str_replace("\r", '', $t($u['paragraf']))) as $i => $par) {
        $y = $pdf->paragraf($kiri, $y, $lebar, trim(str_replace("\n", ' ', $par)), $h, true, $i === 0 ? 0 : 22) + $h * 0.55;
    }
    $y += $h * 0.25;
    $pdf->font('Helvetica-Oblique', $fs);
    $pdf->teks($kiri, $y, $u['salam_penutup']);

    // blok tanda tangan: Rektor (kiri) dan Ketua Pelaksana (kanan)
    $y += $h * 3.1;
    $atas = $y;
    $pdf->font('Helvetica', $fs);
    $barisK = array_values(array_filter(array_map('trim', explode("\n", $t($u['kiri_jabatan'])))));
    $barisN = array_values(array_filter(array_map('trim', explode("\n", $t($u['kanan_jabatan'])))));
    foreach ($barisK as $i => $b) {
        $pdf->teks(94, $atas + $i * $h, $b);
    }
    foreach ($barisN as $i => $b) {
        $pdf->teks(386, $atas + $i * $h, $b);
    }
    $bawahJabatan = $atas + (max(count($barisK), count($barisN)) - 1) * $h;
    if ($gambar && !empty($u['ttd'])) {
        foreach ([['stempel_kiri', 80, 78], ['ttd_kiri', 140, 105], ['stempel_kanan', 378, 105], ['ttd_kanan', 440, 90]] as [$nama, $x, $w]) {
            $f = surat_berkas_ttd($nama);
            if ($f && ($ukuran = @getimagesize($f))) {
                $tinggi = $w * $ukuran[1] / $ukuran[0];
                if ($tinggi > 72) {
                    $w *= 72 / $tinggi;
                    $tinggi = 72;
                }
                $pdf->gambar($f, $x, $bawahJabatan + 40 - $tinggi / 2, $w, $tinggi);
            }
        }
    }
    $y = $bawahJabatan + max(70, $h * 5.8);
    $pdf->font('Helvetica-Bold', $fs);
    $pdf->teks(94, $y, $u['kiri_nama'], 'kiri', true);
    $pdf->teks(386, $y, $u['kanan_nama'], 'kiri', true);
    $y += $h * 1.1;
    $pdf->font('Helvetica', $fs);
    $pdf->teks(94, $y, $u['kiri_nomor']);
    $pdf->teks(386, $y, $u['kanan_nomor']);

    $daftar = static fn (string $x): array => array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $x)))));
    $hub = $daftar((string) $u['narahubung']);
    if ($hub) {
        $y += $h * 3.2;
        $pdf->teks($kiri, $y, 'Narahubung:');
        foreach ($hub as $b) {
            $y += $h;
            $pdf->teks($kiri, $y, '-');
            $pdf->teks(90, $y, $b);
        }
    }
    $tembus = $daftar((string) $u['tembusan']);
    if ($tembus) {
        $y += $h * 2;
        $pdf->teks($kiri, $y, 'Tembusan :');
        foreach ($tembus as $i => $b) {
            $y += $h;
            $pdf->teks($kiri, $y, ($i + 1) . '.');
            $y = $pdf->paragraf(90, $y, $lebar - 18, $b, $h, false) - $h;
        }
    }
    if (($s['status'] ?? '') === 'batal') {
        $pdf->warna(0.8, 0.1, 0.1);
        $pdf->font('Helvetica-Bold', 40);
        $pdf->teks(297, 470, 'DIBATALKAN', 'tengah');
        $pdf->warna(0, 0, 0);
    }
    return $y;
}

function surat_pdf(array $daftar): string
{
    $pdf = new Pdf();
    foreach ($daftar as $s) {
        $ukuran = 11.0;
        foreach ([11.0, 10.5, 10.0, 9.5, 9.0] as $ukuran) {
            if (surat_halaman(new Pdf(), $s, $ukuran, false) <= 818) {
                break;
            }
        }
        surat_halaman($pdf, $s, $ukuran);
    }
    return $pdf->keluaran(count($daftar) === 1 ? 'Surat ' . $daftar[0]['nomor'] : 'Surat Sosialisasi PMB');
}

function surat_nama_berkas(array $s): string
{
    $urut = str_pad((string) $s['urutan'], 3, '0', STR_PAD_LEFT);
    return $urut . '. Surat Izin Sosialisasi ' . $s['tujuan_nama'] . '.pdf';
}

/** Link biodata untuk tujuan surat; dibuat sekali per surat. */
function tautan_buat(string $nama, ?int $mitraId, ?int $suratId, ?int $periodeId, ?string $sampai = null): int
{
    do {
        $kode = substr(strtr(base64_encode(random_bytes(12)), '+/=', 'xyz'), 0, 10);
    } while (val('SELECT 1 FROM pmb_tautan WHERE kode = ?', [$kode]));
    return insert('pmb_tautan', ['kode' => $kode, 'nama' => mb_substr($nama, 0, 190), 'mitra_id' => $mitraId, 'surat_id' => $suratId,
        'periode_id' => $periodeId, 'berlaku_sampai' => $sampai, 'dibuat_oleh' => pid()]);
}

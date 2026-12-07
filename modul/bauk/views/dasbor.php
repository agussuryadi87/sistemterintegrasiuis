<?php
/** Tampilan Beranda BAUK. Dibungkus fungsi agar tidak menimpa variabel perute ($judul, $h, dst). */
function dsb_tampil(array $data): void
{
    $bidang = [
        'keu'   => ['Bidang Keuangan', 'audit', '#1f8a4c', url('rapb')],
        'jad'   => ['Kepegawaian & BKD', 'topi', '#2c8fc4', url('jad')],
        'aset'  => ['Sarana dan Prasarana', 'aset', '#c97a1a', url('aset')],
        'hibah' => ['Perencanaan dan Hibah', 'hibah', '#2a9d97', url('hibah')],
    ];
    $ikon = static function (string $nama, string $warna): string {
        return '<span class="dsb-ikon" style="--c:' . $warna . '">' . ikon($nama, 17) . '</span>';
    };
    $kartu = static function (string $judul, string $isi): string {
        return '<section class="dsb-kartu"><header class="dsb-kepala"><div><h3>' . e($judul) . '</h3></div></header>' . $isi . '</section>';
    };
    $kosong = static function (string $teks): string {
        return '<p class="dsb-kosong">' . ikon('kosong', 30) . e($teks) . '</p>';
    };
    $angkaKartu = static function (array $daftar) use ($ikon): string {
        $s = '<div class="dsb-angka">';
        foreach ($daftar as [$label, $nilai, $ik, $warna, $ket, $gambar, $url]) {
            $s .= '<a class="dsb-kartu dsb-tile" style="--c:' . $warna . '" href="' . e($url) . '"><span class="dsb-tile-atas">' . $ikon($ik, $warna) . '<span>' . e($label) . '</span></span>'
                . '<strong' . (mb_strlen($nilai) > 9 ? ' class="panjang"' : '') . '>' . e($nilai) . '</strong><span class="dsb-tile-ket">' . $ket . '</span>' . $gambar . '</a>';
        }
        return $s . '</div>';
    };
    $kepalaBidang = static function (string $k, int $tahun = 0, bool $contoh = false) use ($bidang): string {
        [$nama, $ik, $warna, $url] = $bidang[$k];
        return '<header class="dsb-bidang" style="--c:' . $warna . '"><span class="lambang">' . ikon($ik, 22) . '</span><div><h2>' . e($nama . ($tahun ? ' · ' . $tahun : '')) . '</h2></div>'
            . ($contoh ? '<span class="contoh">Memuat data contoh</span>' : '') . '<a class="buka no-cetak" href="' . e($url) . '">Buka bidang ' . ikon('kanan', 14) . '</a></header>';
    };

    /* ---- indikator utama & pekerjaan menunggu ---- */
    $indikator = [];
    $tugas = [];
    if (!empty($data['keu'])) {
        $d = $data['keu'];
        $indikator[] = ['keu', 'Realisasi belanja', $d['setuju']['rbel'], $d['setuju']['bel'],
            $d['setuju']['bel'] > 0 ? dsb_rp($d['setuju']['rbel']) . ' dari ' . dsb_rp($d['setuju']['bel']) : 'Belum ada RAPB disetujui'];
        $tugas[] = ['dokumen', 'RAPB menunggu persetujuan', $d['diajukan'], url('rapb'), 'keu', true];
        $tugas[] = ['segitiga', 'Temuan audit belum selesai', $d['temuanBuka'], url('audit'), 'keu', true];
        $tugas[] = ['audit', 'Audit tahun buku masih berjalan', $d['auditJalan'], url('audit'), 'keu', false];
    }
    if (!empty($data['jad'])) {
        $d = $data['jad'];
        $indikator[] = ['jad', 'Dosen tersertifikasi', $d['kini']['serdos'], $d['kini']['n'], angka($d['kini']['serdos']) . ' dari ' . angka($d['kini']['n']) . ' dosen'];
        $tugas[] = ['tumbuh', 'Dosen eligible kenaikan jabatan', array_sum($d['eligible']), url('jad_eligible'), 'jad', false];
        $tugas[] = ['pengguna', 'Dosen belum punya jabatan fungsional', $d['jafung']['Tenaga Pendidik / Belum Jafung'], url('jad_data'), 'jad', false];
    }
    if (!empty($data['aset'])) {
        $d = $data['aset'];
        $indikator[] = ['aset', 'Barang kondisi baik', $d['kondisi']['baik'], $d['unit'], angka($d['kondisi']['baik']) . ' dari ' . angka($d['unit']) . ' unit'];
        $tugas[] = ['segitiga', 'Kerusakan sarana belum selesai', $d['rusakBuka']['sarana'] ?? 0, url('aset_sarana'), 'aset', true];
        $tugas[] = ['alat', 'Kerusakan prasarana belum selesai', $d['rusakBuka']['prasarana'] ?? 0, url('aset_prasarana'), 'aset', true];
        $tugas[] = ['catatan', 'Pengajuan barang menunggu keputusan', $d['alur']['diajukan']['n'], url('aset_pengajuan', ['status' => 'diajukan']), 'aset', true];
        $tugas[] = ['kirim', 'Pengajuan disetujui, belum dibeli', $d['alur']['disetujui']['n'], url('aset_pengajuan', ['status' => 'disetujui']), 'aset', false];
        $tugas[] = ['cari', 'Stock opname masih berjalan', $d['opnameJalan'], url('aset_opname'), 'aset', false];
    }
    if (!empty($data['hibah'])) {
        $d = $data['hibah'];
        $indikator[] = ['hibah', 'Dana hibah disetujui', $d['total']['disetujui'], $d['total']['diusulkan'],
            $d['total']['diusulkan'] > 0 ? dsb_rp($d['total']['disetujui']) . ' dari ' . dsb_rp($d['total']['diusulkan']) : 'Belum ada usulan hibah'];
        $tugas[] = ['hibah', 'Usulan hibah menunggu keputusan', $d['menunggu'], url('hibah'), 'hibah', false];
    }
    usort($tugas, static function ($a, $b) { return [$b[2] > 0, $b[5]] <=> [$a[2] > 0, $a[5]]; });
    $perlu = count(array_filter($tugas, static function ($t) { return $t[2] > 0; }));
    ?>
<div class="dsb">

  <?php if ($indikator): ?>
  <div class="dsb-capaian">
    <?php foreach ($indikator as [$k, $label, $bagian, $total, $ket]): [$nama, $ik, $warna] = $bidang[$k]; ?>
    <a class="dsb-capai" style="--c:<?= $warna ?>" href="#bidang-<?= $k ?>">
      <span class="nama"><?= ikon($ik, 15) ?><?= e($nama) ?></span>
      <?= dsb_cincin($total > 0 ? $bagian / $total * 100 : 0, '<b>' . e($total > 0 ? dsb_persen($bagian, $total) : '-') . '</b>') ?>
      <span class="teks"><strong><?= e($label) ?></strong><small><?= e($ket) ?></small></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($tugas): ?>
  <section class="dsb-kartu">
    <header class="dsb-kepala"><?= $ikon('lonceng', '#d9465f') ?><div><h3>Perlu perhatian</h3></div>
      <span class="dsb-pil <?= $perlu ? 'merah' : 'hijau' ?>"><?= $perlu ? $perlu . ' perlu ditindaklanjuti' : 'Semua beres' ?></span></header>
    <?php if ($perlu): ?>
    <ul class="dsb-tugas">
      <?php foreach (array_slice($tugas, 0, $perlu) as [$ik, $label, $n, $url, $k, $mendesak]): ?>
      <li><a href="<?= e($url) ?>" title="<?= e($bidang[$k][0]) ?>"><?= $ikon($ik, $bidang[$k][2]) ?><span><?= e($label) ?></span>
        <b class="dsb-pil <?= $mendesak ? 'merah' : 'emas' ?>"><?= angka($n) ?></b></a></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php /* ================= Bidang Keuangan ================= */ ?>
  <?php if (array_key_exists('keu', $data)): $d = $data['keu']; ?>
  <section class="dsb-seksi" id="bidang-keu">
    <?= $kepalaBidang('keu', (int) ($d['tahun'] ?? 0), !empty($d['contoh'])) ?>
    <?php if (!$d): ?><?= $kartu('Data tidak dapat dibaca', $kosong('Terjadi kendala saat membaca data keuangan.')) ?><?php else: ?>
    <?php $s = $d['setuju']; $nDok = count($d['dok']); ?>
    <?= $angkaKartu([
        ['Pendapatan disetujui', dsb_rp($s['pend']), 'unduh', '#1f8a4c', $s['pend'] > 0 ? 'terealisasi <em>' . dsb_persen($s['rpend'], $s['pend']) . '</em> · ' . e(dsb_rp($s['rpend'])) : 'belum ada yang disetujui', dsb_meter($s['rpend'], $s['pend']), url('rapb')],
        ['Belanja disetujui', dsb_rp($s['bel']), 'unggah', '#2468d8', $s['bel'] > 0 ? 'terealisasi <em>' . dsb_persen($s['rbel'], $s['bel']) . '</em> · ' . e(dsb_rp($s['rbel'])) : 'belum ada yang disetujui', dsb_meter($s['rbel'], $s['bel']), url('rapb')],
        ['Dokumen RAPB', angka($nDok), 'dokumen', '#6a4ce2', '<em>' . angka($d['status']['disetujui']) . '</em> disetujui · ' . angka($d['status']['diajukan']) . ' menunggu', dsb_meter($d['status']['disetujui'], $nDok), url('rapb')],
        ['Audit independen', angka($d['auditJumlah']), 'audit', '#0f8a8a', '<em>' . angka($d['auditSelesai']) . '</em> selesai · ' . angka($d['temuanBuka']) . ' temuan terbuka', dsb_meter($d['auditSelesai'], $d['auditJumlah']), url('audit')],
    ]) ?>
    <div class="dsb-dua">
      <?= $kartu('Belanja per unit: rencana dan realisasi', $d['dok'] ? dsb_anggaran($d['dok']) : $kosong('Belum ada dokumen RAPB')) ?>
      <?= $kartu('Status dokumen RAPB', $nDok ? dsb_donat([['Disetujui', $d['status']['disetujui'], '#008a17'], ['Diajukan', $d['status']['diajukan'], '#2468d8'], ['Draf', $d['status']['draf'], '#a7afbd'], ['Ditolak', $d['status']['ditolak'], '#dc3c3d']], 'dokumen') : $kosong('Belum ada dokumen RAPB')) ?>
    </div>
    <?= $kartu('Audit independen per tahun buku', $d['audit'] ? dsb_audit($d['audit']) : $kosong('Belum ada data audit')) ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php /* ================= Kepegawaian & BKD ================= */ ?>
  <?php if (array_key_exists('jad', $data)): $d = $data['jad']; ?>
  <section class="dsb-seksi" id="bidang-jad">
    <?= $kepalaBidang('jad', (int) ($d['tahun'] ?? 0)) ?>
    <?php if (!$d): ?><?= $kartu('Data tidak dapat dibaca', $kosong('Terjadi kendala saat membaca data dosen.')) ?><?php else: ?>
    <?php
      $k = $d['kini'];
      $selisih = $d['lalu'] ? $k['n'] - $d['lalu']['n'] : 0;
      $eli = $d['eligible'];
    ?>
    <?= $angkaKartu([
        ['Dosen ' . $d['tahun'], angka($k['n']), 'grup', '#2c8fc4', $d['lalu'] ? '<em class="dsb-naik">' . ($selisih >= 0 ? '+' : '−') . angka(abs($selisih)) . '</em> dari tahun lalu' : '', dsb_spark(array_column($d['per'], 'n')), url('jad_data')],
        ['Tersertifikasi', angka($k['serdos']), 'centang', '#00957a', '<em>' . dsb_persen($k['serdos'], $k['n']) . '</em> dari dosen', dsb_meter($k['serdos'], $k['n']), url('jad')],
        ['Berpendidikan S3', angka($k['s3']), 'topi', '#6a4ce2', '<em>' . dsb_persen($k['s3'], $k['n']) . '</em> dari dosen', dsb_meter($k['s3'], $k['n']), url('jad')],
        ['Eligible kenaikan jabatan', angka(array_sum($eli)), 'tumbuh', '#d97a12', 'GB <em>' . angka($eli['gb']) . '</em> · LK <em>' . angka($eli['lk']) . '</em> · Lektor <em>' . angka($eli['lektor']) . '</em>', dsb_meter(array_sum($eli), $k['n']), url('jad_eligible')],
    ]) ?>
    <div class="dsb-dua">
      <?php
        $tahunDosen = array_map('strval', array_keys($d['per']));
        $isi = $d['per'] ? dsb_kolom($tahunDosen, [
            ['Seluruh dosen', '#2468d8', array_column($d['per'], 'n')],
            ['Tersertifikasi', '#00a37a', array_column($d['per'], 'serdos')],
            ['Berpendidikan S3', '#f2a600', array_column($d['per'], 's3')],
        ], ['angka' => 'akhir', 'kepala' => 'Tahun', 'aria' => 'Perkembangan jumlah dosen per tahun']) : $kosong('Belum ada data dosen');
        echo $kartu('Perkembangan dosen per tahun', $isi);
        $ramp = ['#86b8f4', '#5c9fee', '#3585e4', '#206bc6', '#15529e'];
        $baris = [];
        $i = 0;
        foreach ($d['jafung'] as $nama => $n) {
            $baris[] = [$nama === 'Tenaga Pendidik / Belum Jafung' ? 'Belum berjabatan fungsional' : $nama, $n, angka($n) . ' · ' . dsb_persen($n, $k['n']), '', $ramp[$i++]];
        }
        echo $kartu('Jabatan fungsional', $k['n'] ? dsb_batang($baris) : $kosong('Belum ada data dosen'));
      ?>
    </div>
    <div class="dsb-dua">
      <?= $kartu('Dosen per program studi', $d['prodi'] ? dsb_prodi($d['prodi']) : $kosong('Belum ada data dosen')) ?>
      <?php
        $warnaPd = ['S2' => '#2c8fc4', 'S3' => '#6a4ce2'];
        $pd = [];
        $cadangan = ['#00957a', '#d97a12', '#a7afbd'];
        $i = 0;
        foreach ($d['pendidikan'] as $nama => $n) {
            $pd[] = [$nama, $n, $warnaPd[$nama] ?? $cadangan[$i++ % 3]];
        }
        $ik2 = [];
        $warnaIk = ['#2468d8', '#f47230', '#00957a', '#a7afbd'];
        $i = 0;
        foreach (array_slice($d['ikatan'], 0, 4, true) as $nama => $n) {
            $ik2[] = [$nama, $n, $warnaIk[$i++]];
        }
        echo $kartu('Komposisi dosen', $k['n'] ? '<div class="dsb-komposisi">' . dsb_pita('Pendidikan tertinggi', $pd) . dsb_pita('Status penugasan', $ik2) . '</div>' : $kosong('Belum ada data dosen'));
      ?>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php /* ================= Sarana dan Prasarana ================= */ ?>
  <?php if (array_key_exists('aset', $data)): $d = $data['aset']; ?>
  <section class="dsb-seksi" id="bidang-aset">
    <?= $kepalaBidang('aset') ?>
    <?php if (!$d): ?><?= $kartu('Data tidak dapat dibaca', $kosong('Terjadi kendala saat membaca data aset.')) ?><?php else: ?>
    <?php
      $r = $d['rusak'];
      $semuaRusak = array_sum($r) - $r['ditolak'];
      $buka = $r['dilaporkan'] + $r['diproses'];
      $al = $d['alur'];
      $kumulatif = [];
      $jalan = 0;
      foreach ($d['perolehan'] as $n) {
          $jalan += $n;
          $kumulatif[] = $jalan;
      }
    ?>
    <?= $angkaKartu([
        ['Barang aktif', angka($d['unit']), 'aset', '#c97a1a', 'nilai <em>' . e(dsb_rp($d['nilai'])) . '</em>', dsb_spark($kumulatif), url('aset_barang')],
        ['Ruangan aktif', angka($d['ruang']), 'gedung', '#2468d8', $d['ruang'] ? '<em>' . dsb_persen($d['ruangTerisi'], $d['ruang']) . '</em> sudah terdata' : 'belum ada ruangan', dsb_meter($d['ruangTerisi'], $d['ruang']), url('aset_ruang')],
        ['Kerusakan belum selesai', angka($buka), 'segitiga', '#d9465f', $semuaRusak ? '<em>' . angka($r['selesai']) . '</em> dari ' . angka($semuaRusak) . ' selesai' : 'belum ada laporan', dsb_meter($r['selesai'], $semuaRusak), url('aset_sarana')],
        ['Menunggu pembelian', angka($al['disetujui']['n']), 'catatan', '#6a4ce2', 'senilai <em>' . e(dsb_rp($al['disetujui']['nilai'])) . '</em>', dsb_meter($al['diterima']['n'], $al['diajukan']['n'] + $al['disetujui']['n'] + $al['dibeli']['n'] + $al['diterima']['n']), url('aset_pengajuan', ['status' => 'disetujui'])],
    ]) ?>
    <div class="dsb-tiga">
      <?= $kartu('Kondisi barang', $d['unit'] ? dsb_donat([['Baik', $d['kondisi']['baik'], '#008a17'], ['Rusak ringan', $d['kondisi']['rusak_ringan'], '#f2a600'], ['Rusak berat', $d['kondisi']['rusak_berat'], '#dc3c3d'], ['Hilang', $d['kondisi']['hilang'], '#a7afbd']], 'unit') : $kosong('Belum ada barang')) ?>
      <?php
        $baris = array_map(static function ($x) { return [$x[0], $x[1], angka($x[1]) . ' unit', $x[2] > 0 ? 'nilai ' . dsb_rp($x[2]) : '']; }, $d['kategori']);
        echo $kartu('Barang per kategori', $baris ? '<div style="--b:#c97a1a">' . dsb_batang($baris) . '</div>' : $kosong('Belum ada barang'));
        $adaRusak = array_sum($d['rusakBulan']['sarana']) + array_sum($d['rusakBulan']['prasarana']);
        echo $kartu('Laporan kerusakan · 6 bulan', $adaRusak ? dsb_kolom($d['bulan'], [['Sarana', '#2468d8', $d['rusakBulan']['sarana']], ['Prasarana', '#f47230', $d['rusakBulan']['prasarana']]], ['tumpuk' => true, 'kepala' => 'Bulan', 'aria' => 'Laporan kerusakan enam bulan terakhir']) : $kosong('Tidak ada laporan dalam 6 bulan'));
      ?>
    </div>
    <div class="dsb-dua">
      <?= $kartu('Perolehan barang per tahun', $d['perolehan'] ? dsb_kolom(array_map('strval', array_keys($d['perolehan'])), [['Unit diperoleh', '#c97a1a', array_values($d['perolehan'])]], ['kepala' => 'Tahun', 'aria' => 'Jumlah unit barang menurut tahun perolehan']) : $kosong('Tahun perolehan belum diisi')) ?>
      <?= $kartu('Alur pengajuan barang', dsb_alur([
          ['Menunggu keputusan', $al['diajukan']['n'], $al['diajukan']['nilai'], '', '#2468d8', url('aset_pengajuan', ['status' => 'diajukan'])],
          ['Disetujui', $al['disetujui']['n'], $al['disetujui']['nilai'], '', '#6a4ce2', url('aset_pengajuan', ['status' => 'disetujui'])],
          ['Dibeli', $al['dibeli']['n'], $al['dibeli']['nilai'], '', '#d97a12', url('aset_pengajuan', ['status' => 'dibeli'])],
          ['Diterima', $al['diterima']['n'], $al['diterima']['nilai'], '', '#008a17', url('aset_pengajuan', ['status' => 'diterima'])],
          ['Ditolak', $al['ditolak']['n'], $al['ditolak']['nilai'], '', '#a7afbd', url('aset_pengajuan', ['status' => 'ditolak'])],
      ])) ?>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php /* ================= Perencanaan dan Hibah ================= */ ?>
  <?php if (array_key_exists('hibah', $data)): $d = $data['hibah']; ?>
  <section class="dsb-seksi" id="bidang-hibah">
    <?= $kepalaBidang('hibah', 0, !empty($d['contoh'])) ?>
    <?php if (!$d): ?><?= $kartu('Data tidak dapat dibaca', $kosong('Terjadi kendala saat membaca data hibah.')) ?><?php else: $t = $d['total']; ?>
    <?= $angkaKartu([
        ['Usulan hibah', angka($t['jumlah']), 'catatan', '#2a9d97', '<em>' . angka($d['menunggu']) . '</em> menunggu keputusan', dsb_meter($t['diputuskan'], $t['jumlah']), url('hibah')],
        ['Didanai', angka($t['didanai']), 'centang', '#008a17', '<em>' . dsb_persen($t['didanai'], $t['jumlah']) . '</em> dari usulan', dsb_meter($t['didanai'], $t['jumlah']), url('hibah')],
        ['Dana diusulkan', dsb_rp($t['diusulkan']), 'unggah', '#2468d8', $t['jumlah'] ? 'rata-rata <em>' . e(dsb_rp($t['diusulkan'] / $t['jumlah'])) . '</em>' : 'belum ada usulan', dsb_spark($d['diusulkan']), url('hibah_rekap')],
        ['Dana disetujui', dsb_rp($t['disetujui']), 'unduh', '#6a4ce2', '<em>' . dsb_persen($t['disetujui'], $t['diusulkan']) . '</em> dari diusulkan', dsb_meter($t['disetujui'], $t['diusulkan']), url('hibah_rekap')],
    ]) ?>
    <?php
      $warnaH = ['diusulkan' => '#2468d8', 'direview' => '#f2a600', 'disetujui' => '#008a17', 'berjalan' => '#6a4ce2', 'selesai' => '#00b894', 'ditolak' => '#dc3c3d'];
      $irisan = [];
      foreach (HIBAH_STATUS as $s => $x) {
          $irisan[] = [$x['label'], $d['status'][$s] ?? 0, $warnaH[$s]];
      }
      $sumber = array_map(static function ($x) { return [$x[0], $x[1], dsb_rp($x[1]), angka($x[3]) . ' usulan · diusulkan ' . dsb_rp($x[2])]; }, $d['sumber']);
    ?>
    <div class="dsb-tiga">
      <?= $kartu('Dana hibah per tahun', $d['label'] ? dsb_kolom($d['label'], [['Diusulkan', '#2468d8', $d['diusulkan']], ['Disetujui', '#00a37a', $d['disetujui']]], ['uang' => true, 'kepala' => 'Tahun', 'aria' => 'Dana hibah diusulkan dan disetujui per tahun']) : $kosong('Belum ada usulan hibah')) ?>
      <?= $kartu('Status usulan', $t['jumlah'] ? dsb_donat($irisan, 'usulan') : $kosong('Belum ada usulan hibah')) ?>
      <?= $kartu('Dana disetujui per sumber', $sumber ? '<div style="--b:#2a9d97">' . dsb_batang($sumber) . '</div>' : $kosong('Belum ada sumber dana')) ?>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

</div>
<?php
}

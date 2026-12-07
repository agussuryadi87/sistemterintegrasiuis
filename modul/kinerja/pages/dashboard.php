<?php
/**
 * BERANDA SIM KINERJA — ringkas: capaian kinerja, status pengajuan, anggaran RKAT yang terkait, dan pintasan.
 * Isi menyesuaikan peran: pencatat (data sendiri), pemantau (data tim), pemilik/penerima program (anggaran).
 */
require_once APP_ROOT . '/../../core/beranda.php';
require_once APP_ROOT . '/../../core/telusur.php';

$u = user();
$p = periode_dipilih();
$pid = pid();
$saya = uid();
$bisaCatat = can('kegiatan_isi');
$terbuka = periode_terbuka();
$awalBulan = date('Y-m-01');
$akhirBulan = date('Y-m-t');
$namaBulan = NAMA_BULAN[(int) date('n')];
$twKini = tw_berjalan($p);
$tahapKini = (string) ($p['tahap'] ?? 'pelaksanaan');
$noKini = TAHAP_SIKLUS[$tahapKini]['no'] ?? ($tahapKini === 'selesai' ? 4 : 0);

/* ---- data pribadi ---- */
$sePeriode = $bisaCatat ? (ringkasan_kegiatan($pid, [$saya])[$saya] ?? []) : [];
$bulanIni = $bisaCatat ? (ringkasan_kegiatan($pid, [$saya], $awalBulan, $akhirBulan)[$saya] ?? []) : [];
$evTw = $bisaCatat ? (evaluasi_tw_pegawai($pid, [$saya])[$saya] ?? []) : [];
$capTw = [];
if ($bisaCatat && $p) {
    for ($t = 1; $t <= 4; $t++) {
        $capTw[$t] = capaian_evaluasi($p, $saya, $t, $evTw[$t] ?? null);
    }
}
$nilaiTahunan = nilai_tahunan($evTw);

/* ---- tim yang dipantau ---- */
$tim = can('pantau') ? pegawai_tim() : [];
$timIds = array_map('intval', array_column($tim, 'id'));
$timBulan = $timIds ? ringkasan_kegiatan($pid, $timIds, $awalBulan, $akhirBulan) : [];
$timPeriode = $timIds ? ringkasan_kegiatan($pid, $timIds) : [];
$jumlah = static fn(array $r, string $k): int => (int) array_sum(array_column($r, $k));
$timAktif = count(array_filter($timBulan, static fn($r) => $r['total'] > 0));
$antre = (int) antrean_verifikasi()['kegiatan'];

/* ---- program & anggaran RKAT ---- */
$adaRkat = tls_siap() && program_punya_menu() && program_periode();
$unitRkat = $adaRkat ? program_unit_sirkat() : [];
$tugasSaya = $adaRkat ? program_tugas_saya() : [];
$perRkat = $adaRkat ? program_periode() : null;
$twRkat = $adaRkat ? tls_triwulan_berjalan($perRkat) : 1;
$progRkat = $adaRkat ? tls_program($perRkat, array_keys($unitRkat), array_map('intval', array_column($tugasSaya, 'sirkat_program_id')), $twRkat) : [];
$rk = tls_ringkas($progRkat);
$dokRkat = [];
if ($unitRkat) {
    foreach (rows('SELECT status, COUNT(*) AS n FROM sirkat_rkat WHERE periode_id = ? AND unit_id IN (' . in_placeholder(array_keys($unitRkat)) . ') GROUP BY status',
                  array_merge([(int) $perRkat['id']], array_keys($unitRkat))) as $r) {
        $dokRkat[$r['status']] = (int) $r['n'];
    }
}
$tugasBaru = count(array_filter($tugasSaya, static fn($t) => $t['status'] === 'baru'));
$umpanBaru = can('menu_umpan') ? umpan_balik_belum_dibaca() : 0;

$subjudul = $p ? $p['nama'] : '';
$persen = static fn(?float $v): string => $v === null ? '—' : angka($v, 1) . '%';
?>
<?= bu_aset(base_url('../..')) ?>
<div class="bu">

<?php
$aksi = [];
if ($bisaCatat && $terbuka) {
    $aksi[] = [url('kegiatan'), ikon('tambah', 16), 'Catat Kegiatan', true];
}
if ($antre > 0) {
    $aksi[] = [url('pantau', ['tab' => 'verifikasi']), ikon('centang', 16), 'Verifikasi (' . $antre . ')', !($bisaCatat && $terbuka)];
}
if (can('menu_laporan')) {
    $aksi[] = [url('laporan'), ikon('cetak', 16), 'Laporan', false];
}
echo bu_kepala([
    'logo' => base_url('assets/img/logo-uis.png'), 'sistem' => 'SIM Kinerja', 'nama' => $u['nama'],
    'sub' => ($u['jabatan'] ?: $u['peran_nama']) . ($u['unit_nama'] ? ' · ' . $u['unit_nama'] : ''), 'aksi' => $aksi,
]);

/* pintasan ke fitur yang paling sering dipakai */
$pintas = [];
if ($bisaCatat) {
    $pintas[] = [url('kegiatan'), ikon('catatan', 19), 'Catatan Harian', 'Catat pekerjaan hari ini', 'hijau', (int) ($sePeriode['revisi'] ?? 0)];
}
if (can('pantau')) {
    $pintas[] = [url('pantau'), ikon('pantau', 19), 'Pemantauan Tim', 'Verifikasi catatan tim', 'toska', $antre];
}
if ($adaRkat) {
    $pintas[] = [url('program'), ikon('tautan', 19), 'Program RKAT', 'Rencana kerja & pembagian', 'ungu', $tugasBaru];
    $pintas[] = [url('capaian'), ikon('rekap', 19), 'Capaian & Anggaran', 'Kinerja terhadap anggaran', 'biru', ''];
}
if (can('menu_evaluasi')) {
    $pintas[] = [url('evaluasi'), ikon('evaluasi', 19), 'Evaluasi Kinerja', 'Nilai per triwulan', 'jingga', ''];
}
if (can('menu_umpan')) {
    $pintas[] = [url('umpan'), ikon('pesan', 19), 'Umpan Balik', 'Pesan atasan & rekan', 'mawar', $umpanBaru];
}
if (can('menu_laporan')) {
    $pintas[] = [url('laporan'), ikon('dokumen', 19), 'Laporan Kinerja', 'Rekap dan cetak', 'emas', ''];
}
if (can('menu_rapat')) {
    $pintas[] = [url('rapat'), ikon('grup', 19), 'Administrasi Surat', 'Rapat, undangan, notulen', 'biru', ''];
}
echo bu_pintas(array_slice($pintas, 0, 8));

/* indikator utama */
$kpi = [];
if ($bisaCatat && $p) {
    $c = $capTw[$twKini];
    $ket = !empty($c['dikosongkan']) ? 'dikosongkan'
        : (!empty($c['final']) ? 'nilai final' : angka_ringkas($c['jam_diakui'] ?? 0, 1) . ' / ' . angka_ringkas($c['target_jam'] ?? 0, 0) . ' jam');
    $kpi[] = [url(can('menu_laporan') ? 'laporan' : 'kegiatan'), 'biru', ikon('target', 16), 'Capaian saya · TW' . $twKini, $persen($c['persen']), $ket, $c['persen'] === null ? 0 : $c['persen'] / 100];
    $tot = (int) ($sePeriode['total'] ?? 0);
    $ok = (int) ($sePeriode['disetujui'] ?? 0);
    $kpi[] = [url('kegiatan'), 'hijau', ikon('centang', 16), 'Catatan terverifikasi', angka($ok), 'dari ' . angka($tot) . ' catatan', $tot ? $ok / $tot : 0];
}
if ($tim) {
    $kpi[] = [url('pantau'), 'toska', ikon('grup', 16), 'Tim mencatat · ' . $namaBulan, $timAktif . '/' . count($tim), angka($jumlah($timBulan, 'total')) . ' catatan', $timAktif / max(1, count($tim))];
    $kpi[] = [url('pantau', ['tab' => 'verifikasi']), $antre ? 'jingga' : 'abu', ikon('evaluasi', 16), 'Menunggu verifikasi Anda', angka($antre), '', null];
}
if ($adaRkat) {
    $kpi[] = [url('capaian'), 'ungu', ikon('rekap', 16), 'Capaian keluaran RKAT', tls_pct($rk['capaian'], 1), $rk['lapor'] ? $rk['lapor'] . '/' . $rk['program'] . ' program melapor' : 'belum ada realisasi', $rk['capaian'] ?? 0];
    $kpi[] = [url('capaian'), 'mawar', ikon('audit', 16), 'Serapan anggaran', tls_pct($rk['serapan'], 1), tls_rp_ringkas($rk['dana']) . ' dari ' . tls_rp_ringkas($rk['pagu']), $rk['serapan'] ?? 0];
}
if ($bisaCatat && count($kpi) < 4) {
    $jam = (float) ($bulanIni['jam'] ?? 0);
    $kpi[] = [url('kegiatan'), 'jingga', ikon('jam', 16), 'Jam kerja · ' . $namaBulan, angka_ringkas($jam, 1), 'target ' . JAM_KERJA_BULANAN . ' jam', $jam / JAM_KERJA_BULANAN];
    if (can('menu_evaluasi')) {
        $kpi[] = [url('evaluasi'), 'ungu', ikon('tumbuh', 16), 'Nilai evaluasi', $nilaiTahunan === null ? '—' : angka($nilaiTahunan, 1), $nilaiTahunan === null ? 'belum ada nilai final' : (string) (predikat_nilai($nilaiTahunan)['label'] ?? ''), $nilaiTahunan === null ? 0 : $nilaiTahunan / 100];
    }
}
echo $kpi ? bu_kpi(array_slice($kpi, 0, 6)) : '';
?>

<nav class="bu-siklus" aria-label="Siklus kinerja">
  <?php foreach (TAHAP_SIKLUS as $kunci => $t):
      $kelas = $t['no'] < $noKini ? 'lewat' : ($t['no'] === $noKini ? 'kini' : '');
      $tuju = ['pelaksanaan' => $bisaCatat ? 'kegiatan' : (can('pantau') ? 'pantau' : 'dashboard'),
               'evaluasi' => can('menu_evaluasi') ? 'evaluasi' : 'dashboard', 'pengembangan' => can('menu_pengembangan') ? 'pengembangan' : 'dashboard'][$kunci]; ?>
    <a class="<?= $kelas ?>" href="<?= e(url($tuju)) ?>" title="<?= e(($kelas === 'kini' ? 'Tahap berjalan. ' : '') . $t['ket']) ?>"<?= $kelas === 'kini' ? ' aria-current="step"' : '' ?>><i><?= $t['no'] < $noKini ? ikon('centang', 14) : (int) $t['no'] ?></i>
      <span><b><?= e($t['label']) ?></b></span></a>
  <?php endforeach; ?>
</nav>

<?php
/* ---------------- capaian & status pengajuan ---------------- */
?>
<div class="bu-grid">
  <?php if ($bisaCatat && $p): ?>
    <?= bu_panel_awal('Capaian pencatatan per triwulan', '', can('menu_laporan') ? bu_tautan(url('laporan'), 'Laporan') : '', ikon('target', 19), 'biru') ?>
    <?php
    $kol = [];
    $maks = 100.0;
    foreach ($capTw as $t => $c) {
        $v = $c['persen'];
        $maks = max($maks, (float) $v);
        $kol[] = ['TW' . $t, $v === null ? null : (float) $v, $v === null ? '—' : angka($v, 0) . '%' . (!empty($c['final']) ? ' ✓' : ''), $t === $twKini,
                  tw_label($p, $t) . ': ' . ($v === null ? 'belum ada data' : angka($v, 1) . '%' . (!empty($c['final']) ? ' (final)' : ''))];
    }
    echo bu_kolom($kol, $maks * 1.05, 100.0, 'target 100%');
    echo bu_angka([['Kegiatan bulan ini', angka($bulanIni['total'] ?? 0)], ['Jam bulan ini', angka_ringkas($bulanIni['jam'] ?? 0, 1)],
                   ['Kegiatan periode', angka($sePeriode['total'] ?? 0)], ['Nilai evaluasi', $nilaiTahunan === null ? '—' : angka($nilaiTahunan, 1)]]);
    ?>
    <?= bu_panel_akhir() ?>
  <?php else: ?>
    <?= bu_panel_awal('Aktivitas tim per bulan', '', can('pantau') ? bu_tautan(url('pantau'), 'Pemantauan') : '', ikon('rekap', 19), 'toska') ?>
    <?php
    $bulanan = [];
    if ($p && $timIds) {
        for ($d = new DateTime(substr($p['mulai'], 0, 7) . '-01'), $z = new DateTime(substr($p['selesai'], 0, 7) . '-01'); $d <= $z; $d->modify('+1 month')) {
            $bulanan[$d->format('Y-m')] = ['rutin' => 0, 'panitia' => 0, 'insidental' => 0, 'rkat' => 0];
        }
        foreach (rows("SELECT DATE_FORMAT(tanggal, '%Y-%m') AS bln, jenis, COUNT(*) AS n FROM kinerja_kegiatan WHERE periode_id = ? AND pengguna_id IN (" . in_placeholder($timIds) . ')' . sql_bukan_draft() . ' GROUP BY bln, jenis',
                      array_merge([$pid], $timIds)) as $r) {
            if (isset($bulanan[$r['bln']])) {
                $bulanan[$r['bln']][$r['jenis']] = (int) $r['n'];
            }
        }
    }
    if (!$bulanan || !array_sum(array_map('array_sum', $bulanan))) {
        echo bu_kosong('Belum ada catatan kegiatan pada periode ini.');
    } else {
        $data = [];
        foreach ($bulanan as $bln => $v) {
            $nm = NAMA_BULAN[(int) substr($bln, 5, 2)];
            $data[] = [mb_substr($nm, 0, 3), $v, $nm . ' ' . substr($bln, 0, 4) . ': ' . array_sum($v) . ' catatan'];
        }
        echo bu_kolom_tumpuk($data, ['rutin' => ['Rutin', '#1fa463'], 'panitia' => ['Panitia', '#2f7fe0'], 'insidental' => ['Insidental', '#e5484d'], 'rkat' => ['Program RKAT', '#6d4bb5']]);
    }
    ?>
    <?= bu_panel_akhir() ?>
  <?php endif; ?>

  <?= bu_panel_awal('Status pengajuan', '', '', ikon('centang', 19), 'hijau') ?>
    <?php
    $ada = false;
    if ($bisaCatat) {
        $ada = true;
        echo bu_status('Catatan harian saya', [
            ['Terverifikasi', (int) ($sePeriode['disetujui'] ?? 0), 'hijau', url('kegiatan')], ['Menunggu', (int) ($sePeriode['diajukan'] ?? 0), 'emas', url('kegiatan')],
            ['Perlu perbaikan', (int) ($sePeriode['revisi'] ?? 0), 'merah', url('kegiatan')], ['Draft', (int) ($sePeriode['draft'] ?? 0), 'abu', url('kegiatan')],
        ], 'catatan');
    }
    if ($tim) {
        $ada = true;
        echo bu_status('Catatan harian tim', [
            ['Terverifikasi', $jumlah($timPeriode, 'disetujui'), 'hijau', url('pantau')], ['Menunggu', $jumlah($timPeriode, 'diajukan'), 'emas', url('pantau', ['tab' => 'verifikasi'])],
            ['Perlu perbaikan', $jumlah($timPeriode, 'revisi'), 'merah', url('pantau')], ['Draft', $jumlah($timPeriode, 'draft'), 'abu'],
        ], 'catatan');
    }
    if ($adaRkat && $rk['program']) {
        $ada = true;
        $st = array_count_values(array_column($progRkat, 'status'));
        echo bu_status('Pelaksanaan program RKAT', [
            ['Selesai', $st['selesai'] ?? 0, 'hijau', url('capaian')], ['Menunggu verifikasi', $st['menunggu'] ?? 0, 'emas', url('capaian')],
            ['Dikerjakan', $st['jalan'] ?? 0, 'biru', url('capaian')], ['Belum dikerjakan', $st['belum'] ?? 0, 'jingga', url('program')], ['Belum dibagikan', $st['kosong'] ?? 0, 'abu', url('program')],
        ], 'program');
    }
    if ($dokRkat) {
        $ada = true;
        echo bu_status('Dokumen RKAT unit', [
            ['Disetujui', $dokRkat['disetujui'] ?? 0, 'hijau'], ['Diperiksa komite', $dokRkat['diperiksa'] ?? 0, 'ungu'], ['Diajukan', $dokRkat['diajukan'] ?? 0, 'biru'],
            ['Dikembalikan', $dokRkat['dikembalikan'] ?? 0, 'merah'], ['Draft', $dokRkat['draft'] ?? 0, 'abu'],
        ], 'dokumen');
    }
    if (!$ada) {
        echo bu_kosong('Belum ada pengajuan yang terkait dengan peran Anda.');
    }
    ?>
  <?= bu_panel_akhir() ?>
</div>

<?php if ($adaRkat): ?>
<div class="bu-grid">
  <?= bu_panel_awal('Anggaran program RKAT', '', bu_tautan(url('capaian'), 'Telusuri'), ikon('audit', 19), 'mawar') ?>
    <?= bu_angka([['Pagu', tls_rp_ringkas($rk['pagu']), $rk['program'] . ' program'], ['Rencana s.d. TW' . $twRkat, tls_rp_ringkas($rk['rencana']), tls_pct($rk['pagu'] > 0 ? $rk['rencana'] / $rk['pagu'] : null) . ' dari pagu'],
                  ['Realisasi dana', tls_rp_ringkas($rk['dana']), tls_pct($rk['serapan'], 1) . ' dari pagu'], ['Berbukti kinerja', $rk['berbukti'] . '/' . $rk['program'], tls_angka(round($rk['jam'], 1)) . ' jam tercatat']]) ?>
    <?php
    $perUnit = tls_per_unit($progRkat);
    $baris = [];
    if (count($perUnit) > 1) {
        foreach (array_slice($perUnit, 0, 6, true) as $id => $un) {
            $baris[] = [$un['nama'], tls_rp_ringkas($un['dana']) . ' dari ' . tls_rp_ringkas($un['pagu']), $un['serapan'], tls_pct($un['serapan'], 1), url('capaian', ['unit' => $id])];
        }
        $judulDaftar = 'Serapan per unit';
    } else {
        $urut = $progRkat;
        usort($urut, static fn($a, $b) => $b['pagu'] <=> $a['pagu']);
        foreach (array_slice($urut, 0, 6) as $pr) {
            $baris[] = [$pr['program'], tls_rp_ringkas($pr['dana']) . ' dari ' . tls_rp_ringkas($pr['pagu']), $pr['serapan'], tls_pct($pr['serapan'], 1), url('capaian') . '#program-' . (int) $pr['id']];
        }
        $judulDaftar = 'Program dengan pagu terbesar';
    }
    echo $baris ? '<div><span class="bu-sub">' . e($judulDaftar) . '</span>' . bu_baris_meter($baris, 'ungu') . '</div>' : bu_kosong('Belum ada program pada periode ini.');
    ?>
  <?= bu_panel_akhir() ?>

  <?= bu_panel_awal('Perlu segera dikerjakan', '', bu_tautan(url('program'), 'Program RKAT'), ikon('lonceng', 19), 'jingga') ?>
    <?php
    $daftar = [];
    foreach (array_slice(program_pengingat(), 0, 4, true) as $pg) {
        $daftar[] = [url('program'), $pg['program'], $pg['unit'] . ' · ' . tanggal_id($pg['tanggal']), program_label_sisa($pg['selisih']), $pg['selisih'] < 0 ? 'merah' : 'jingga'];
    }
    foreach (array_slice(array_values(array_filter($tugasSaya, static fn($t) => $t['status'] !== 'selesai')), 0, 4) as $t) {
        $daftar[] = [url('program'), $t['uraian'], 'Tugas dari ' . $t['pemberi_nama'] . ($t['tenggat'] ? ' · tenggat ' . tanggal_pendek($t['tenggat']) : ''),
                     STATUS_TUGAS_PROGRAM[$t['status']]['label'] ?? $t['status'], $t['status'] === 'baru' ? 'biru' : 'toska'];
    }
    echo bu_daftar(array_slice($daftar, 0, 6), 'Tidak ada jadwal atau tugas yang mendesak.');
    ?>
  <?= bu_panel_akhir() ?>
</div>
<?php endif; ?>

<?php if ($bisaCatat): ?>
<div class="bu-grid">
  <?= bu_panel_awal('Kegiatan saya per bulan', '', bu_tautan(url('kegiatan'), 'Catatan Harian'), ikon('rekap', 19), 'toska') ?>
    <?php
    $perBulan = kegiatan_per_bulan($pid, $saya);
    if (!$perBulan || !array_sum(array_map('array_sum', $perBulan))) {
        echo bu_kosong('Belum ada kegiatan tercatat pada periode ini.', $terbuka ? '<a class="btn btn-utama btn-kecil" href="' . e(url('kegiatan')) . '">' . ikon('tambah', 15) . ' Catat kegiatan hari ini</a>' : '');
    } else {
        $data = [];
        foreach ($perBulan as $bln => $v) {
            $nm = NAMA_BULAN[(int) substr($bln, 5, 2)];
            $data[] = [mb_substr($nm, 0, 3), $v, $nm . ' ' . substr($bln, 0, 4) . ': ' . array_sum($v) . ' kegiatan'];
        }
        echo bu_kolom_tumpuk($data, ['rutin' => ['Rutin', '#1fa463'], 'panitia' => ['Panitia', '#2f7fe0'], 'insidental' => ['Insidental', '#e5484d'], 'rkat' => ['Program RKAT', '#6d4bb5']]);
    }
    ?>
  <?= bu_panel_akhir() ?>

  <?= bu_panel_awal('Kegiatan & umpan balik terbaru', '', can('menu_umpan') ? bu_tautan(url('umpan'), 'Umpan balik') : '', ikon('pesan', 19), 'mawar') ?>
    <?php
    $daftar = [];
    foreach (rows('SELECT judul, tanggal, status FROM kinerja_kegiatan WHERE periode_id = ? AND pengguna_id = ?' . sql_bukan_draft('id') . ' ORDER BY tanggal DESC, id DESC LIMIT 4', [$pid, $saya]) as $k) {
        $daftar[] = [url('kegiatan'), $k['judul'], tanggal_id($k['tanggal']), STATUS_KEGIATAN[$k['status']]['label'] ?? $k['status'], ['disetujui' => 'hijau', 'diajukan' => 'emas', 'revisi' => 'merah'][$k['status']] ?? 'abu'];
    }
    foreach (rows('SELECT ub.isi, ub.dibuat, ub.dibaca, pg.nama FROM kinerja_umpan_balik ub JOIN kinerja_pengguna pg ON pg.id = ub.pemberi_id WHERE ub.pegawai_id = ? ORDER BY ub.dibuat DESC LIMIT 2', [$saya]) as $ub) {
        $daftar[] = [can('menu_umpan') ? url('umpan') : '', mb_strimwidth((string) $ub['isi'], 0, 120, '…'), 'Umpan balik dari ' . $ub['nama'] . ' · ' . tanggal_pendek(substr($ub['dibuat'], 0, 10)), $ub['dibaca'] ? '' : 'Baru', 'mawar'];
    }
    echo bu_daftar($daftar, 'Belum ada kegiatan atau umpan balik.');
    ?>
  <?= bu_panel_akhir() ?>
</div>
<?php endif; ?>

<?php if ($tim): ?>
  <?php
  usort($tim, static function ($a, $b) use ($timPeriode, $timBulan) {
      $x = (int) $a['id'];
      $y = (int) $b['id'];
      return [$timPeriode[$y]['diajukan'] ?? 0, $timBulan[$y]['total'] ?? 0, $a['nama']] <=> [$timPeriode[$x]['diajukan'] ?? 0, $timBulan[$x]['total'] ?? 0, $b['nama']];
  });
  ?>
  <?= bu_panel_awal('Tim yang Anda pantau · ' . $namaBulan, '', bu_tautan(url('pantau'), 'Buka pemantauan'), ikon('grup', 19), 'biru') ?>
    <div class="tabel-bungkus">
      <table class="tabel tabel-tim-tengah">
        <thead><tr><th>Pegawai</th><th class="angka">Rutin</th><th class="angka">Panitia</th><th class="angka">Insidental</th><th class="angka">RKAT</th><th class="angka">Jam</th><th class="angka">Menunggu</th><th>Kegiatan terakhir</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($tim, 0, 8) as $t): $r = $timBulan[(int) $t['id']] ?? []; $tunggu = (int) ($timPeriode[(int) $t['id']]['diajukan'] ?? 0); ?>
          <tr>
            <td><div class="orang"><?= avatar($t['nama'], 'kecil') ?><div><b><?= e($t['nama']) ?></b><span><?= e($t['unit_nama'] ?? '-') ?></span></div></div></td>
            <td class="angka"><?= angka($r['rutin'] ?? 0) ?></td>
            <td class="angka"><?= angka($r['panitia'] ?? 0) ?></td>
            <td class="angka"><?= angka($r['insidental'] ?? 0) ?></td>
            <td class="angka"><?= angka($r['rkat'] ?? 0) ?></td>
            <td class="angka"><?= angka_ringkas($r['jam'] ?? 0, 1) ?></td>
            <td class="angka"><?= $tunggu ? lencana((string) $tunggu, 'emas') : '0' ?></td>
            <td><?= !empty($r['terakhir']) ? e(tanggal_pendek($r['terakhir'])) : '<span class="lemah">belum ada bulan ini</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?= bu_panel_akhir() ?>
<?php endif; ?>

</div>

<?php
/**
 * BERANDA SIRKAT — indikator utama, status pengajuan, anggaran dan capaian kinerja, serta pintasan.
 * Pimpinan/LPMI melihat seluruh universitas; unit melihat dokumennya sendiri.
 * Komponen tampilan sama dengan Beranda SIM Kinerja (core/beranda.php).
 */
require_once APP_ROOT . '/../../core/beranda.php';
require_once APP_ROOT . '/../../core/telusur.php';

$periode = periode_aktif();
if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran. '
       . 'Buatlah terlebih dahulu pada menu <b>Pengguna &amp; Periode</b>.</div></div>';
    return;
}

$u       = user();
$lintas  = can('lihat_semua_unit');
$unitAkt = unit_aktif();
if (!$lintas && !$unitAkt) {
    echo '<div class="notif notif-galat"><div>Akun Anda belum terhubung ke unit perencana mana pun. '
       . 'Hubungi administrator LPMI.</div></div>';
    return;
}
$unit     = $lintas ? null : unit_get((int) $unitAkt);
$cakupan  = $lintas ? 'Seluruh universitas' : (string) $unit['nama'];
$subjudul = $cakupan . ' · ' . label_periode($periode);

$alamat = static fn(string $h, array $lain = []): string => base_url('index.php?' . http_build_query(['h' => $h] + $lain));
$pendek = static fn(float $n): string => $n > 0 ? str_replace('Rp ', '', rupiah_ringkas($n)) : '0';

/* ---------------- capaian & anggaran (program yang ditolak komite tidak dihitung) ---------------- */
$twKini = tls_triwulan_berjalan($periode);
$prog   = tls_siap() ? tls_program($periode, $lintas ? null : [(int) $unitAkt], [], $twKini) : [];
$rk     = tls_ringkas($prog);
$syaratUnit = $lintas ? '' : ' AND r.unit_id = ' . (int) $unitAkt;

$komite = array_fill_keys(array_keys(STATUS_KOMITE), 0);
$komiteRp = $komite;
foreach (rows("SELECT pr.status_komite AS s, COUNT(*) AS n, COALESCE(SUM(x.total), 0) AS rp
                 FROM sirkat_rkat_program pr
                 JOIN sirkat_rkat r ON r.id = pr.rkat_id AND r.periode_id = ?$syaratUnit
                 LEFT JOIN (SELECT program_id, SUM(jumlah) AS total FROM sirkat_rab_item GROUP BY program_id) x ON x.program_id = pr.id
                GROUP BY pr.status_komite", [$periode['id']]) as $r) {
    $komite[$r['s']] = (int) $r['n'];
    $komiteRp[$r['s']] = (float) $r['rp'];
}
$jmlProgram = (int) array_sum($komite);
$ditolakRp  = (float) ($komiteRp['tolak'] ?? 0);
$usulan     = (float) array_sum($komiteRp) - $ditolakRp;

$dariRab = "FROM sirkat_rab_item ri
            JOIN sirkat_rkat_program pr ON pr.id = ri.program_id AND pr.status_komite <> 'tolak'
            JOIN sirkat_rkat r ON r.id = pr.rkat_id AND r.periode_id = ?$syaratUnit";
$perTw = [];
foreach (rows("SELECT COALESCE(NULLIF(ri.tw_penarikan, ''), 'belum') AS tw, SUM(ri.jumlah) AS n $dariRab GROUP BY tw", [$periode['id']]) as $t) {
    $perTw[$t['tw']] = (float) $t['n'];
}
$nonRenop = (float) val("SELECT COALESCE(SUM(ri.jumlah), 0) $dariRab
                         LEFT JOIN sirkat_ref_indikator ind ON ind.kode = pr.kode_renop
                         WHERE COALESCE(ind.prioritas, 'Non-Renop') = 'Non-Renop'", [$periode['id']], 0);

$grafikTw = static function () use ($perTw, $twKini, $pendek, $periode): string {
    $maks = max(array_merge([1.0], array_values($perTw)));
    $data = [];
    for ($n = 1; $n <= 4; $n++) {
        $v = $perTw['TW' . $n] ?? 0.0;
        $data[] = ['TW' . $n, $v, $pendek($v), $n === $twKini, tls_label_triwulan($periode, $n) . ': ' . rupiah($v)];
    }
    if (($perTw['belum'] ?? 0) > 0) {
        $data[] = ['Tanpa TW', $perTw['belum'], $pendek($perTw['belum']), false, 'Triwulan penarikan belum ditetapkan: ' . rupiah($perTw['belum'])];
    }
    return '<div class="bu-grafik"><span class="bu-sub">Rencana penarikan per triwulan</span>' . bu_kolom($data, $maks * 1.08, null, '', 'mawar') . '</div>';
};

$pelaksanaan = array_count_values(array_column($prog, 'status'));
$statusPelaksanaan = static fn(): string => bu_status('Pelaksanaan program (SIM Kinerja)', [
    ['Selesai', $pelaksanaan['selesai'] ?? 0, 'hijau', $alamat('telusur')], ['Menunggu verifikasi', $pelaksanaan['menunggu'] ?? 0, 'emas', $alamat('telusur')],
    ['Dikerjakan', $pelaksanaan['jalan'] ?? 0, 'biru', $alamat('telusur')], ['Belum dikerjakan', $pelaksanaan['belum'] ?? 0, 'jingga', $alamat('telusur')],
    ['Belum dibagikan', $pelaksanaan['kosong'] ?? 0, 'abu', $alamat('telusur')],
], 'program');
$statusKomite = static fn(string $judul): string => bu_status($judul, [
    ['Terima', $komite['terima'] ?? 0, 'hijau', can('periksa_komite') ? $alamat('komite', ['f' => 'terima']) : ''],
    ['Revisi', $komite['revisi'] ?? 0, 'jingga', can('periksa_komite') ? $alamat('komite', ['f' => 'revisi']) : ''],
    ['Tolak', $komite['tolak'] ?? 0, 'merah', can('periksa_komite') ? $alamat('komite', ['f' => 'tolak']) : ''],
    ['Menunggu keputusan', $komite['menunggu'] ?? 0, 'abu', can('periksa_komite') ? $alamat('komite', ['f' => 'menunggu']) : ''],
], 'program');
$ketCapaian = $rk['lapor'] ? $rk['lapor'] . '/' . $rk['bertarget'] . ' program melapor' : 'belum ada realisasi';
$ketSerapan = tls_rp_ringkas($rk['dana']) . ' dari ' . tls_rp_ringkas($rk['pagu']);

/* ---------------- data khusus tiap tampilan ---------------- */
if ($lintas) {
    $daftar = rows(
        "SELECT u.id, u.nama, u.jenis, u.induk, r.id AS rkat_id, r.status,
                (SELECT COUNT(*) FROM sirkat_rkat_program pr WHERE pr.rkat_id = r.id) AS jml_program,
                (SELECT COALESCE(SUM(ri.jumlah), 0) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr3 ON pr3.id = ri.program_id
                  WHERE pr3.rkat_id = r.id AND pr3.status_komite <> 'tolak') AS total
           FROM sirkat_unit u
           LEFT JOIN sirkat_rkat r ON r.unit_id = u.id AND r.periode_id = ?
          WHERE u.aktif = 1
          ORDER BY u.jenis, u.nama",
        [$periode['id']]
    );
    $hitung = ['disetujui' => 0, 'diperiksa' => 0, 'diajukan' => 0, 'dikembalikan' => 0, 'draft' => 0, 'belum' => 0];
    $perJenis = [];
    $belumMulai = [];
    $perInduk = [];
    foreach ($daftar as $d) {
        $terisi = $d['rkat_id'] && ((int) $d['jml_program'] > 0 || in_array($d['status'], ['diajukan', 'diperiksa', 'disetujui', 'dikembalikan'], true));
        $keadaan = $terisi ? ($d['status'] ?: 'draft') : 'belum';
        $hitung[isset($hitung[$keadaan]) ? $keadaan : 'draft']++;
        $j = $d['jenis'] ?: 'Unit Lainnya';
        $perJenis[$j] ??= ['total' => 0, 'sudah' => 0];
        $perJenis[$j]['total']++;
        if ($terisi) {
            $perJenis[$j]['sudah']++;
        } else {
            $belumMulai[$j][] = $d;
        }
        $induk = $d['induk'] ?: 'Belum dikelompokkan';
        $perInduk[$induk] ??= ['total' => 0.0, 'program' => 0];
        $perInduk[$induk]['total'] += (float) $d['total'];
        $perInduk[$induk]['program'] += (int) $d['jml_program'];
    }
    uasort($perJenis, static fn($a, $b) => ($a['sudah'] / max(1, $a['total'])) <=> ($b['sudah'] / max(1, $b['total'])));
    $perInduk = array_filter($perInduk, static fn($g) => $g['program'] > 0);
    uasort($perInduk, static fn($a, $b) => $b['total'] <=> $a['total']);
    $jumlahUnit = count($daftar);
    $sudahMulai = $jumlahUnit - $hitung['belum'];
    $jmlBelum = $hitung['belum'];
} else {
    $dok      = dokumen_unit((int) $periode['id'], (int) $unitAkt);
    $rekap    = rekap_dokumen((int) $dok['id']);
    $temuan   = periksa_dokumen((int) $dok['id']);
    $galatJml = count(array_filter($temuan, static fn($t) => $t['tingkat'] === 'galat'));
    $infoSt   = STATUS_DOK[$dok['status']];
    $porsiNr  = $usulan > 0 ? $nonRenop / $usulan : 0.0;
    $lewatNr  = $porsiNr > (float) $rekap['ambang'];
    $bisaSunting = can('isi_rkat') && in_array($dok['status'], ['draft', 'dikembalikan'], true);
}

echo bu_aset(base_url('../..'));
?>
<div class="bu">

<?php
/* ---------------- pita identitas ---------------- */
$chip = [[ikon('kalender', 14), tls_label_triwulan($periode, $twKini) . ' · TA ' . rentang_periode($periode)]];
$aksi = [];
if ($lintas) {
    if (can('periksa_komite') && ($komite['menunggu'] ?? 0) > 0) {
        $aksi[] = [$alamat('komite'), ikon('periksa', 16), 'Pemeriksaan Komite (' . $komite['menunggu'] . ')', true];
    }
    if (can('verifikasi') && $hitung['diajukan'] > 0) {
        $aksi[] = [$alamat('verifikasi', ['status' => 'diajukan']), ikon('verifikasi', 16), 'Verifikasi Usulan (' . $hitung['diajukan'] . ')', !$aksi];
    }
    $aksi[] = [$alamat('fakultas'), ikon('gedung', 16), 'Rekap Universitas', !$aksi];
} else {
    if ($bisaSunting) {
        $aksi[] = [$alamat('rkat'), ikon('tambah', 16), 'Isi Program Kerja', true];
    }
    $aksi[] = [$alamat('periksa'), ikon('periksa', 16), 'Periksa & Ajukan', !$bisaSunting];
    $aksi[] = [$alamat('monev'), ikon('monev', 16), 'Isi Monev', false];
}
echo bu_kepala([
    'logo' => base_url('assets/img/logo-uis.png'), 'sistem' => 'SIRKAT', 'nama' => $u['nama'],
    'sub' => $lintas ? (ROLES[$u['role']] ?? $u['role']) . ' · ' . $cakupan : $cakupan, 'chip' => $chip, 'aksi' => $aksi,
]);

/* ---------------- pintasan ---------------- */
$pintas = [];
if ($lintas) {
    if (can('periksa_komite')) {
        $pintas[] = [$alamat('komite'), ikon('periksa', 19), 'Pemeriksaan Komite', 'Keputusan per program', 'ungu', $komite['menunggu'] ?? 0];
    }
    if (can('verifikasi')) {
        $pintas[] = [$alamat('verifikasi'), ikon('verifikasi', 19), 'Verifikasi Usulan', 'Dokumen RKAT unit', 'hijau', $hitung['diajukan']];
    }
    $pintas[] = [$alamat('fakultas'), ikon('gedung', 19), 'Rekap Universitas', 'Per fakultas & unit', 'biru', ''];
    $pintas[] = [$alamat('telusur'), ikon('rekap', 19), 'Kinerja vs Anggaran', 'Capaian terhadap dana', 'toska', ''];
    $pintas[] = [$alamat('monev'), ikon('monev', 19), 'Monitoring & Evaluasi', 'Realisasi triwulan', 'jingga', ''];
    $pintas[] = [$alamat('rkat'), ikon('program', 19), 'Program Kerja', 'Lembar RKAT tiap unit', 'mawar', ''];
    $pintas[] = [$alamat('berita-acara'), ikon('dokumen', 19), 'Berita Acara', 'Hasil pemeriksaan', 'emas', ''];
    $pintas[] = can('kelola_pengguna')
        ? [$alamat('pengguna'), ikon('pengguna', 19), 'Pengguna & Periode', 'Akun, unit, tahun anggaran', 'abu', '']
        : [$alamat('referensi'), ikon('acuan', 19), 'Indikator & SBM', 'Acuan penyusunan', 'abu', ''];
} else {
    $pintas[] = [$alamat('rkat'), ikon('program', 19), 'Program Kerja', 'Susun program unit', 'biru', ''];
    $pintas[] = [$alamat('rab'), ikon('anggaran', 19), 'Rincian Anggaran', 'RAB tiap program', 'mawar', ''];
    $pintas[] = [$alamat('ringkasan'), ikon('rekap', 19), 'Ringkasan', 'Rekap dokumen unit', 'toska', ''];
    $pintas[] = [$alamat('periksa'), ikon('periksa', 19), 'Periksa & Ajukan', 'Daftar periksa Juknis', 'ungu', $galatJml];
    $pintas[] = [$alamat('monev'), ikon('monev', 19), 'Monitoring & Evaluasi', 'Realisasi triwulan', 'jingga', ''];
    $pintas[] = [$alamat('telusur'), ikon('rekap', 19), 'Kinerja vs Anggaran', 'Capaian terhadap dana', 'hijau', ''];
    $pintas[] = [$alamat('referensi'), ikon('acuan', 19), 'Indikator & SBM', 'Acuan penyusunan', 'emas', ''];
    $pintas[] = [$alamat('profil'), ikon('profil', 19), 'Profil Saya', 'Data akun', 'abu', ''];
}
echo bu_pintas($pintas);

/* ---------------- indikator utama ---------------- */
$ketUsulan = angka($jmlProgram) . ' program';
if ($lintas) {
    $diputus = ($komite['terima'] ?? 0) + ($komite['revisi'] ?? 0) + ($komite['tolak'] ?? 0);
    $kpi = [
        [$alamat('fakultas'), 'biru', ikon('dompet', 16), 'Usulan anggaran', rupiah_ringkas($usulan), $ketUsulan, null],
        [$alamat('fakultas'), 'toska', ikon('gedung', 16), 'Unit sudah mengisi', $sudahMulai . '/' . $jumlahUnit, angka($jmlBelum) . ' unit belum mulai', $jumlahUnit ? $sudahMulai / $jumlahUnit : 0],
        [$alamat(can('periksa_komite') ? 'komite' : 'fakultas'), 'ungu', ikon('periksa', 16), 'Program diputus komite', angka($diputus) . '/' . angka($jmlProgram), '', $jmlProgram ? $diputus / $jmlProgram : 0],
    ];
} else {
    $kpi = [
        [$alamat('ringkasan'), 'biru', ikon('dompet', 16), 'Usulan anggaran', rupiah_ringkas($usulan), $ketUsulan, null],
        [$alamat('periksa'), ['disetujui' => 'hijau', 'dikembalikan' => 'merah', 'diajukan' => 'biru', 'diperiksa' => 'ungu'][$dok['status']] ?? 'abu', ikon('dokumen', 16), 'Status dokumen', $infoSt['label'],
         $dok['diajukan_pada'] ? 'diajukan ' . tanggal_id($dok['diajukan_pada']) : (in_array($dok['status'], ['draft', 'dikembalikan'], true) ? 'belum diajukan' : 'tanggal pengajuan tidak tercatat'), null],
        [$alamat('periksa'), $galatJml ? 'merah' : 'toska', ikon($galatJml ? 'seru' : 'centang', 16), 'Kesiapan pengajuan', $galatJml ? angka($galatJml) . ' hal' : 'Siap',
         $galatJml ? 'wajib dilengkapi' : '', null],
        [$alamat('periksa'), 'ungu', ikon('verifikasi', 16), 'Diterima komite', angka($komite['terima'] ?? 0) . '/' . angka($jmlProgram), angka($komite['revisi'] ?? 0) . ' revisi · ' . angka($komite['menunggu'] ?? 0) . ' menunggu', $jmlProgram ? ($komite['terima'] ?? 0) / $jmlProgram : 0],
    ];
}
$kpi[] = [$alamat('telusur'), 'hijau', ikon('monev', 16), 'Capaian keluaran s.d. TW' . $twKini, tls_pct($rk['capaian'], 1), $ketCapaian, $rk['capaian'] ?? 0];
$kpi[] = [$alamat('telusur'), 'mawar', ikon('anggaran', 16), 'Serapan anggaran', tls_pct($rk['serapan'], 1), $ketSerapan, $rk['serapan'] ?? 0];
echo bu_kpi($kpi);

/* ---------------- alur dokumen ---------------- */
if ($lintas) {
    $langkah = [
        [$alamat('fakultas'), 'Penyusunan unit', angka($hitung['draft'] + $hitung['dikembalikan'] + $hitung['belum']) . ' unit belum mengajukan'],
        [$alamat(can('periksa_komite') ? 'komite' : 'fakultas'), 'Verifikasi & komite', angka($hitung['diajukan'] + $hitung['diperiksa']) . ' dokumen diproses'],
        [$alamat(can('verifikasi') ? 'verifikasi' : 'fakultas'), 'Penetapan pimpinan', angka($hitung['disetujui']) . ' dokumen disetujui'],
        [$alamat('monev'), 'Pelaksanaan & monev', angka($rk['lapor']) . ' program melapor'],
    ];
    $kini = 0;
} else {
    $langkah = [
        [$alamat('rkat'), 'Penyusunan unit', 'Program kerja & RAB'],
        [$alamat('periksa'), 'Verifikasi & komite', 'LPMI dan komite'],
        [$alamat('periksa'), 'Penetapan pimpinan', 'Persetujuan dokumen'],
        [$alamat('monev'), 'Pelaksanaan & monev', 'Realisasi triwulan'],
    ];
    $kini = ['draft' => 1, 'dikembalikan' => 1, 'diajukan' => 2, 'diperiksa' => 2, 'disetujui' => 4][$dok['status']] ?? 1;
}
?>
<nav class="bu-siklus" aria-label="Alur RKAT">
  <?php foreach ($langkah as $i => [$tuju, $label, $ket]):
      $no = $i + 1;
      $kelas = !$kini ? '' : ($no < $kini ? 'lewat' : ($no === $kini ? 'kini' : '')); ?>
    <a class="<?= $kelas ?>" href="<?= e($tuju) ?>" title="<?= e($ket) ?>"<?= $kelas === 'kini' ? ' aria-current="step"' : '' ?>><i><?= $kelas === 'lewat' ? ikon('centang', 14) : $no ?></i>
      <span><b><?= e($label) ?></b></span></a>
  <?php endforeach; ?>
</nav>

<?php if ($lintas): ?>

<div class="bu-grid">
  <?= bu_panel_awal('Anggaran dan realisasi', '', bu_tautan($alamat('telusur'), 'Telusuri'), ikon('anggaran', 19), 'mawar') ?>
    <?= bu_angka([['Pagu usulan', tls_rp_ringkas($usulan), angka($rk['program']) . ' program'], ['Rencana s.d. TW' . $twKini, tls_rp_ringkas($rk['rencana']), tls_pct($rk['pagu'] > 0 ? $rk['rencana'] / $rk['pagu'] : null) . ' dari pagu'],
                  ['Realisasi dana', tls_rp_ringkas($rk['dana']), tls_pct($rk['serapan'], 1) . ' dari pagu'], ['Non-Renop', tls_rp_ringkas($nonRenop), $usulan > 0 ? persen($nonRenop / $usulan) . ' dari usulan' : '']]) ?>
    <?= $grafikTw() ?>
  <?= bu_panel_akhir() ?>

  <?= bu_panel_awal('Status pengajuan', '', '', ikon('verifikasi', 19), 'hijau') ?>
    <?= bu_status('Dokumen RKAT per unit', [
        ['Disetujui', $hitung['disetujui'], 'hijau', can('verifikasi') ? $alamat('verifikasi', ['status' => 'disetujui']) : ''],
        ['Diperiksa komite', $hitung['diperiksa'], 'ungu', can('verifikasi') ? $alamat('verifikasi', ['status' => 'diperiksa']) : ''],
        ['Menunggu verifikasi', $hitung['diajukan'], 'biru', can('verifikasi') ? $alamat('verifikasi', ['status' => 'diajukan']) : ''],
        ['Dikembalikan', $hitung['dikembalikan'], 'merah', can('verifikasi') ? $alamat('verifikasi', ['status' => 'dikembalikan']) : ''],
        ['Sedang disusun', $hitung['draft'], 'emas', $alamat('fakultas')],
        ['Belum mulai', $hitung['belum'], 'abu', $alamat('fakultas')],
    ], 'unit') ?>
    <?= $statusKomite('Keputusan komite per program') ?>
    <?= $statusPelaksanaan() ?>
  <?= bu_panel_akhir() ?>
</div>

<div class="bu-grid">
  <?= bu_panel_awal('Serapan dan capaian per unit', '', bu_tautan($alamat('telusur'), 'Semua unit'), ikon('rekap', 19), 'ungu') ?>
    <?php
    $baris = [];
    foreach (array_slice(tls_per_unit($prog), 0, 8, true) as $id => $un) {
        $baris[] = [$un['nama'], tls_rp_ringkas($un['dana']) . ' dari ' . tls_rp_ringkas($un['pagu']) . ' · capaian ' . tls_pct($un['capaian']), $un['serapan'], tls_pct($un['serapan'], 1), $alamat('telusur', ['u' => $id])];
    }
    echo $baris ? bu_baris_meter($baris, 'ungu') : bu_kosong('Belum ada program kerja pada periode ini.');
    ?>
  <?= bu_panel_akhir() ?>

  <?php
  $perlu = [];
  if ($hitung['diajukan'] > 0) {
      $perlu[] = [can('verifikasi') ? $alamat('verifikasi', ['status' => 'diajukan']) : '', 'Dokumen menunggu verifikasi', '', angka($hitung['diajukan']), 'biru'];
  }
  if (($komite['menunggu'] ?? 0) > 0) {
      $perlu[] = [can('periksa_komite') ? $alamat('komite', ['f' => 'menunggu']) : '', 'Program menunggu keputusan komite', '', angka($komite['menunggu']), 'ungu'];
  }
  $tanda = [];
  foreach ($prog as $p) {
      foreach ($p['tanda'] as [$warna, $teks]) {
          $tanda[$teks] ??= ['n' => 0, 'warna' => $warna === 'merah' ? 'merah' : 'jingga'];
          $tanda[$teks]['n']++;
      }
  }
  foreach ($tanda as $teks => $t) {
      $perlu[] = [$alamat('telusur'), $teks, '', angka($t['n']), $t['warna']];
  }
  $tanpaRab = count(array_filter($prog, static fn($p) => $p['pagu'] <= 0));
  if ($tanpaRab) {
      $perlu[] = [$alamat('telusur'), 'Program tanpa pagu anggaran', '', angka($tanpaRab), 'jingga'];
  }
  ?>
  <?= bu_panel_awal('Perlu ditindaklanjuti', '', '', ikon('seru', 19), 'jingga') ?>
    <?= bu_daftar($perlu, 'Tidak ada antrean atau ketidaksesuaian.') ?>
  <?= bu_panel_akhir() ?>
</div>

<div class="bu-grid rata">
  <?= bu_panel_awal('Unit belum mengisi', '', bu_tautan($alamat('fakultas'), 'Tabel rinci'), ikon('gedung', 19), 'merah') ?>
    <?php if (!$belumMulai): ?>
      <?= bu_kosong('Seluruh unit sudah mengisi.') ?>
    <?php else: ?>
      <div class="bu-gulung">
      <?php $urutJenis = array_keys($perJenis);
      uksort($belumMulai, static fn($a, $b) => array_search($a, $urutJenis, true) <=> array_search($b, $urutJenis, true));
      foreach ($belumMulai as $namaJenis => $anggota): ?>
        <div class="kelompok-chip">
          <div class="kepala"><?= e($namaJenis) ?> <span class="lc lc-abu"><?= count($anggota) ?></span></div>
          <div class="daftar-chip">
            <?php foreach ($anggota as $b): ?>
              <a class="chip" href="<?= e($alamat('rkat', ['unit' => (int) $b['id']])) ?>" title="Buka lembar <?= e($b['nama']) ?>"><?= e($b['nama']) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?= bu_panel_akhir() ?>

  <?= bu_panel_awal('Kelengkapan pengisian per kelompok', '', '', ikon('centang', 19), 'toska') ?>
    <?php
    $baris = [];
    foreach ($perJenis as $namaJenis => $j) {
        $rasio = $j['sudah'] / max(1, $j['total']);
        $baris[] = [$namaJenis, $j['sudah'] . ' dari ' . $j['total'] . ' unit', $rasio, persen($rasio, 0), ''];
    }
    echo $baris ? bu_baris_meter($baris, 'toska') : bu_kosong('Belum ada unit aktif.');
    ?>
  <?= bu_panel_akhir() ?>
</div>

<div class="bu-grid rata">
  <?php
  $warnaPrioritas = ['P1' => '#c62828', 'P2' => '#e07c00', 'P3' => '#7c8a82', 'Rutin' => '#1565c0', 'Non-Renop' => '#6a3cb5'];
  $deretPrioritas = [];
  foreach (rows("SELECT COALESCE(ind.prioritas, 'Non-Renop') AS prioritas, COALESCE(SUM(ri.jumlah), 0) AS anggaran $dariRab
                   LEFT JOIN sirkat_ref_indikator ind ON ind.kode = pr.kode_renop
                  GROUP BY COALESCE(ind.prioritas, 'Non-Renop')
                  ORDER BY FIELD(COALESCE(ind.prioritas, 'Non-Renop'), 'P1', 'P2', 'P3', 'Rutin', 'Non-Renop')", [$periode['id']]) as $p) {
      $deretPrioritas[] = ['label' => $p['prioritas'], 'nilai' => (float) $p['anggaran'], 'warna' => $warnaPrioritas[$p['prioritas']] ?? '#7c8a82'];
  }
  ?>
  <?= bu_panel_awal('Anggaran per lapisan prioritas', '', bu_tautan($alamat('referensi'), 'Indikator'), ikon('acuan', 19), 'biru') ?>
    <?php if ($usulan > 0): ?>
      <div class="bu-donat"><?= grafik_donat($deretPrioritas, 'total usulan', 190, 28, rupiah_ringkas($usulan), true) ?><?= grafik_legenda($deretPrioritas, true) ?></div>
    <?php else: ?>
      <?= bu_kosong('Belum ada rincian anggaran.') ?>
    <?php endif; ?>
  <?= bu_panel_akhir() ?>

  <?= bu_panel_awal('Anggaran per fakultas & lembaga', '', bu_tautan($alamat('fakultas'), 'Buka & saring'), ikon('dompet', 19), 'emas') ?>
    <?php
    $baris = [];
    foreach (array_slice($perInduk, 0, 8, true) as $nama => $g) {
        $porsi = $usulan > 0 ? $g['total'] / $usulan : 0.0;
        $baris[] = [$nama, rupiah_ringkas($g['total']) . ' · ' . $g['program'] . ' program', $porsi, persen($porsi), ''];
    }
    echo $baris ? bu_baris_meter($baris, 'emas') : bu_kosong('Belum ada usulan anggaran.');
    ?>
  <?= bu_panel_akhir() ?>
</div>

<?php else: ?>

<?php if ($dok['status'] === 'dikembalikan' && $dok['catatan_verifikasi']): ?>
  <div class="notif notif-warn">
    <?= ikon('seru', 17) ?>
    <div><b>Dokumen dikembalikan untuk diperbaiki.</b><br>Catatan verifikator: <?= nl2br(e($dok['catatan_verifikasi'])) ?></div>
  </div>
<?php endif; ?>

<div class="bu-grid">
  <?php $unduh = '<a class="btn btn-excel btn-kecil" href="' . e(base_url('export/excel.php?rkat=' . $dok['id'])) . '">Unduh Excel</a> '
       . '<a class="btn btn-cetak btn-kecil" target="_blank" href="' . e(base_url('export/pdf.php?rkat=' . $dok['id'])) . '">' . ikon('cetak', 15) . ' Cetak PDF</a>'; ?>
  <?= bu_panel_awal('Anggaran dan realisasi', '', $unduh, ikon('anggaran', 19), 'mawar') ?>
    <?= bu_angka([['Pagu usulan', tls_rp_ringkas($usulan), angka($rk['program']) . ' program'], ['Rencana s.d. TW' . $twKini, tls_rp_ringkas($rk['rencana']), tls_pct($rk['pagu'] > 0 ? $rk['rencana'] / $rk['pagu'] : null) . ' dari pagu'],
                  ['Realisasi dana', tls_rp_ringkas($rk['dana']), tls_pct($rk['serapan'], 1) . ' dari pagu'], ['Porsi Non-Renop', persen($porsiNr), 'ambang ' . persen($rekap['ambang']) . ($lewatNr ? ' · perlu persetujuan pimpinan' : ' · dalam batas')]]) ?>
    <?= $usulan > 0 ? $grafikTw() : bu_kosong('Belum ada item anggaran yang dirinci.', '<a class="btn btn-utama btn-kecil" href="' . e($alamat('rab')) . '">Rinci anggaran</a>') ?>
  <?= bu_panel_akhir() ?>

  <?= bu_panel_awal('Status pengajuan', '', bu_tautan($alamat('periksa'), 'Periksa & ajukan'), ikon('verifikasi', 19), 'hijau') ?>
    <?php if ($jmlProgram): ?>
      <?= $statusKomite('Keputusan komite atas program') ?>
      <?= $statusPelaksanaan() ?>
    <?php else: ?>
      <?= bu_kosong('Belum ada program kerja yang diisi.', $bisaSunting ? '<a class="btn btn-utama btn-kecil" href="' . e($alamat('rkat')) . '">' . ikon('tambah', 15) . ' Isi program kerja</a>' : '') ?>
    <?php endif; ?>
  <?= bu_panel_akhir() ?>
</div>

<div class="bu-grid">
  <?= bu_panel_awal('Capaian keluaran program · s.d. TW' . $twKini, '', bu_tautan($alamat('telusur'), 'Semua program'), ikon('monev', 19), 'ungu') ?>
    <?php
    $urut = $prog;
    usort($urut, static fn($a, $b) => $b['pagu'] <=> $a['pagu']);
    $baris = [];
    foreach (array_slice($urut, 0, 7) as $p) {
        $satuan = rtrim(' ' . trim((string) $p['satuan']));
        $ket = $p['target'] === null ? 'target belum diisi'
             : ($p['realisasi'] === null ? 'target ' . tls_angka($p['target']) . $satuan . ', belum dilaporkan' : tls_angka($p['realisasi']) . ' dari ' . tls_angka($p['target']) . $satuan);
        $baris[] = [$p['program'], $ket . ' · pagu ' . tls_rp_ringkas($p['pagu']), $p['capaian'] === null || $p['realisasi'] === null ? null : $p['capaian'], $p['realisasi'] === null ? '—' : tls_pct($p['capaian']), $alamat('telusur') . '#program-' . (int) $p['id']];
    }
    echo $baris ? bu_baris_meter($baris, 'hijau') : bu_kosong('Belum ada program kerja pada periode ini.');
    ?>
  <?= bu_panel_akhir() ?>

  <?= bu_panel_awal('Hal yang perlu diselesaikan', '', bu_tautan($alamat('periksa'), 'Lihat semua'), ikon('periksa', 19), 'jingga') ?>
    <?php
    $butir = [];
    foreach (array_slice(kelompok_temuan($temuan), 0, 6) as $g) {
        $galat = $g['tingkat'] === 'galat';
        $butir[] = [$alamat('periksa'), (string) $g['pesan'], $g['subjek'] ? angka($g['jumlah']) . ' bagian' : '', $galat ? 'Wajib' : 'Saran', $galat ? 'merah' : 'jingga'];
    }
    echo bu_daftar($butir, 'Tidak ada temuan. Dokumen siap diajukan.');
    ?>
  <?= bu_panel_akhir() ?>
</div>

<div class="bu-grid rata">
  <?= bu_panel_awal('Kelompok biaya', '', bu_tautan($alamat('rab'), 'Rincian anggaran'), ikon('dompet', 19), 'emas') ?>
    <?php
    $baris = [];
    foreach (rows("SELECT COALESCE(NULLIF(ri.kelompok, ''), 'Lainnya') AS kel, SUM(ri.jumlah) AS n $dariRab GROUP BY kel ORDER BY n DESC LIMIT 8", [$periode['id']]) as $k) {
        $porsi = $usulan > 0 ? (float) $k['n'] / $usulan : 0.0;
        $baris[] = [$k['kel'], rupiah_ringkas($k['n']), $porsi, persen($porsi, 0), ''];
    }
    echo $baris ? bu_baris_meter($baris, 'emas') : bu_kosong('Belum ada item anggaran yang dirinci.');
    ?>
  <?= bu_panel_akhir() ?>

  <?php
  $penugasan = rekap_penugasan((int) $unitAkt);
  $deretLapisan = [];
  foreach (['P1' => '#c62828', 'P2' => '#e07c00', 'P3' => '#7c8a82', 'Rutin' => '#1565c0'] as $p => $w) {
      $deretLapisan[] = ['label' => $p, 'nilai' => (int) ($penugasan[$p] ?? 0), 'warna' => $w];
  }
  ?>
  <?= bu_panel_awal('Penugasan indikator Renop', '', bu_tautan($alamat('referensi'), 'Daftar indikator'), ikon('acuan', 19), 'biru') ?>
    <div class="bu-donat"><?= grafik_donat($deretLapisan, 'indikator', 180) ?><?= grafik_legenda($deretLapisan) ?></div>
  <?= bu_panel_akhir() ?>
</div>

<?php endif; ?>
</div>

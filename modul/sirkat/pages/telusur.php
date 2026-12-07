<?php
/**
 * KINERJA vs ANGGARAN — capaian keluaran, serapan dana, dan bukti kinerja SIM Kinerja per program RKAT.
 * Halaman ini hanya membaca; realisasi tetap diisi pada Monitoring & Evaluasi.
 */
require_once APP_ROOT . '/../../core/telusur.php';

$periode = periode_aktif();
if (!$periode || !tls_siap()) {
    echo '<div class="notif notif-galat"><div>Data periode atau data SIM Kinerja belum tersedia.</div></div>';
    return;
}

$lintas = can('lihat_semua_unit');
$tw = (int) ($_GET['tw'] ?? 0);
if ($tw < 1 || $tw > 4) {
    $tw = tls_triwulan_berjalan($periode);
}

if ($lintas) {
    // penyaring unit memakai parameter sendiri agar tidak mengubah unit kerja yang sedang disunting
    $unit = (int) ($_GET['u'] ?? 0);
    if (!unit_ada($unit)) {
        $unit = 0;
    }
} else {
    $unit = (int) unit_aktif();
    if (!$unit) {
        echo '<div class="notif notif-galat"><div>Akun Anda belum terhubung ke unit perencana mana pun. Hubungi administrator LPMI.</div></div>';
        return;
    }
}

$program = tls_program($periode, $unit ? [$unit] : null, [], $tw);
$cakupan = $unit ? (unit_get($unit)['nama'] ?? 'Unit') : 'Seluruh universitas';

if (($_GET['aksi'] ?? '') === 'excel') {
    catat_log('unduh_kinerja_anggaran', 'rkat', $unit, $cakupan . ' · TW' . $tw);
    tls_ekspor($program, $periode, $tw, $cakupan);
    exit;
}

$subjudul = $cakupan . ' · ' . label_periode($periode) . ' · s.d. triwulan ' . $tw;
$ringkas = tls_ringkas($program);
$alamat = static fn(array $param): string => base_url('index.php?' . http_build_query(['h' => 'telusur'] + array_filter($param)));
$perhatian = $unit ? [] : array_values(array_filter($program, static fn($p) => (bool) $p['tanda']));
?>
<?= tls_gaya(base_url('../../assets/css/telusur.css')) ?>

<form class="tls-saring" method="get">
  <input type="hidden" name="h" value="telusur">
  <?php if ($lintas): ?>
    <label class="tls-lebar">Unit penyusun RKAT
      <select name="u" onchange="this.form.submit()">
        <option value="">Seluruh universitas</option>
        <?php foreach (tls_unit_berprogram($periode) as $induk => $daftar): ?>
          <optgroup label="<?= e($induk) ?>">
            <?php foreach ($daftar as $id => $nama): ?><option value="<?= (int) $id ?>"<?= $unit === (int) $id ? ' selected' : '' ?>><?= e($nama) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select></label>
  <?php endif; ?>
  <label>Sampai dengan
    <select name="tw" onchange="this.form.submit()">
      <?php for ($n = 1; $n <= 4; $n++): ?><option value="<?= $n ?>"<?= $tw === $n ? ' selected' : '' ?>><?= e(tls_label_triwulan($periode, $n)) ?></option><?php endfor; ?>
    </select></label>
  <noscript><button class="btn btn-utama btn-kecil" type="submit">Terapkan</button></noscript>
  <div class="tls-aksi">
    <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=monev' . ($lintas && $unit ? '&unit=' . $unit : ''))) ?>"><?= ikon('monev', 15) ?> Isi Monitoring &amp; Evaluasi</a>
    <a class="btn btn-excel btn-kecil" href="<?= e($alamat(['u' => $lintas ? $unit : 0, 'tw' => $tw, 'aksi' => 'excel'])) ?>">Unduh Excel</a>
  </div>
</form>

<?= tls_rantai() ?>
<?= tls_kartu($ringkas, $tw) ?>

<?php if ($ringkas['program'] && !$ringkas['lapor'] && !$ringkas['dana']): ?>
  <div class="notif notif-info"><?= ikon('info', 17) ?>
    <div>Realisasi keluaran dan dana belum dilaporkan pada <b>Monitoring &amp; Evaluasi</b>.
      Bukti kinerja muncul otomatis saat pegawai memilih program ini di Catatan Harian SIM Kinerja.</div></div>
<?php endif; ?>

<?php if (!$unit): ?>
  <?= tls_tabel_unit(tls_per_unit($program), static fn(int $id): string => $alamat(['u' => $id, 'tw' => $tw])) ?>
  <?= tls_tabel_orang(tls_per_orang($program)) ?>
  <?php if ($perhatian): ?>
    <div class="judul-bagian"><span>Program yang perlu perhatian (<?= count($perhatian) ?>)</span></div>
    <?= tls_daftar_program(array_slice($perhatian, 0, 40), $tw, true) ?>
    <?php if (count($perhatian) > 40): ?><p class="bantuan">Ditampilkan 40 pertama; seluruhnya ada pada unduhan Excel.</p><?php endif; ?>
  <?php endif; ?>
<?php else: ?>
  <?= tls_tabel_orang(tls_per_orang($program)) ?>
  <?= tls_daftar_program($program, $tw) ?>
<?php endif; ?>

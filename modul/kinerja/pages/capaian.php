<?php
/**
 * CAPAIAN & ANGGARAN — realisasi kinerja unit/pegawai ditelusuri terhadap program, kegiatan, dan anggaran RKAT.
 * Halaman ini hanya membaca: target & realisasi berasal dari SIRKAT, bukti kinerja dari Catatan Harian.
 */
require_once APP_ROOT . '/../../core/telusur.php';

$periode = tls_siap() && program_aktif() ? program_periode() : null;
$unitMilik = $periode ? program_unit_sirkat() : [];
$tugasIds = $periode ? array_values(array_unique(array_map('intval', array_column(program_tugas_saya(), 'sirkat_program_id')))) : [];

if (!$periode || (!$unitMilik && !$tugasIds)) {
    echo '<div class="kartu">' . sel_kosong('Belum ada program RKAT yang terkait dengan Anda',
        'Halaman ini terisi bila Anda memimpin unit penyusun RKAT atau menerima pembagian pekerjaan program.') . '</div>';
    return;
}

$tw = (int) ($_GET['tw'] ?? 0);
if ($tw < 1 || $tw > 4) {
    $tw = tls_triwulan_berjalan($periode);
}
$unit = (int) ($_GET['unit'] ?? 0);
if (!isset($unitMilik[$unit])) {
    $unit = 0;
}

$program = $unit ? tls_program($periode, [$unit], [], $tw) : tls_program($periode, array_keys($unitMilik), $tugasIds, $tw);
$cakupan = $unit ? $unitMilik[$unit]
    : (program_admin() ? 'Semua unit' : (count($unitMilik) === 1 && !$tugasIds ? (string) reset($unitMilik) : 'Program yang terkait dengan saya'));

if (($_GET['aksi'] ?? '') === 'excel') {
    catat_log('unduh_capaian_anggaran', 'program', $unit, $cakupan . ' · TW' . $tw);
    tls_ekspor($program, $periode, $tw, $cakupan);
    exit;
}

$subjudul = $cakupan . ' · s.d. triwulan ' . $tw;
$ringkas = tls_ringkas($program);
$tampilTabelUnit = !$unit && count($unitMilik) > 1;
$tampilProgram = $unit || count($program) <= 80;
$urlSaring = static fn(array $tambah = []): string => url('capaian', array_filter(['unit' => $unit, 'tw' => $tw]) + $tambah);
?>
<?= tls_gaya(base_url('../../assets/css/telusur.css')) ?>

<form class="tls-saring" method="get">
  <input type="hidden" name="h" value="capaian">
  <?php if (count($unitMilik) > 1): ?>
    <label class="tls-lebar">Unit penyusun RKAT
      <select name="unit" data-auto-kirim>
        <option value="">Semua unit saya (<?= count($unitMilik) ?>)</option>
        <?php foreach (program_unit_per_induk($unitMilik) as $induk => $daftar): ?>
          <optgroup label="<?= e($induk) ?>">
            <?php foreach ($daftar as $id => $nama): ?><option value="<?= (int) $id ?>"<?= $unit === (int) $id ? ' selected' : '' ?>><?= e($nama) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select></label>
  <?php endif; ?>
  <label>Sampai dengan
    <select name="tw" data-auto-kirim>
      <?php for ($n = 1; $n <= 4; $n++): ?><option value="<?= $n ?>"<?= $tw === $n ? ' selected' : '' ?>><?= e(tls_label_triwulan($periode, $n)) ?></option><?php endfor; ?>
    </select></label>
  <noscript><button class="btn btn-utama btn-kecil" type="submit">Terapkan</button></noscript>
  <div class="tls-aksi">
    <a class="btn btn-garis btn-kecil" href="<?= e(url('program')) ?>"><?= ikon('tautan', 15) ?> Program RKAT</a>
    <a class="btn btn-utama btn-kecil" href="<?= e($urlSaring(['aksi' => 'excel'])) ?>"><?= ikon('unduh', 15) ?> Unduh Excel</a>
  </div>
</form>

<?= tls_rantai() ?>
<?= tls_kartu($ringkas, $tw) ?>

<?php if ($ringkas['program'] && !$ringkas['lapor'] && !$ringkas['dana']): ?>
  <div class="notif notif-info no-cetak"><?= ikon('info', 17) ?>
    <div>Realisasi keluaran dan dana belum dilaporkan. Keduanya diisi pada menu <b>Monitoring &amp; Evaluasi</b> di SIRKAT;
      bukti kinerja muncul otomatis saat Catatan Harian memilih program RKAT.</div></div>
<?php endif; ?>

<?php if ($tampilTabelUnit): ?>
  <?= tls_tabel_unit(tls_per_unit($program), static fn(int $id): string => url('capaian', ['unit' => $id, 'tw' => $tw])) ?>
<?php endif; ?>

<?= tls_tabel_orang(tls_per_orang($program)) ?>

<?php if ($tampilProgram): ?>
  <?= tls_daftar_program($program, $tw, !$unit && count($unitMilik) !== 1) ?>
<?php else: ?>
  <div class="kartu"><div class="tls-kosong"><?= number_format(count($program), 0, ',', '.') ?> program. Pilih unit pada tabel di atas untuk menelusuri sampai kegiatan, anggaran, dan bukti kinerjanya.</div></div>
<?php endif; ?>

<?php

$periode = periode_aktif();
$unitAkt = unit_aktif();

if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran aktif.</div></div>';
    return;
}
if (!$unitAkt) {
    echo '<div class="notif notif-warn"><div>Pilih unit perencana terlebih dahulu '
       . 'pada kotak di kanan atas.</div></div>';
    return;
}

tangani_putus_komite(base_url('index.php?h=ringkasan'
    . (can('lihat_semua_unit') ? '&unit=' . (int) $unitAkt : '')));

$dok      = dokumen_unit((int) $periode['id'], (int) $unitAkt);
$dokId    = (int) $dok['id'];
$unit     = unit_get((int) $unitAkt);
$subjudul = $unit['nama'] . ' · ' . label_periode($periode);
$rekap    = rekap_dokumen($dokId);

$bolehPutus = can('periksa_komite');

$bolehUbah = boleh_sunting($dok);

$bolehLapor = boleh_lapor($dok);

$tampilLaporan = false;

$data      = ringkasan_data($dokId, $_GET);
$program   = $data['program'];
$semula    = $data['semula'];
$total     = $data['total'];
$ditolak    = (int) ($data['ditolak'] ?? 0);
$nilaiTolak = (float) ($data['nilai_tolak'] ?? 0);
$tersaring = $data['tersaring'];
$cari      = $data['cari'];
$dari      = $data['dari'];
$sampai    = $data['sampai'];

$blokProgram = ringkasan_blok($dokId, $data);

$tautBersih = base_url('index.php?h=ringkasan'
    . (can('lihat_semua_unit') ? '&unit=' . (int) $unitAkt : ''));

$tautEkspor = static function (string $berkas) use ($dokId, $cari, $dari, $sampai): string {
    $p = array_filter(['rkat' => $dokId, 'q' => $cari, 'dari' => $dari, 'sampai' => $sampai],
                      static fn($v) => $v !== '' && $v !== null);
    return base_url('export/' . $berkas . '?' . http_build_query($p));
};

$waktu = static function (array $daftar): string {
    return implode('<br>', array_map('e', ringkasan_tanggal($daftar)));
};

$nilai = static function (?string $isi, bool $kosongJadiHampa = true): string {
    $isi = trim((string) $isi);
    if ($isi === '' && $kosongJadiHampa) {
        return '<span class="nilai-medan"></span>';
    }
    return '<span class="nilai-medan"' . ($isi !== '' ? ' title="' . e($isi) . '"' : '')
         . '>' . e($isi) . '</span>';
};
?>

<form method="get" id="formSaringRingkas">
  <input type="hidden" name="h" value="ringkasan">
  <?php if (can('lihat_semua_unit')): ?>
    <input type="hidden" name="unit" value="<?= (int) $unitAkt ?>">
  <?php endif; ?>
</form>

<?= form_putus_komite() ?>
<?= modal_saran_komite() ?>
<?= modal_catatan_keputusan() ?>
<?php if ($bolehUbah): ?><?= modal_narasi() ?><?php endif; ?>
<?php if ($tampilLaporan): ?><?= modal_laporan() ?><?php endif; ?>

<div class="bar-simpan">
    <span class="rk-saring">
    <input type="search" name="q" form="formSaringRingkas" value="<?= e($cari) ?>"
           class="rk-cari" placeholder="Cari kode, program, PIC ..."
           title="Cari pada kode, nama program, baseline, tahapan, KPI, indikator keluaran, PIC, dan aktivitas item RAB"
           aria-label="Cari program kerja">
    <span class="rk-label" title="Saring menurut tanggal kegiatan"><?= ikon('kalender', 14) ?></span>
    <input type="date" name="dari" form="formSaringRingkas" value="<?= e($dari) ?>"
           title="Dari tanggal" aria-label="Dari tanggal">
    <input type="date" name="sampai" form="formSaringRingkas" value="<?= e($sampai) ?>"
           title="Sampai tanggal" aria-label="Sampai tanggal">
    <button class="btn btn-saring btn-kecil" type="submit" form="formSaringRingkas"
            title="Terapkan pencarian dan saringan tanggal"><?= ikon('cari', 14) ?></button>
    <?php if ($tersaring): ?>
      <a class="btn btn-garis btn-kecil" title="Tampilkan semua program"
         href="<?= e($tautBersih) ?>"><?= ikon('tutup', 14) ?></a>
      <span class="rk-lemah"><b><?= count($program) ?></b>/<?= $semula ?></span>
    <?php endif; ?>
  </span>

    <span class="utilitas dorong-kanan">
    <a class="btn btn-excel btn-kecil"
       href="<?= e($tautEkspor('ringkasan-excel.php')) ?>"><?= ikon('unduh', 15) ?> Ekspor Excel</a>
    <a class="btn btn-cetak btn-kecil" target="_blank"
       href="<?= e($tautEkspor('ringkasan-pdf.php')) ?>"><?= ikon('cetak', 15) ?> Cetak PDF</a>
  </span>
</div>

<?php if (!$program): ?>
  <div class="kartu">
    <div class="kosong">
      <?= $tersaring
            ? 'Tidak ada program yang cocok dengan pencarian atau rentang tanggal itu.'
            : 'Unit ini belum mengusulkan satu pun program kerja.' ?>
    </div>
  </div>
<?php else: ?>
  <div class="kartu">
        <div class="tabel-bungkus beku">
      <table class="tabel tabel-ringkasan">
        <thead>
          <tr>
            <th style="width:2%">No</th>
            <th style="width:5%">Kode Renop</th>
            <th style="width:11%">Nama Program</th>
                        <th style="width:3.5%">Baseline</th>
            <th style="width:8%">Tahapan Aktivitas</th>
                                    <th style="width:3.5%">KPI</th>
            <th style="width:8%">PIC</th>
                                    <th class="num" style="width:3%">JWD (Jam)</th>
                        <th style="width:5%">Waktu<br>Pelaksanaan</th>
                        <th style="width:13%">Uraian Item Biaya</th>
            <th class="cacah" style="width:3%" title="Volume">Vol</th>
            <th class="ctr" style="width:4%">Satuan</th>
            <th class="num" style="width:5%">Harga Satuan</th>
                        <th class="cacah" style="width:3%" title="Frekwensi (Kegiatan)">Frek<br>(Keg.)</th>
            <th class="num" style="width:6%">Jumlah</th>
                        <th style="width:9%">Saran<br>Perbaikan</th>
                        <th style="width:7%">Catatan<br>Keputusan</th>
                        <th class="ctr" style="width:6%">Keputusan<br>Komite</th>
          </tr>
        </thead>
        <tbody>
          <?php
          foreach ($blokProgram as $blok):
              $p      = $blok['program'];
              $pid    = (int) $p['id'];
              $pTolak = $blok['tolak'];
              $rinci  = $blok['baris'];
              $rinci[] = ['jenis' => 'pengisi'];
              $rentang = ' rowspan="' . count($rinci) . '"';

              foreach ($rinci as $i => $r):
                  $kelas = $i === 0 ? 'awal-program' : ($r['jenis'] === 'pengisi' ? 'pengisi' : '');
          ?>
            <tr<?= $kelas !== '' ? ' class="' . $kelas . '"' : '' ?>>
              <?php if ($i === 0): ?>
                <td class="ctr lemah"<?= $rentang ?>><b class="no-program"><?= e($blok['label']) ?></b></td>
                <td<?= $rentang ?>>
                  <code><?= e($p['kode_renop']) ?></code>
                  <?php if (trim((string) $p['kode_program']) !== ''): ?>
                    <span class="kecil lemah" style="display:block"><?= e($p['kode_program']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="nama-sel" data-medan="program"<?= $rentang ?>>
                  <?= $nilai($p['program'] !== '' ? $p['program'] : '(tanpa nama)', false) ?>
                  <?php if ($bolehUbah): ?><?= tombol_narasi($p) ?><?php endif; ?>
                </td>
                <td class="kecil" data-medan="baseline"<?= $rentang ?>><?= $nilai($p['baseline'] ?? '') ?></td>
                <td class="kecil" data-medan="mekanisme"<?= $rentang ?>><?= $nilai($p['mekanisme'] ?? '') ?></td>
                <td class="kecil" data-medan="kpi"<?= $rentang ?>><?= $nilai($p['kpi'] ?? '') ?></td>
                <td class="kecil" data-medan="pic_program"<?= $rentang ?>><?= $nilai($p['pic_program'] ?? '') ?><?php foreach (pic_tambahan($p) as $namaPic): ?><div><?= e($namaPic) ?></div><?php endforeach; ?></td>
                <td class="ctr"<?= $rentang ?>><?= $p['lama_jam'] !== null ? angka_target($p['lama_jam']) : '' ?></td>
                <td class="kecil"<?= $rentang ?>><?= $waktu($blok['tanggal']) ?></td>
              <?php endif; ?>

                            <?php if ($r['jenis'] === 'kegiatan'): ?>
                <td colspan="5" class="rk-kegiatan">
                  <?php if ($r['nama'] !== ''): ?>
                    <b class="huruf-kegiatan"><?= e($r['huruf']) ?>.</b>
                    <span class="label-kegiatan">Kegiatan</span>
                    <b><?= e($r['nama']) ?></b>
                  <?php else: ?>
                    <i class="lemah">Belum dimasukkan ke kegiatan</i>
                  <?php endif; ?>
                  <span class="kecil lemah">· <?= $r['item'] ?> item</span>
                </td>
                <td class="num rk-kegiatan tebal"><?= rupiah($r['subtotal']) ?></td>

              <?php elseif ($r['jenis'] === 'item'):
                    $it = $r['it']; ?>
                <td class="rk-uraian<?= $blok['pakai_kegiatan'] ? ' dalam' : '' ?>">
                  <span class="no-item"><?= $r['no'] ?>.</span><span class="aktivitas-rab"><span class="nilai-aktivitas"><?= e($it['uraian']) ?></span><?php
                    if ($it['at_cost']) { echo ' <span class="lc lc-kuning">AT COST</span>'; }
                    if ($bolehUbah) { echo tombol_aktivitas($it, $pid); }
                  ?></span>
                </td>
                <td class="cacah"><?= angka_target($it['volume']) ?></td>
                <td class="ctr"><?= e($it['satuan']) ?></td>
                <td class="num"><?= rupiah($it['harga_satuan']) ?></td>
                <td class="cacah"><?= angka_target($it['frekuensi']) ?></td>
                <td class="num tebal"><?= rupiah($it['jumlah']) ?></td>

              <?php elseif ($r['jenis'] === 'kosong'): ?>
                <td colspan="5" class="rk-uraian"><i class="lemah">Belum ada rincian item biaya</i></td>
                <td></td>

              <?php elseif ($r['jenis'] === 'total'): ?>
                <td colspan="5" class="rk-total">Total biaya program<?php
                  if ($pTolak): ?>
                  <span class="kecil lemah">(ditolak — tidak dihitung pada TOTAL)</span>
                <?php endif; ?></td>
                <td class="num rk-total"><?= rupiah($p['total_anggaran']) ?></td>

              <?php else: ?>
                <td colspan="6" class="rk-pengisi"></td>
              <?php endif; ?>

              <?php if ($i === 0): ?>
                                <td class="kecil"<?= $rentang ?>><?= sel_saran_komite($p, $dokId) ?></td>
                <td class="kecil"<?= $rentang ?>><?= sel_catatan_keputusan($p, $dokId) ?></td>
                <td class="ctr putus-sel"<?= $rentang ?>>
                  <?= sel_putus_komite($p) ?>
                  <?php if ($tampilLaporan): ?>
                    <?= tombol_laporan($p, $blok['laporan'], $blok['tanggal_program'], $bolehLapor) ?>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; endforeach; ?>
        </tbody>
        <tfoot>
                    <tr class="total">
            <td colspan="14" class="rata-kanan">
              TOTAL<?= $tersaring ? ' (hasil saringan)' : '' ?>
              <?php if ($ditolak > 0): ?>
                <span class="kecil lemah">di luar <?= angka($ditolak) ?> program
                ditolak senilai <?= rupiah($nilaiTolak) ?></span>
              <?php endif; ?>
            </td>
            <td class="num"><?= rupiah($total) ?></td>
            <td></td><td></td><td></td>
          </tr>
        </tfoot>
      </table>
    </div>
      </div>
<?php endif; ?>

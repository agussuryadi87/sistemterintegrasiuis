<?php

$periode = periode_aktif();
$unitAkt = unit_aktif();

if (!$periode || !$unitAkt) {
    echo '<div class="notif notif-warn"><div>Pilih unit perencana terlebih dahulu.</div></div>';
    return;
}

$dok      = dokumen_unit((int) $periode['id'], (int) $unitAkt);
$dokId    = (int) $dok['id'];
$unit     = unit_get((int) $unitAkt);
$subjudul = $unit['nama'] . ' · ' . label_periode($periode);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = $_POST['op'] ?? '';

    if ($op === 'ajukan') {
        if (!can('ajukan')) {
            flash('Hanya pejabat penanggung jawab yang dapat mengajukan dokumen unit.', 'galat');
            redirect(base_url('index.php?h=periksa'));
        }
        if (!in_array($dok['status'], ['draft', 'dikembalikan'], true)) {
            flash('Dokumen sudah pernah diajukan.', 'galat');
            redirect(base_url('index.php?h=periksa'));
        }

        $temuan = periksa_dokumen($dokId);
        $galat  = array_filter($temuan, fn($t) => $t['tingkat'] === 'galat');
        if ($galat) {
            flash('Masih terdapat <b>' . count($galat) . '</b> hal wajib yang belum lengkap. '
                . 'Lengkapi terlebih dahulu sebelum mengajukan.', 'galat');
            redirect(base_url('index.php?h=periksa'));
        }

        update('sirkat_rkat', [
            'status'             => 'diajukan',
            'diajukan_pada'      => date('Y-m-d H:i:s'),
            'catatan_verifikasi' => null,
        ], 'id = ?', [$dokId]);
        catat_log('ajukan', 'rkat', $dokId, $unit['nama']);
        flash('Dokumen RKAT berhasil diajukan dan kini menunggu verifikasi LPMI.');
        redirect(base_url('index.php?h=periksa'));
    }

    if ($op === 'tarik') {
        if ($dok['status'] !== 'diajukan' || !can('ajukan')) {
            flash('Pengajuan tidak dapat ditarik pada status saat ini.', 'galat');
            redirect(base_url('index.php?h=periksa'));
        }
        update('sirkat_rkat', ['status' => 'draft', 'diajukan_pada' => null], 'id = ?', [$dokId]);
        catat_log('tarik_pengajuan', 'rkat', $dokId, $unit['nama']);
        flash('Pengajuan ditarik kembali. Dokumen kembali berstatus draft dan dapat disunting.');
        redirect(base_url('index.php?h=periksa'));
    }
}

$temuan    = periksa_dokumen($dokId);
$galat     = array_values(array_filter($temuan, fn($t) => $t['tingkat'] === 'galat'));
$peringatan= array_values(array_filter($temuan, fn($t) => $t['tingkat'] === 'peringatan'));
$rekap     = rekap_dokumen($dokId);
$infoSt    = STATUS_DOK[$dok['status']];
$siap      = count($galat) === 0;

$grup           = kelompok_temuan($temuan);
$halGalat       = count(array_filter($grup, fn($g) => $g['tingkat'] === 'galat'));
$halPeringatan  = count($grup) - $halGalat;
?>

<div class="kartu ramping">
  <div class="kartu-kepala"><h2>Ringkasan Usulan per Lapisan Prioritas</h2></div>
  <div class="kartu-isi rapat">
        <div class="tabel-bungkus">
    <table class="tabel ramping">
      <thead>
        <tr>
          <th>Lapisan prioritas</th>
          <th>Konsekuensi penganggaran</th>
          <th class="num">Program</th>
          <th class="num">Anggaran</th>
          <th class="num">Porsi</th>
        </tr>
      </thead>
      <tbody>
      <?php
      $ket = [
          'P1'        => 'Wajib dianggarkan lebih dahulu; penundaan hanya dengan persetujuan Rektor.',
          'P2'        => 'Harus dilaksanakan dan dilaporkan pada monev triwulanan.',
          'P3'        => 'Program pengembangan biasa.',
          'Rutin'     => 'Layanan yang berjalan sepanjang tahun.',
          'Non-Renop' => 'Tidak boleh menggeser pendanaan P1; dibatasi ambang ' . persen($rekap['ambang']) . '.',
      ];
      foreach (['P1', 'P2', 'P3', 'Rutin', 'Non-Renop'] as $pri):
          $d = $rekap['per_prioritas'][$pri] ?? ['jumlah' => 0, 'anggaran' => 0];
      ?>
        <tr>
          <td><span class="lc <?= kelas_prioritas($pri) ?>"><?= e(PRIORITAS[$pri]['label']) ?></span></td>
          <td class="lemah"><?= e($ket[$pri]) ?></td>
          <td class="num"><?= (int) $d['jumlah'] ?></td>
          <td class="num"><?= rupiah($d['anggaran']) ?></td>
          <td class="num <?= $pri === 'Non-Renop' && $rekap['lewat_ambang'] ? 'lc-merah' : '' ?>">
            <?= $rekap['total'] > 0 ? persen($d['anggaran'] / $rekap['total']) : '0%' ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="total">
          <td colspan="2" class="rata-kanan">TOTAL</td>
          <td class="num"><?= $rekap['jumlah_program'] ?></td>
          <td class="num"><?= rupiah($rekap['total']) ?></td>
          <td class="num">100%</td>
        </tr>
      </tfoot>
    </table>
    </div>
  </div>
</div>

<div class="grid-stat">
  <div class="stat">
    <div class="label">Status dokumen</div>
    <div class="nilai kecil"><span class="lc lc-<?= e($infoSt['warna']) ?>"><?= e($infoSt['label']) ?></span></div>
    <div class="ket"><?= $dok['diajukan_pada']
          ? 'Diajukan ' . tanggal_id($dok['diajukan_pada']) : 'Belum pernah diajukan' ?></div>
  </div>
  <div class="stat <?= $siap ? '' : 'merah' ?>">
    <div class="label">Hal wajib belum lengkap</div>
    <div class="nilai"><?= $halGalat ?></div>
    <div class="ket"><?= $siap
          ? 'Dokumen siap diajukan'
          : 'menghalangi pengajuan · ' . angka(count($galat)) . ' baris terdampak' ?></div>
  </div>
  <div class="stat emas">
    <div class="label">Perlu diperhatikan</div>
    <div class="nilai"><?= $halPeringatan ?></div>
    <div class="ket">tidak menghalangi pengajuan<?= $peringatan
          ? ' · ' . angka(count($peringatan)) . ' baris' : '' ?></div>
  </div>
  <div class="stat biru">
    <div class="label">Total usulan anggaran</div>
    <div class="nilai kecil"><?= rupiah($rekap['total']) ?></div>
    <div class="ket"><?= $rekap['jumlah_program'] ?> program · <?= $rekap['jumlah_item'] ?> item RAB</div>
  </div>
</div>

<?php if ($dok['status'] === 'dikembalikan' && $dok['catatan_verifikasi']): ?>
  <div class="notif notif-warn">
    <div><b>Dokumen dikembalikan untuk diperbaiki.</b><br>
         Catatan verifikator: <?= nl2br(e($dok['catatan_verifikasi'])) ?></div>
  </div>
<?php elseif ($dok['status'] === 'disetujui'): ?>
  <div class="notif notif-ok">
    <div><b>Dokumen telah disetujui</b> pada <?= e(tanggal_id($dok['diverifikasi_pada'])) ?>.
         <?= $dok['catatan_verifikasi'] ? '<br>Catatan: ' . nl2br(e($dok['catatan_verifikasi'])) : '' ?></div>
  </div>
<?php endif; ?>

<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Daftar Periksa Dokumen</h2>
    </div>
    <div class="aksi">
      <a class="btn btn-garis btn-kecil" title="Daftar program dan item yang datanya belum lengkap, per unit"
         href="<?= e(base_url('export/data-bermasalah.php')) ?>"><?= ikon('dokumen', 15) ?> Data Perlu Dilengkapi</a>
      <a class="btn btn-excel btn-kecil"
         href="<?= e(base_url('export/excel.php?rkat=' . $dokId)) ?>"><?= ikon('unduh', 15) ?> Ekspor Excel</a>
      <a class="btn btn-cetak btn-kecil" target="_blank"
         href="<?= e(base_url('export/pdf.php?rkat=' . $dokId)) ?>"><?= ikon('cetak', 15) ?> Cetak PDF</a>
    </div>
  </div>

  <div class="kartu-isi">
    <?php if (!$temuan): ?>
      <div class="kosong">
        <span class="lambang" style="color:#0f9d58;border-color:#bde3ce;background:var(--sukses-50)">
          <?= ikon('centang', 22) ?>
        </span>
        <b>Seluruh pemeriksaan terlewati</b>
        Dokumen lengkap dan siap diajukan.
      </div>
    <?php else: ?>

      <?php
      $grupGalat      = array_values(array_filter($grup, fn($g) => $g['tingkat'] === 'galat'));
      $grupPeringatan = array_values(array_filter($grup, fn($g) => $g['tingkat'] === 'peringatan'));

      $baris = function (array $g): string {
          $h = '<li class="' . e($g['tingkat']) . '">'
             . '<span class="tanda">' . ikon($g['tingkat'] === 'galat' ? 'silang' : 'seru', 16) . '</span>'
             . '<span>';
          if ($g['subjek']) {
              $h .= '<b>' . angka($g['jumlah']) . '×</b> ';
          }
          $h .= e($g['pesan']);
          if (count($g['subjek']) > 1) {
              $h .= '<details class="rincian-temuan"><summary>Lihat '
                  . angka(count($g['subjek'])) . ' yang terkena</summary><div>'
                  . e(implode(' · ', $g['subjek'])) . '</div></details>';
          } elseif (count($g['subjek']) === 1) {
              $h .= ' <em class="lemah">(' . e($g['subjek'][0]) . ')</em>';
          }
          return $h . '</span></li>';
      };
      ?>

      <?php if ($grupGalat): ?>
        <h3 style="color:var(--merah)">
          Wajib diperbaiki: <?= count($grupGalat) ?> hal, <?= angka(count($galat)) ?> baris
        </h3>
        <ul class="daftar-periksa mb12">
          <?php foreach ($grupGalat as $g) { echo $baris($g); } ?>
        </ul>
      <?php endif; ?>

      <?php if ($grupPeringatan): ?>
        <h3 style="color:var(--jingga)<?= $grupGalat ? ';margin-top:22px' : '' ?>">
          Perlu diperhatikan: <?= count($grupPeringatan) ?> hal, <?= angka(count($peringatan)) ?> baris
        </h3>
        <ul class="daftar-periksa">
          <?php foreach ($grupPeringatan as $g) { echo $baris($g); } ?>
        </ul>
      <?php endif; ?>

    <?php endif; ?>
  </div>

  <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
    <?php if ($dok['status'] === 'diajukan' && can('ajukan')): ?>
      <form method="post" onsubmit="return confirm('Tarik kembali pengajuan agar dokumen dapat disunting?')">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="tarik">
        <button class="btn btn-garis" type="submit">Tarik Pengajuan</button>
      </form>
    <?php elseif (in_array($dok['status'], ['draft', 'dikembalikan'], true)): ?>
      <?php if (!can('ajukan')): ?>
        <span class="kecil lemah" style="align-self:center">
          Pengajuan dilakukan oleh pejabat penanggung jawab unit.
        </span>
      <?php else: ?>
        <form method="post"
              onsubmit="return confirm('Ajukan dokumen RKAT unit ini untuk diverifikasi LPMI?')">
          <?= csrf_field() ?>
          <input type="hidden" name="op" value="ajukan">
          <button class="btn btn-utama <?= $siap ? '' : 'mati' ?>" type="submit"
                  <?= $siap ? '' : 'disabled' ?>>
            Ajukan untuk Verifikasi
          </button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

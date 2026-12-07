<?php

$periode = periode_aktif();
if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran aktif.</div></div>';
    return;
}
$pid      = (int) $periode['id'];
$subjudul = label_periode($periode) . ' · seluruh unit perencana';

$total = (float) val(
    'SELECT COALESCE(SUM(ri.jumlah), 0)
       FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
       JOIN sirkat_rkat r ON r.id = pr.rkat_id WHERE r.periode_id = ?',
    [$pid], 0
);

$perPrioritas = rows(
    'SELECT COALESCE(ind.prioritas, "Non-Renop") AS prioritas,
            COUNT(DISTINCT pr.id) AS jml,
            COALESCE(SUM(x.total), 0) AS anggaran
       FROM sirkat_rkat_program pr
       JOIN sirkat_rkat r ON r.id = pr.rkat_id
       LEFT JOIN sirkat_ref_indikator ind ON ind.kode = pr.kode_renop
       LEFT JOIN (SELECT program_id, SUM(jumlah) AS total
                    FROM sirkat_rab_item GROUP BY program_id) x ON x.program_id = pr.id
      WHERE r.periode_id = ?
      GROUP BY COALESCE(ind.prioritas, "Non-Renop")
      ORDER BY FIELD(COALESCE(ind.prioritas, "Non-Renop"),
                     "P1","P2","P3","Rutin","Non-Renop")',
    [$pid]
);

$perKelompok = rows(
    'SELECT ri.kelompok, COUNT(*) AS jml, SUM(ri.jumlah) AS anggaran
       FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
       JOIN sirkat_rkat r ON r.id = pr.rkat_id
      WHERE r.periode_id = ? GROUP BY ri.kelompok ORDER BY anggaran DESC',
    [$pid]
);

$perTw = [];
foreach (rows(
    'SELECT COALESCE(NULLIF(ri.tw_penarikan, ""), "belum") AS tw,
            SUM(ri.jumlah) AS anggaran
       FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
       JOIN sirkat_rkat r ON r.id = pr.rkat_id
      WHERE r.periode_id = ? GROUP BY tw',
    [$pid]
) as $r) {
    $perTw[$r['tw']] = (float) $r['anggaran'];
}

$perJenis = rows(
    'SELECT u.jenis, COUNT(DISTINCT u.id) AS jml_unit,
            COALESCE(SUM(x.total), 0) AS anggaran
       FROM sirkat_unit u
       LEFT JOIN sirkat_rkat r ON r.unit_id = u.id AND r.periode_id = ?
       LEFT JOIN (SELECT pr.rkat_id, SUM(ri.jumlah) AS total
                    FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
                   GROUP BY pr.rkat_id) x ON x.rkat_id = r.id
      WHERE u.aktif = 1
      GROUP BY u.jenis ORDER BY anggaran DESC',
    [$pid]
);

$unitTeratas = rows(
    'SELECT u.nama, r.status,
            COUNT(DISTINCT pr.id) AS jml_program,
            COALESCE(SUM(ri.jumlah), 0) AS anggaran
       FROM sirkat_rkat r
       JOIN sirkat_unit u ON u.id = r.unit_id
       LEFT JOIN sirkat_rkat_program pr ON pr.rkat_id = r.id
       LEFT JOIN sirkat_rab_item ri     ON ri.program_id = pr.id
      WHERE r.periode_id = ?
      GROUP BY r.id, u.nama, r.status
      HAVING anggaran > 0
      ORDER BY anggaran DESC LIMIT 15',
    [$pid]
);
?>

<div class="grid-stat">
  <div class="stat emas">
    <div class="label">Total usulan universitas</div>
    <div class="nilai kecil"><?= rupiah($total) ?></div>
    <div class="ket"><?= rupiah_ringkas($total) ?></div>
  </div>
  <div class="stat">
    <div class="label">Unit telah menyusun</div>
    <?php
          $sudahSusun = (int) val(
              'SELECT COUNT(*) FROM sirkat_rkat r WHERE r.periode_id = ?
                 AND EXISTS (SELECT 1 FROM sirkat_rkat_program pr WHERE pr.rkat_id = r.id)', [$pid], 0); ?>
    <div class="nilai"><?= $sudahSusun ?>
      <span class="lemah" style="font-size:1rem">/ <?= (int) val('SELECT COUNT(*) FROM sirkat_unit WHERE aktif=1', [], 0) ?></span></div>
    <div class="ket"><?= (int) val("SELECT COUNT(*) FROM sirkat_rkat WHERE periode_id=? AND status='disetujui'", [$pid], 0) ?> disetujui</div>
  </div>
  <div class="stat biru">
    <div class="label">Program kerja</div>
    <div class="nilai"><?= (int) val(
        'SELECT COUNT(*) FROM sirkat_rkat_program pr JOIN sirkat_rkat r ON r.id=pr.rkat_id WHERE r.periode_id=?', [$pid], 0) ?></div>
    <div class="ket"><?= (int) val(
        'SELECT COUNT(*) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id=ri.program_id
         JOIN sirkat_rkat r ON r.id=pr.rkat_id WHERE r.periode_id=?', [$pid], 0) ?> item RAB</div>
  </div>
  <div class="stat ungu">
    <div class="label">Rata-rata per unit</div>
    <div class="nilai kecil">
      <?php $nUnit = max(1, $sudahSusun); ?>
      <?= rupiah($total / $nUnit) ?>
    </div>
    <div class="ket">dari unit yang sudah menyusun</div>
  </div>
</div>

<div style="display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(340px,1fr))">

  <div class="kartu">
    <div class="kartu-kepala">
      <div>
        <h2>Sebaran per Lapisan Prioritas</h2>
        <p class="ket">Lapisan P1 wajib dianggarkan lebih dahulu.</p>
      </div>
    </div>
    <div class="kartu-isi">
      <?php foreach ($perPrioritas as $p):
            $pct = $total > 0 ? $p['anggaran'] / $total : 0; ?>
        <div style="margin-bottom:14px">
          <div class="utilitas kecil" style="margin-bottom:5px">
            <span class="lc <?= kelas_prioritas($p['prioritas']) ?>"><?= e($p['prioritas']) ?></span>
            <span class="lemah"><?= (int) $p['jml'] ?> program</span>
            <span class="dorong-kanan tebal"><?= rupiah($p['anggaran']) ?></span>
          </div>
          <div class="meter <?= $p['prioritas'] === 'Non-Renop' ? 'sedang' : '' ?>">
            <span style="width:<?= round($pct * 100) ?>%"></span>
          </div>
          <div class="kecil lemah" style="margin-top:3px"><?= persen($pct) ?> dari total usulan</div>
        </div>
      <?php endforeach; ?>
      <?php if (!$perPrioritas): ?><div class="kosong">Belum ada data.</div><?php endif; ?>
    </div>
  </div>

  <div class="kartu">
    <div class="kartu-kepala">
      <div>
        <h2>Rencana Penarikan Dana per Triwulan</h2>
        <p class="ket">Tahun anggaran berjalan September sampai Agustus.</p>
      </div>
    </div>
    <div class="kartu-isi">
      <?php foreach (TRIWULAN as $k => $nama):
            $n = $perTw[$k] ?? 0;
            $pct = $total > 0 ? $n / $total : 0; ?>
        <div style="margin-bottom:14px">
          <div class="utilitas kecil" style="margin-bottom:5px">
            <span><?= e($nama) ?></span>
            <span class="dorong-kanan tebal"><?= rupiah($n) ?></span>
          </div>
          <div class="meter"><span style="width:<?= round($pct * 100) ?>%"></span></div>
          <div class="kecil lemah" style="margin-top:3px"><?= persen($pct) ?></div>
        </div>
      <?php endforeach; ?>
      <?php if (($perTw['belum'] ?? 0) > 0): ?>
        <p class="bantuan" style="color:var(--merah)">
          <?= rupiah($perTw['belum']) ?> belum ditetapkan triwulan penarikannya.
        </p>
      <?php endif; ?>
    </div>
  </div>

</div>

<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Sebaran per Kelompok Biaya</h2>
      <p class="ket">Mengikuti pengelompokan Standar Biaya Masukan UIS 2026.</p>
    </div>
  </div>
  <div class="kartu-isi rapat">
    <table class="tabel">
      <thead>
        <tr><th>Kelompok biaya</th><th class="num">Jumlah item</th>
            <th class="num">Anggaran</th><th class="num">Porsi</th><th style="width:210px"></th></tr>
      </thead>
      <tbody>
      <?php foreach ($perKelompok as $k): $pct = $total > 0 ? $k['anggaran'] / $total : 0; ?>
        <tr>
          <td><?= e($k['kelompok'] ?: 'Lainnya') ?></td>
          <td class="num"><?= (int) $k['jml'] ?></td>
          <td class="num tebal"><?= rupiah($k['anggaran']) ?></td>
          <td class="num"><?= persen($pct) ?></td>
          <td><div class="meter"><span style="width:<?= round($pct * 100) ?>%"></span></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$perKelompok): ?>
        <tr><td colspan="5" class="kosong">Belum ada item biaya yang dirinci.</td></tr>
      <?php endif; ?>
      </tbody>
      <?php if ($perKelompok): ?>
      <tfoot>
        <tr class="total"><td>Total</td>
          <td class="num"><?= array_sum(array_column($perKelompok, 'jml')) ?></td>
          <td class="num"><?= rupiah($total) ?></td><td class="num">100%</td><td></td></tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<div style="display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(340px,1fr))">

  <div class="kartu">
    <div class="kartu-kepala"><h2>Sebaran per Kelompok Organisasi</h2></div>
    <div class="kartu-isi rapat">
      <table class="tabel padat">
        <thead><tr><th>Kelompok</th><th class="num">Unit</th><th class="num">Anggaran</th></tr></thead>
        <tbody>
        <?php foreach ($perJenis as $j): ?>
          <tr>
            <td><?= e($j['jenis']) ?></td>
            <td class="num"><?= (int) $j['jml_unit'] ?></td>
            <td class="num"><?= rupiah($j['anggaran']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="kartu">
    <div class="kartu-kepala"><h2>15 Unit dengan Usulan Terbesar</h2></div>
    <div class="kartu-isi rapat">
      <table class="tabel padat">
        <thead><tr><th>Unit</th><th class="ctr">Status</th>
                   <th class="num">Program</th><th class="num">Anggaran</th></tr></thead>
        <tbody>
        <?php foreach ($unitTeratas as $u): $st = STATUS_DOK[$u['status']]; ?>
          <tr>
            <td class="kecil"><?= e($u['nama']) ?></td>
            <td class="ctr"><span class="lc lc-<?= e($st['warna']) ?>"><?= e($st['label']) ?></span></td>
            <td class="num"><?= (int) $u['jml_program'] ?></td>
            <td class="num tebal"><?= rupiah($u['anggaran']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$unitTeratas): ?>
          <tr><td colspan="4" class="kosong">Belum ada usulan anggaran.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

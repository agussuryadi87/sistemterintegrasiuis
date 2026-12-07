<?php

$periode = periode_aktif();
if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran.</div></div>';
    return;
}
$subjudul = label_periode($periode);

$f           = rekap_saringan($_GET);
$adaSaringan = rekap_ada_saringan($f);
$baris       = rekap_ambil($f, (int) $periode['id']);
$pohon       = rekap_pohon($baris);
$perTw       = rekap_per_tw($baris);

$pohon = rekap_tambah_unit_kosong($pohon, $f, (int) $periode['id']);

uksort($pohon, static fn($a, $b) => strnatcasecmp($a, $b));
foreach ($pohon as &$g) {
    uasort($g['unit'], static fn($a, $b) => strnatcasecmp($a['nama'], $b['nama']));
}
unset($g);

$total = 0.0;
$perPri = array_fill_keys(array_keys(PRIORITAS), 0.0);
foreach ($baris as $b) {
    $total += (float) $b['anggaran'];
    $perPri[$b['prioritas']] = ($perPri[$b['prioritas']] ?? 0) + (float) $b['anggaran'];
}

$totalSemesta = (float) val(
    'SELECT COALESCE(SUM(ri.jumlah), 0)
       FROM sirkat_rab_item ri
       JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
       JOIN sirkat_rkat r          ON r.id  = pr.rkat_id
      WHERE r.periode_id = ?',
    [$periode['id']], 0
);

$tglJumlah    = (int) val('SELECT COUNT(*) FROM sirkat_program_tanggal', [], 0);
$tglPerkiraan = (int) val('SELECT COUNT(*) FROM sirkat_program_tanggal WHERE perkiraan = 1', [], 0);
$tglBeda      = (int) val('SELECT COUNT(DISTINCT tanggal) FROM sirkat_program_tanggal', [], 0);
$tanpaTanggal = (int) val('SELECT COUNT(*) FROM sirkat_rkat_program pr
                            WHERE NOT EXISTS (SELECT 1 FROM sirkat_program_tanggal pt
                                               WHERE pt.program_id = pr.id)', [], 0);
$tglMasihKasar = $tglJumlah > 0 && $tglPerkiraan === $tglJumlah;
$pakaiTanggal  = $f['dari'] !== '' || $f['sampai'] !== '';

$kueri = static function (array $ganti = []) use ($f): string {
    $p = array_merge([
        'induk' => $f['induk'], 'jenis' => $f['jenis'], 'status' => $f['status'],
        'pri' => $f['pri'], 'dari' => $f['dari'], 'sampai' => $f['sampai'], 'q' => $f['q'],
    ], $ganti);
    $p = array_filter($p, static fn($v) => $v !== '' && $v !== []);
    return http_build_query($p);
};
$semuaInduk = rekap_daftar_induk();
$semuaJenis = rekap_daftar_jenis();
?>

<?php if ($pakaiTanggal && $tglMasihKasar): ?>
  <div class="notif notif-warn">
    <div>
      <b>Saringan tanggal belum dapat dipercaya.</b>
      Seluruh <?= angka($tglJumlah) ?> tanggal kegiatan di sistem masih berupa
      <b>perkiraan</b> hasil alih dari jadwal triwulan, isinya hanya
      <?= $tglBeda ?> tanggal berbeda, yaitu hari pertama tiap triwulan.
      Menyaring bulan di luar itu akan menjawab <b>Rp 0</b>, dan angka nol itu
      berarti <i>tanggalnya belum diisi unit</i>, bukan anggarannya nihil.
      <?php if ($tanpaTanggal > 0): ?>
        Selain itu <b><?= $tanpaTanggal ?> program</b> belum punya tanggal sama
        sekali, sehingga ikut tersaring keluar begitu salah satu batas diisi.
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php if ($f['ditukar']): ?>
  <div class="notif notif-info">
    <div>Tanggal “dari” lebih besar daripada “sampai”, jadi keduanya ditukar
         menjadi <b><?= e(tanggal_id($f['dari'])) ?></b> sampai
         <b><?= e(tanggal_id($f['sampai'])) ?></b>.</div>
  </div>
<?php endif; ?>

<form method="get" class="kartu saring-rekap">
  <input type="hidden" name="h" value="fakultas">
  <div class="kartu-isi">
    <div class="saring-grid">
      <div>
        <label class="fl">Fakultas / Lembaga</label>
        <div class="pilih-banyak">
          <?php foreach ($semuaInduk as $i): ?>
            <?php
            $ringkas = $i;
            if (preg_match('/\(([A-Za-z0-9.\/&-]{2,12})\)\s*$/u', $i, $m)) {
                $ringkas = $m[1];
            } elseif (mb_strlen($i) > 26) {
                $ringkas = mb_strimwidth($i, 0, 26, '…');
            }
            ?>
            <label class="cek" title="<?= e($i) ?>">
              <input type="checkbox" name="induk[]" value="<?= e($i) ?>"
                     <?= in_array($i, $f['induk'], true) ? 'checked' : '' ?>>
              <span><?= e($ringkas) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <label class="fl">Jenis unit</label>
        <div class="pilih-banyak">
          <?php foreach ($semuaJenis as $j): ?>
            <label class="cek">
              <input type="checkbox" name="jenis[]" value="<?= e($j) ?>"
                     <?= in_array($j, $f['jenis'], true) ? 'checked' : '' ?>>
              <span><?= e($j) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <label class="fl">Lapisan prioritas</label>
        <div class="pilih-banyak">
          <?php foreach (PRIORITAS as $k => $v): ?>
            <label class="cek">
              <input type="checkbox" name="pri[]" value="<?= e($k) ?>"
                     <?= in_array($k, $f['pri'], true) ? 'checked' : '' ?>>
              <span><?= e($k) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <label class="fl">Status dokumen</label>
        <div class="pilih-banyak">
          <?php foreach (STATUS_DOK as $k => $v): ?>
            <label class="cek">
              <input type="checkbox" name="status[]" value="<?= e($k) ?>"
                     <?= in_array($k, $f['status'], true) ? 'checked' : '' ?>>
              <span><?= e($v['label']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <label class="fl" for="dari">Tanggal kegiatan</label>
        <div class="baris-tanggal">
          <input type="date" id="dari" name="dari" value="<?= e($f['dari']) ?>" aria-label="Dari tanggal">
          <span class="rk-lemah">s.d.</span>
          <input type="date" name="sampai" value="<?= e($f['sampai']) ?>" aria-label="Sampai tanggal">
        </div>
      </div>

      <div>
        <label class="fl" for="q">Cari unit / program</label>
        <input type="text" id="q" name="q" value="<?= e($f['q']) ?>"
               placeholder="Nama unit, nama program, atau kode">
      </div>
    </div>

    <div class="saring-aksi">
      <button class="btn btn-utama btn-kecil" type="submit"><?= ikon('cari', 15) ?> Terapkan saringan</button>
      <?php if ($adaSaringan): ?>
        <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=fakultas')) ?>">Bersihkan</a>
      <?php endif; ?>
      <span class="dorong-kanan utilitas">
                <a class="btn btn-excel btn-kecil"
           href="<?= e(base_url('export/rekap-excel.php?' . $kueri())) ?>">
          <?= ikon('unduh', 15) ?> Ekspor Excel
        </a>
        <a class="btn btn-cetak btn-kecil" target="_blank"
           href="<?= e(base_url('export/rekap-pdf.php?' . $kueri())) ?>">
          <?= ikon('cetak', 15) ?> Cetak Rekap
        </a>
                <a class="btn btn-utama btn-kecil" target="_blank"
           href="<?= e(base_url('export/rekap-program.php?' . $kueri())) ?>">
          <?= ikon('program', 15) ?> Program Kerja &amp; Anggaran
        </a>
      </span>
    </div>
  </div>
</form>

<div class="grid-stat">
  <div class="stat">
    <div class="label">Total usulan terpilih</div>
    <div class="nilai kecil"><?= rupiah($total) ?></div>
    <div class="ket"><?= $totalSemesta > 0 ? persen($total / $totalSemesta) : '0%' ?> dari usulan universitas</div>
  </div>
  <div class="stat">
    <div class="label">Fakultas / lembaga</div>
    <div class="nilai kecil"><?= count($pohon) ?></div>
    <div class="ket"><?= array_sum(array_map(static fn($g) => count($g['unit']), $pohon)) ?> unit perencana</div>
  </div>
  <div class="stat">
    <div class="label">Program kerja</div>
    <div class="nilai kecil"><?= angka(count($baris)) ?></div>
    <div class="ket"><?= angka(array_sum(array_column($baris, 'jumlah_item'))) ?> item RAB</div>
  </div>
  <div class="stat">
    <div class="label">Rata-rata per program</div>
    <div class="nilai kecil"><?= $baris ? rupiah_ringkas($total / count($baris)) : 'Rp 0' ?></div>
    <div class="ket">dari <?= angka(count($baris)) ?> program</div>
  </div>
</div>

<?php if (!$baris): ?>
  <div class="kartu"><div class="kartu-isi">
    <div class="kosong" style="padding:34px 10px">
      <span class="lambang"><?= ikon('cari', 20) ?></span>
      <b>Tidak ada program yang cocok dengan saringan ini.</b>
      <?php if ($pakaiTanggal && $tglMasihKasar): ?>
        Kemungkinan besar karena <b>tanggal kegiatan belum diisi unit</b> —
        lihat keterangan di atas. Kosongkan kedua kotak tanggal untuk melihat
        angkanya tanpa batasan waktu.
      <?php else: ?>
        Longgarkan salah satu pilihan, atau tekan <b>Bersihkan</b>.
      <?php endif; ?>
    </div>
  </div></div>
<?php else: ?>

    <div class="kartu">
    <div class="kartu-kepala">
      <div>
        <h2>Rencana penarikan dana</h2>
      </div>
    </div>
    <div class="kartu-isi">
      <?php
      $deretTw = [];
      foreach (TRIWULAN as $k => $nama) {
          $deretTw[] = ['label' => $k, 'nilai' => $perTw[$k]];
      }
      if ($perTw['belum'] > 0) {
          $deretTw[] = ['label' => 'Belum ditetapkan', 'nilai' => $perTw['belum'], 'warna' => 'var(--merah)'];
      }
      echo grafik_kolom($deretTw, true, 190);
      ?>
    </div>
  </div>

  <?php foreach ($pohon as $namaInduk => $g): ?>
    <div class="kartu">
      <div class="kartu-kepala">
        <div>
          <h2><?= e($namaInduk) ?></h2>
          <p class="ket"><?= count($g['unit']) ?> unit · <?= $g['program'] ?> program ·
             <?= angka($g['item']) ?> item RAB ·
             <?= $total > 0 ? persen($g['total'] / $total) : '0%' ?> dari pilihan ini</p>
        </div>
        <div class="aksi">
          <span class="angka-besar"><?= rupiah($g['total']) ?></span>
        </div>
      </div>
      <div class="kartu-isi rapat">
        <table class="tabel padat">
          <thead>
            <tr>
              <th style="min-width:190px">Unit perencana</th>
              <th>Jenis</th>
              <th class="ctr">Status</th>
              <th class="ctr">Program</th>
              <th class="ctr">Item</th>
              <th class="num">Usulan anggaran</th>
              <th class="num">Porsi</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($g['unit'] as $uid => $u): $st = STATUS_DOK[$u['status']] ?? STATUS_DOK['draft']; ?>
            <tr>
              <td>
                <?php if (!empty($u['kosong'])): ?>
                                    <a href="<?= e(base_url('index.php?h=rkat&unit=' . (int) $uid)) ?>"
                     style="display:inline-block;padding:2px 0 2px 11px;font-weight:650;color:var(--merek-700, #1c5649)"><?= e($u['nama']) ?></a>
                <?php else: ?>
                <details class="lipat" style="border:0">
                  <summary style="padding:2px 0"><?= e($u['nama']) ?></summary>
                  <div class="isi-lipat" style="padding-bottom:4px">
                    <?php foreach ($u['program'] as $p): ?>
                      <div class="baris-anak">
                        <span class="lc <?= kelas_prioritas($p['prioritas']) ?>"><?= e($p['prioritas']) ?></span>
                        <code class="kecil"><?= e($p['kode_program'] ?: $p['kode_renop']) ?></code>
                        <span><?= e(mb_strimwidth(nama_program($p['program']), 0, 88, '…')) ?></span>
                        <span class="dorong-kanan"><?= rupiah($p['anggaran']) ?></span>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </details>
                <?php endif; ?>
              </td>
              <td class="lemah"><?= e($u['jenis']) ?></td>
              <td class="ctr"><?php if (!empty($u['kosong'])): ?>
                <span class="lc lc-abu">Belum mengisi</span>
              <?php else: ?>
                <span class="lc lc-<?= e($st['warna']) ?>"><?= e($st['label']) ?></span>
              <?php endif; ?></td>
              <td class="ctr"><?= count($u['program']) ?></td>
              <td class="ctr"><?= angka($u['item']) ?></td>
              <td class="num"><b><?= rupiah($u['total']) ?></b></td>
              <td class="num"><?= $g['total'] > 0 ? persen($u['total'] / $g['total']) : '0%' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr class="total">
              <td colspan="5" style="text-align:right">Jumlah <?= e($namaInduk) ?></td>
              <td class="num"><b><?= rupiah($g['total']) ?></b></td>
              <td class="num">100%</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  <?php endforeach; ?>

  <div class="kartu">
    <div class="kartu-isi" style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
      <b>TOTAL SELURUH PILIHAN</b>
      <span class="dorong-kanan angka-besar"><?= rupiah($total) ?></span>
    </div>
  </div>
<?php endif; ?>

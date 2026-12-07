<?php
require_once __DIR__ . '/../lib/rkat_excel.php';

$subjudul = $unit['nama'] . ' · ' . label_periode($periode) . ' · Impor Excel';
$rencana  = $_SESSION['impor_rkat'] ?? null;
if ($rencana && (int) $rencana['dok_id'] !== $dokId) {
    $rencana = null;
}
?>

<?php if (!$bolehEdit): ?>
  <div class="notif notif-warn"><div>Dokumen ini tidak dapat diubah oleh akun Anda, sehingga impor tidak tersedia.</div></div>
  <?php return; ?>
<?php endif; ?>

<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Impor Excel: Program Kerja &amp; Rincian Anggaran</h2>
      <p class="ket">Isi data sekaligus dari berkas Excel, tanpa mengetik satu per satu di layar.</p>
    </div>
    <div class="aksi">
      <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=rkat')) ?>"><?= ikon('kiri', 14) ?> Kembali ke Program Kerja</a>
    </div>
  </div>

<?php if (!$rencana): ?>
  <div class="kartu-isi">
    <ol class="langkah-impor">
      <li><b>Unduh format.</b> Tekan <a href="<?= e(base_url('export/excel.php?rkat=' . $dokId)) ?>">Unduh format Excel</a>.
          Berkas berisi data unit ini saat ini, dan sekaligus menjadi format isiannya.</li>
      <li><b>Isi di Excel.</b> Sunting lembar <b>Program Kerja</b> dan <b>Rincian Anggaran</b>. Kolom berlatar abu terisi otomatis.
          Program baru: isi Kode Renop dan beri Kode Program bebas yang unik (mis. <code>BARU-1</code>), lalu pakai kode yang sama
          sebagai baris program di lembar Rincian Anggaran. Petunjuk lengkap ada di lembar <b>Petunjuk</b>.</li>
      <li><b>Unggah di sini.</b> Sistem menampilkan pratinjau lebih dahulu. Data baru tersimpan setelah Anda menekan <b>Terapkan</b>.</li>
    </ol>

    <form method="post" enctype="multipart/form-data" class="unggah-impor">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="impor_unggah">
      <label class="fl" for="berkasImpor">Berkas Excel (.xlsx)</label>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <input type="file" id="berkasImpor" name="berkas" required
               accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
               style="max-width:420px">
        <button type="submit" class="btn btn-utama"><?= ikon('masuk', 15) ?> Unggah &amp; lihat pratinjau</button>
        <a class="btn btn-excel" href="<?= e(base_url('export/excel.php?rkat=' . $dokId)) ?>"><?= ikon('unduh', 15) ?> Unduh format Excel</a>
      </div>
    </form>

    <div class="notif notif-info mt12">
      <div>
        <b>Yang perlu diketahui:</b>
        program dikenali dari <b>Kode Program</b>; program yang tidak tercantum di berkas tidak diubah dan tidak dihapus.
        Item biaya sebuah program pada lembar Rincian Anggaran <b>menggantikan</b> item program itu di sistem;
        item yang uraiannya sama diperbarui, sehingga keputusan komite dan catatan dasar harganya tetap terjaga.
        Sebelum diterapkan, isi dokumen saat ini disalin otomatis sebagai cadangan.
      </div>
    </div>
  </div>

<?php else: ?>
  <?php
    $prog = $rencana['program'];
    $hit  = ['tambah' => 0, 'ubah' => 0, 'tetap' => 0];
    foreach ($prog as $p) { $hit[$p['aksi']]++; }
    $item = ['tambah' => 0, 'ubah' => 0, 'tetap' => 0, 'hapus' => 0];
    foreach ($rencana['ringkas_rab'] as $x) { foreach ($item as $k => $_) { $item[$k] += $x[$k]; } }
    $rekapKini   = rekap_dokumen($dokId);
    $totalKini   = (float) $rekapKini['total'];
    $totalSesudah = $totalKini - array_sum(array_column($rencana['ringkas_rab'], 'lama'))
                              + array_sum(array_column($rencana['ringkas_rab'], 'jumlah'));
    $adaPerubahan = $hit['tambah'] + $hit['ubah'] + $item['tambah'] + $item['ubah'] + $item['hapus'] > 0;
    $lencana = ['tambah' => ['Baru', 'hijau'], 'ubah' => ['Diubah', 'kuning'], 'tetap' => ['Tetap', 'abu']];
  ?>
  <div class="kartu-isi">
    <p style="margin:0 0 12px">Pratinjau berkas <b><?= e($rencana['nama_berkas'] ?? '') ?></b>.
      <b>Belum ada data yang disimpan.</b> Periksa ringkasan di bawah, lalu tekan <b>Terapkan impor</b>.</p>

    <?php if ($rencana['unit_berkas'] !== '' && xl_norm($rencana['unit_berkas']) !== xl_norm($unit['nama'])): ?>
      <div class="notif notif-warn">
        <div><b>Perhatian:</b> berkas ini tertulis untuk unit <b><?= e($rencana['unit_berkas']) ?></b>,
          sedangkan impor akan masuk ke unit <b><?= e($unit['nama']) ?></b>. Pastikan berkasnya benar.</div>
      </div>
    <?php endif; ?>

    <div class="grid-stat" style="margin:12px 0">
      <div class="stat"><div class="label">Program baru</div><div class="nilai"><?= $hit['tambah'] ?></div>
        <div class="ket"><?= $hit['ubah'] ?> diubah · <?= $hit['tetap'] ?> tetap</div></div>
      <div class="stat"><div class="label">Item biaya baru</div><div class="nilai"><?= $item['tambah'] ?></div>
        <div class="ket"><?= $item['ubah'] ?> diubah · <?= $item['tetap'] ?> tetap</div></div>
      <div class="stat <?= $item['hapus'] ? 'merah' : '' ?>"><div class="label">Item biaya dihapus</div>
        <div class="nilai"><?= $item['hapus'] ?></div><div class="ket">tidak tercantum lagi di berkas</div></div>
      <div class="stat"><div class="label">Total anggaran unit</div><div class="nilai kecil"><?= rupiah($totalSesudah) ?></div>
        <div class="ket">sekarang <?= rupiah($totalKini) ?></div></div>
    </div>

    <?php if ($rencana['ditolak']): ?>
      <div class="notif notif-galat">
        <div><b><?= count($rencana['ditolak']) ?> baris tidak akan diimpor:</b>
          <ul style="margin:6px 0 0 18px;padding:0">
            <?php foreach (array_slice($rencana['ditolak'], 0, 30) as $t): ?><li><?= $t ?></li><?php endforeach; ?>
            <?php if (count($rencana['ditolak']) > 30): ?><li>… dan <?= count($rencana['ditolak']) - 30 ?> lainnya.</li><?php endif; ?>
          </ul></div>
      </div>
    <?php endif; ?>
    <?php if ($rencana['peringatan']): ?>
      <div class="notif notif-warn">
        <div><b><?= count($rencana['peringatan']) ?> catatan penyesuaian:</b>
          <ul style="margin:6px 0 0 18px;padding:0">
            <?php foreach (array_slice($rencana['peringatan'], 0, 30) as $t): ?><li><?= $t ?></li><?php endforeach; ?>
            <?php if (count($rencana['peringatan']) > 30): ?><li>… dan <?= count($rencana['peringatan']) - 30 ?> lainnya.</li><?php endif; ?>
          </ul></div>
      </div>
    <?php endif; ?>

    <h3 class="judul-impor">Program Kerja (<?= count($prog) ?> baris terbaca)</h3>
    <div class="tabel-bungkus" style="max-height:360px;overflow-y:auto">
      <table class="tabel padat">
        <thead><tr><th class="ctr">Hasil</th><th>Kode Program</th><th>Kode Renop</th><th>Program yang Diusulkan</th>
                   <th class="ctr">Tanggal</th></tr></thead>
        <tbody>
        <?php
          uasort($prog, static fn($a, $b) => [$a['aksi'] === 'tetap', $a['baris']] <=> [$b['aksi'] === 'tetap', $b['baris']]);
          foreach ($prog as $p): [$teksL, $warnaL] = $lencana[$p['aksi']]; ?>
          <tr>
            <td class="ctr"><span class="lc lc-<?= $warnaL ?>"><?= $teksL ?></span></td>
            <td><code><?= e($p['kunci'] !== '' ? $p['kunci'] : '(kode dibuat sistem)') ?></code></td>
            <td><code><?= e($p['data']['kode_renop']) ?></code></td>
            <td><?= e(mb_strimwidth(nama_program($p['data']['program']), 0, 140, '…')) ?></td>
            <td class="ctr kecil"><?= $p['tanggal'] === null ? '—' : count($p['tanggal']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$prog): ?><tr><td colspan="5" class="kosong">Lembar Program Kerja tidak ditemukan atau kosong.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <h3 class="judul-impor">Rincian Anggaran (<?= count($rencana['ringkas_rab']) ?> program)</h3>
    <div class="tabel-bungkus" style="max-height:360px;overflow-y:auto">
      <table class="tabel padat">
        <thead><tr><th>Kode Program</th><th>Program</th><th class="ctr">Item baru</th><th class="ctr">Diubah</th>
                   <th class="ctr">Tetap</th><th class="ctr">Dihapus</th><th class="num">Anggaran sekarang</th><th class="num">Sesudah impor</th></tr></thead>
        <tbody>
        <?php foreach ($rencana['ringkas_rab'] as $kunci => $x): ?>
          <tr>
            <td><code><?= e($kunci) ?></code></td>
            <td><?= e(mb_strimwidth(nama_program((string) $x['nama']), 0, 90, '…')) ?></td>
            <td class="ctr"><?= $x['tambah'] ?: '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= $x['ubah'] ?: '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= $x['tetap'] ?: '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= $x['hapus'] ? '<b style="color:var(--merah)">' . $x['hapus'] . '</b>' : '<span class="lemah">—</span>' ?></td>
            <td class="num"><?= rupiah($x['lama']) ?></td>
            <td class="num tebal"><?= rupiah($x['jumlah']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rencana['ringkas_rab']): ?><tr><td colspan="8" class="kosong">Lembar Rincian Anggaran tidak ditemukan atau kosong.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius);justify-content:space-between">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="impor_batal">
      <button type="submit" class="btn btn-garis">Batal &amp; unggah berkas lain</button>
    </form>
    <form method="post" onsubmit="return confirm('Terapkan impor ke unit <?= e(addslashes($unit['nama'])) ?>? Isi saat ini disalin sebagai cadangan lebih dahulu.')">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="impor_terapkan">
      <button type="submit" class="btn btn-utama" <?= $adaPerubahan ? '' : 'disabled title="Tidak ada perubahan untuk diterapkan"' ?>>
        <?= ikon('centang', 15) ?> Terapkan impor
      </button>
    </form>
  </div>
<?php endif; ?>
</div>

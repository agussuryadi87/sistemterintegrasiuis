<?php

require_once __DIR__ . '/../lib/berita-acara.php';

if (!can('lihat_semua_unit')) {
    echo '<div class="notif notif-galat"><div>Anda tidak berhak membuka berita acara lintas unit.</div></div>';
    return;
}

$periode = periode_aktif();
if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran.</div></div>';
    return;
}

$subjudul = label_periode($periode);

$ba    = ba_hitung((int) $periode['id']);
$baris = $ba['baris'];
$total = (float) $ba['total'];

$luput      = $ba['tak_tercakup_beranggaran'];
$luputSepi  = array_values(array_filter(
    $ba['tak_tercakup'],
    static fn(array $u): bool => (float) $u['anggaran'] <= 0
));
$totalLuput = 0.0;
foreach ($luput as $u) {
    $totalLuput += (float) $u['anggaran'];
}

$hariIni = date('Y-m-d');
?>

<?php if ($luput): ?>
  <div class="notif notif-galat">
    <?= ikon('seru', 18) ?>
    <div>
      <b>Ada anggaran yang tidak masuk berita acara.</b>
      <?= count($luput) ?> unit tidak tercakup satu pun baris di bawah,
      sehingga anggarannya senilai <b><?= rupiah($totalLuput) ?></b> tidak
      ikut dijumlahkan pada dokumen ini:
      <ul style="margin:6px 0 0;padding-left:18px">
        <?php foreach ($luput as $u): ?>
          <li><?= e($u['nama']) ?>
            <?php if ($u['induk']): ?><span class="kecil">(<?= e($u['induk']) ?>)</span><?php endif; ?>
            <b><?= rupiah($u['anggaran']) ?></b></li>
        <?php endforeach; ?>
      </ul>
      Jangan mencetak berita acara sebelum unit tersebut dimasukkan ke salah
      satu bagian oleh pengelola sistem.
    </div>
  </div>
<?php endif; ?>

<?php if ($luputSepi): ?>
  <p class="kecil lemah" style="margin:0 0 12px">
    <?= count($luputSepi) ?> unit belum tercakup baris mana pun dan masih
    bernilai nol, sehingga tidak memengaruhi dokumen ini:
    <?= e(implode(', ', array_column($luputSepi, 'nama'))) ?>.
  </p>
<?php endif; ?>

<form class="kartu" method="get" target="_blank"
      action="<?= e(base_url('export/berita-acara.php')) ?>">
  <div class="kartu-kepala">
    <div>
      <h2>Berita Acara Penetapan RKAT <?= e(label_periode($periode)) ?></h2>
      <p class="ket">
        Dokumen penetapan yang menyatakan alokasi anggaran untuk setiap
        fakultas, biro, dan lembaga di Universitas Ibnu Sina.
      </p>
    </div>
    <div class="aksi">
      <span class="angka-besar"><?= rupiah($total) ?></span>
    </div>
  </div>

  <div class="kartu-isi">
    <div class="form-grid">
      <div>
        <label class="fl" for="ba-tanggal">Hari / Tanggal</label>
        <input type="date" id="ba-tanggal" name="tanggal" value="<?= e($hariIni) ?>">
      </div>
      <div>
        <label class="fl" for="ba-waktu">Waktu</label>
        <input type="text" id="ba-waktu" name="waktu" value="09.00 s.d 15.00 WIB">
      </div>
      <div>
        <label class="fl" for="ba-agenda">Agenda</label>
        <input type="text" id="ba-agenda" name="agenda"
               value="Penetapan Rencana Anggaran Tahunan (RKAT)">
      </div>
      <div>
        <label class="fl" for="ba-tempat">Tempat</label>
        <input type="text" id="ba-tempat" name="tempat" value=""
               placeholder="Nama tempat rapat">
      </div>
      <div>
        <label class="fl" for="ba-kota">Kota penandatanganan</label>
        <input type="text" id="ba-kota" name="kota" value="Batam">
      </div>
    </div>

    <p class="bantuan">
      Kelima isian di atas hanya dipakai saat mencetak dan tidak disimpan ke
      basis data, jadi perlu diisi lagi setiap kali halaman ini dibuka. Nama
      hari ditentukan sendiri dari tanggal yang dipilih, dan tanggal pada blok
      tanda tangan sebelah kanan mengikuti tanggal rapat di atas.
    </p>

    <div class="saring-aksi">
      <button class="btn btn-utama" type="submit">
        <?= ikon('cetak', 16) ?> Cetak Berita Acara
      </button>
      <span class="kecil lemah">Terbuka pada tab baru sebagai pratinjau cetak.</span>
    </div>
  </div>
</form>

<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Alokasi anggaran per bagian</h2>
      <p class="ket">
        <?= count($baris) ?> bagian, berurutan seperti pada dokumen penetapan.
        <?php if ($ba['ditolak']['program'] > 0): ?>
          <?= angka($ba['ditolak']['program']) ?> program yang ditolak komite
          (<?= rupiah($ba['ditolak']['anggaran']) ?>) tidak dijumlahkan, sehingga
          angkanya lebih kecil daripada Rekap Universitas yang memuat seluruh usulan.
        <?php else: ?>
          Angkanya sama dengan Rekap Universitas periode ini.
        <?php endif; ?>
      </p>
    </div>
  </div>

    <div class="kartu-isi tabel-bungkus" style="padding:14px 16px">
    <table class="tabel ramping tengah">
      <thead>
        <tr>
          <th class="ctr" style="width:52px">No.</th>
          <th style="min-width:220px">Bidang / Unit</th>
          <th class="ctr">Jumlah unit</th>
          <th class="ctr">Program</th>
          <th class="num">Anggaran</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($baris as $i => $b): ?>
          <tr>
            <td class="ctr"><?= $i + 1 ?></td>
            <td>
              <b><?= e($b['label']) ?></b>
                            <?php if ($b['anggaran'] <= 0): ?>
                <span class="kecil">belum ada program yang masuk</span>
              <?php endif; ?>
            </td>
            <td class="ctr"><?= (int) $b['jumlah_unit'] ?></td>
            <td class="ctr"><?= angka($b['jumlah_program']) ?></td>
            <td class="num"><?= rupiah($b['anggaran']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="total">
          <td colspan="4" style="text-align:right">Total Anggaran</td>
          <td class="num"><b><?= rupiah($total) ?></b></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <div class="kartu-isi" style="border-top:1px solid var(--garis)">
    <b>Terbilang:</b>
    <i><?= e(terbilang($total)) ?> Rupiah.</i>
  </div>
</div>

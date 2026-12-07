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

$bolehIsi = can('isi_rkat')
         && (can('lihat_semua_unit') || (int) $dok['unit_id'] === (int) unit_id());

$saring  = (string) ($_GET['st'] ?? '');
if (!isset(STATUS_PELAKSANAAN[$saring])) {
    $saring = '';
}
$tautSini = static function (string $st = '') use ($unitAkt): string {
    return base_url('index.php?h=monev'
        . (can('lihat_semua_unit') ? '&unit=' . (int) $unitAkt : '')
        . ($st !== '' ? '&st=' . urlencode($st) : ''));
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $bolehIsi) {
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Kiriman terlalu besar sehingga ditolak server dan tidak ada yang tersimpan. '
            . 'Unggah berkas bukti sedikit demi sedikit.', 'galat');
        redirect($tautSini($saring));
    }
    csrf_check();

    $idSah = array_map('intval', array_column(
        rows('SELECT id FROM sirkat_rkat_program WHERE rkat_id = ? AND status_komite <> "tolak"', [$dokId]), 'id'
    ));

    $unggah = [];
    foreach ((array) ($_FILES['unggah']['name'] ?? []) as $pid => $namaNama) {
        foreach ((array) $namaNama as $i => $nama) {
            $unggah[(int) $pid][] = [
                'name'     => $nama,
                'type'     => $_FILES['unggah']['type'][$pid][$i] ?? '',
                'tmp_name' => $_FILES['unggah']['tmp_name'][$pid][$i] ?? '',
                'error'    => $_FILES['unggah']['error'][$pid][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $_FILES['unggah']['size'][$pid][$i] ?? 0,
            ];
        }
    }

    $galat = [];
    $ubah  = 0;
    $naik  = 0;
    $buang = 0;

    foreach ($_POST['r'] ?? [] as $pid => $isi) {
        $pid = (int) $pid;
        if (!in_array($pid, $idSah, true)) {
            continue;
        }
        $label = 'Program #' . (int) val('SELECT urut FROM sirkat_rkat_program WHERE id = ?', [$pid], 0);

        foreach ((array) ($_POST['hapus'][$pid] ?? []) as $berkas) {
            if (hapus_berkas_bukti($pid, (string) $berkas)) {
                $buang++;
            }
        }
        foreach ($unggah[$pid] ?? [] as $f) {
            $h = simpan_berkas_bukti($pid, $f);
            if (!$h['ok']) {
                $galat[] = $label . ': ' . e($h['pesan']);
            } elseif (empty($h['kosong'])) {
                $naik++;
            }
        }

        $teksBiaya = trim((string) ($isi['biaya'] ?? ''));
        $biaya = baca_rupiah($teksBiaya);
        if ($teksBiaya !== '' && $biaya === null) {
            $galat[] = $label . ': realisasi biaya "' . e($teksBiaya) . '" bukan angka yang sah.';
            continue;
        }
        $h = simpan_monev_program($pid, $biaya, (string) ($isi['catatan'] ?? ''), (string) ($isi['tautan'] ?? ''));
        if (!$h['ok']) {
            $galat[] = $label . ': ' . e($h['pesan']);
        } elseif ($h['ubah']) {
            $ubah++;
        }
    }

    catat_log('simpan_monev', 'rkat', $dokId, "$ubah program diubah, $naik berkas diunggah, $buang berkas dihapus");

    $ringkas = [];
    if ($ubah)  { $ringkas[] = "<b>$ubah</b> program diperbarui"; }
    if ($naik)  { $ringkas[] = "<b>$naik</b> berkas bukti diunggah"; }
    if ($buang) { $ringkas[] = "<b>$buang</b> berkas dihapus"; }
    flash($ringkas ? 'Tersimpan: ' . implode(', ', $ringkas) . '.' : 'Tidak ada perubahan yang perlu disimpan.');
    if ($galat) {
        flash('Sebagian isian belum tersimpan:<br>' . implode('<br>', $galat), 'galat');
    }
    redirect($tautSini($saring));
}

$semua = monev_pelaksanaan($dokId);
$rekap = monev_rekap_pelaksanaan($semua);
$daftar = $saring === ''
    ? $semua
    : array_values(array_filter($semua, static fn($p) => $p['status']['kode'] === $saring));

if (!$semua) {
    echo '<div class="notif notif-warn"><div>Belum ada program kerja untuk dipantau. '
       . 'Susun program terlebih dahulu pada halaman '
       . '<a href="' . e(base_url('index.php?h=rkat')) . '">Program Kerja</a>.</div></div>';
    return;
}

$buktiKinerja = bukti_kinerja_ringkas(array_column($semua, 'id'), (string) ($periode['mulai'] ?? date('Y-09-01')));
$terima = implode(',', array_map(static fn($x) => '.' . $x, array_keys(BUKTI_JENIS)));
$tautBukti = static fn(int $pid, string $berkas): string =>
    base_url('unduh-bukti.php?program=' . $pid . '&berkas=' . rawurlencode($berkas));
?>

<div class="grid-stat">
  <div class="stat hijau">
    <div class="label">Program terlaksana</div>
    <div class="nilai"><?= $rekap['per_status']['terlaksana'] ?> <span class="kecil lemah">/ <?= $rekap['total'] ?></span></div>
    <div class="ket"><?= persen($rekap['porsi']) ?> program sudah ada buktinya</div>
    <div class="meter mt12"><span style="width:<?= min(100, round($rekap['porsi'] * 100)) ?>%"></span></div>
  </div>
  <div class="stat <?= $rekap['per_status']['tanpa_bukti'] > 0 ? 'merah' : 'biru' ?>">
    <div class="label">Lewat jadwal tanpa bukti</div>
    <div class="nilai"><?= $rekap['per_status']['tanpa_bukti'] ?></div>
    <div class="ket">
      <?php if ($rekap['porsi_tempo'] !== null): ?>
        ketaatan pelaksanaan <?= persen($rekap['porsi_tempo']) ?> dari <?= $rekap['jatuh_tempo'] ?> program jatuh tempo
      <?php else: ?>
        belum ada program yang jatuh tempo
      <?php endif; ?>
    </div>
  </div>
  <div class="stat emas">
    <div class="label">Pagu anggaran</div>
    <div class="nilai kecil"><?= rupiah($rekap['pagu']) ?></div>
    <div class="ket">total rincian biaya seluruh program</div>
  </div>
  <div class="stat ungu">
    <div class="label">Realisasi biaya</div>
    <div class="nilai kecil"><?= rupiah($rekap['realisasi']) ?></div>
    <div class="ket">serapan <?= persen($rekap['serapan']) ?></div>
    <div class="meter mt12<?= $rekap['serapan'] > 1 ? ' lebih' : '' ?>"><span style="width:<?= min(100, round($rekap['serapan'] * 100)) ?>%"></span></div>
  </div>
  <div class="stat <?= $rekap['selisih']['kode'] === 'kurang' ? 'merah' : 'toska' ?>">
    <div class="label"><?= $rekap['selisih']['kode'] === 'kurang' ? 'Kekurangan dana unit' : 'Sisa dana unit' ?></div>
    <div class="nilai kecil"><?= rupiah($rekap['selisih']['nilai']) ?></div>
    <div class="ket">
      <?php if ($rekap['jml_kurang'] > 0): ?>
        <?= $rekap['jml_kurang'] ?> program melebihi pagu, total kekurangan <?= rupiah($rekap['kurang_program']) ?>
      <?php else: ?>
        pagu dikurangi realisasi; belum ada program yang melebihi pagu
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($rekap['per_status']['tanpa_bukti'] > 0): ?>
  <div class="notif notif-galat">
    <div>
      <b><?= $rekap['per_status']['tanpa_bukti'] ?> program</b> sudah melewati tanggal pelaksanaannya
      tetapi belum memiliki tautan dokumen maupun berkas bukti. Tanpa bukti, program dianggap
      <b>belum terlaksana</b>.
      <a href="<?= e($tautSini('tanpa_bukti')) ?>">Tampilkan program tersebut</a>.
    </div>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>

  <div class="kartu">
    <div class="kartu-kepala">
      <div>
        <h2>Pelaksanaan Program Kerja &amp; Bukti</h2>
        <?php if ($bolehIsi): ?>
          <div class="alur-isi">
            <span><b>1</b> Isi realisasi biaya</span>
            <span><b>2</b> Tempel tautan dokumen dan/atau unggah berkas bukti</span>
            <span><b>3</b> Status berubah menjadi Terlaksana</span>
            <span><b>4</b> Simpan</span>
          </div>
        <?php endif; ?>
      </div>
      <div class="aksi">
        <a class="btn btn-cetak btn-kecil" target="_blank"
           href="<?= e(base_url('export/pdf.php?rkat=' . $dokId . '&lembar=monev')) ?>"><?= ikon('cetak', 15) ?> Cetak PDF</a>
        <a class="btn btn-excel btn-kecil"
           href="<?= e(base_url('export/excel.php?rkat=' . $dokId)) ?>"><?= ikon('unduh', 15) ?> Ekspor Excel</a>
        <?php if ($bolehIsi): ?>
          <button class="btn btn-utama btn-kecil" type="submit">Simpan Monev</button>
        <?php endif; ?>
      </div>
    </div>

    <div class="kartu-isi monev-saring">
      <a class="chip-st<?= $saring === '' ? ' aktif' : '' ?>" href="<?= e($tautSini()) ?>">
        Semua <b><?= $rekap['total'] ?></b>
      </a>
      <?php foreach (STATUS_PELAKSANAAN as $kode => $s): ?>
        <a class="chip-st<?= $saring === $kode ? ' aktif' : '' ?>" href="<?= e($tautSini($kode)) ?>">
          <span class="titik titik-<?= e($s['warna']) ?>"></span><?= e($s['label']) ?>
          <b><?= $rekap['per_status'][$kode] ?></b>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="kartu-isi rapat">
      <div class="tabel-bungkus">
        <table class="tabel tabel-monev">
          <thead>
            <tr>
              <th style="width:34px">No</th>
              <th style="min-width:240px">Program Kerja</th>
              <th class="num" style="min-width:150px">Biaya</th>
              <th style="min-width:130px">Tanggal Pelaksanaan</th>
              <th class="ctr" style="min-width:130px">Status Pelaksanaan</th>
              <th class="kol-isi" style="min-width:210px">Link Dokumen</th>
              <th class="kol-isi" style="min-width:240px">Bukti Unggah Dokumen</th>
              <th class="kol-isi" style="min-width:190px">Catatan / Kendala</th>
            </tr>
          </thead>
          <tbody>
          <?php if (!$daftar): ?>
            <tr><td colspan="8" class="kosong">Tidak ada program dengan status ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar as $p):
                $pid = (int) $p['id'];
                $st  = $p['status']; ?>
            <tr>
              <td class="ctr"><?= (int) $p['urut'] ?></td>
              <td>
                <div><b><?= e($p['kode_renop']) ?></b>
                  <?php if (trim((string) $p['kode_program']) !== ''): ?>
                    <span class="kecil lemah">· <?= e($p['kode_program']) ?></span>
                  <?php endif; ?>
                </div>
                <div class="pot-3"><?= e(nama_program($p['program'])) ?></div>
                <?php if (pic_tampil($p) !== ''): ?>
                  <div class="kecil lemah">PIC: <?= e(pic_tampil($p)) ?></div>
                <?php endif; ?>
                <?= bukti_kinerja_html($buktiKinerja[$pid] ?? null, $pid) ?>
              </td>
              <td class="num">
                <div class="kecil lemah">Pagu</div>
                <div class="tebal"><?= rupiah($p['total_anggaran']) ?></div>
                <div class="kecil lemah mt6">Realisasi (Rp)</div>
                <input type="text" inputmode="decimal" class="isi-unit monev-biaya"
                       name="r[<?= $pid ?>][biaya]" placeholder="0" autocomplete="off"
                       data-pagu="<?= e((string) (float) $p['total_anggaran']) ?>"
                       title="Biaya yang benar-benar terpakai, dalam rupiah. Contoh: 15.000.000"
                       value="<?= (float) $p['realisasi_anggaran'] != 0.0
                           ? e(tulis_rupiah_isian((float) $p['realisasi_anggaran'])) : '' ?>"
                       <?= $bolehIsi ? '' : 'disabled' ?>>
                <?php $sd = $p['selisih']; ?>
                <div class="monev-sisa sisa-<?= e($sd['kode']) ?>">
                  <span class="sisa-label"><?= e($sd['label']) ?></span>
                  <b class="sisa-nilai"><?= $sd['kode'] === 'pas' ? '' : rupiah($sd['nilai']) ?></b>
                </div>
              </td>
              <td class="kecil">
                <?php if (!$p['tanggal']): ?>
                  <span class="lc lc-abu">belum diisi</span>
                <?php else: ?>
                  <?= implode('<br>', array_map('e', ringkasan_tanggal($p['tanggal']))) ?>
                <?php endif; ?>
              </td>
              <td class="ctr">
                <span class="lc lc-<?= e($st['warna']) ?>"><?= e($st['label']) ?></span>
                <?php if ($st['kode'] === 'tanpa_bukti'): ?>
                  <div class="kecil merah-teks mt6">lewat <?= $st['lewat'] ?> hari</div>
                <?php elseif ($st['kode'] === 'terlaksana' && $p['tanggal_lapor']): ?>
                  <div class="kecil lemah mt6">dilaporkan <?= e(tanggal_id($p['tanggal_lapor'])) ?></div>
                  <?php if ($p['telat_lapor']): ?>
                    <div class="kecil merah-teks">terlambat <?= $p['telat_lapor'] ?> hari</div>
                  <?php endif; ?>
                <?php endif; ?>
                <?php $bk = $buktiKinerja[$pid] ?? null; if ($bk && (int) $bk['disetujui'] > 0 && in_array($st['kode'], ['tanpa_bukti', 'berjalan', 'terjadwal', 'tanpa_jadwal'], true)): ?>
                  <div class="kecil mt6" style="color:#8a6a20" title="Saran sistem terintegrasi — status resmi tetap mengikuti jadwal &amp; dokumen bukti">
                    Saran: <?= (int) $bk['disetujui'] ?> kegiatan terverifikasi di SIM Kinerja dapat dilampirkan sebagai bukti.</div>
                <?php endif; ?>
              </td>
              <td class="sel-isi">
                <input type="url" class="isi-unit monev-tautan" maxlength="1000"
                       name="r[<?= $pid ?>][tautan]"
                       placeholder="https://drive.google.com/…"
                       value="<?= e($p['tautan']) ?>"
                       <?= $bolehIsi ? '' : 'disabled' ?>>
                <?php if ($p['tautan'] !== ''): ?>
                  <a class="kecil" target="_blank" rel="noopener noreferrer"
                     href="<?= e($p['tautan']) ?>"><?= ikon('dokumen', 12) ?> buka dokumen</a>
                <?php endif; ?>
              </td>
              <td class="sel-isi">
                <?php if ($p['berkas']): ?>
                  <ul class="daftar-bukti">
                    <?php foreach ($p['berkas'] as $b): ?>
                      <li>
                        <a target="_blank" rel="noopener" href="<?= e($tautBukti($pid, $b['berkas'])) ?>"
                           title="Diunggah <?= e(tanggal_id($b['waktu'])) ?>"><?= e($b['nama']) ?></a>
                        <span class="kecil lemah"><?= ukuran_berkas($b['ukuran']) ?></span>
                        <?php if ($bolehIsi): ?>
                          <label class="hapus-bukti" title="Centang lalu Simpan untuk menghapus berkas ini">
                            <input type="checkbox" name="hapus[<?= $pid ?>][]" value="<?= e($b['berkas']) ?>"> hapus
                          </label>
                        <?php endif; ?>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php elseif (!$bolehIsi): ?>
                  <span class="kecil lemah">Belum ada berkas</span>
                <?php endif; ?>
                <?php if ($bolehIsi): ?>
                  <input type="file" class="monev-berkas" name="unggah[<?= $pid ?>][]" multiple
                         accept="<?= e($terima) ?>">
                <?php endif; ?>
              </td>
              <td class="sel-isi">
                <textarea name="r[<?= $pid ?>][catatan]" rows="3" class="isi-unit"
                          placeholder="Hasil pelaksanaan, kendala, atau tindak lanjut"
                          <?= $bolehIsi ? '' : 'disabled' ?>><?= e($p['catatan_monev'] ?? '') ?></textarea>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <?php if ($saring === ''): ?>
            <tfoot>
              <tr class="total">
                <td colspan="2" class="rata-kanan">Total</td>
                <td class="num">
                  <div class="kecil">Pagu <?= rupiah($rekap['pagu']) ?></div>
                  <div>Realisasi <?= rupiah($rekap['realisasi']) ?></div>
                  <div class="kecil"><?= e($rekap['selisih']['kode'] === 'kurang' ? 'Kekurangan' : 'Sisa') ?>
                    <?= rupiah($rekap['selisih']['nilai']) ?></div>
                </td>
                <td></td>
                <td class="ctr"><?= $rekap['per_status']['terlaksana'] ?> / <?= $rekap['total'] ?> terlaksana</td>
                <td colspan="3" class="kecil">Serapan anggaran <?= persen($rekap['serapan']) ?></td>
              </tr>
            </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>

    <?php if ($bolehIsi): ?>
      <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
        <span class="bantuan dorong-kanan" style="margin:0">
          Berkas: <?= e(implode(', ', array_keys(BUKTI_JENIS))) ?>, maksimal
          <?= ukuran_berkas(BUKTI_MAKS_BYTE) ?> per berkas.
        </span>
        <button class="btn btn-utama" type="submit">Simpan Monev</button>
      </div>
    <?php endif; ?>
  </div>
</form>

<div class="kartu">
  <div class="kartu-kepala"><h2>Cara Membaca Status Pelaksanaan</h2></div>
  <div class="kartu-isi">
    <table class="tabel padat">
      <tbody>
        <tr><td><span class="lc lc-hijau">Terlaksana</span></td><td>Sudah ada tautan dokumen atau berkas bukti yang diunggah.</td></tr>
        <tr><td><span class="lc lc-merah">Lewat jadwal, belum ada bukti</span></td><td>Tanggal pelaksanaan terakhir sudah lewat, tetapi belum ada bukti. Perlu segera ditindaklanjuti.</td></tr>
        <tr><td><span class="lc lc-kuning">Sedang berjalan</span></td><td>Hari ini berada di antara tanggal pelaksanaan pertama dan terakhir.</td></tr>
        <tr><td><span class="lc lc-biru">Terjadwal</span></td><td>Tanggal pelaksanaan belum tiba.</td></tr>
        <tr><td><span class="lc lc-abu">Belum dijadwalkan</span></td><td>Tanggal pelaksanaan belum diisi pada lembar Program Kerja.</td></tr>
      </tbody>
    </table>
    <p class="bantuan mt12">
      Prinsip monitoring &amp; evaluasi: program dinyatakan terlaksana bila ada buktinya.
      Tanggal pelaksanaan diambil dari lembar Program Kerja; tanggal bertanda * masih berupa perkiraan.
      Program yang ditolak komite tidak ikut dipantau.
    </p>
  </div>
</div>

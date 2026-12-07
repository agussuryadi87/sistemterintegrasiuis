<?php

$periode = periode_aktif();
if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran aktif.</div></div>';
    return;
}
$subjudul = label_periode($periode);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id      = (int) ($_POST['rkat_id'] ?? 0);
    $op      = $_POST['op'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');
    $dok     = dokumen_get($id);

    if (!$dok) {
        flash('Dokumen tidak ditemukan.', 'galat');
        redirect(base_url('index.php?h=verifikasi'));
    }

    if ($op === 'setujui') {
        $halangan = penghalang_pengesahan($id);
        if ($halangan) {
            flash('Belum dapat disahkan: ' . e($halangan[0])
                . ' Selesaikan lebih dahulu pada menu <b>Pemeriksaan Komite</b>.', 'galat');
            redirect(base_url('index.php?h=verifikasi&lihat=' . $id));
        }
        update('sirkat_rkat', [
            'status'             => 'disetujui',
            'catatan_verifikasi' => $catatan ?: null,
            'verifikator_id'     => user()['id'],
            'diverifikasi_pada'  => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
        catat_log('setujui', 'rkat', $id, $dok['unit_nama']);
        flash('Usulan <b>' . e($dok['unit_nama']) . '</b> telah disetujui.');

    } elseif ($op === 'kembalikan') {
        if ($catatan === '') {
            flash('Catatan perbaikan wajib diisi saat mengembalikan dokumen.', 'galat');
            redirect(base_url('index.php?h=verifikasi&lihat=' . $id));
        }
        update('sirkat_rkat', [
            'status'             => 'dikembalikan',
            'catatan_verifikasi' => $catatan,
            'verifikator_id'     => user()['id'],
            'diverifikasi_pada'  => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
        catat_log('kembalikan', 'rkat', $id, $dok['unit_nama']);
        flash('Usulan <b>' . e($dok['unit_nama']) . '</b> dikembalikan kepada unit untuk diperbaiki.');
    }
    redirect(base_url('index.php?h=verifikasi'));
}

$lihat = isset($_GET['lihat']) ? (int) $_GET['lihat'] : 0;

if ($lihat) {
    $dok = dokumen_get($lihat);
    if (!$dok) {
        flash('Dokumen tidak ditemukan.', 'galat');
        redirect(base_url('index.php?h=verifikasi'));
    }
    $program  = program_list($lihat);
    $rekap    = rekap_dokumen($lihat);
    $temuan   = periksa_dokumen($lihat);
    $infoSt   = STATUS_DOK[$dok['status']];
    $subjudul = $dok['unit_nama'];
?>

<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2><?= e($dok['unit_nama']) ?></h2>
      <p class="ket">
        <span class="lc lc-<?= e($infoSt['warna']) ?>"><?= e($infoSt['label']) ?></span>
        · disusun <?= e(tanggal_id($dok['tanggal_susun'])) ?>
        <?= $dok['diajukan_pada'] ? ' · diajukan ' . e(tanggal_id($dok['diajukan_pada'])) : '' ?>
      </p>
    </div>
    <div class="aksi">
      <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=verifikasi')) ?>">Kembali</a>
      <a class="btn btn-excel btn-kecil"
         href="<?= e(base_url('export/excel.php?rkat=' . $lihat)) ?>"><?= ikon('unduh', 15) ?> Ekspor Excel</a>
      <a class="btn btn-cetak btn-kecil" target="_blank"
         href="<?= e(base_url('export/pdf.php?rkat=' . $lihat)) ?>"><?= ikon('cetak', 15) ?> Cetak PDF</a>
      <a class="btn btn-garis btn-kecil"
         href="<?= e(base_url('index.php?h=rab&unit=' . $dok['unit_id'])) ?>">Lihat RAB</a>
    </div>
  </div>

  <div class="kartu-isi">
    <div class="grid-stat" style="margin-bottom:0">
      <div class="stat emas">
        <div class="label">Total usulan</div>
        <div class="nilai kecil"><?= rupiah($rekap['total']) ?></div>
        <div class="ket"><?= $rekap['jumlah_program'] ?> program · <?= $rekap['jumlah_item'] ?> item</div>
      </div>
      <div class="stat ungu">
        <div class="label">Porsi Non-Renop</div>
        <div class="nilai"><?= persen($rekap['porsi_non_renop']) ?></div>
        <div class="ket">ambang <?= persen($rekap['ambang']) ?>
          <?= $rekap['lewat_ambang'] ? '· <b style="color:var(--merah)">melampaui</b>' : '· dalam batas' ?></div>
      </div>
      <div class="stat">
        <div class="label">Program P1 (Kritis)</div>
        <div class="nilai"><?= (int) ($rekap['per_prioritas']['P1']['jumlah'] ?? 0) ?></div>
        <div class="ket"><?= rupiah($rekap['per_prioritas']['P1']['anggaran'] ?? 0) ?></div>
      </div>
      <?php
      $grupTemuan = kelompok_temuan($temuan);
      $halGalat   = count(array_filter($grupTemuan, fn($g) => $g['tingkat'] === 'galat'));
      ?>
      <div class="stat <?= $halGalat ? 'merah' : '' ?>">
        <div class="label">Temuan pemeriksaan</div>
        <div class="nilai"><?= count($grupTemuan) ?></div>
        <div class="ket"><?= $halGalat ?> wajib diperbaiki ·
          <?= angka(count($temuan)) ?> baris terdampak</div>
      </div>
    </div>
  </div>
</div>

<?php if ($temuan): ?>
<div class="kartu">
  <div class="kartu-kepala"><h2>Temuan Pemeriksaan Otomatis</h2></div>
  <div class="kartu-isi">
    <ul class="daftar-periksa">
      <?php foreach ($grupTemuan as $g): ?>
        <li class="<?= e($g['tingkat']) ?>">
          <span class="tanda"><?= ikon($g['tingkat'] === 'galat' ? 'silang' : 'seru', 16) ?></span>
          <span>
                        <?php if ($g['subjek']): ?><b><?= angka($g['jumlah']) ?>×</b> <?php endif; ?>
            <?= e($g['pesan']) ?>
            <?php if (count($g['subjek']) > 1): ?>
              <details class="rincian-temuan">
                <summary>Lihat <?= angka(count($g['subjek'])) ?> yang terkena</summary>
                <div><?= e(implode(' · ', $g['subjek'])) ?></div>
              </details>
            <?php elseif (count($g['subjek']) === 1): ?>
              <em class="lemah">(<?= e($g['subjek'][0]) ?>)</em>
            <?php endif; ?>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php endif; ?>

<div class="kartu">
  <div class="kartu-kepala"><h2>Program Kerja yang Diusulkan</h2></div>
  <div class="kartu-isi rapat">
    <div class="tabel-bungkus">
      <table class="tabel">
        <thead>
          <tr>
            <th style="width:34px">No</th>
            <th>Kode Renop</th>
            <th class="ctr">Prioritas</th>
            <th style="min-width:250px">Program Kerja</th>
            <th style="min-width:260px">Justifikasi</th>
            <th class="ctr">Target</th>
            <th class="ctr">Item</th>
            <th class="num">Anggaran</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($program as $p): ?>
          <tr>
            <td class="ctr"><?= (int) $p['urut'] ?></td>
            <td class="kecil"><b><?= e($p['kode_renop']) ?></b>
              <div class="kecil lemah"><code><?= e($p['kode_program']) ?></code></div></td>
            <td class="ctr"><span class="lc <?= kelas_prioritas($p['prioritas']) ?>"><?= e($p['prioritas']) ?></span></td>
            <td class="kecil"><?= e($p['program']) ?></td>
            <td class="kecil"><div class="pot-3"><?= e($p['justifikasi']) ?></div></td>
            <td class="ctr">
              <?php if ($p['target_tahunan'] === null): ?>
                —
              <?php else: ?>
                <span class="nilai-satuan"><?= angka_target($p['target_tahunan']) ?><span
                      class="satuan"><?= e($p['satuan']) ?></span></span>
              <?php endif; ?>
            </td>
            <td class="ctr"><?= (int) $p['jumlah_item'] ?></td>
            <td class="num tebal"><?= rupiah($p['total_anggaran']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr class="total">
            <td colspan="7" class="rata-kanan">TOTAL USULAN ANGGARAN UNIT</td>
            <td class="num"><?= rupiah($rekap['total']) ?></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<?php if (in_array($dok['status'], ['diajukan', 'diperiksa'], true)):
    $halangan = penghalang_pengesahan((int) $lihat); ?>
<div class="kartu">
  <div class="kartu-kepala"><h2>Keputusan Verifikasi</h2></div>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="rkat_id" value="<?= (int) $lihat ?>">
    <div class="kartu-isi">
      <?php if ($halangan): ?>
        <div class="notif notif-warn" style="margin-top:0">
          <?= ikon('seru', 17) ?>
          <div>
            <b>Pemeriksaan komite belum selesai</b>, sehingga dokumen ini belum dapat disetujui.
            <ul style="margin:6px 0 0;padding-left:18px">
              <?php foreach ($halangan as $alasan): ?><li><?= e($alasan) ?></li><?php endforeach; ?>
            </ul>
            <a class="btn btn-garis btn-kecil mt12"
               href="<?= e(base_url('index.php?h=komite&unit=' . (int) $lihat)) ?>">
              <?= ikon('periksa', 15) ?> Buka Pemeriksaan Komite
            </a>
          </div>
        </div>
      <?php endif; ?>
      <label class="fl" for="catatan">Catatan verifikasi</label>
      <textarea id="catatan" name="catatan" rows="4" class="isi-unit"
        placeholder="Wajib diisi bila dokumen dikembalikan; bersifat pilihan bila disetujui."></textarea>
    </div>
    <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
      <button class="btn btn-bahaya" type="submit" name="op" value="kembalikan"
              onclick="return confirm('Kembalikan dokumen ini kepada unit untuk diperbaiki?')">
        Kembalikan untuk Diperbaiki
      </button>
      <button class="btn btn-utama" type="submit" name="op" value="setujui"
              onclick="return confirm('Setujui usulan RKAT unit ini?')"
              <?= $halangan ? 'disabled title="Selesaikan pemeriksaan komite lebih dahulu"' : '' ?>>
        Setujui Usulan
      </button>
    </div>
  </form>
</div>
<?php else: ?>
  <div class="notif notif-info">
    <div>Dokumen berstatus <b><?= e($infoSt['label']) ?></b> sehingga tidak menunggu keputusan verifikasi.
      <?= $dok['catatan_verifikasi'] ? '<br>Catatan terakhir: ' . nl2br(e($dok['catatan_verifikasi'])) : '' ?></div>
  </div>
<?php endif; ?>

<?php
    return;
}

$saring = $_GET['status'] ?? 'diperiksa';
$sql = 'SELECT r.*, u.nama AS unit_nama, u.jenis,
               (SELECT COUNT(*) FROM sirkat_rkat_program pr WHERE pr.rkat_id = r.id) AS jml_program,
               (SELECT COALESCE(SUM(ri.jumlah), 0)
                  FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr2 ON pr2.id = ri.program_id
                 WHERE pr2.rkat_id = r.id) AS total
          FROM sirkat_rkat r JOIN sirkat_unit u ON u.id = r.unit_id
         WHERE r.periode_id = ?';
$par = [$periode['id']];
if ($saring !== 'semua') {
    $sql .= ' AND r.status = ?';
    $par[] = $saring;
}
$sql .= ' ORDER BY FIELD(r.status, "diperiksa","diajukan","dikembalikan","draft","disetujui"),'
      . ' u.nama, r.diajukan_pada DESC';
$daftar = rows($sql, $par);

$hitung = [];
foreach (rows('SELECT status, COUNT(*) n FROM sirkat_rkat WHERE periode_id = ? GROUP BY status', [$periode['id']]) as $r) {
    $hitung[$r['status']] = (int) $r['n'];
}
?>

<div class="kartu kartu-ringkas">
  <div class="kartu-kepala">
    <div>
      <h2>Antrian Verifikasi</h2>
    </div>
    <div class="aksi">
      <?php foreach (['diperiksa' => 'Diperiksa komite', 'diajukan' => 'Menunggu verifikasi',
                      'disetujui' => 'Disetujui', 'dikembalikan' => 'Dikembalikan',
                      'draft' => 'Draft', 'semua' => 'Semua'] as $k => $lbl): ?>
        <a class="btn <?= $saring === $k ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
           href="<?= e(base_url('index.php?h=verifikasi&status=' . $k)) ?>">
          <?= e($lbl) ?><?= isset($hitung[$k]) ? ' (' . $hitung[$k] . ')' : '' ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="kartu-isi rapat">
    <?php if (!$daftar): ?>
      <div class="kosong">
        <span class="lambang"><?= ikon('kosong', 22) ?></span>
        <b>Tidak ada dokumen</b>
        Tidak ada usulan yang cocok dengan saringan ini.
      </div>
    <?php else: ?>
      <div class="tabel-bungkus">
        <table class="tabel">
          <thead>
            <tr>
              <th style="min-width:270px">Unit perencana</th>
              <th>Kelompok</th>
              <th class="ctr">Status</th>
                            <th class="ctr">Program</th>
              <th class="num">Usulan anggaran</th>
              <th class="ctr">Diajukan</th>
              <th style="width:90px"></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($daftar as $d): $st = STATUS_DOK[$d['status']]; ?>
            <tr>
                            <td><b><?= e($d['unit_nama']) ?></b></td>
              <td class="lemah"><?= e($d['jenis']) ?></td>
              <td class="ctr"><span class="lc lc-<?= e($st['warna']) ?>"><?= e($st['label']) ?></span></td>
              <td class="ctr"><?= (int) $d['jml_program'] ?></td>
              <td class="num"><?= rupiah($d['total']) ?></td>
              <td class="ctr lemah"><?= e(tanggal_id($d['diajukan_pada'])) ?></td>
              <td class="ctr">
                <?php $perluAksi = in_array($d['status'], ['diajukan', 'diperiksa'], true); ?>
                <a class="btn <?= $perluAksi ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
                   href="<?= e(base_url('index.php?h=verifikasi&lihat=' . $d['id'])) ?>">
                  <?= $perluAksi ? 'Verifikasi' : 'Lihat' ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

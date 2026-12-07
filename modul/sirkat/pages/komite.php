<?php

$periode = periode_aktif();
if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran aktif.</div></div>';
    return;
}
$subjudul = label_periode($periode);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op      = $_POST['op'] ?? '';
    $kembali = $_POST['kembali'] ?? base_url('index.php?h=komite');

    if ($op === 'putus_program') {
        $id       = (int) ($_POST['program_id'] ?? 0);
        $status   = $_POST['status'] ?? '';
        $catatan  = trim($_POST['catatan'] ?? '');
        $analisis = trim($_POST['analisis_komite'] ?? '');
        $usul     = trim($_POST['rekomendasi'] ?? '');

        if (!simpan_telaah_komite($id, $analisis, $usul, $status === 'simpan' ? $catatan : null)) {
            flash('Program tidak ditemukan.', 'galat');
            redirect($kembali);
        }

        if ($status === 'simpan') {
            catat_log('telaah_komite', 'rkat_program', $id);
            flash('Telaah, rekomendasi, dan catatan tersimpan. Keputusan belum diketuk.');
            redirect($kembali);
        }

        if ($status === 'tolak' && $catatan === '') {
            flash('Alasan wajib diisi saat menolak sebuah program. '
                . 'Analisis dan rekomendasi sudah tersimpan.', 'galat');
            redirect($kembali);
        }
        if (!putuskan_program($id, $status, $catatan, (int) user()['id'])) {
            flash('Keputusan tidak dikenal.', 'galat');
            redirect($kembali);
        }
        catat_log('putus_program', 'rkat_program', $id, STATUS_KOMITE[$status]['label']);
        flash('Keputusan <b>' . e(STATUS_KOMITE[$status]['label']) . '</b> tersimpan.');
        redirect($kembali);
    }

    if ($op === 'putus_item') {
        $id      = (int) ($_POST['item_id'] ?? 0);
        $status  = $_POST['status'] ?? '';
        $catatan = trim($_POST['catatan'] ?? '');
        if (!putuskan_item($id, $status, $catatan)) {
            flash('Keputusan tidak dikenal.', 'galat');
            redirect($kembali);
        }
        catat_log('putus_item', 'rab_item', $id, STATUS_KOMITE[$status]['label']);
        flash('Keputusan atas item RAB tersimpan.');
        redirect($kembali);
    }

    if ($op === 'terima_borongan') {
        $rkatId = (int) ($_POST['rkat_id'] ?? 0);
        $n = q(
            'UPDATE sirkat_rkat_program
                SET status_komite = "terima", komite_id = ?, diputus_pada = NOW()
              WHERE rkat_id = ? AND status_komite = "menunggu" AND usul_komite = "TERIMA"',
            [user()['id'], $rkatId]
        )->rowCount();
        catat_log('terima_borongan', 'rkat', $rkatId, $n . ' program');
        flash($n . ' program dengan usulan TERIMA disetujui sekaligus.');
        redirect($kembali);
    }

    redirect(base_url('index.php?h=komite'));
}

$unitLihat = isset($_GET['unit']) ? (int) $_GET['unit'] : 0;

if (!$unitLihat) {
    $daftar = rows(
        'SELECT r.id, u.nama AS unit_nama, u.jenis, u.induk, r.status,
                COUNT(pr.id)                                                   AS total,
                SUM(pr.status_komite = "menunggu")                             AS menunggu,
                SUM(pr.status_komite = "terima")                               AS terima,
                SUM(pr.status_komite = "revisi")                               AS revisi,
                SUM(pr.status_komite = "tolak")                                AS tolak,
                COALESCE(SUM(rb.total), 0)                                     AS anggaran,
                COALESCE(SUM(rb.temuan), 0)                                    AS temuan
           FROM sirkat_rkat r
           JOIN sirkat_unit u          ON u.id = r.unit_id
           JOIN sirkat_rkat_program pr ON pr.rkat_id = r.id
           LEFT JOIN (
                SELECT program_id,
                       SUM(jumlah)      AS total,
                       SUM(temuan IS NOT NULL)         AS temuan
                  FROM sirkat_rab_item GROUP BY program_id
           ) rb ON rb.program_id = pr.id
          WHERE r.periode_id = ?
          GROUP BY r.id, u.nama, u.jenis, u.induk, r.status
          ORDER BY (u.induk IS NULL OR u.induk = ""), u.induk,
                   CASE u.jenis
                        WHEN "Pimpinan Universitas" THEN 1
                        WHEN "Fakultas"             THEN 2
                        WHEN "Program Studi / UPT"  THEN 3
                        WHEN "Biro / Lembaga"       THEN 4
                        WHEN "Bidang"               THEN 5
                        ELSE 6 END,
                   u.nama',
        [$periode['id']]
    );

    $jml = ['total' => 0, 'menunggu' => 0, 'terima' => 0, 'revisi' => 0, 'tolak' => 0,
            'anggaran' => 0.0, 'temuan' => 0, 'siap' => 0];

    $kel = [];
    foreach ($daftar as $d) {
        foreach (['total', 'menunggu', 'terima', 'revisi', 'tolak', 'temuan'] as $k) {
            $jml[$k] += (int) $d[$k];
        }
        $jml['anggaran'] += (float) $d['anggaran'];
        if ((int) $d['menunggu'] === 0 && (int) $d['tolak'] === 0) {
            $jml['siap']++;
        }

        $g = trim((string) $d['induk']) !== '' ? $d['induk'] : 'Belum dikelompokkan';
        if (!isset($kel[$g])) {
            $kel[$g] = ['unit' => 0, 'menunggu' => 0, 'anggaran' => 0.0];
        }
        $kel[$g]['unit']++;
        $kel[$g]['menunggu'] += (int) $d['menunggu'];
        $kel[$g]['anggaran'] += (float) $d['anggaran'];
    }
?>

<div class="grid-stat">
  <div class="stat <?= $jml['menunggu'] > 0 ? 'biru' : '' ?>">
    <div class="label">Menunggu keputusan</div>
    <div class="nilai"><?= angka($jml['menunggu']) ?></div>
    <div class="ket">dari <?= angka($jml['total']) ?> program seluruh unit</div>
  </div>
  <div class="stat">
    <div class="label">Unit siap disahkan</div>
    <div class="nilai"><?= $jml['siap'] ?> <span class="lemah" style="font-size:1rem">/ <?= count($daftar) ?></span></div>
    <div class="ket">tidak ada program menggantung atau ditolak</div>
  </div>
  <div class="stat merah">
    <div class="label">Item RAB bertemuan</div>
    <div class="nilai"><?= angka($jml['temuan']) ?></div>
    <div class="ket">harga, satuan, duplikat, atau TW kosong</div>
  </div>
  <div class="stat emas">
    <div class="label">Nilai yang diperiksa</div>
    <div class="nilai kecil"><?= rupiah($jml['anggaran']) ?></div>
    <div class="ket">seluruh usulan yang masuk pemeriksaan</div>
  </div>
</div>

<div class="judul-bagian"><span>Daftar kerja komite</span></div>

<div class="kartu kartu-ringkas">
  <div class="kartu-kepala">
    <div>
      <h2>Unit yang diperiksa <span class="lc lc-abu"><?= count($daftar) ?></span></h2>
    </div>
    <div class="aksi">
      <span class="kecil lemah">
        <?= angka($jml['menunggu']) ?> dari <?= angka($jml['total']) ?> program menunggu keputusan
      </span>
    </div>
  </div>
  <div class="kartu-isi rapat">
    <div class="tabel-bungkus">
            <table class="tabel">
        <thead>
          <tr>
            <th style="min-width:270px">Unit perencana</th>
            <th class="ctr">Program</th>
            <th class="ctr">Menunggu</th>
            <th class="ctr">Terima</th>
            <th class="ctr">Revisi</th>
            <th class="ctr">Tolak</th>
            <th class="ctr">Temuan RAB</th>
            <th class="num">Usulan anggaran</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php $indukTampil = null; ?>
        <?php foreach ($daftar as $d): ?>
          <?php
            $g = trim((string) $d['induk']) !== '' ? $d['induk'] : 'Belum dikelompokkan';
            if ($g !== $indukTampil):
                $indukTampil = $g;
                $r = $kel[$g];
          ?>
            <tr class="baris-kelompok">
              <td colspan="9">
                <span class="nm"><?= e($g) ?></span>
                <span class="rinci">
                  <?= (int) $r['unit'] ?> unit
                  <?php if ($r['menunggu'] > 0): ?>
                    · <b><?= angka($r['menunggu']) ?></b> menunggu
                  <?php else: ?>
                    · selesai diperiksa
                  <?php endif; ?>
                  · <?= rupiah($r['anggaran']) ?>
                </span>
              </td>
            </tr>
          <?php endif; ?>
                    <tr>
            <td>
              <?= e($d['unit_nama']) ?>
              <span class="kecil lemah" style="display:block"><?= e($d['jenis']) ?></span>
            </td>
            <td class="ctr"><?= (int) $d['total'] ?></td>
            <td class="ctr"><?= (int) $d['menunggu'] > 0
                  ? '<span class="perlu-periksa">' . (int) $d['menunggu'] . '</span>'
                  : '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= (int) $d['terima'] ?: '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= (int) $d['revisi'] ?: '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= (int) $d['tolak']
                  ? '<span style="color:var(--merah)">' . (int) $d['tolak'] . '</span>'
                  : '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= (int) $d['temuan'] ?: '<span class="lemah">—</span>' ?></td>
            <td class="num"><?= rupiah($d['anggaran']) ?></td>
            <td class="nowrap">
              <a class="btn <?= (int) $d['menunggu'] > 0 ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
                 href="<?= e(base_url('index.php?h=komite&unit=' . $d['id'])) ?>">Periksa</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftar): ?>
          <tr><td colspan="9" class="kosong" style="padding:30px">
            Belum ada dokumen berisi program untuk diperiksa.
          </td></tr>
        <?php endif; ?>
        </tbody>
        <?php if ($daftar): ?>
        <tfoot>
          <tr class="total">
            <td>Jumlah <?= count($daftar) ?> unit</td>
            <td class="ctr"><?= angka($jml['total']) ?></td>
            <td class="ctr"><?= $jml['menunggu'] > 0
                  ? '<span class="perlu-periksa">' . angka($jml['menunggu']) . '</span>'
                  : '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= $jml['terima'] ? angka($jml['terima']) : '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= $jml['revisi'] ? angka($jml['revisi']) : '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= $jml['tolak']
                  ? '<span style="color:var(--merah)">' . angka($jml['tolak']) . '</span>'
                  : '<span class="lemah">—</span>' ?></td>
            <td class="ctr"><?= $jml['temuan'] ? angka($jml['temuan']) : '<span class="lemah">—</span>' ?></td>
            <td class="num"><?= rupiah($jml['anggaran']) ?></td>
            <td></td>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>
</div>

<?php
    return;
}

$dok = dokumen_get($unitLihat);
if (!$dok || (int) $dok['periode_id'] !== (int) $periode['id']) {
    flash('Dokumen tidak ditemukan.', 'galat');
    redirect(base_url('index.php?h=komite'));
}
$subjudul = $dok['unit_nama'];

$saring = $_GET['f'] ?? 'menunggu';
if (!isset(STATUS_KOMITE[$saring]) && $saring !== 'semua' && $saring !== 'temuan') {
    $saring = 'menunggu';
}

$program = rows(
    'SELECT pr.*, ri.indikator, ri.prioritas, ri.pic,
            COALESCE(rb.jumlah_item, 0) AS jumlah_item,
            COALESCE(rb.total, 0)       AS total_anggaran,
            COALESCE(rb.temuan, 0)      AS jumlah_temuan,
            pg.nama                     AS komite_nama
       FROM sirkat_rkat_program pr
       LEFT JOIN sirkat_ref_indikator ri ON ri.kode = pr.kode_renop
       LEFT JOIN sirkat_pengguna pg      ON pg.id  = pr.komite_id
       LEFT JOIN (
            SELECT program_id, COUNT(*) AS jumlah_item,
                   SUM(jumlah) AS total,
                   SUM(temuan IS NOT NULL)    AS temuan
              FROM sirkat_rab_item GROUP BY program_id
       ) rb ON rb.program_id = pr.id
      WHERE pr.rkat_id = ?
      ORDER BY pr.urut',
    [$unitLihat]
);

$tglPerProgram = tanggal_program(array_column($program, 'id'));
foreach ($program as &$pp) {
    $pp['tanggal'] = $tglPerProgram[(int) $pp['id']] ?? [];
}
unset($pp);

$k       = rekap_komite($unitLihat);
$halangan = penghalang_pengesahan($unitLihat);
$kembali = base_url('index.php?h=komite&unit=' . $unitLihat . '&f=' . $saring);

$temuanRab = [];
foreach (rows(
    'SELECT ri.*, ri.jumlah, s.kode AS sbm_kode, s.harga AS sbm_harga
       FROM sirkat_rab_item ri
       JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
       LEFT JOIN sirkat_ref_sbm s  ON s.id  = ri.sbm_id
      WHERE pr.rkat_id = ? AND ri.temuan IS NOT NULL
      ORDER BY pr.urut, ri.urut',
    [$unitLihat]
) as $it) {
    $temuanRab[(int) $it['program_id']][] = $it;
}

$tampil = array_filter($program, static function ($p) use ($saring, $temuanRab) {
    if ($saring === 'semua')  { return true; }
    if ($saring === 'temuan') { return !empty($temuanRab[(int) $p['id']]); }
    return $p['status_komite'] === $saring;
});
?>

<div class="utilitas mb12">
  <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=komite')) ?>">
    <?= ikon('kembali', 15) ?> Semua unit
  </a>
  <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=rkat&unit=' . $dok['unit_id'])) ?>">
    <?= ikon('program', 15) ?> Lembar RKAT unit
  </a>
  <a class="btn btn-garis btn-kecil" target="_blank"
     href="<?= e(base_url('export/pdf.php?rkat=' . $unitLihat)) ?>"><?= ikon('cetak', 15) ?> Cetak lembar RKAT</a>
    <a class="btn btn-cetak btn-kecil" target="_blank"
     href="<?= e(base_url('export/komite-pdf.php?rkat=' . $unitLihat)) ?>">
    <?= ikon('cetak', 15) ?> Cetak keputusan komite
  </a>
</div>

<?php if ($halangan): ?>
  <div class="notif notif-warn">
    <?= ikon('seru', 17) ?>
    <div>
      <b>Dokumen ini belum boleh disahkan.</b>
      <ul style="margin:6px 0 0;padding-left:18px">
        <?php foreach ($halangan as $alasan): ?><li><?= e($alasan) ?></li><?php endforeach; ?>
      </ul>
    </div>
  </div>
<?php else: ?>
  <div class="notif notif-ok">
    <?= ikon('centang', 17) ?>
    <div>
      <b>Seluruh program sudah diputus komite.</b>
      Dokumen <?= e($dok['unit_nama']) ?> siap dibawa ke tahap pengesahan pada menu
      <a href="<?= e(base_url('index.php?h=verifikasi&lihat=' . $unitLihat)) ?>">Verifikasi Usulan Unit</a>.
    </div>
  </div>
<?php endif; ?>

<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2><?= e($dok['unit_nama']) ?></h2>
            <p class="ket"><?= $k['total'] ?> program diusulkan unit ini</p>
    </div>
    <div class="aksi">
      <?php
      $bisaBorong = (int) val(
          'SELECT COUNT(*) FROM sirkat_rkat_program
            WHERE rkat_id = ? AND status_komite = "menunggu" AND usul_komite = "TERIMA"',
          [$unitLihat], 0
      );
      if ($bisaBorong > 0): ?>
        <form method="post" style="display:inline"
              onsubmit="return confirm('Setujui <?= $bisaBorong ?> program yang usulan analisnya TERIMA?')">
          <?= csrf_field() ?>
          <input type="hidden" name="op" value="terima_borongan">
          <input type="hidden" name="rkat_id" value="<?= $unitLihat ?>">
          <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
          <button class="btn btn-garis btn-kecil" type="submit">
            <?= ikon('centang', 15) ?> Terima <?= $bisaBorong ?> usulan TERIMA
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <div class="kartu-isi">
    <div class="utilitas">
      <?php
      $pilihan = [
          'menunggu' => 'Menunggu (' . $k['menunggu'] . ')',
          'temuan'   => 'Ada temuan RAB (' . count($temuanRab) . ')',
          'tolak'    => 'Ditolak (' . $k['tolak'] . ')',
          'revisi'   => 'Revisi (' . $k['revisi'] . ')',
          'terima'   => 'Diterima (' . $k['terima'] . ')',
          'semua'    => 'Semua (' . $k['total'] . ')',
      ];
      foreach ($pilihan as $kunci => $label): ?>
        <a class="btn <?= $saring === $kunci ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
           href="<?= e(base_url('index.php?h=komite&unit=' . $unitLihat . '&f=' . $kunci)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php if (!$tampil): ?>
  <div class="kartu"><div class="kartu-isi">
    <div class="kosong" style="padding:34px 10px">
      <span class="lambang" style="color:#0f9d58;border-color:#bde3ce;background:var(--sukses-50)">
        <?= ikon('centang', 20) ?>
      </span>
      <b>Tidak ada program pada saringan ini.</b>
      Pilih saringan lain untuk melihat program yang sudah diputus.
    </div>
  </div></div>
<?php endif; ?>

<?php foreach ($tampil as $p):
    $st   = STATUS_KOMITE[$p['status_komite']] ?? STATUS_KOMITE['menunggu'];
    $item = $temuanRab[(int) $p['id']] ?? [];
    $tanpaIndikator = $p['indikator'] === null;
?>
<div class="kartu periksa-program" id="p<?= (int) $p['id'] ?>">
  <div class="kartu-kepala">
    <div>
      <h2>
        <span class="lemah">#<?= (int) $p['urut'] ?></span>
        <?= e($p['kode_program'] ?: $p['kode_renop']) ?>
        <span class="lc lc-<?= e($st['warna']) ?>"><?= e($st['label']) ?></span>
        <?php if ($p['usul_komite'] && $p['status_komite'] === 'menunggu'): ?>
                    <span class="lc lc-abu" title="Saran pemeriksa pada berkas rekapitulasi, belum mengikat">
            saran pemeriksa: <?= e($p['usul_komite']) ?>
          </span>
        <?php endif; ?>
      </h2>
      <p class="ket">
        <?= $tanpaIndikator
              ? '<b style="color:var(--merah)">Kode Renop tidak dikenal basis data</b>'
              : e(mb_strimwidth((string) $p['indikator'], 0, 130, '…')) ?>
        · <?= (int) $p['jumlah_item'] ?> item RAB · <b><?= rupiah($p['total_anggaran']) ?></b>
        <?php if ($p['tanggal']): ?>
          · <?= count($p['tanggal']) ?> tanggal kegiatan
             (<?= e(tanggal_id($p['tanggal'][0]['tanggal'])) ?><?php
                if (count($p['tanggal']) > 1) {
                    echo ' – ' . e(tanggal_id($p['tanggal'][count($p['tanggal']) - 1]['tanggal']));
                } ?>)
        <?php endif; ?>
        <?php if (pic_tampil($p) !== ''): ?>
          · PIC <?= e(pic_tampil($p)) ?>
        <?php endif; ?>
        <?php if ($p['jumlah_temuan'] > 0): ?>
          · <span style="color:var(--merah);font-weight:650"><?= (int) $p['jumlah_temuan'] ?> temuan RAB</span>
        <?php endif; ?>
      </p>
    </div>
  </div>

  <div class="kartu-isi">
    <p class="program-nama"><?= e($p['program']) ?></p>

    <?php
    $keterangan = array_filter([
        'Deskripsi kegiatan' => $p['justifikasi'],
        'Tahapan kegiatan'   => $p['mekanisme'],
        'Analisis risiko'    => $p['analisis_risiko'],
    ], static fn($v) => trim((string) $v) !== '' && trim((string) $v) !== 'tidak dijelaskan');
    ?>
    <?php if ($keterangan): ?>
      <details class="lipat">
        <summary>Keterangan dari unit (<?= count($keterangan) ?>)</summary>
        <div class="isi-lipat">
          <?php foreach ($keterangan as $labelBagian => $isiBagian): ?>
            <p class="kecil" style="margin:0 0 9px">
              <b style="display:block;color:var(--teks-3)"><?= e($labelBagian) ?></b>
              <?= nl2br(e($isiBagian)) ?>
            </p>
          <?php endforeach; ?>
        </div>
      </details>
    <?php endif; ?>

    <?php if ($item): ?>
      <h3 class="judul-grafik" style="margin-top:16px">Item RAB yang bertemuan</h3>
      <div class="tabel-bungkus">
        <table class="tabel padat">
          <thead>
            <tr>
              <th style="min-width:230px">Uraian</th>
              <th class="cacah">Volume</th>
              <th class="num">Harga satuan</th>
              <th class="num">Jumlah</th>
              <th class="ctr">TW</th>
              <th style="min-width:150px">Temuan</th>
              <th class="ctr">Keputusan</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($item as $it):
              $sti = STATUS_KOMITE[$it['status_komite']] ?? STATUS_KOMITE['menunggu']; ?>
            <tr>
              <td><?= e($it['uraian'] ?: '(uraian kosong)') ?>
                  <span class="kecil lemah" style="display:block"><?= e($it['kelompok']) ?></span></td>
              <td class="cacah"><?= angka($it['volume'], 0) ?> <span class="lemah"><?= e($it['satuan']) ?></span></td>
              <td class="num"><?= rupiah($it['harga_satuan']) ?>
                <?php
                if ((float) $it['sbm_harga'] > 0 && (float) $it['harga_satuan'] > (float) $it['sbm_harga']): ?>
                  <span class="kecil" style="display:block;color:var(--merah)">
                    SBM <?= rupiah($it['sbm_harga']) ?>
                  </span>
                <?php endif; ?>
              </td>
              <td class="num"><?= rupiah($it['jumlah']) ?></td>
              <td class="ctr"><?= $it['tw_penarikan']
                    ? e($it['tw_penarikan'])
                    : '<span style="color:var(--merah)">—</span>' ?></td>
              <td class="kecil"><?= e($it['temuan']) ?></td>
              <td class="ctr nowrap">
                <form method="post" class="putus-mini">
                  <?= csrf_field() ?>
                  <input type="hidden" name="op" value="putus_item">
                  <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                  <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
                  <select name="status" onchange="this.form.submit()">
                    <?php foreach (STATUS_KOMITE as $ks => $ki): ?>
                      <option value="<?= e($ks) ?>"<?= $it['status_komite'] === $ks ? ' selected' : '' ?>>
                        <?= e($ki['label']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </form>
                <span class="lc lc-<?= e($sti['warna']) ?>"><?= e($sti['label']) ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="kartu-kaki">
        <form method="post" class="baris-putus">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="putus_program">
      <input type="hidden" name="program_id" value="<?= (int) $p['id'] ?>">
      <input type="hidden" name="kembali" value="<?= e($kembali) ?>">

      <div class="putus-telaah">
        <div>
          <label class="fl" for="an<?= (int) $p['id'] ?>">1 · Telaah komite</label>
          <textarea id="an<?= (int) $p['id'] ?>" name="analisis_komite" rows="3"
                    placeholder="Keselarasan dengan indikator, ketepatan keluaran, kewajaran RAB"><?= e($p['analisis_komite'] ?? '') ?></textarea>
        </div>
        <div>
          <label class="fl" for="rk<?= (int) $p['id'] ?>">2 · Rekomendasi</label>
          <textarea id="rk<?= (int) $p['id'] ?>" name="rekomendasi" rows="3"
                    placeholder="Apa yang harus diperbaiki unit, atau alasan usulan ini layak diterima"><?= e($p['rekomendasi'] ?? '') ?></textarea>
        </div>
      </div>

      <div class="putus-keputusan">
        <label class="fl" for="ct<?= (int) $p['id'] ?>">3 · Keputusan</label>
        <div class="baris-keputusan">
          <input type="text" id="ct<?= (int) $p['id'] ?>" name="catatan" maxlength="2000"
                 placeholder="Catatan singkat untuk unit, wajib bila menolak"
                 value="<?= e($p['catatan_komite'] ?? '') ?>">
          <button class="btn btn-garis btn-kecil" type="submit" name="status" value="simpan"
                  title="Simpan tulisan di atas tanpa mengetuk keputusan">
            <?= ikon('simpan', 15) ?> Simpan saja
          </button>
                    <button class="btn btn-terima btn-kecil" type="submit" name="status" value="terima">
            <?= ikon('centang', 15) ?> Terima
          </button>
          <button class="btn btn-revisi btn-kecil" type="submit" name="status" value="revisi">
            <?= ikon('seru', 15) ?> Revisi
          </button>
          <button class="btn btn-bahaya btn-kecil" type="submit" name="status" value="tolak">
            <?= ikon('silang', 15) ?> Tolak
          </button>
        </div>
      </div>
    </form>
    <?php if ($p['diputus_pada']): ?>
      <p class="bantuan mb0">
        Diputus <?= e(tanggal_id($p['diputus_pada'])) ?><?= $p['komite_nama'] ? ' oleh ' . e($p['komite_nama']) : '' ?>.
      </p>
    <?php endif; ?>
  </div>
</div>
<?php endforeach; ?>

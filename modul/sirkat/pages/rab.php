<?php

$periode = periode_aktif();
$unitAkt = unit_aktif();

if (!$periode || !$unitAkt) {
    echo '<div class="notif notif-warn"><div>Pilih unit perencana terlebih dahulu.</div></div>';
    return;
}

$dok       = dokumen_unit((int) $periode['id'], (int) $unitAkt);
$dokId     = (int) $dok['id'];
$unit      = unit_get((int) $unitAkt);
$subjudul  = $unit['nama'] . ' · ' . label_periode($periode);
$bolehEdit = boleh_sunting($dok);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$bolehEdit) {
        flash(alasan_tolak_sunting($dok), 'galat');
        redirect(base_url('index.php?h=rab'));
    }

    $op = $_POST['op'] ?? '';

    $kembaliRab = base_url('index.php?h=rab'
        . (!empty($_GET['program']) ? '&program=' . (int) $_GET['program'] : ''));

    $programSah = static fn(int $pid): bool =>
        $pid > 0 && (int) val('SELECT rkat_id FROM sirkat_rkat_program WHERE id = ?', [$pid], 0) === $dokId;

    $programItem = static fn(int $itemId): int => (int) val(
        'SELECT ri.program_id FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
          WHERE ri.id = ? AND pr.rkat_id = ?', [$itemId, $dokId], 0);

    if ($op === 'geser_item') {
        $id  = (int) ($_POST['id'] ?? 0);
        $pid = $programItem($id);
        if ($pid) {
            rab_geser($pid, $_POST['arah'] === 'naik' ? 'naik' : 'turun', $id);
        }
        redirect($kembaliRab);
    }

    if ($op === 'geser_kegiatan') {
        $pid = (int) ($_POST['program_id'] ?? 0);
        if ($programSah($pid)) {
            rab_geser($pid, $_POST['arah'] === 'naik' ? 'naik' : 'turun', null, (string) ($_POST['kegiatan'] ?? ''));
        }
        redirect($kembaliRab);
    }

    if ($op === 'ganti_kegiatan') {
        $pid  = (int) ($_POST['program_id'] ?? 0);
        $lama = mb_strtolower(rab_nama_kegiatan($_POST['lama'] ?? ''));
        $baru = rab_nama_kegiatan($_POST['baru'] ?? '');
        if ($programSah($pid)) {
            $n = 0;
            foreach (rows('SELECT id, catatan FROM sirkat_rab_item WHERE program_id = ?', [$pid]) as $r) {
                if (mb_strtolower(rab_pisah_catatan($r['catatan'])['kegiatan']) === $lama) {
                    rab_setel_kegiatan((int) $r['id'], $baru);
                    $n++;
                }
            }
            rab_rapikan_urut($pid);
            catat_log('ganti_kegiatan', 'rkat_program', $pid, mb_substr(($_POST['lama'] ?? '') . ' → ' . $baru, 0, 200));
            flash($baru === ''
                ? "Pengelompokan dilepas dari <b>$n</b> item."
                : 'Kegiatan diganti menjadi <b>' . e($baru) . "</b> pada <b>$n</b> item.");
        }
        redirect($kembaliRab);
    }

    if ($op === 'duplikat_item') {
        $id   = (int) ($_POST['id'] ?? 0);
        $pid  = $programItem($id);
        $asal = $pid ? row('SELECT * FROM sirkat_rab_item WHERE id = ?', [$id]) : null;
        if ($asal) {
            $jml = (int) val(
                'SELECT COUNT(*) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
                  WHERE pr.rkat_id = ?', [$dokId], 0);
            if ($jml >= MAX_RAB_PER_UNIT) {
                flash('Jumlah item biaya telah mencapai batas ' . MAX_RAB_PER_UNIT . ' baris.', 'galat');
                redirect($kembaliRab);
            }
            $baru = insert('sirkat_rab_item', [
                'program_id'   => $pid,
                'urut'         => (int) $asal['urut'],
                'sbm_id'       => $asal['sbm_id'],
                'kelompok'     => $asal['kelompok'],
                'uraian'       => $asal['uraian'],
                'volume'       => $asal['volume'],
                'satuan'       => $asal['satuan'],
                'harga_satuan' => $asal['harga_satuan'],
                'frekuensi'    => $asal['frekuensi'],
                'tw_penarikan' => $asal['tw_penarikan'],
                'catatan'      => $asal['catatan'],
                'acuan_sbm'    => $asal['acuan_sbm'],
            ]);
            $susun = rab_susunan($pid);
            foreach ($susun as &$g) {
                $g['item'] = array_values(array_filter($g['item'], fn($x) => $x !== $baru));
                $i = array_search($id, $g['item'], true);
                if ($i !== false) {
                    array_splice($g['item'], $i + 1, 0, [$baru]);
                }
            }
            unset($g);
            rab_tulis_susunan($pid, $susun);
            catat_log('duplikat_rab', 'rab_item', $baru, 'salinan item #' . $id);
            flash('Item biaya digandakan. Salinannya ada tepat di bawah item asal; '
                . 'ubah seperlunya lewat tombol ' . ikon('sunting', 13) . '.');
        }
        redirect($kembaliRab);
    }

    if ($op === 'hapus_kegiatan') {
        $pid   = (int) ($_POST['program_id'] ?? 0);
        $nama  = rab_nama_kegiatan($_POST['kegiatan'] ?? '');
        $mode  = ($_POST['mode'] ?? '') === 'semua' ? 'semua' : 'lepas';
        if ($programSah($pid) && $nama !== '') {
            $ids = [];
            foreach (rows('SELECT id, catatan FROM sirkat_rab_item WHERE program_id = ?', [$pid]) as $r) {
                if (mb_strtolower(rab_pisah_catatan($r['catatan'])['kegiatan']) === mb_strtolower($nama)) {
                    $ids[] = (int) $r['id'];
                }
            }
            if ($ids && $mode === 'semua') {
                q('DELETE FROM sirkat_rab_item WHERE id IN (' . implode(',', $ids) . ')');
                catat_log('hapus_kegiatan', 'rkat_program', $pid,
                          mb_substr($nama . ' (beserta ' . count($ids) . ' item)', 0, 200));
                flash('Kegiatan <b>' . e($nama) . '</b> beserta <b>' . count($ids) . '</b> item biayanya dihapus.');
            } elseif ($ids) {
                foreach ($ids as $id) {
                    rab_setel_kegiatan($id, '');
                }
                catat_log('lepas_kegiatan', 'rkat_program', $pid, mb_substr($nama, 0, 200));
                flash('Kegiatan <b>' . e($nama) . '</b> dihapus. <b>' . count($ids)
                    . '</b> item biayanya tetap ada sebagai item yang belum dimasukkan ke kegiatan.');
            }
            rab_rapikan_urut($pid);
        }
        redirect($kembaliRab);
    }

    if ($op === 'kelompokkan') {
        $kegiatan = rab_nama_kegiatan($_POST['kegiatan'] ?? '');
        $program  = [];
        $n        = 0;
        foreach ((array) ($_POST['pilih'] ?? []) as $id) {
            $id  = (int) $id;
            $pid = $programItem($id);
            if ($pid) {
                $program[$pid][] = $id;
                $n++;
            }
        }
        foreach ($program as $pid => $ids) {
            $sudahAda = false;
            foreach (rows('SELECT id, catatan FROM sirkat_rab_item WHERE program_id = ?', [$pid]) as $r) {
                if (!in_array((int) $r['id'], $ids, true)
                    && mb_strtolower(rab_pisah_catatan($r['catatan'])['kegiatan']) === mb_strtolower($kegiatan)) {
                    $sudahAda = true;
                    break;
                }
            }
            if ($sudahAda) {
                $maks = (int) val('SELECT COALESCE(MAX(urut), 0) FROM sirkat_rab_item WHERE program_id = ?', [$pid], 0);
                foreach (rows('SELECT id FROM sirkat_rab_item WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')
                                ORDER BY urut, id') as $r) {
                    q('UPDATE sirkat_rab_item SET urut = ? WHERE id = ?', [++$maks, (int) $r['id']]);
                }
            }
            foreach ($ids as $id) {
                rab_setel_kegiatan($id, $kegiatan);
            }
            rab_rapikan_urut($pid);
        }
        if (!$program) {
            flash('Centang dahulu item yang akan dikelompokkan.', 'galat');
        } else {
            catat_log('kelompokkan_rab', 'rkat', $dokId, mb_substr($kegiatan, 0, 200));
            flash($kegiatan === ''
                ? "Pengelompokan dilepas dari <b>$n</b> item."
                : "<b>$n</b> item dimasukkan ke kegiatan <b>" . e($kegiatan) . '</b>.');
        }
        redirect($kembaliRab);
    }

    if ($op === 'simpan') {
        $id        = (int) ($_POST['id'] ?? 0);
        $programId = (int) ($_POST['program_id'] ?? 0);

        $milik = (int) val('SELECT rkat_id FROM sirkat_rkat_program WHERE id = ?', [$programId], 0);
        if ($milik !== $dokId) {
            flash('Program kerja tidak ditemukan pada dokumen ini.', 'galat');
            redirect(base_url('index.php?h=rab'));
        }

        $sbmId = (int) ($_POST['sbm_id'] ?? 0) ?: null;
        $sbm   = $sbmId ? row('SELECT * FROM sirkat_ref_sbm WHERE id = ?', [$sbmId]) : null;

        $atCost = $sbm ? is_at_cost($sbm) : true;

        $angka = static function ($v): float {
            $v = preg_replace('/[\s\x{00A0}]|rp/iu', '', (string) $v);
            if ($v === '' || $v === null) { return 0.0; }
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $v) || str_contains($v, ',')) {
                $v = str_replace(['.', ','], ['', '.'], $v);
            }
            return is_numeric($v) ? (float) $v : 0.0;
        };

        $satuan = $atCost ? trim($_POST['satuan'] ?? '')       : (string) $sbm['satuan'];
        $harga  = $atCost ? max(0.0, $angka($_POST['harga_satuan'] ?? 0)) : (float) $sbm['harga'];
        $catatan= rab_satukan_catatan((string) ($_POST['kegiatan'] ?? ''), (string) ($_POST['catatan'] ?? ''));

        $frekuensi = $angka($_POST['frekuensi'] ?? '1');
        if ($frekuensi <= 0) { $frekuensi = 1.0; }

        $volume = $angka($_POST['volume'] ?? '');
        if ($volume <= 0) { $volume = 1.0; }

        $data = [
            'program_id'   => $programId,
            'sbm_id'       => $sbmId,
            'uraian'       => trim($_POST['uraian'] ?? ''),
            'volume'       => $volume,
            'satuan'       => $satuan,
            'harga_satuan' => $harga,
            'frekuensi'    => $frekuensi,
            'tw_penarikan' => $_POST['tw_penarikan'] ?? '',
            'catatan'      => $catatan,
        ];

        if ($sbm) {
            $data['kelompok'] = $sbm['kelompok'];
        } else {
            $kelompokManual = trim((string) ($_POST['kelompok_manual'] ?? ''));
            if ($kelompokManual !== ''
                && val('SELECT COUNT(*) FROM sirkat_ref_sbm WHERE kelompok = ?', [$kelompokManual], 0) > 0) {
                $data['kelompok'] = $kelompokManual;
            }
        }

        if ($id > 0) {
            $sah = (int) val(
                'SELECT COUNT(*) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
                  WHERE ri.id = ? AND pr.rkat_id = ?',
                [$id, $dokId], 0
            );
            if ($sah) {
                $lama        = row('SELECT program_id, catatan FROM sirkat_rab_item WHERE id = ?', [$id]);
                $programLama = (int) ($lama['program_id'] ?? 0);
                $pindah      = $programLama !== $programId
                    || mb_strtolower(rab_pisah_catatan($lama['catatan'] ?? '')['kegiatan'])
                       !== mb_strtolower(rab_pisah_catatan($catatan)['kegiatan']);
                if ($pindah) {
                    $data['urut'] = (int) val(
                        'SELECT COALESCE(MAX(urut), 0) + 1 FROM sirkat_rab_item WHERE program_id = ?', [$programId], 1);
                }
                update('sirkat_rab_item', $data, 'id = ?', [$id]);
                rab_rapikan_urut($programId);
                if ($programLama && $programLama !== $programId) {
                    rab_rapikan_urut($programLama);
                }
                catat_log('ubah_rab', 'rab_item', $id, $sbm['kode'] ?? 'tanpa rujukan SBM');
                flash('Item biaya berhasil diperbarui.');
            }
        } else {
            $jml = (int) val(
                'SELECT COUNT(*) FROM sirkat_rab_item ri JOIN sirkat_rkat_program pr ON pr.id = ri.program_id
                  WHERE pr.rkat_id = ?',
                [$dokId], 0
            );
            if ($jml >= MAX_RAB_PER_UNIT) {
                flash('Jumlah item biaya telah mencapai batas ' . MAX_RAB_PER_UNIT . ' baris.', 'galat');
                redirect(base_url('index.php?h=rab'));
            }
            $data['urut'] = (int) val(
                'SELECT COALESCE(MAX(urut), 0) + 1 FROM sirkat_rab_item WHERE program_id = ?', [$programId], 1
            );
            $id = insert('sirkat_rab_item', $data);
            rab_rapikan_urut($programId);
            catat_log('tambah_rab', 'rab_item', $id, $sbm['kode'] ?? 'tanpa rujukan SBM');
            flash('Item biaya berhasil ditambahkan.');
        }
        redirect(base_url('index.php?h=rab' . (isset($_POST['kembali_program']) ? '&program=' . $programId : '')));
    }

    if ($op === 'hapus') {
        $id  = (int) ($_POST['id'] ?? 0);
        $pid = $programItem($id);
        if ($pid) {
            q('DELETE FROM sirkat_rab_item WHERE id = ?', [$id]);
            rab_rapikan_urut($pid);
            catat_log('hapus_rab', 'rab_item', $id);
            flash('Item biaya telah dihapus.');
        }
        redirect($kembaliRab);
    }
}

$programSemua = program_list($dokId);
$filterProg   = isset($_GET['program']) ? (int) $_GET['program'] : 0;
$item         = rab_list($dokId, $filterProg ?: null);
$rekap        = rekap_dokumen($dokId);

if (!$programSemua) {
    echo '<div class="notif notif-warn"><div>Belum ada program kerja. '
       . 'Tambahkan program terlebih dahulu pada halaman '
       . '<a href="' . e(base_url('index.php?h=rkat')) . '">Program Kerja</a>, '
       . 'karena setiap item biaya harus melekat pada satu program.</div></div>';
    return;
}

$perProgram = rab_per_program($item);

$kegiatanProgram = [];
foreach ($filterProg ? rab_list($dokId) : $item as $it) {
    if ($it['kegiatan'] !== '') {
        $kegiatanProgram[(int) $it['program_id']][mb_strtolower($it['kegiatan'])] = $it['kegiatan'];
    }
}
$kegiatanProgram = array_map('array_values', $kegiatanProgram);
$kegiatanSemua   = array_values(array_unique(array_merge([], ...array_values($kegiatanProgram))));
sort($kegiatanSemua, SORT_NATURAL | SORT_FLAG_CASE);

$jmlKolom = $bolehEdit ? 10 : 9;
?>

<?= notif_status_sunting($dok, $bolehEdit) ?>

<div class="grid-stat">
  <div class="stat induk">
    <div class="label">Total rincian anggaran</div>
    <div class="nilai kecil"><?= rupiah($rekap['total']) ?></div>
    <div class="ket"><?= $rekap['jumlah_item'] ?> item pada <?= $rekap['jumlah_program'] ?> program</div>
  </div>
  <?php
  $warnaTw = ['TW1' => 'biru', 'TW2' => 'toska', 'TW3' => 'hijau', 'TW4' => 'ungu'];
  ?>
  <?php foreach (['TW1','TW2','TW3','TW4'] as $tw): ?>
    <div class="stat <?= $warnaTw[$tw] ?>">
      <div class="label"><?= e(TRIWULAN[$tw]) ?></div>
      <div class="nilai kecil"><?= rupiah_ringkas($rekap['per_tw'][$tw] ?? 0) ?></div>
      <div class="ket"><?= $rekap['total'] > 0
            ? persen(($rekap['per_tw'][$tw] ?? 0) / $rekap['total']) : '0%' ?> dari total</div>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($rekap['item_tanpa_tw'] > 0): ?>
  <div class="notif notif-warn">
    <div><b><?= $rekap['item_tanpa_tw'] ?> item</b> belum ditetapkan triwulan penarikan dananya,
         sehingga rekap kas per triwulan belum utuh.</div>
  </div>
<?php endif; ?>

<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2>Rincian Item Biaya</h2>
    </div>
    <div class="aksi">
      <form method="get" style="display:flex;gap:6px;align-items:center">
        <input type="hidden" name="h" value="rab">
        <?php if (can('lihat_semua_unit')): ?>
          <input type="hidden" name="unit" value="<?= (int) $unitAkt ?>">
        <?php endif; ?>
                <select name="program" onchange="this.form.submit()" class="pilih-program">
          <option value="0">Seluruh program</option>
          <?php foreach ($programSemua as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $filterProg === (int) $p['id'] ? 'selected' : '' ?>
                    title="<?= e($p['kode_program'] . ' · ' . nama_program($p['program'])) ?>">
              <?= e($p['kode_program']) ?> · <?= e(mb_strimwidth(nama_program($p['program']), 0, 120, '…')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php if ($bolehEdit): ?>
        <button class="btn btn-utama btn-kecil" onclick="bukaFormRab()"><?= ikon('tambah', 15) ?> Tambah Item Biaya</button>
      <?php endif; ?>
            <?php if ($bolehEdit): ?>
                <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=rkat&aksi=impor')) ?>"
           title="Isi Program Kerja dan Rincian Anggaran sekaligus dari berkas Excel"><?= ikon('masuk', 15) ?> Impor Excel</a>
      <?php endif; ?>
      <a class="btn btn-excel btn-kecil"
         href="<?= e(base_url('export/excel.php?rkat=' . $dokId)) ?>"><?= ikon('unduh', 15) ?> Ekspor Excel</a>
      <a class="btn btn-cetak btn-kecil" target="_blank"
         href="<?= e(base_url('export/pdf.php?rkat=' . $dokId . '&lembar=rab')) ?>"><?= ikon('cetak', 15) ?> Cetak PDF</a>
    </div>
  </div>

  <?php if ($bolehEdit && $item): ?>
        <form method="post" id="formKelompok" class="bar-kelompok pindah-urut">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="kelompokkan">
      <span class="kecil"><b id="jumlahPilih">0</b> item dipilih</span>
      <input type="text" name="kegiatan" list="daftarKegiatanSemua" maxlength="190"
             placeholder="Nama kegiatan, mis. Pelatihan Manajemen Aset" aria-label="Nama kegiatan">
      <datalist id="daftarKegiatanSemua">
        <?php foreach ($kegiatanSemua as $k): ?><option value="<?= e($k) ?>"></option><?php endforeach; ?>
      </datalist>
      <button type="submit" class="btn btn-utama btn-kecil">Masukkan ke kegiatan</button>
      <span class="kecil lemah">Centang item pada tabel. Kosongkan nama untuk melepas item dari kegiatannya.</span>
    </form>
  <?php endif; ?>

  <div class="kartu-isi rapat">
    <?php if (!$item): ?>
      <div class="kosong">
        <span class="lambang"><?= ikon('dompet', 22) ?></span>
        <b>Belum ada item biaya</b>
        Rincikan komponen biaya tiap program kerja di sini.
        <?php if ($bolehEdit): ?>
          <div class="mt12">
            <button class="btn btn-utama btn-kecil" onclick="bukaFormRab()">Tambah item pertama</button>
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="tabel-bungkus">
        <table class="tabel tabel-rab">
          <thead>
            <tr>
                            <th class="nowrap" style="width:<?= $bolehEdit ? 58 : 34 ?>px">
                <?php if ($bolehEdit): ?>
                  <input type="checkbox" class="centang-semua" title="Pilih semua item"
                         aria-label="Pilih semua item" style="width:auto;margin:0 4px 0 0;vertical-align:middle">
                <?php endif; ?>No</th>
                            <th class="ctr">Kelompok Biaya</th>
              <th style="min-width:230px">Uraian Item Biaya</th>
              <th class="cacah">Volume</th>
              <th>Satuan</th>
              <th class="num">Harga Satuan</th>
              <th class="cacah">Frekuensi</th>
              <th class="num">Jumlah</th>
              <th class="ctr">TW Tarik</th>
                            <?php if ($bolehEdit): ?><th style="width:150px">Urutan &amp; aksi</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($perProgram as $pid => $susun):
                $p = null;
                foreach ($programSemua as $pp) { if ((int) $pp['id'] === (int) $pid) { $p = $pp; break; } }
                $daftarGrup    = $susun['grup'];
                $pakaiKegiatan = $susun['pakai_kegiatan'];
                $semuaItem     = array_merge(...array_column($daftarGrup, 'item'));
                $subtotal      = array_sum(array_map(fn($x) => (float) $x['jumlah'], $semuaItem));
          ?>
            <tr class="baris-program" id="prog-<?= (int) $pid ?>">
              <td colspan="<?= $jmlKolom ?>">
                <?php if ($bolehEdit): ?>
                  <input type="checkbox" class="centang-program" data-program="<?= (int) $pid ?>"
                         title="Pilih semua item program ini" aria-label="Pilih semua item program ini"
                         style="width:auto;margin:0 8px 0 0;vertical-align:middle">
                <?php endif; ?>
                <span class="lc <?= kelas_prioritas($p['prioritas'] ?? 'P3') ?>">
                  <?= e($p['prioritas'] ?? '—') ?>
                </span>
                <code style="margin:0 8px"><?= e($p['kode_program'] ?? '') ?></code>
                <b><?= e($p['program'] ?? '(tanpa nama)') ?></b>
                <span class="dorong-kanan tebal" style="float:right"><?= rupiah($subtotal) ?></span>
                <?php if ($bolehEdit): ?>
                  <button type="button" class="btn btn-garis btn-kecil" style="float:right;margin-right:12px;padding:2px 8px"
                          onclick='bukaFormRab(null, <?= json_encode(['program_id' => (int) $pid]) ?>)'
                          title="Tambah item biaya pada program ini"><?= ikon('tambah', 13) ?> Item</button>
                <?php endif; ?>
              </td>
            </tr>
            <?php foreach ($daftarGrup as $gi => $grup):
                  $subKeg = array_sum(array_map(fn($x) => (float) $x['jumlah'], $grup['item']));
                  $jmlGrup = count($grup['item']); ?>
              <?php if ($pakaiKegiatan): ?>
                <tr class="baris-kegiatan">
                  <td class="ctr"><b><?= e($grup['huruf']) ?></b></td>
                  <td colspan="7">
                    <?php if ($grup['nama'] !== ''): ?>
                      <span class="label-kegiatan">Kegiatan</span>
                      <b><?= e($grup['nama']) ?></b>
                    <?php else: ?>
                      <span class="lemah"><i>Belum dimasukkan ke kegiatan</i></span>
                    <?php endif; ?>
                    <span class="kecil lemah">· <?= $jmlGrup ?> item</span>
                    <span class="tebal" style="float:right"><?= rupiah($subKeg) ?></span>
                  </td>
                  <td></td>
                  <?php if ($bolehEdit): ?>
                    <td class="nowrap">
                      <?php foreach (['naik' => '▲', 'turun' => '▼'] as $arah => $panah):
                            $mentok = ($arah === 'naik' && $gi === 0) || ($arah === 'turun' && $gi === count($daftarGrup) - 1); ?>
                        <form method="post" class="pindah-urut" style="display:inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="op" value="geser_kegiatan">
                          <input type="hidden" name="program_id" value="<?= (int) $pid ?>">
                          <input type="hidden" name="kegiatan" value="<?= e($grup['nama']) ?>">
                          <input type="hidden" name="arah" value="<?= $arah ?>">
                          <button type="submit" class="btn btn-garis btn-kecil btn-geser" <?= $mentok ? 'disabled' : '' ?>
                                  title="Geser kegiatan ke <?= $arah === 'naik' ? 'atas' : 'bawah' ?>"><?= $panah ?></button>
                        </form>
                      <?php endforeach; ?>
                      <?php if ($grup['nama'] !== ''): ?>
                        <form method="post" class="pindah-urut" style="display:inline"
                              onsubmit="return mintaNamaKegiatan(this)">
                          <?= csrf_field() ?>
                          <input type="hidden" name="op" value="ganti_kegiatan">
                          <input type="hidden" name="program_id" value="<?= (int) $pid ?>">
                          <input type="hidden" name="lama" value="<?= e($grup['nama']) ?>">
                          <input type="hidden" name="baru" value="">
                                                    <button type="submit" class="btn btn-garis btn-kecil btn-geser" title="Ganti nama kegiatan"
                                  aria-label="Ganti nama kegiatan"><?= ikon('sunting', 14) ?></button>
                        </form>
                        <button type="button" class="btn btn-bahaya btn-kecil btn-geser" title="Hapus kegiatan ini"
                                aria-label="Hapus kegiatan ini"
                                onclick='bukaHapusKegiatan(<?= json_encode([
                                    'program_id' => (int) $pid,
                                    'kegiatan'   => $grup['nama'],
                                    'jumlah'     => $jmlGrup,
                                    'nilai'      => rupiah($subKeg),
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><?= ikon('hapus', 14) ?></button>
                      <?php endif; ?>
                      <button type="button" class="btn btn-garis btn-kecil btn-geser"
                              onclick='bukaFormRab(null, <?= json_encode(['program_id' => (int) $pid, 'kegiatan' => $grup['nama']],
                                  JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                              title="Tambah item pada kegiatan ini"><?= ikon('tambah', 13) ?></button>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endif; ?>
            <?php $n = 0; foreach ($grup['item'] as $it): $n++; ?>
              <tr>
                <td class="lemah nowrap">
                  <?php if ($bolehEdit): ?>
                    <input type="checkbox" name="pilih[]" value="<?= (int) $it['id'] ?>" form="formKelompok"
                           class="centang-item" data-program="<?= (int) $pid ?>" aria-label="Pilih item ini"
                           style="width:auto;margin:0 6px 0 0;vertical-align:middle">
                  <?php endif; ?><?= $n ?></td>
                                <td class="ctr"><?= e($it['kelompok']) ?></td>
                <td<?= $pakaiKegiatan ? ' class="uraian-dalam"' : '' ?>>
                  <?= e($it['uraian']) ?>
                  <?php if ($it['at_cost']): ?>
                    <span class="lc lc-kuning">AT COST</span>
                  <?php endif; ?>
                </td>
                <td class="cacah"><?= angka_target($it['volume']) ?></td>
                <td><?= e($it['satuan']) ?></td>
                <td class="num"><?= rupiah($it['harga_satuan']) ?></td>
                <td class="cacah"><?= angka_target($it['frekuensi']) ?></td>
                <td class="num tebal"><?= rupiah($it['jumlah']) ?></td>
                <td class="ctr">
                  <?php if ($it['tw_penarikan']): ?>
                    <span class="lc lc-biru"><?= e($it['tw_penarikan']) ?></span>
                  <?php else: ?>
                    <span class="lc lc-merah">kosong</span>
                  <?php endif; ?>
                </td>
                <?php if ($bolehEdit): ?>
                <td class="nowrap">
                                    <?php foreach (['naik' => '▲', 'turun' => '▼'] as $arah => $panah):
                        $mentok = ($arah === 'naik' && $n === 1) || ($arah === 'turun' && $n === $jmlGrup); ?>
                    <form method="post" class="pindah-urut" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="op" value="geser_item">
                      <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                      <input type="hidden" name="arah" value="<?= $arah ?>">
                      <button type="submit" class="btn btn-garis btn-kecil btn-geser" <?= $mentok ? 'disabled' : '' ?>
                              title="Geser item ke <?= $arah === 'naik' ? 'atas' : 'bawah' ?>"><?= $panah ?></button>
                    </form>
                  <?php endforeach; ?>
                  <button class="btn btn-garis btn-kecil btn-geser" title="Ubah item biaya" aria-label="Ubah item biaya"
                          onclick='bukaFormRab(<?= json_encode([
                              'id'           => (int) $it['id'],
                              'program_id'   => (int) $it['program_id'],
                              'sbm_id'       => (int) $it['sbm_id'],
                              'sbm_kode'     => $it['sbm_kode'],
                              'kategori'     => $it['sbm_kategori'],
                              'program'      => $it['sbm_program'],
                              'kelompok'     => $it['kelompok'],
                              'uraian'       => $it['uraian'],
                              'volume'       => (float) $it['volume'],
                              'satuan'       => $it['satuan'],
                              'harga_satuan' => (float) $it['harga_satuan'],
                      'frekuensi'    => (float) $it['frekuensi'],
                              'tw_penarikan' => $it['tw_penarikan'],
                              'catatan'      => $it['catatan'],
                              'kegiatan'     => $it['kegiatan'],
                              'at_cost'      => (bool) $it['at_cost'],
                          ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><?= ikon('sunting', 14) ?></button>
                  <form method="post" class="pindah-urut" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="op" value="duplikat_item">
                    <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                    <button class="btn btn-garis btn-kecil btn-geser" type="submit"
                            title="Gandakan item biaya ini" aria-label="Gandakan item biaya ini"><?= ikon('salin', 14) ?></button>
                  </form>
                  <form method="post" class="pindah-urut" style="display:inline" onsubmit="return confirm('Hapus item biaya ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="op" value="hapus">
                    <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                    <button class="btn btn-bahaya btn-kecil btn-geser" type="submit"
                            title="Hapus item biaya" aria-label="Hapus item biaya"><?= ikon('hapus', 14) ?></button>
                  </form>
                </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
            <?php endforeach; ?>
          <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr class="total">
                            <td colspan="7" class="rata-kanan">TOTAL RINCIAN ANGGARAN UNIT</td>
              <td class="num"><?= rupiah(array_sum(array_map(fn($x) => (float) $x['jumlah'], $item))) ?></td>
              <td colspan="<?= $bolehEdit ? 2 : 1 ?>"></td>
            </tr>
          </tfoot>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div style="display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(310px,1fr))">
  <div class="kartu">
    <div class="kartu-kepala"><h2>Rekap Penarikan Dana per Triwulan</h2></div>
    <div class="kartu-isi rapat">
      <table class="tabel padat">
        <tbody>
        <?php foreach (TRIWULAN as $k => $nama): ?>
          <tr><td><?= e($nama) ?></td><td class="num"><?= rupiah($rekap['per_tw'][$k] ?? 0) ?></td></tr>
        <?php endforeach; ?>
        <tr><td class="lemah">Item belum ditetapkan triwulannya</td>
            <td class="num <?= ($rekap['per_tw']['belum'] ?? 0) > 0 ? 'lc-merah' : '' ?>">
              <?= rupiah($rekap['per_tw']['belum'] ?? 0) ?></td></tr>
        <tr class="total"><td>Total</td><td class="num"><?= rupiah($rekap['total']) ?></td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="kartu">
    <div class="kartu-kepala"><h2>Rekap per Kelompok Biaya</h2></div>
    <div class="kartu-isi rapat">
      <table class="tabel padat">
        <tbody>
        <?php if (!$rekap['per_kelompok']): ?>
          <tr><td class="lemah" style="padding:18px">Belum ada data.</td></tr>
        <?php else: foreach ($rekap['per_kelompok'] as $k => $n): ?>
          <tr>
            <td><?= e($k) ?></td>
            <td class="num"><?= rupiah($n) ?></td>
            <td class="num kecil lemah"><?= persen($n / max($rekap['total'], 1)) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        <tr class="total"><td>Total</td><td class="num"><?= rupiah($rekap['total']) ?></td><td></td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($bolehEdit): ?>
<div class="tirai" id="tiraiHapusKeg">
  <div class="modal sempit">
    <form method="post" class="pindah-urut" id="formHapusKeg">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="hapus_kegiatan">
      <input type="hidden" name="program_id" value="">
      <input type="hidden" name="kegiatan" value="">
      <div class="modal-kepala">
        <h2>Hapus kegiatan</h2>
        <button type="button" class="tutup" onclick="tutupHapusKegiatan()" aria-label="Tutup"><?= ikon('tutup', 17) ?></button>
      </div>
      <div class="modal-isi">
        <p style="margin:0 0 12px">Kegiatan <b id="hapusKegNama"></b> memuat
           <b id="hapusKegJumlah"></b> item biaya senilai <b id="hapusKegNilai"></b>.
           Apa yang ingin dihapus?</p>
                <button type="submit" name="mode" value="lepas" class="btn btn-garis" style="width:100%;justify-content:flex-start;text-align:left;margin-bottom:8px">
          <span><b>Hapus kegiatannya saja</b><br>
          <span class="kecil lemah">Item biaya tetap ada, menjadi item yang belum dimasukkan ke kegiatan.</span></span>
        </button>
        <button type="submit" name="mode" value="semua" class="btn btn-bahaya" style="width:100%;justify-content:flex-start;text-align:left"
                onclick="return confirm('Hapus kegiatan ini BESERTA seluruh item biayanya? Tindakan ini tidak dapat dibatalkan.')">
          <span><b>Hapus kegiatan beserta seluruh item biayanya</b><br>
          <span class="kecil">Item biaya ikut terhapus permanen dan total anggaran berkurang.</span></span>
        </button>
      </div>
      <div class="modal-kaki">
        <button type="button" class="btn btn-garis" onclick="tutupHapusKegiatan()">Batal</button>
      </div>
    </form>
  </div>
</div>

<div class="tirai" id="tiraiRab">
  <div class="modal">
        <form method="post" id="formRab" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="simpan">
      <input type="hidden" name="id"     id="rabId"    value="0">
            <?php if ($filterProg): ?>
        <input type="hidden" name="kembali_program" value="1">
      <?php endif; ?>

      <div class="modal-kepala">
        <h2 id="rabJudul">Tambah Item Biaya</h2>
        <button type="button" class="tutup" onclick="tutupFormRab()" aria-label="Tutup"><?= ikon('tutup', 17) ?></button>
      </div>

      <div class="modal-isi">
        <div class="form-baris">
          <label class="fl" for="rabProgram">Program Kerja <span class="wajib">*</span></label>
          <select id="rabProgram" name="program_id" required class="isi-unit">
            <?php foreach ($programSemua as $p): ?>
              <option value="<?= (int) $p['id'] ?>">
                <?= e($p['kode_program']) ?> · <?= e(mb_strimwidth(nama_program($p['program']), 0, 120, '…')) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

                <div class="form-baris">
          <label class="fl" for="rabKegiatan">Kegiatan</label>
          <input type="text" id="rabKegiatan" name="kegiatan" maxlength="190" class="isi-unit"
                 list="rabDaftarKegiatan" autocomplete="off"
                 placeholder="Pilih kegiatan yang sudah ada, atau ketik nama kegiatan baru">
          <datalist id="rabDaftarKegiatan"></datalist>
          <div class="kecil lemah" style="margin-top:4px">
            Satu kegiatan dapat memuat banyak uraian item. Boleh dikosongkan bila belum ditentukan.
          </div>
        </div>
        <script type="application/json" id="dataKegiatan"><?= json_encode(
            $kegiatanProgram ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

        <?php
        $sbmSemua = [];
        foreach (rows('SELECT id, kelompok, kategori, program_kegiatan,
                              uraian, satuan, harga
                         FROM sirkat_ref_sbm ORDER BY kelompok, kategori, uraian') as $s) {
            $sbmSemua[] = [
                'id'       => (int) $s['id'],
                'kelompok' => (string) $s['kelompok'],
                'akun'     => (string) $s['kategori'],
                'program'  => (string) $s['program_kegiatan'],
                'uraian'   => (string) $s['uraian'],
                'satuan'   => (string) $s['satuan'],
                'harga'    => (float) $s['harga'],
                'harga_fmt'=> rupiah($s['harga']),
                'at_cost'  => is_at_cost($s),
            ];
        }
        ?>
        <script type="application/json" id="dataSbm"><?= json_encode(
            $sbmSemua, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

        <div class="form-baris cari-sbm">
          <label class="fl" for="rabKelompok">Item Standar Biaya Masukan</label>

          <select id="rabKelompok" name="kelompok_manual" class="isi-unit mt4">
            <option value="">Tanpa rujukan SBM, satuan dan harga diisi sendiri</option>
            <?php foreach (array_values(array_unique(array_column($sbmSemua, 'kelompok'))) as $k): ?>
              <option value="<?= e($k) ?>"><?= e($k) ?></option>
            <?php endforeach; ?>
          </select>

          <select id="rabAkun" class="isi-unit mt4" disabled>
            <option value="">Pilih kelompok biaya terlebih dahulu</option>
          </select>

                    <select id="rabSbm" name="sbm_id" class="isi-unit mt4" disabled>
            <option value="">Pilih akun terlebih dahulu</option>
          </select>
          <div id="rabTerpilih" class="notif notif-ok mt12" style="display:none">
            <div id="rabTerpilihTeks"></div>
          </div>
        </div>

        <div class="form-baris">
          <label class="fl" for="rabUraian">Uraian Item Biaya <span class="wajib">*</span></label>
          <textarea id="rabUraian" name="uraian" rows="3" required class="isi-unit"
            placeholder="Baris pertama terisi otomatis dari item SBM yang dipilih. Tambahkan narasi di bawahnya, misalnya (2 orang x 2 jam x 2 angkatan)."></textarea>
        </div>

                <div class="form-grid" style="grid-template-columns:repeat(5,1fr)">
          <div>
            <label class="fl" for="rabVolume">Volume</label>
                        <input type="text" inputmode="decimal" autocomplete="off" id="rabVolume" name="volume"
                   class="isi-unit angka-rab" value="1"
                   title="Banyaknya item. Kosong dihitung 1. Desimal memakai koma, mis. 2,5.">

          </div>
          <div>
            <label class="fl" for="rabSatuan">Satuan</label>
            <input type="text" id="rabSatuan" name="satuan" class="isi-auto" autocomplete="off" readonly>
          </div>
          <div>
            <label class="fl" for="rabHarga">Harga Satuan (Rp)</label>
            <input type="text" inputmode="decimal" autocomplete="off" id="rabHarga" name="harga_satuan"
                   class="isi-auto angka-rab" readonly
                   title="Terisi otomatis dari Standar Biaya Masukan. Untuk mengetik sendiri, pilih item AT COST.">
          </div>
          <div>
            <label class="fl" for="rabFrekuensi">Frekuensi</label>
            <input type="text" inputmode="decimal" autocomplete="off" id="rabFrekuensi" name="frekuensi"
                   class="isi-unit angka-rab" value="1" title="Berapa kali item ini berulang. Biarkan 1 bila tidak berulang.">
          </div>
          <div>
            <label class="fl">Jumlah (Rp)</label>
            <input type="text" id="rabJumlah" class="isi-auto" readonly tabindex="-1" autocomplete="off">
          </div>
        </div>

        <div class="form-grid dua mt12">
          <div>
            <label class="fl" for="rabTw">TW Penarikan Dana <span class="wajib">*</span></label>
            <select id="rabTw" name="tw_penarikan" required class="isi-unit">
              <option value="">Pilih triwulan</option>
              <?php foreach (TRIWULAN as $k => $nama): ?>
                <option value="<?= e($k) ?>"><?= e($nama) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="fl" for="rabCatatan">Catatan / Dasar Harga</label>
            <textarea id="rabCatatan" name="catatan" rows="2" class="isi-unit"
              placeholder="Misalnya: dokumen pembanding harga dari tiga penyedia."></textarea>
          </div>
        </div>
      </div>

      <div class="modal-kaki">
        <button type="button" class="btn btn-garis" onclick="tutupFormRab()">Batal</button>
        <button type="submit" class="btn btn-utama">Simpan Item</button>
      </div>
    </form>
  </div>
</div>
<script>window.API_URL = <?= json_encode(base_url('api.php')) ?>;</script>
<?php endif; ?>

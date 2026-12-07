<?php

$bolehUbahAcuan = can('kelola_pengguna');

$angkaMasuk = static function ($v): float {
    $v = trim(str_replace(' ', '', (string) $v));
    if (preg_match('/^\d+(\.\d+)?$/', $v)) {
        return (float) $v;
    }
    return (float) str_replace(['.', ','], ['', '.'], $v);
};

$kodeSbmBerikut = static function (): string {
    $maks = (int) val("SELECT MAX(CAST(SUBSTRING(kode, 5) AS UNSIGNED)) FROM sirkat_ref_sbm WHERE kode REGEXP '^SBM\\\\.[0-9]+$'", [], 0);
    return 'SBM.' . str_pad((string) ($maks + 1), 3, '0', STR_PAD_LEFT);
};

$kodeSalinanSbm = static function (string $kode) use (&$kodeSbmBerikut): string {
    $dasar = mb_substr($kode, 0, 17);
    for ($n = 1; $n <= 99; $n++) {
        $calon = $dasar . '.' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
        if (val('SELECT id FROM sirkat_ref_sbm WHERE kode = ?', [$calon]) === null) {
            return $calon;
        }
    }
    return $kodeSbmBerikut();
};

$saringSbm = static function (array $g): array {
    $sql = '';
    $par = [];
    $cari = trim((string) ($g['q'] ?? ''));
    if ($cari !== '') {
        $sql .= ' AND (kode LIKE ? OR uraian LIKE ? OR kategori LIKE ? OR program_kegiatan LIKE ?)';
        $s = '%' . $cari . '%';
        array_push($par, $s, $s, $s, $s);
    }
    if (!empty($g['kelompok'])) {
        $sql .= ' AND kelompok = ?';
        $par[] = (string) $g['kelompok'];
    }
    return [$sql, $par];
};

$pilihanPerHal = [25, 50, 100, 0];

$labelSbm = static function (string $kode, string $uraian, string $satuan, float $harga, bool $atCost): string {
    return mb_substr($kode . ' - ' . $uraian
        . ($satuan !== '' ? ' [' . $satuan . ']' : '')
        . ($atCost ? ' (diisi manual)' : ' Rp' . number_format($harga, 0, ',', '.')), 0, 700);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$bolehUbahAcuan) {
        http_response_code(403);
        exit('Anda tidak berwenang menyunting basis data acuan.');
    }
    $op      = $_POST['op'] ?? '';
    $kembali = $_POST['kembali'] ?? base_url('index.php?h=referensi');
    $teks    = static fn(string $k, int $maks): string =>
        mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST[$k] ?? ''))), 0, $maks);

    if ($op === 'simpan_indikator') {
        $id   = (int) ($_POST['id'] ?? 0);
        $lama = $id > 0 ? row('SELECT * FROM sirkat_ref_indikator WHERE id = ?', [$id]) : null;
        if ($id > 0 && !$lama) {
            flash('Indikator tidak ditemukan.', 'galat');
            redirect($kembali);
        }
        $kode = $teks('kode', 40);
        $pri  = $_POST['prioritas'] ?? 'P3';
        if ($kode === '') {
            flash('Kode Renop tidak boleh kosong.', 'galat');
            redirect($kembali);
        }
        if (!isset(PRIORITAS[$pri])) {
            $pri = 'P3';
        }
        $bentrok = val('SELECT id FROM sirkat_ref_indikator WHERE kode = ? AND id <> ?', [$kode, $id]);
        if ($bentrok !== null) {
            flash('Kode <b>' . e($kode) . '</b> sudah dipakai indikator lain.', 'galat');
            redirect($kembali);
        }

        $data = [
            'kode'           => $kode,
            'strategis'      => $teks('strategis', 120),
            'indikator'      => trim((string) ($_POST['indikator'] ?? '')),
            'target'         => $teks('target', 255),
            'pic'            => $teks('pic', 190),
            'prioritas'      => $pri,
            'urut_prioritas' => PRIORITAS[$pri]['urut'] ?? 3,
        ];

        if ($id === 0) {
            $id = insert('sirkat_ref_indikator', $data);
            catat_log('tambah_indikator', 'ref_indikator', $id, $kode);
            $pemakai = (int) val(
                'SELECT COUNT(*) FROM sirkat_unit WHERE aktif = 1 AND COALESCE(NULLIF(peran_renop, ""), nama) = ?',
                [$data['pic']], 0);
            flash('Indikator <b>' . e($kode) . '</b> ditambahkan.'
                . ($data['pic'] === '' ? ''
                    : ($pemakai > 0
                        ? " Kini dapat dipilih oleh <b>$pemakai</b> unit ber-PIC " . e($data['pic']) . '.'
                        : ' Belum ada unit aktif ber-PIC <b>' . e($data['pic']) . '</b>; sesuaikan PIC di Renop'
                          . ' pada menu Unit Perencana bila indikator ini harus muncul pada lembar suatu unit.')));
            redirect($kembali);
        }

        $ikut = $kode !== $lama['kode']
            ? (int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE kode_renop = ?', [$lama['kode']], 0)
            : 0;

        db()->beginTransaction();
        try {
            update('sirkat_ref_indikator', $data, 'id = ?', [$id]);
            if ($ikut > 0) {
                q('UPDATE sirkat_rkat_program SET kode_renop = ? WHERE kode_renop = ?', [$kode, $lama['kode']]);
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            flash('Gagal menyimpan: ' . e($e->getMessage()), 'galat');
            redirect($kembali);
        }

        catat_log('ubah_indikator', 'ref_indikator', $id, $kode);
        flash('Indikator <b>' . e($kode) . '</b> tersimpan.'
            . ($ikut > 0 ? " Kode pada <b>$ikut</b> program ikut diperbarui." : ''));
        redirect($kembali);
    }

    if ($op === 'hapus_indikator') {
        $id   = (int) ($_POST['id'] ?? 0);
        $lama = row('SELECT * FROM sirkat_ref_indikator WHERE id = ?', [$id]);
        $n    = $lama ? (int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE kode_renop = ?', [$lama['kode']], 0) : 0;
        if (!$lama) {
            flash('Indikator tidak ditemukan.', 'galat');
        } elseif ($n > 0) {
            flash('Indikator <b>' . e($lama['kode']) . "</b> tidak dapat dihapus karena dipakai <b>$n</b> program kerja.", 'galat');
        } else {
            q('DELETE FROM sirkat_ref_indikator WHERE id = ?', [$id]);
            catat_log('hapus_indikator', 'ref_indikator', $id, $lama['kode']);
            flash('Indikator <b>' . e($lama['kode']) . '</b> dihapus.');
        }
        redirect($kembali);
    }

    if ($op === 'simpan_sbm') {
        $id   = (int) ($_POST['id'] ?? 0);
        $lama = $id > 0 ? row('SELECT * FROM sirkat_ref_sbm WHERE id = ?', [$id]) : null;
        if ($id > 0 && !$lama) {
            flash('Item SBM tidak ditemukan.', 'galat');
            redirect($kembali);
        }
        $kode = $teks('kode', 20);
        if ($kode === '' && $id === 0) {
            $kode = $kodeSbmBerikut();
        }
        if ($kode === '') {
            flash('Kode SBM tidak boleh kosong.', 'galat');
            redirect($kembali);
        }
        $bentrok = val('SELECT id FROM sirkat_ref_sbm WHERE kode = ? AND id <> ?', [$kode, $id]);
        if ($bentrok !== null) {
            flash('Kode <b>' . e($kode) . '</b> sudah dipakai item lain.', 'galat');
            redirect($kembali);
        }

        $kategori = $teks('kategori', 255);
        $uraian   = $teks('uraian', 500);
        $kelompok = $teks('kelompok', 80);
        $satuan   = $teks('satuan', 40);
        $harga    = max(0.0, $angkaMasuk($_POST['harga'] ?? '0'));
        if ($uraian === '' || $kelompok === '') {
            flash('Kelompok Biaya dan Keterangan Kegiatan wajib diisi: keduanya dipakai untuk '
                . 'mencari item ini pada menu Rincian Anggaran.', 'galat');
            redirect($kembali);
        }

        $coaKode = $coaNama = null;
        if (preg_match('/^(\d{3,20})\s*-\s*(.+)$/u', $kategori, $m)) {
            [$coaKode, $coaNama] = [$m[1], mb_substr(trim($m[2]), 0, 190)];
        }
        $atCost = is_at_cost(['kategori' => $kategori]);

        $data = [
            'kode'             => $kode,
            'coa_kode'         => $coaKode,
            'coa_nama'         => $coaNama,
            'program_kegiatan' => $teks('program_kegiatan', 255) ?: null,
            'kategori'         => $kategori,
            'kelompok'         => $kelompok,
            'uraian'           => $uraian,
            'satuan'           => $satuan,
            'harga'            => $harga,
            'label'            => $labelSbm($kode, $uraian, $satuan, $harga, $atCost),
        ];

        if ($id === 0) {
            $id = insert('sirkat_ref_sbm', $data);
            catat_log('tambah_sbm', 'ref_sbm', $id, $kode);
            flash('Item <b>' . e($uraian) . '</b> ditambahkan dengan kode ' . e($kode)
                . '. Item ini langsung dapat dipilih pada menu Rincian Anggaran.');
            redirect($kembali);
        }

        update('sirkat_ref_sbm', $data, 'id = ?', [$id]);

        catat_log('ubah_sbm', 'ref_sbm', $id, $kode);
        $dipakai = (int) val('SELECT COUNT(*) FROM sirkat_rab_item WHERE sbm_id = ?', [$id], 0);
        flash('Item <b>' . e($kode) . '</b> tersimpan.'
            . ($dipakai > 0
                ? " Harga pada <b>$dipakai</b> item RAB yang sudah tersusun tidak ikut diubah."
                : ''));
        redirect($kembali);
    }

    if ($op === 'duplikat_sbm') {
        $id   = (int) ($_POST['id'] ?? 0);
        $asal = row('SELECT * FROM sirkat_ref_sbm WHERE id = ?', [$id]);
        if (!$asal) {
            flash('Item SBM tidak ditemukan.', 'galat');
            redirect($kembali);
        }
        $kode = $kodeSalinanSbm((string) $asal['kode']);
        $data = $asal;
        unset($data['id']);
        $data['kode']  = $kode;
        $data['label'] = $labelSbm($kode, (string) $asal['uraian'], (string) $asal['satuan'],
                                   (float) $asal['harga'], is_at_cost(['kategori' => (string) $asal['kategori']]));
        $baru = insert('sirkat_ref_sbm', $data);
        catat_log('duplikat_sbm', 'ref_sbm', $baru, $asal['kode'] . ' → ' . $kode);

        parse_str((string) parse_url($kembali, PHP_URL_QUERY), $g);
        [$where, $par] = $saringSbm($g);
        $pp     = in_array((int) ($g['pp'] ?? 50), $pilihanPerHal, true) ? (int) ($g['pp'] ?? 50) : 50;
        $posisi = (int) val('SELECT COUNT(*) FROM sirkat_ref_sbm WHERE kode < ?' . $where,
                            array_merge([$kode], $par), 0);
        $g = array_merge($g, [
            'h'    => 'referensi',
            'tab'  => 'sbm',
            'hal'  => $pp > 0 ? intdiv($posisi, $pp) + 1 : 1,
            'baru' => $baru,
        ]);
        flash('Item <b>' . e((string) $asal['uraian']) . '</b> diduplikat. Salinannya (disorot) berada tepat di bawah '
            . 'item aslinya; klik ' . ikon('sunting', 13) . ' pada salinan untuk mengubah keterangan atau tarifnya.');
        redirect(base_url('index.php?' . http_build_query($g)) . '#sbm-' . $baru);
    }

    if ($op === 'hapus_sbm') {
        $id   = (int) ($_POST['id'] ?? 0);
        $lama = row('SELECT * FROM sirkat_ref_sbm WHERE id = ?', [$id]);
        $n    = $lama ? (int) val('SELECT COUNT(*) FROM sirkat_rab_item WHERE sbm_id = ?', [$id], 0) : 0;
        if (!$lama) {
            flash('Item SBM tidak ditemukan.', 'galat');
        } elseif ($n > 0) {
            flash('Item <b>' . e($lama['uraian']) . "</b> tidak dapat dihapus karena dipakai <b>$n</b> baris RAB.", 'galat');
        } else {
            q('DELETE FROM sirkat_ref_sbm WHERE id = ?', [$id]);
            catat_log('hapus_sbm', 'ref_sbm', $id, $lama['kode']);
            flash('Item <b>' . e($lama['uraian']) . '</b> dihapus.');
        }
        redirect($kembali);
    }

    if ($op === 'simpan_program') {
        $id    = (int) ($_POST['id'] ?? 0);
        $lama  = $id > 0 ? row('SELECT * FROM sirkat_ref_program_kegiatan WHERE id = ?', [$id]) : null;
        if ($id > 0 && !$lama) {
            flash('Program kegiatan tidak ditemukan.', 'galat');
            redirect($kembali);
        }
        $kode  = $teks('kode', 20);
        $nama  = $teks('nama', 255);
        $tahun = (int) ($_POST['tahun'] ?? 0);
        if (!preg_match('/^\d{6}$/', $kode)) {
            flash('Kode program harus enam digit angka, misalnya 110101.', 'galat');
            redirect($kembali);
        }
        if ($nama === '') {
            flash('Nama program/kegiatan wajib diisi.', 'galat');
            redirect($kembali);
        }
        if ($tahun < 2000 || $tahun > 2100) {
            flash('Tahun anggaran tidak sah.', 'galat');
            redirect($kembali);
        }
        if (val('SELECT id FROM sirkat_ref_program_kegiatan WHERE tahun = ? AND kode = ? AND id <> ?',
                [$tahun, $kode, $id]) !== null) {
            flash("Kode <b>$kode</b> sudah ada pada tahun $tahun.", 'galat');
            redirect($kembali);
        }

        $label = mb_substr($kode . ' - ' . $nama, 0, 300);
        $data  = ['tahun' => $tahun, 'kode' => $kode, 'nama' => $nama, 'label' => $label];

        if ($id === 0) {
            $id = insert('sirkat_ref_program_kegiatan', $data);
            catat_log('tambah_program_kegiatan', 'ref_program_kegiatan', $id, $label);
            flash('Program kegiatan <b>' . e($label) . '</b> ditambahkan. Ia kini dapat dipilih '
                . 'sebagai Nama Program Kegiatan pada item SBM.');
            redirect($kembali);
        }

        $labelLama = (string) ($lama['label'] ?: $lama['kode'] . ' - ' . $lama['nama']);
        db()->beginTransaction();
        try {
            update('sirkat_ref_program_kegiatan', $data, 'id = ?', [$id]);
            $ikut = $labelLama !== $label
                ? q('UPDATE sirkat_ref_sbm SET program_kegiatan = ? WHERE program_kegiatan = ?', [$label, $labelLama])->rowCount()
                : 0;
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            flash('Gagal menyimpan: ' . e($e->getMessage()), 'galat');
            redirect($kembali);
        }
        catat_log('ubah_program_kegiatan', 'ref_program_kegiatan', $id, $label);
        flash('Program kegiatan <b>' . e($label) . '</b> tersimpan.'
            . ($ikut > 0 ? " Nama program pada <b>$ikut</b> item SBM ikut diperbarui." : ''));
        redirect($kembali);
    }

    if ($op === 'hapus_program') {
        $id   = (int) ($_POST['id'] ?? 0);
        $lama = row('SELECT * FROM sirkat_ref_program_kegiatan WHERE id = ?', [$id]);
        $n    = $lama ? (int) val('SELECT COUNT(*) FROM sirkat_ref_sbm WHERE program_kegiatan LIKE ?',
                                  ['%' . $lama['kode'] . ' - %'], 0) : 0;
        if (!$lama) {
            flash('Program kegiatan tidak ditemukan.', 'galat');
        } elseif ($n > 0) {
            flash('Program <b>' . e($lama['kode']) . "</b> tidak dapat dihapus karena disebut <b>$n</b> item SBM.", 'galat');
        } else {
            q('DELETE FROM sirkat_ref_program_kegiatan WHERE id = ?', [$id]);
            catat_log('hapus_program_kegiatan', 'ref_program_kegiatan', $id, $lama['kode'] . ' - ' . $lama['nama']);
            flash('Program kegiatan <b>' . e($lama['kode'] . ' - ' . $lama['nama']) . '</b> dihapus.');
        }
        redirect($kembali);
    }
}

$tab = $_GET['tab'] ?? 'indikator';
if (!in_array($tab, ['indikator', 'sbm', 'program'], true)) {
    $tab = 'indikator';
}
$cari    = trim($_GET['q'] ?? '');
$tampilSbm = ($_GET['tampil'] ?? '') === 'tabel' ? 'tabel' : 'pohon';
$halaman = max(1, (int) ($_GET['hal'] ?? 1));
$ppMinta = (int) ($_GET['pp'] ?? 50);
$ppMinta = in_array($ppMinta, $pilihanPerHal, true) ? $ppMinta : 50;
$perHal  = $ppMinta > 0 ? $ppMinta : 100000;
$offset  = 0;
$baruId  = (int) ($_GET['baru'] ?? 0);

$batasHal = static function (int $jumlah) use (&$halaman, &$offset, $perHal): string {
    $halaman = min($halaman, max(1, (int) ceil($jumlah / $perHal)));
    $offset  = ($halaman - 1) * $perHal;
    return ' LIMIT ' . $perHal . ' OFFSET ' . $offset;
};

if ($tab === 'sbm') {
    $subjudul = 'Standar Biaya Masukan UIS 2026';
} elseif ($tab === 'program') {
    $subjudul = 'Daftar Program dan Kegiatan UIS';
} else {
    $subjudul = 'Indikator Rencana Operasional UIS ' . (periode_aktif()['tahun'] ?? '');
}
?>

<div class="kartu">
  <div class="kartu-kepala">
    <div class="aksi" style="margin-left:0">
      <a class="btn <?= $tab === 'indikator' ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
         href="<?= e(base_url('index.php?h=referensi&tab=indikator')) ?>">Indikator Renop</a>
      <a class="btn <?= $tab === 'sbm' ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
         href="<?= e(base_url('index.php?h=referensi&tab=sbm')) ?>">Standar Biaya Masukan</a>
      <a class="btn <?= $tab === 'program' ? 'btn-utama' : 'btn-garis' ?> btn-kecil"
         href="<?= e(base_url('index.php?h=referensi&tab=program')) ?>">Program Kegiatan</a>
    </div>
    <form method="get" class="aksi">
      <input type="hidden" name="h" value="referensi">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <?php if ($tab === 'indikator'): ?>
        <select name="pri" style="font-size:.8rem">
          <option value="">Semua prioritas</option>
          <?php foreach (['P1','P2','P3','Rutin','Non-Renop'] as $p): ?>
            <option value="<?= e($p) ?>" <?= ($_GET['pri'] ?? '') === $p ? 'selected' : '' ?>>
              <?= e(PRIORITAS[$p]['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (!can('lihat_semua_unit')): ?>
          <label class="kecil" style="display:flex;gap:5px;align-items:center;white-space:nowrap">
            <input type="checkbox" name="milik" value="1" <?= isset($_GET['milik']) ? 'checked' : '' ?>
                   onchange="this.form.submit()" style="width:auto">
            hanya penugasan unit saya
          </label>
        <?php endif; ?>
      <?php elseif ($tab === 'sbm'): ?>
        <select name="kelompok" style="font-size:.8rem;max-width:210px">
          <option value="">Semua kelompok biaya</option>
          <?php foreach (array_column(rows(
                  'SELECT DISTINCT kelompok FROM sirkat_ref_sbm WHERE kelompok <> "" ORDER BY kelompok'
                ), 'kelompok') as $k): ?>
            <option value="<?= e($k) ?>" <?= ($_GET['kelompok'] ?? '') === $k ? 'selected' : '' ?>>
              <?= e($k) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php else: ?>
                <select name="induk" style="font-size:.8rem;max-width:210px">
          <option value="">Semua program induk</option>
          <?php foreach (rows(
                  'SELECT kode, nama, label FROM sirkat_ref_program_kegiatan
                   WHERE kode LIKE "_00000" ORDER BY kode'
                ) as $pi): ?>
            <option value="<?= e($pi['kode']) ?>" <?= ($_GET['induk'] ?? '') === $pi['kode'] ? 'selected' : '' ?>>
              <?= e($pi['label'] ?: $pi['kode'] . ' - ' . $pi['nama']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <?php if ($ppMinta !== 50): ?>
                <input type="hidden" name="pp" value="<?= $ppMinta ?>">
      <?php endif; ?>
      <?php if ($tab === 'sbm' && $tampilSbm === 'tabel'): ?>
        <input type="hidden" name="tampil" value="tabel">
      <?php endif; ?>
      <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari kata kunci…"
             style="width:230px;font-size:.82rem">
      <button class="btn btn-garis btn-kecil" type="submit"><?= ikon('cari', 14) ?> Cari</button>
      <?php if ($bolehUbahAcuan): ?>
        <?php
          $awalBaru = ['id' => 0];
          if ($tab === 'sbm') {
              $awalBaru['kode'] = $kodeSbmBerikut();
          } elseif ($tab === 'program') {
              $awalBaru['tahun'] = (int) val('SELECT MAX(tahun) FROM sirkat_ref_program_kegiatan', [], 0)
                                   ?: (int) date('Y');
          } else {
              $awalBaru['prioritas'] = 'P3';
          }
        ?>
        <button type="button" class="btn btn-utama btn-kecil"
                onclick='bukaAcuan(<?= json_encode($tab) ?>, <?= json_encode($awalBaru,
                    JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
          <?= ikon('tambah', 14) ?> Tambah Baris
        </button>
      <?php endif; ?>
    </form>
  </div>

  <div class="kartu-isi rapat">
  <?php
  if ($tab === 'indikator'):
      $sql = 'SELECT * FROM sirkat_ref_indikator WHERE 1';
      $par = [];
      if ($cari !== '') {
          $sql .= ' AND (kode LIKE ? OR indikator LIKE ? OR pic LIKE ? OR target LIKE ?)';
          $s = '%' . $cari . '%';
          array_push($par, $s, $s, $s, $s);
      }
      if (!empty($_GET['pri'])) {
          $sql .= ' AND prioritas = ?';
          $par[] = $_GET['pri'];
      }
      if (!empty($_GET['milik']) && unit_id()) {
          $sql .= ' AND (pic = ? OR kode LIKE "NR.%")';
          $par[] = peran_renop(unit_get((int) unit_id()));
      }
      $jumlah = (int) val('SELECT COUNT(*) FROM (' . $sql . ') t', $par, 0);
      $daftar = rows($sql . ' ORDER BY urut_prioritas, kode' . $batasHal($jumlah), $par);
  ?>
    <div class="tabel-bungkus">
      <table class="tabel">
        <thead>
          <tr>
            <th style="width:130px">Kode Renop</th>
            <th style="width:110px">Sumber</th>
            <th style="min-width:330px">Indikator</th>
            <th style="min-width:150px">Target</th>
            <th style="min-width:200px">Penanggung Jawab (PIC)</th>
            <th class="ctr">Prioritas</th>
            <?php if ($bolehUbahAcuan): ?><th style="width:54px"></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($daftar as $i): ?>
          <tr>
            <td><b><?= e($i['kode']) ?></b></td>
            <td class="lemah"><?= e($i['strategis']) ?></td>
            <td><?= e($i['indikator']) ?></td>
            <td><?= e($i['target']) ?></td>
            <td><?= e($i['pic']) ?></td>
            <td class="ctr">
              <span class="lc <?= kelas_prioritas($i['prioritas']) ?>"><?= e($i['prioritas']) ?></span>
            </td>
            <?php if ($bolehUbahAcuan): ?>
              <td class="ctr">
                <button type="button" class="btn btn-garis btn-kecil" style="padding:3px 7px"
                        title="Sunting indikator"
                        onclick='bukaAcuan("indikator", <?= json_encode([
                            'id'        => (int) $i['id'],
                            'kode'      => $i['kode'],
                            'strategis' => $i['strategis'],
                            'indikator' => $i['indikator'],
                            'target'    => $i['target'],
                            'pic'       => $i['pic'],
                            'prioritas' => $i['prioritas'],
                            'dipakai'   => (int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE kode_renop = ?',
                                                     [$i['kode']], 0),
                        ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                  <?= ikon('sunting', 14) ?>
                </button>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftar): ?>
          <tr><td colspan="<?= $bolehUbahAcuan ? 7 : 6 ?>" class="kosong">Tidak ada indikator yang cocok.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  <?php
  elseif ($tab === 'sbm'):
      [$where, $par] = $saringSbm($_GET);
      $sql    = 'SELECT * FROM sirkat_ref_sbm WHERE 1' . $where;
      $jumlah = (int) val('SELECT COUNT(*) FROM (' . $sql . ') t', $par, 0);

      $pakaiSbm = [];
      foreach (rows('SELECT sbm_id, COUNT(*) n FROM sirkat_rab_item WHERE sbm_id IS NOT NULL GROUP BY sbm_id') as $pk) {
          $pakaiSbm[(int) $pk['sbm_id']] = (int) $pk['n'];
      }

      $aksiSbm = static function (array $s) use ($pakaiSbm): string {
          $data = json_encode([
              'id'               => (int) $s['id'],
              'kode'             => $s['kode'],
              'kategori'         => $s['kategori'],
              'program_kegiatan' => $s['program_kegiatan'],
              'kelompok'         => $s['kelompok'],
              'uraian'           => $s['uraian'],
              'satuan'           => $s['satuan'],
              'harga'            => (float) $s['harga'],
              'dipakai'          => $pakaiSbm[(int) $s['id']] ?? 0,
          ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);
          return '<button type="button" class="btn btn-garis btn-kecil" style="padding:3px 7px"'
               . ' title="Sunting item SBM" aria-label="Sunting item SBM"'
               . " onclick='bukaAcuan(\"sbm\", " . $data . ")'>" . ikon('sunting', 14) . '</button> '
               . '<form method="post" style="display:inline">' . csrf_field()
               . '<input type="hidden" name="op" value="duplikat_sbm">'
               . '<input type="hidden" name="id" value="' . (int) $s['id'] . '">'
               . '<input type="hidden" name="kembali" value="' . e($_SERVER['REQUEST_URI'] ?? '') . '">'
               . '<button type="submit" class="btn btn-garis btn-kecil" style="padding:3px 7px"'
               . ' title="Duplikat item ini (salinan diletakkan tepat di bawahnya)" aria-label="Duplikat item SBM">'
               . ikon('salin', 14) . '</button></form>';
      };

      $tautTampil = static fn(string $t): string => base_url('index.php?' . http_build_query(array_filter([
          'h' => 'referensi', 'tab' => 'sbm', 'tampil' => $t === 'tabel' ? 'tabel' : '',
          'q' => $cari, 'kelompok' => (string) ($_GET['kelompok'] ?? ''),
          'pp' => $ppMinta !== 50 ? (string) $ppMinta : '',
      ], static fn($v) => $v !== '')));
  ?>
        <div class="bar-tampilan">
      <span class="kecil lemah">Tampilan</span>
      <span class="pilih-tampilan" role="group" aria-label="Pilihan tampilan">
        <a class="btn btn-kecil <?= $tampilSbm === 'pohon' ? 'btn-utama' : 'btn-garis' ?>"
           href="<?= e($tautTampil('pohon')) ?>">Bertingkat</a>
        <a class="btn btn-kecil <?= $tampilSbm === 'tabel' ? 'btn-utama' : 'btn-garis' ?>"
           href="<?= e($tautTampil('tabel')) ?>">Tabel</a>
      </span>
      <span class="utilitas dorong-kanan">
        <?php if ($tampilSbm === 'pohon' && $jumlah > 0): ?>
          <button type="button" class="btn btn-garis btn-kecil" data-pohon="buka">Buka semua</button>
          <button type="button" class="btn btn-garis btn-kecil" data-pohon="tutup">Tutup semua</button>
        <?php endif; ?>
                <a class="btn btn-cetak btn-kecil" target="_blank"
           href="<?= e(base_url('export/sbm-pdf.php?' . http_build_query(array_filter([
               'q' => $cari, 'kelompok' => (string) ($_GET['kelompok'] ?? ''),
           ], static fn($v) => $v !== '')))) ?>"><?= ikon('cetak', 15) ?> Cetak PDF</a>
      </span>
    </div>

  <?php if ($tampilSbm === 'pohon'):
      $daftar = rows($sql . ' ORDER BY kelompok, kategori, kode', $par);
      $pohon  = [];
      foreach ($daftar as $s) {
          $kel = trim((string) $s['kelompok']) !== '' ? trim((string) $s['kelompok']) : '(Tanpa kelompok biaya)';
          $coa = trim((string) $s['kategori']) !== '' ? trim((string) $s['kategori']) : '(Tanpa akun COA)';
          $pohon[$kel][$coa][] = $s;
      }
      $bukaSemua = $cari !== '' || !empty($_GET['kelompok']);
      $kodeBerikut = $kodeSbmBerikut();
  ?>
    <div class="pohon-sbm" id="pohonSbm" data-paksa-buka="<?= $bukaSemua ? '1' : '0' ?>">
      <?php if (!$pohon): ?>
        <div class="kosong">Tidak ada item yang cocok.</div>
      <?php endif; ?>
      <?php foreach ($pohon as $kel => $daftarCoa):
            $jmlKel  = array_sum(array_map('count', $daftarCoa));
            $adaBaru = $baruId && in_array($baruId, array_map('intval', array_column(array_merge(...array_values($daftarCoa)), 'id')), true);
      ?>
        <details class="pohon-kelompok" data-kunci="<?= e('k:' . $kel) ?>"<?= $bukaSemua || $adaBaru ? ' open' : '' ?>>
          <summary>
            <span class="pohon-judul"><?= e($kel) ?></span>
            <span class="pohon-info"><?= count($daftarCoa) ?> akun COA · <b><?= angka($jmlKel) ?></b> item</span>
          </summary>
          <div class="pohon-isi">
            <?php foreach ($daftarCoa as $coa => $item):
                  $kodeCoa = preg_match('/^(\d{3,20})\s*-\s*(.+)$/u', $coa, $m) ? $m[1] : '';
                  $namaCoa = $kodeCoa !== '' ? $m[2] : $coa;
                  $coaBaru = $baruId && in_array($baruId, array_map('intval', array_column($item, 'id')), true);
            ?>
              <details class="pohon-coa" data-kunci="<?= e('c:' . $kel . '|' . $coa) ?>"<?= $bukaSemua || $coaBaru ? ' open' : '' ?>>
                <summary>
                  <?php if ($kodeCoa !== ''): ?><code class="pohon-kode"><?= e($kodeCoa) ?></code><?php endif; ?>
                  <span class="pohon-judul"><?= e($namaCoa) ?></span>
                  <?php if (stripos($coa, 'AT COST') !== false): ?><span class="lc lc-kuning">diisi manual</span><?php endif; ?>
                  <span class="pohon-info"><b><?= angka(count($item)) ?></b> item</span>
                </summary>
                <table class="tabel padat pohon-tabel">
                  <colgroup>
                    <col><col style="width:120px"><col style="width:140px">
                    <?php if ($bolehUbahAcuan): ?><col style="width:96px"><?php endif; ?>
                  </colgroup>
                  <thead>
                    <tr>
                      <th>Keterangan Kegiatan</th>
                      <th>Satuan</th>
                      <th class="num">Tarif Biaya</th>
                      <?php if ($bolehUbahAcuan): ?><th class="ctr">Aksi</th><?php endif; ?>
                    </tr>
                  </thead>
                  <tbody>
                  <?php foreach ($item as $s):
                        $atCost = stripos((string) $s['kategori'], 'AT COST') !== false; ?>
                    <tr id="sbm-<?= (int) $s['id'] ?>"<?= (int) $s['id'] === $baruId ? ' class="baris-baru"' : '' ?>>
                      <td>
                        <?= e($s['uraian']) ?>
                        <?php if (trim((string) $s['program_kegiatan']) !== ''): ?>
                          <span class="pohon-program">Program: <?= e($s['program_kegiatan']) ?></span>
                        <?php endif; ?>
                      </td>
                      <td><?= e($s['satuan'] ?: '—') ?></td>
                      <td class="num">
                        <?= $atCost
                              ? '<span class="lc lc-kuning">diisi manual</span>'
                              : '<b>' . rupiah($s['harga']) . '</b>' ?>
                      </td>
                      <?php if ($bolehUbahAcuan): ?><td class="ctr nowrap"><?= $aksiSbm($s) ?></td><?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (!array_filter($item, static fn($x) => stripos((string) $x['kategori'], 'AT COST') !== false)): ?>
                    <tr class="baris-otomatis">
                      <td>AT COST / di luar standar - <?= e($namaCoa) ?>
                        <span class="pohon-program">Tersedia otomatis pada formulir Rincian Anggaran; satuan dan harga diisi sendiri oleh unit.</span></td>
                      <td>—</td>
                      <td class="num"><span class="lc lc-kuning">diisi manual</span></td>
                      <?php if ($bolehUbahAcuan): ?><td class="ctr"><span class="lc lc-kuning">otomatis</span></td><?php endif; ?>
                    </tr>
                  <?php endif; ?>
                  </tbody>
                </table>
                <?php if ($bolehUbahAcuan): ?>
                                    <button type="button" class="btn btn-garis btn-kecil pohon-tambah"
                          onclick='bukaAcuan("sbm", <?= json_encode([
                              'id' => 0, 'kode' => $kodeBerikut, 'kelompok' => $kel === '(Tanpa kelompok biaya)' ? '' : $kel,
                              'kategori' => $coa === '(Tanpa akun COA)' ? '' : $coa,
                          ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                    <?= ikon('tambah', 13) ?> Item pada akun ini
                  </button>
                <?php endif; ?>
              </details>
            <?php endforeach; ?>
          </div>
        </details>
      <?php endforeach; ?>
    </div>

  <?php else:
      $daftar = rows($sql . ' ORDER BY kode' . $batasHal($jumlah), $par);
  ?>
    <div class="tabel-bungkus">
      <table class="tabel">
        <thead>
                              <tr>
                        <th style="min-width:200px">Kode COA dan Nama</th>
            <th style="min-width:200px">Nama Program Kegiatan</th>
            <th style="min-width:180px">Kelompok Biaya</th>
            <th style="min-width:260px">Keterangan Kegiatan</th>
            <th>Satuan</th>
            <th class="num">Tarif Biaya</th>
            <?php if ($bolehUbahAcuan): ?><th class="ctr" style="width:92px">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($daftar as $s):
              $atCost = stripos($s['kategori'], 'AT COST') !== false; ?>
          <tr id="sbm-<?= (int) $s['id'] ?>"<?= (int) $s['id'] === $baruId ? ' class="baris-baru"' : '' ?>>
            <td class="lemah"><?= e($s['kategori']) ?></td>
            <td class="lemah"><?= e($s['program_kegiatan'] ?: '—') ?></td>
            <td><?= e($s['kelompok']) ?></td>
            <td><?= e($s['uraian']) ?></td>
            <td><?= e($s['satuan'] ?: '—') ?></td>
            <td class="num">
              <?= $atCost
                    ? '<span class="lc lc-kuning">diisi manual</span>'
                    : '<b>' . rupiah($s['harga']) . '</b>' ?>
            </td>
            <?php if ($bolehUbahAcuan): ?>
              <td class="ctr nowrap"><?= $aksiSbm($s) ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftar): ?>
          <tr><td colspan="<?= $bolehUbahAcuan ? 7 : 6 ?>" class="kosong">Tidak ada item yang cocok.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php
  else:
      $jenjang = static function (string $kode): int {
          if (!preg_match('/^\d{6}$/', $kode)) {
              return 0;
          }
          if (substr($kode, 4, 2) !== '00') {
              return 3;
          }
          if (substr($kode, 2, 2) !== '00') {
              return 2;
          }
          if (substr($kode, 1, 1) !== '0') {
              return 1;
          }
          return 0;
      };
      $namaJenjang = ['Program', 'Kegiatan', 'Sub Kegiatan', 'Rincian'];

      $sql = 'SELECT * FROM sirkat_ref_program_kegiatan WHERE 1';
      $par = [];
      if ($cari !== '') {
          $sql .= ' AND (kode LIKE ? OR nama LIKE ?)';
          $s = '%' . $cari . '%';
          array_push($par, $s, $s);
      }
      if (!empty($_GET['induk'])) {
          $sql .= ' AND LEFT(kode, 1) = ?';
          $par[] = substr((string) $_GET['induk'], 0, 1);
      }
      $jumlah = (int) val('SELECT COUNT(*) FROM (' . $sql . ') t', $par, 0);
      $daftar = rows($sql . ' ORDER BY kode' . $batasHal($jumlah), $par);
  ?>
    <div class="tabel-bungkus">
      <table class="tabel">
        <thead>
          <tr>
            <th class="ctr" style="width:96px">Tahun Anggaran</th>
            <th style="width:120px">Kode Program</th>
            <th style="min-width:420px">Nama Program dan Kegiatan</th>
            <th style="width:130px">Jenjang</th>
            <?php if ($bolehUbahAcuan): ?><th style="width:54px"></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($daftar as $p):
              $lapis = $jenjang((string) $p['kode']); ?>
          <tr>
            <td class="ctr"><?= e((string) $p['tahun']) ?></td>
            <td><b><?= e($p['kode']) ?></b></td>
            <td>
              <span style="display:inline-block;padding-left:<?= $lapis * 17 ?>px">
                <?= $lapis <= 1 ? '<b>' . e($p['nama']) . '</b>' : e($p['nama']) ?>
              </span>
            </td>
            <td class="kecil lemah"><?= e($namaJenjang[$lapis]) ?></td>
            <?php if ($bolehUbahAcuan): ?>
              <td class="ctr">
                <button type="button" class="btn btn-garis btn-kecil" style="padding:3px 7px"
                        title="Sunting program kegiatan"
                        onclick='bukaAcuan("program", <?= json_encode([
                            'id'      => (int) $p['id'],
                            'kode'    => $p['kode'],
                            'tahun'   => (int) $p['tahun'],
                            'nama'    => $p['nama'],
                            'dipakai' => (int) val('SELECT COUNT(*) FROM sirkat_ref_sbm WHERE program_kegiatan LIKE ?',
                                                   ['%' . $p['kode'] . ' - %'], 0),
                        ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                  <?= ikon('sunting', 14) ?>
                </button>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftar): ?>
          <tr><td colspan="<?= $bolehUbahAcuan ? 5 : 4 ?>" class="kosong">Tidak ada program atau kegiatan yang cocok.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  </div>

  <?php
  $totalHal = max(1, (int) ceil($jumlah / $perHal));
  if ($jumlah > min(array_filter($pilihanPerHal)) && !($tab === 'sbm' && $tampilSbm === 'pohon')):
      $param = array_filter([
          'h'        => 'referensi',
          'tab'      => $tab,
          'q'        => $cari,
          'pri'      => (string) ($_GET['pri'] ?? ''),
          'kelompok' => (string) ($_GET['kelompok'] ?? ''),
          'induk'    => (string) ($_GET['induk'] ?? ''),
          'milik'    => !empty($_GET['milik']) ? '1' : '',
          'tampil'   => $tab === 'sbm' && $tampilSbm === 'tabel' ? 'tabel' : '',
          'pp'       => $ppMinta !== 50 ? (string) $ppMinta : '',
      ], static fn($v) => $v !== '');
      $tautHal = static fn(int $n): string => base_url('index.php?' . http_build_query($param + ['hal' => $n]));
      $tersembunyi = static function (array $p): string {
          $h = '';
          foreach ($p as $k => $v) {
              $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
          }
          return $h;
      };

      $nomor = array_unique(array_merge([1, $totalHal], range(max(1, $halaman - 2), min($totalHal, $halaman + 2))));
      sort($nomor);
  ?>
  <div class="paginasi">
    <span class="kecil lemah">
      Menampilkan <b><?= angka($jumlah ? $offset + 1 : 0) ?>–<?= angka(min($offset + $perHal, $jumlah)) ?></b>
      dari <b><?= angka($jumlah) ?></b> data
    </span>

    <?php if ($totalHal > 1): ?>
      <nav class="paginasi-nav" aria-label="Navigasi halaman">
        <a class="btn btn-garis btn-kecil<?= $halaman <= 1 ? ' mati' : '' ?>" href="<?= e($tautHal(1)) ?>"
           title="Halaman pertama" aria-label="Halaman pertama">«</a>
        <a class="btn btn-garis btn-kecil<?= $halaman <= 1 ? ' mati' : '' ?>" href="<?= e($tautHal(max(1, $halaman - 1))) ?>"
           title="Halaman sebelumnya" aria-label="Halaman sebelumnya"><?= ikon('kiri', 14) ?></a>
        <?php $sebelum = 0; foreach ($nomor as $n): ?>
          <?php if ($n - $sebelum > 1): ?><span class="elipsis">…</span><?php endif; ?>
          <a class="btn btn-kecil <?= $n === $halaman ? 'btn-utama' : 'btn-garis' ?>" href="<?= e($tautHal($n)) ?>"
             <?= $n === $halaman ? 'aria-current="page"' : '' ?>><?= $n ?></a>
        <?php $sebelum = $n; endforeach; ?>
        <a class="btn btn-garis btn-kecil<?= $halaman >= $totalHal ? ' mati' : '' ?>" href="<?= e($tautHal(min($totalHal, $halaman + 1))) ?>"
           title="Halaman berikutnya" aria-label="Halaman berikutnya"><?= ikon('kanan', 14) ?></a>
        <a class="btn btn-garis btn-kecil<?= $halaman >= $totalHal ? ' mati' : '' ?>" href="<?= e($tautHal($totalHal)) ?>"
           title="Halaman terakhir" aria-label="Halaman terakhir">»</a>
      </nav>

      <form method="get" class="paginasi-ke">
        <?= $tersembunyi($param) ?>
        <label class="kecil lemah" for="keHal">Ke halaman</label>
        <input type="number" id="keHal" name="hal" min="1" max="<?= $totalHal ?>" value="<?= $halaman ?>">
        <span class="kecil lemah">/ <?= $totalHal ?></span>
        <button type="submit" class="btn btn-garis btn-kecil">Buka</button>
      </form>
    <?php endif; ?>

    <form method="get" class="paginasi-per">
      <?= $tersembunyi(array_diff_key($param, ['pp' => 1])) ?>
      <label class="kecil lemah" for="perHal">Tampilkan</label>
      <select id="perHal" name="pp" onchange="this.form.submit()">
        <?php foreach ($pilihanPerHal as $pp): ?>
          <option value="<?= $pp ?>" <?= $pp === $ppMinta ? 'selected' : '' ?>><?= $pp > 0 ? $pp : 'Semua' ?></option>
        <?php endforeach; ?>
      </select>
      <span class="kecil lemah">baris</span>
    </form>
  </div>
  <?php endif; ?>
</div>

<?php if ($bolehUbahAcuan): ?>
<div class="tirai" id="tiraiAcuan">
  <div class="modal">
    <form method="post" id="formAcuan">
      <?= csrf_field() ?>
      <input type="hidden" name="op" id="acuanOp" value="">
      <input type="hidden" name="id" id="acuanId" value="0">
      <input type="hidden" name="kembali" value="<?= e($_SERVER['REQUEST_URI'] ?? base_url('index.php?h=referensi')) ?>">

      <div class="modal-kepala">
        <h2 id="acuanJudul">Sunting Acuan</h2>
        <button type="button" class="tutup" onclick="tutupAcuan()" aria-label="Tutup"><?= ikon('tutup', 17) ?></button>
      </div>

      <div class="modal-isi">
        <div class="notif notif-warn mb12" id="acuanPakai" style="display:none">
          <div id="acuanPakaiTeks"></div>
        </div>

        <div class="form-baris">
          <label class="fl" for="acuanKode">Kode <span class="wajib" id="acuanKodeWajib">*</span></label>
          <input type="text" id="acuanKode" name="kode" maxlength="40" class="isi-unit">
          <div class="kecil lemah" id="acuanKodeBantu" style="margin-top:4px"></div>
        </div>

        <div class="acuan-program">
          <div class="form-grid" style="grid-template-columns:140px 1fr;gap:14px">
            <div>
              <label class="fl" for="acuanTahun">Tahun Anggaran <span class="wajib">*</span></label>
              <input type="number" id="acuanTahun" name="tahun" min="2000" max="2100" class="isi-unit">
            </div>
            <div>
              <label class="fl" for="acuanNama">Nama Program / Kegiatan <span class="wajib">*</span></label>
              <input type="text" id="acuanNama" name="nama" maxlength="255" class="isi-unit">
            </div>
          </div>
        </div>

        <div class="acuan-indikator">
          <div class="form-baris">
            <label class="fl" for="acuanStrategis">Sumber / Sasaran Strategis</label>
            <input type="text" id="acuanStrategis" name="strategis" maxlength="120" class="isi-unit">
          </div>
          <div class="form-baris">
            <label class="fl" for="acuanIndikator">Rumusan Indikator</label>
            <textarea id="acuanIndikator" name="indikator" rows="3" class="isi-unit"></textarea>
          </div>
          <div class="form-baris">
            <label class="fl" for="acuanTarget">Target</label>
            <input type="text" id="acuanTarget" name="target" maxlength="255" class="isi-unit">
          </div>
          <div class="form-baris">
            <label class="fl" for="acuanPic">Penanggung Jawab (PIC)</label>
            <input type="text" id="acuanPic" name="pic" maxlength="190" class="isi-unit" list="daftarPic">
                        <datalist id="daftarPic">
              <?php
                $pic = array_unique(array_merge(
                    array_column(rows("SELECT DISTINCT pic FROM sirkat_ref_indikator WHERE pic <> ''"), 'pic'),
                    array_column(rows("SELECT DISTINCT COALESCE(NULLIF(peran_renop, ''), nama) AS p FROM sirkat_unit WHERE aktif = 1"), 'p')
                ));
                usort($pic, 'strnatcasecmp');
                foreach ($pic as $p): ?>
                <option value="<?= e($p) ?>">
              <?php endforeach; ?>
            </datalist>
            <div class="kecil lemah" style="margin-top:4px">
              Harus sama persis dengan <b>PIC di Renop</b> unit yang memakainya, misalnya
              <i>Wakil Dekan I</i> atau <i>Dekan</i>.
            </div>
          </div>
          <div class="form-baris">
            <label class="fl" for="acuanPrioritas">Lapisan Prioritas</label>
            <select id="acuanPrioritas" name="prioritas" class="isi-unit">
              <?php foreach (PRIORITAS as $k => $v): ?>
                <option value="<?= e($k) ?>"><?= e($v['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="acuan-sbm">
          <div class="form-baris">
            <label class="fl" for="acuanKategori">Kode COA dan Nama</label>
            <input type="text" id="acuanKategori" name="kategori" maxlength="255" class="isi-unit"
                   list="daftarCoa" placeholder="mis. 5110200 - Honor Dosen">
            <datalist id="daftarCoa">
              <?php foreach (array_column(rows(
                      'SELECT DISTINCT kategori FROM sirkat_ref_sbm WHERE kategori <> "" ORDER BY kategori'
                    ), 'kategori') as $k): ?>
                <option value="<?= e($k) ?>">
              <?php endforeach; ?>
            </datalist>
          </div>
          <div class="form-baris">
            <label class="fl" for="acuanProgramKeg">Nama Program Kegiatan</label>
            <input type="text" id="acuanProgramKeg" name="program_kegiatan" maxlength="255" class="isi-unit"
                   list="daftarProgramKeg" placeholder="Pilih dari daftar Program Kegiatan">
            <datalist id="daftarProgramKeg">
              <?php foreach (rows(
                      'SELECT DISTINCT COALESCE(NULLIF(label, ""), CONCAT(kode, " - ", nama)) AS l
                         FROM sirkat_ref_program_kegiatan ORDER BY kode') as $pk): ?>
                <option value="<?= e($pk['l']) ?>">
              <?php endforeach; ?>
            </datalist>
          </div>
          <div class="form-baris">
            <label class="fl" for="acuanKelompok">Kelompok Biaya <span class="wajib">*</span></label>
            <input type="text" id="acuanKelompok" name="kelompok" maxlength="80" class="isi-unit"
                   list="daftarKelompok">
            <datalist id="daftarKelompok">
              <?php foreach (array_column(rows(
                      'SELECT DISTINCT kelompok FROM sirkat_ref_sbm WHERE kelompok <> "" ORDER BY kelompok'
                    ), 'kelompok') as $k): ?>
                <option value="<?= e($k) ?>">
              <?php endforeach; ?>
            </datalist>
          </div>
          <div class="form-baris">
            <label class="fl" for="acuanUraian">Keterangan Kegiatan <span class="wajib">*</span></label>
            <textarea id="acuanUraian" name="uraian" rows="3" maxlength="500" class="isi-unit"></textarea>
          </div>
          <div class="form-grid" style="grid-template-columns:1fr 1.2fr;gap:14px">
            <div>
              <label class="fl" for="acuanSatuan">Satuan</label>
              <input type="text" id="acuanSatuan" name="satuan" maxlength="40" class="isi-unit">
            </div>
            <div>
              <label class="fl" for="acuanHarga">Tarif Biaya (Rp)</label>
              <input type="number" step="any" min="0" id="acuanHarga" name="harga" class="isi-unit">
            </div>
          </div>
        </div>
      </div>

      <div class="modal-kaki">
                <button type="button" class="btn btn-bahaya" id="acuanHapus" onclick="hapusAcuan()"
                style="margin-right:auto;display:none"><?= ikon('hapus', 15) ?> Hapus</button>
        <button type="button" class="btn btn-garis" onclick="tutupAcuan()">Batal</button>
        <button type="submit" class="btn btn-utama" id="acuanSimpan">Simpan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

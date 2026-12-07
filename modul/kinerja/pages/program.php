<?php
if (!program_punya_menu()) {
    tolak_akses();
}
$saya = uid();
$tabProgram = ($_GET['tab'] ?? '') === 'monitor' ? 'monitor' : 'ringkasan';
$periodeRkat = program_periode();
$unitMilik = program_unit_sirkat();
$fUnit = (int) ($_GET['unit'] ?? 0);
if ($fUnit && !isset($unitMilik[$fUnit])) {
    $fUnit = 0;
}
// Administrator melihat seluruh universitas: tampilkan per unit agar daftarnya tidak terlalu panjang
if (!$fUnit && program_admin() && $unitMilik) {
    $fUnit = (int) array_key_first($unitMilik);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = post('op');
    $kembali = (int) post('unit') ? ['unit' => (int) post('unit')] : [];

    if ($op === 'bagikan') {
        $programId = (int) post('program_id');
        if (!program_boleh_bagikan($programId)) {
            tolak_akses();
        }
        $uraian = mb_substr(trim(post_teks('uraian')), 0, 1000);
        $tenggat = tanggal_sah(post('tenggat')) ? post('tenggat') : null;
        $sah = array_map('intval', array_column(program_calon_penerima(), 'id'));
        $dipilih = array_intersect(array_map('intval', (array) ($_POST['penerima'] ?? [])), $sah);
        if (!$dipilih || $uraian === '') {
            flash('Pilih minimal satu bawahan dan isi uraian pekerjaannya.', 'galat');
        } else {
            foreach ($dipilih as $idPenerima) {
                q('INSERT INTO kinerja_tugas_program (sirkat_program_id, pemberi_id, penerima_id, uraian, tenggat) VALUES (?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE pemberi_id = VALUES(pemberi_id), uraian = VALUES(uraian), tenggat = VALUES(tenggat), diubah = NOW(), dilihat_pada = NULL',
                  [$programId, $saya, $idPenerima, $uraian, $tenggat]);
            }
            catat_log('bagikan_program', 'program', $programId, count($dipilih) . ' orang');
            flash('Pekerjaan dibagikan kepada ' . count($dipilih) . ' orang.');
        }
    } elseif ($op === 'ubah_tugas') {
        $tg = row('SELECT * FROM kinerja_tugas_program WHERE id = ?', [(int) post('id')]);
        if (!$tg || !((int) $tg['pemberi_id'] === $saya || program_admin())) {
            tolak_akses();
        }
        $baru = (int) post('penerima_id');
        $uraian = mb_substr(trim(post_teks('uraian')), 0, 1000);
        $tenggat = tanggal_sah(post('tenggat')) ? post('tenggat') : null;
        $ganti = $baru !== (int) $tg['penerima_id'];
        if ($uraian === '' || !$baru || ($ganti && !in_array($baru, array_map('intval', array_column(program_calon_penerima(), 'id')), true))) {
            flash('Pilih orang yang ditugaskan dan isi uraian pekerjaannya.', 'galat');
        } elseif ($ganti && val('SELECT 1 FROM kinerja_tugas_program WHERE sirkat_program_id = ? AND penerima_id = ?', [$tg['sirkat_program_id'], $baru])) {
            flash('Orang itu sudah mendapat pekerjaan pada program ini.', 'galat');
        } elseif ($ganti || $uraian !== $tg['uraian'] || $tenggat !== $tg['tenggat']) {
            // orang baru mulai dari status "Baru"; penerima diberi tahu lagi
            q('UPDATE kinerja_tugas_program SET penerima_id = ?, uraian = ?, tenggat = ?, status = ?, diubah = NOW(), dilihat_pada = NULL WHERE id = ?',
              [$baru, $uraian, $tenggat, $ganti ? 'baru' : $tg['status'], $tg['id']]);
            catat_log('ubah_tugas_program', 'program', (int) $tg['sirkat_program_id'], $ganti ? 'ganti penerima' : 'ubah uraian/tenggat');
            flash($ganti ? 'Orang yang ditugaskan sudah diganti.' : 'Pembagian pekerjaan diperbarui.');
        }
    } elseif ($op === 'status' || $op === 'cabut') {
        $tg = row('SELECT * FROM kinerja_tugas_program WHERE id = ?', [(int) post('id')]);
        if (!$tg) {
            tolak_akses();
        }
        $pemberi = (int) $tg['pemberi_id'] === $saya || program_admin();
        if ($op === 'cabut') {
            if (!$pemberi) {
                tolak_akses();
            }
            q('DELETE FROM kinerja_tugas_program WHERE id = ?', [$tg['id']]);
            catat_log('cabut_tugas_program', 'program', (int) $tg['sirkat_program_id'], '');
            flash('Pembagian pekerjaan dibatalkan.');
        } else {
            if (!$pemberi && (int) $tg['penerima_id'] !== $saya) {
                tolak_akses();
            }
            if (array_key_exists(post('status'), STATUS_TUGAS_PROGRAM)) {
                q('UPDATE kinerja_tugas_program SET status = ?, diubah = NOW() WHERE id = ?', [post('status'), $tg['id']]);
                flash('Status pekerjaan diperbarui.');
            }
        }
    }
    kembali_ke('program', $kembali);
}

$tugas = program_tugas_saya();
program_tandai_dilihat($saya); // membuka halaman ini = pemberitahuannya sudah dilihat
$program = program_dimiliki($fUnit);
$semula = count($program);
// saringan sama seperti menu Ringkasan SIRKAT: kata kunci dan rentang tanggal pelaksanaan
$cari = trim((string) ($_GET['q'] ?? ''));
$dari = tanggal_sah((string) ($_GET['dari'] ?? '')) ? $_GET['dari'] : '';
$sampai = tanggal_sah((string) ($_GET['sampai'] ?? '')) ? $_GET['sampai'] : '';
$tersaring = $cari !== '' || $dari !== '' || $sampai !== '';
$rincian = program_rincian(array_map('intval', array_column($program, 'id')));
if ($cari !== '') {
    $kunci = mb_strtolower($cari);
    $bagiCari = program_pembagian(array_map('intval', array_column($program, 'id')));
    $program = array_values(array_filter($program, static function (array $p) use ($kunci, $rincian, $bagiCari): bool {
        $teks = [$p['kode_renop'], $p['kode_program'], $p['program'], $p['baseline'], $p['mekanisme'], $p['kpi'], $p['indikator_keluaran'], $p['pic_program']];
        foreach ($rincian[(int) $p['id']]['grup'] ?? [] as $g) {
            $teks = array_merge($teks, array_column($g['item'], 'uraian'));
        }
        $teks = array_merge($teks, array_column($bagiCari[(int) $p['id']] ?? [], 'penerima_nama'));
        return str_contains(mb_strtolower(implode("\n", $teks)), $kunci);
    }));
}
if ($dari !== '' || $sampai !== '') {
    $program = array_values(array_filter($program, static function (array $p) use ($dari, $sampai): bool {
        foreach (array_filter(explode(',', (string) $p['tanggal_semua'])) as $t) {
            if (($dari === '' || $t >= $dari) && ($sampai === '' || $t <= $sampai)) {
                return true;
            }
        }
        return false;
    }));
}
$perUnit = [];
foreach ($program as $p) {
    $perUnit[$p['unit_nama']][] = $p;
}
$ids = array_map('intval', array_column($program, 'id'));
$pembagian = program_pembagian($ids);
$pekerjaan = program_pekerjaan($ids);
$pekerjaanTugas = program_pekerjaan(array_map('intval', array_column($tugas, 'sirkat_program_id')));
$calon = program_calon_penerima();
// program yang memang tersedia di formulir Catatan Harian pengguna ini
$bisaDicatat = [];
foreach (integrasi_program_pilihan((int) (user()['unit_id'] ?? 0)) as $daftarU) {
    $bisaDicatat += array_column($daftarU, null, 'id');
}
$subjudul = $periodeRkat['nama'] ?? '';

$tgl = static function (?string $t): string {
    return $t ? e(tanggal_pendek($t)) : '<span class="lemah">-</span>';
};
$isiBagikan = static function (int $programId, string $teks): string {
    return e(json_encode(['program_id' => $programId, 'judul_program' => $teks, 'uraian' => '', 'tenggat' => '']));
};
?>

<?php if ($tugas): ?>
<div class="kartu">
  <div class="kartu-kepala"><div><h2><?= ikon('kirim', 18) ?> Pekerjaan yang dibagikan kepada saya</h2><p class="ket"><?= count($tugas) ?> pekerjaan</p></div></div>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th class="kolom-no">No</th><th>Program RKAT</th><th>Pekerjaan</th><th>Dari</th><th>Tenggat</th><th class="tengah">Catatan</th><th>Status</th><th class="tengah">Status Selesai</th><th class="tengah">Link Dokumen</th><th class="kolom-aksi no-cetak">Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($tugas as $i => $t): $teks = $t['kode'] . ' — ' . $t['program']; ?>
      <tr>
        <td class="kolom-no"><?= $i + 1 ?></td>
        <td style="min-width:200px"><b><?= e($t['kode']) ?></b><span class="sub"><?= e($t['program']) ?></span>
          <?php if ($t['indikator_keluaran']): ?><span class="sub">Indikator: <?= e($t['indikator_keluaran']) ?></span><?php endif; ?></td>
        <td style="white-space:pre-line;min-width:160px"><?= e($t['uraian']) ?></td>
        <td class="kecil"><?= (int) $t['pemberi_id'] === $saya ? 'Dikerjakan sendiri' : e($t['pemberi_nama']) ?></td>
        <td class="nowrap"><?= $tgl($t['tenggat']) ?></td>
        <td class="tengah"><?= (int) $t['jml_kerja'] ?></td>
        <td>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="op" value="status"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
            <select name="status" data-auto-kirim aria-label="Status pekerjaan" style="min-width:124px">
              <?php foreach (STATUS_TUGAS_PROGRAM as $k => $d): ?><option value="<?= $k ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= e($d['label']) ?></option><?php endforeach; ?>
            </select>
          </form></td>
        <?php // selesai milik penerima ini: ditandai selesai dan catatannya sendiri sudah diverifikasi
        [$selStatus, $selDok] = program_sel_selesai([['status' => $t['status'], 'penerima_id' => $saya]],
            array_filter($pekerjaanTugas[(int) $t['sirkat_program_id']] ?? [], static fn($k) => (int) $k['pengguna_id'] === $saya)); ?>
        <td class="tengah"><?= $selStatus ?></td>
        <td class="tengah nowrap"><?= $selDok ?></td>
        <td class="no-cetak"><div class="aksi-baris">
          <?php if (can('kegiatan_isi')): ?><a class="btn btn-garis btn-kecil" href="<?= e(url('kegiatan', ['program' => (int) $t['sirkat_program_id']])) ?>"><?= ikon('catatan', 14) ?> Catat</a><?php endif; ?>
          <?php if ($calon): ?><button class="btn btn-garis btn-kecil" type="button" data-buka="tiraiBagikan" data-reset data-isi="<?= $isiBagikan((int) $t['sirkat_program_id'], $teks) ?>"><?= ikon('kirim', 14) ?> Bagikan</button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<?php if ($unitMilik): ?>
  <nav class="tab no-cetak">
    <a href="<?= e(url('program', array_filter(['unit' => $fUnit]))) ?>" class="<?= $tabProgram === 'ringkasan' ? 'aktif' : '' ?>"><?= ikon('catatan', 16) ?> Ringkasan RKAT</a>
    <a href="<?= e(url('program', array_filter(['tab' => 'monitor', 'unit' => $fUnit]))) ?>" class="<?= $tabProgram === 'monitor' ? 'aktif' : '' ?>"><?= ikon('evaluasi', 16) ?> Monitoring Pelaksanaan</a>
  </nav>
  <form method="get" class="saring no-cetak">
    <input type="hidden" name="h" value="program">
    <?php if ($tabProgram === 'monitor'): ?><input type="hidden" name="tab" value="monitor"><?php endif; ?>
    <?php if (count($unitMilik) > 1): ?>
    <div class="form-baris"><label class="fl">Unit penyusun RKAT</label>
      <select name="unit" data-auto-kirim>
        <?php if (!program_admin()): ?><option value="">Semua unit saya</option><?php endif; ?>
        <?php foreach (program_unit_per_induk($unitMilik) as $namaInduk => $daftarUnit): ?>
          <optgroup label="<?= e($namaInduk) ?>">
            <?php foreach ($daftarUnit as $idU => $namaU): ?><option value="<?= (int) $idU ?>" <?= $fUnit === (int) $idU ? 'selected' : '' ?>><?= e($namaU) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <div class="form-baris"><label class="fl" for="fCari">Cari</label>
      <input type="search" id="fCari" name="q" value="<?= e($cari) ?>" placeholder="Cari kode, program, PIC ..."></div>
    <div class="form-baris"><label class="fl" for="fDari">Dari tanggal</label><input type="date" id="fDari" name="dari" value="<?= e($dari) ?>"></div>
    <div class="form-baris"><label class="fl" for="fSampai">Sampai tanggal</label><input type="date" id="fSampai" name="sampai" value="<?= e($sampai) ?>"></div>
    <button class="btn btn-utama btn-kecil" type="submit"><?= ikon('cari', 14) ?> Terapkan</button>
    <?php if ($tersaring): ?><a class="btn btn-garis btn-kecil" href="<?= e(url('program', array_filter(['tab' => $tabProgram === 'monitor' ? 'monitor' : null, 'unit' => $fUnit]))) ?>">Tampilkan semua (<?= count($program) ?>/<?= $semula ?>)</a><?php endif; ?>
  </form>

  <?php if (!$program): ?>
    <div class="kartu"><?= sel_kosong($tersaring ? 'Tidak ada program yang cocok dengan saringan' : 'Belum ada program') ?></div>
  <?php endif; ?>

  <?php if ($tabProgram === 'monitor' && $program):
      $hariIni = date('Y-m-d');
      $pantau = [];
      $hitung = array_fill_keys(array_keys(STATUS_PELAKSANAAN), 0);
      foreach ($program as $p) {
          if ($p['status_komite'] === 'tolak') { continue; }
          $idP = (int) $p['id'];
          $st = program_status_pelaksanaan($pembagian[$idP] ?? [], $pekerjaan[$idP] ?? []);
          $hitung[$st]++;
          $pantau[] = $p + ['pelaksanaan' => $st];
      }
      $jumlah = count($pantau);
      $persen = $jumlah ? round($hitung['selesai'] / $jumlah * 100, 1) : 0;
      $fSt = array_key_exists($_GET['st'] ?? '', STATUS_PELAKSANAAN) ? $_GET['st'] : '';
      $tautSt = static function (string $st) use ($fUnit, $cari, $dari, $sampai): string {
          return url('program', array_filter(['tab' => 'monitor', 'unit' => $fUnit, 'q' => $cari, 'dari' => $dari, 'sampai' => $sampai, 'st' => $st]));
      };
  ?>
  <div class="kartu">
    <div class="kartu-kepala"><div><h2><?= ikon('evaluasi', 18) ?> Monitoring pelaksanaan program</h2>
      <p class="ket"><?= $hitung['selesai'] ?> dari <?= $jumlah ?> program selesai (<?= angka_ringkas($persen, 1) ?>%)<?= $hitung['menunggu'] ? ' · ' . $hitung['menunggu'] . ' menunggu verifikasi' : '' ?> · "Selesai" dihitung setelah catatannya diverifikasi atasan</p></div></div>
    <div style="padding:0 16px 12px">
      <progress max="100" value="<?= $persen ?>" style="width:100%;height:12px" aria-label="Persentase program selesai"></progress>
      <div class="no-cetak" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
        <a class="btn btn-kecil <?= $fSt === '' ? 'btn-utama' : 'btn-garis' ?>" href="<?= e($tautSt('')) ?>">Semua (<?= $jumlah ?>)</a>
        <?php foreach (STATUS_PELAKSANAAN as $k => $d): ?><a class="btn btn-kecil <?= $fSt === $k ? 'btn-utama' : 'btn-garis' ?>" href="<?= e($tautSt($k)) ?>"><?= e($d['label']) ?> (<?= $hitung[$k] ?>)</a><?php endforeach; ?>
      </div>
    </div>
    <div class="tabel-bungkus"><table class="tabel judul-tengah">
      <thead><tr><th class="kolom-no">No</th><th>Nama program</th><th>Jadwal</th><th>Pelaksana</th><th>Catatan harian</th><th>Status pelaksanaan</th><th>Link dokumen</th></tr></thead>
      <tbody>
      <?php $no = 0; foreach ($pantau as $p):
          if ($fSt !== '' && $p['pelaksanaan'] !== $fSt) { continue; }
          $idP = (int) $p['id'];
          $catatan = $pekerjaan[$idP] ?? [];
          $terverifikasi = count(array_filter($catatan, static fn($k) => $k['status'] === 'disetujui'));
          $jam = array_sum(array_map(static fn($k) => durasi_jam($k['jam_mulai'], $k['jam_selesai']), $catatan)); ?>
        <tr>
          <td class="kolom-no"><?= ++$no ?></td>
          <td style="min-width:240px;text-align:left"><?= e($p['program']) ?><span class="sub"><?= e($p['kode']) ?><?= !$fUnit && count($unitMilik) > 1 ? ' · ' . e($p['unit_nama']) : '' ?></span></td>
          <td class="tengah nowrap"><?= $tgl($p['mulai']) ?><?= $p['selesai'] && $p['selesai'] !== $p['mulai'] ? '<br>s.d. ' . $tgl($p['selesai']) : '' ?>
            <?php if ($p['selesai'] && $p['selesai'] < $hariIni && !in_array($p['pelaksanaan'], ['selesai', 'menunggu'], true)): ?><br><?= lencana('Lewat jadwal', 'merah') ?><?php endif; ?></td>
          <td style="min-width:200px;text-align:left"><?php foreach ($pembagian[$idP] ?? [] as $b): ?><div style="margin-bottom:3px"><?= e($b['penerima_nama']) ?> <?= lencana_dari(STATUS_TUGAS_PROGRAM, $b['status']) ?></div><?php endforeach; ?>
            <?= empty($pembagian[$idP]) ? '<span class="lemah">-</span>' : '' ?></td>
          <td style="min-width:200px;text-align:left"><?php if ($catatan): ?>
              <details><summary><?= count($catatan) ?> catatan · <?= $terverifikasi ?> terverifikasi · <?= angka_ringkas($jam, 1) ?> jam</summary>
                <?php foreach ($catatan as $k): ?><span class="sub"><b><?= e(tanggal_pendek($k['tanggal'])) ?></b> · <?= e($k['nama']) ?> · <?= e($k['judul']) ?> (<?= e(STATUS_KEGIATAN[$k['status']]['label'] ?? $k['status']) ?>)</span><?php endforeach; ?>
              </details>
            <?php else: ?><span class="lemah">Belum ada catatan</span><?php endif; ?></td>
          <td class="tengah"><?= lencana_dari(STATUS_PELAKSANAAN, $p['pelaksanaan']) ?>
            <?php if (can('kegiatan_isi') && isset($bisaDicatat[$idP]) && $p['pelaksanaan'] !== 'selesai'): ?><div class="no-cetak" style="margin-top:4px"><a class="btn btn-garis btn-kecil" href="<?= e(url('kegiatan', ['program' => $idP])) ?>"><?= ikon('catatan', 14) ?> Catat</a></div><?php endif; ?></td>
          <td class="tengah nowrap"><?= program_sel_selesai($pembagian[$idP] ?? [], $catatan)[1] ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$no): ?><tr><td colspan="7" class="tengah lemah">Tidak ada program dengan status ini.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <?php endif; ?>

  <?php foreach ($tabProgram === 'ringkasan' ? $perUnit : [] as $namaUnit => $daftarProgram): ?>
  <div class="kartu">
    <div class="kartu-kepala"><div><h2><?= ikon('catatan', 18) ?> Ringkasan RKAT · <?= e($namaUnit) ?></h2>
      <p class="ket"><?= count($daftarProgram) ?> program · data langsung dari SIRKAT</p></div></div>
    <div class="tabel-bungkus"><table class="tabel tabel-ringkasan">
      <thead><tr>
        <th>No</th><th>Kode Renop</th><th>Nama Program</th><th>Tahapan Aktivitas</th><th>PIC</th>
        <th>JWD (Jam)</th><th>Waktu<br>Pelaksanaan</th><th>Uraian Item Biaya</th><th title="Volume">Vol</th><th>Satuan</th>
        <th>Harga Satuan</th><th title="Frekwensi (Kegiatan)">Frek<br>(Keg.)</th><th>Jumlah</th><th>Dibagikan kepada</th><th>Status<br>Selesai</th><th>Link<br>Dokumen</th>
      </tr></thead>
      <tbody>
      <?php $total = 0.0; $ditolak = 0; $nilaiTolak = 0.0;
      foreach ($daftarProgram as $i => $p):
          $idP = (int) $p['id'];
          $rab = $rincian[$idP] ?? ['total' => 0.0, 'pakai_kegiatan' => false, 'grup' => []];
          $tolak = $p['status_komite'] === 'tolak';
          if ($tolak) { $ditolak++; $nilaiTolak += $rab['total']; } else { $total += $rab['total']; }
          $baris = [];
          foreach ($rab['grup'] as $g) {
              if ($rab['pakai_kegiatan']) {
                  $baris[] = ['jenis' => 'kegiatan', 'g' => $g];
              }
              foreach ($g['item'] as $n => $it) {
                  $baris[] = ['jenis' => 'item', 'no' => $n + 1, 'it' => $it];
              }
          }
          if (!$baris) { $baris[] = ['jenis' => 'kosong']; }
          $baris[] = ['jenis' => 'total'];
          $rentang = ' rowspan="' . count($baris) . '"';
          $kerja = $pekerjaan[$idP] ?? [];
          $teks = $p['kode'] . ' — ' . $p['program'];
          foreach ($baris as $ke => $r): ?>
        <tr<?= $ke === 0 ? ' class="awal-program"' : '' ?>>
          <?php if ($ke === 0): ?>
            <td class="tengah rk-no"<?= $rentang ?>><?= $i + 1 ?></td>
            <td class="rk-kode"<?= $rentang ?>><code><?= e($p['kode_renop']) ?></code><?php if (trim((string) $p['kode_program']) !== ''): ?><span class="sub"><?= e($p['kode_program']) ?></span><?php endif; ?></td>
            <td class="kiri"<?= $rentang ?>><?= e($p['program'] !== '' ? $p['program'] : '(tanpa nama)') ?>
              <?php if (trim((string) $p['indikator_keluaran']) !== ''): ?><span class="sub"><b>Indikator keluaran:</b> <?= e($p['indikator_keluaran']) ?></span><?php endif; ?>
              <?php if ($kerja): ?>
                <details class="rincian"><summary><?= ikon('tautan', 13) ?> <?= count($kerja) ?> pekerjaan terkait</summary>
                  <?php foreach ($kerja as $k): ?>
                    <span class="sub"><b><?= e(tanggal_pendek($k['tanggal'])) ?></b> · <?= e($k['nama']) ?> · <?= e($k['judul']) ?> (<?= e(STATUS_KEGIATAN[$k['status']]['label'] ?? $k['status']) ?>)</span>
                  <?php endforeach; ?>
                </details>
              <?php endif; ?></td>
            <td<?= $rentang ?>><?= e($p['mekanisme']) ?></td>
            <td<?= !empty($pembagian[$idP]) ? ' class="rk-pic"' : '' ?><?= $rentang ?>><?= e($p['pic_program']) ?><?php foreach ($pembagian[$idP] ?? [] as $b): if (mb_stripos((string) $p['pic_program'], $b['penerima_nama']) !== false) { continue; } ?><div><?= e($b['penerima_nama']) ?></div><?php endforeach; ?></td>
            <td class="tengah rk-pendek"<?= $rentang ?>><?= $p['lama_jam'] !== null ? angka_ringkas($p['lama_jam']) : '' ?></td>
            <td class="rk-pendek"<?= $rentang ?>><?php foreach (array_filter(explode(',', (string) $p['tanggal_tanda'])) as $t): ?><div><?= e(tanggal_id(rtrim($t, '*'))) . (substr($t, -1) === '*' ? '*' : '') ?></div><?php endforeach; ?><?php if ($ingat = program_pengingat()[$idP] ?? null): ?><span class="pr-sisa<?= $ingat['selisih'] < 0 ? ' lewat' : '' ?>"><?= e(program_label_sisa($ingat['selisih'])) ?></span><?php endif; ?></td>
          <?php endif; ?>

          <?php if ($r['jenis'] === 'kegiatan'): $g = $r['g']; ?>
            <td colspan="5" class="rk-kegiatan kiri">
              <?php if ($g['nama'] !== ''): ?><b><?= e($g['huruf']) ?>.</b> <span class="label-kegiatan">Kegiatan</span> <b><?= e($g['nama']) ?></b>
              <?php else: ?><i class="lemah">Belum dimasukkan ke kegiatan</i><?php endif; ?>
              <span class="lemah">· <?= count($g['item']) ?> item</span></td>
            <td class="angka rk-kegiatan"><b>Rp <?= angka(array_sum(array_column($g['item'], 'jumlah'))) ?></b></td>
          <?php elseif ($r['jenis'] === 'item'): $it = $r['it']; ?>
            <td class="kiri"><?= $r['no'] ?>. <?= e($it['uraian']) ?><?php if ($it['at_cost']): ?> <span class="lencana l-emas">AT COST</span><?php endif; ?></td>
            <td class="tengah rk-pendek"><?= angka_ringkas($it['volume']) ?></td>
            <td class="tengah rk-pendek"><?= e($it['satuan']) ?></td>
            <td class="angka">Rp <?= angka($it['harga_satuan']) ?></td>
            <td class="tengah"><?= angka_ringkas($it['frekuensi']) ?></td>
            <td class="angka"><b>Rp <?= angka($it['jumlah']) ?></b></td>
          <?php elseif ($r['jenis'] === 'kosong'): ?>
            <td colspan="5" class="kiri"><i class="lemah">Belum ada rincian item biaya</i></td><td></td>
          <?php else: ?>
            <td colspan="5" class="rk-total">Total biaya program<?= $tolak ? ' (ditolak — tidak dihitung pada TOTAL)' : '' ?></td>
            <td class="angka rk-total">Rp <?= angka($rab['total']) ?></td>
          <?php endif; ?>

          <?php if ($ke === 0): ?>
            <td class="rk-bagi"<?= $rentang ?>>
              <?php foreach ($pembagian[$idP] ?? [] as $b): ?>
                <div class="rk-orang">
                  <span title="<?= e($b['uraian']) ?>"><?= e($b['penerima_nama']) ?> <?= lencana_dari(STATUS_TUGAS_PROGRAM, $b['status']) ?></span>
                  <?php if ((int) $b['pemberi_id'] === $saya || program_admin()): ?>
                    <div class="rk-bagi-aksi no-cetak">
                    <button class="btn btn-hantu btn-ikon" type="button" title="Ubah / ganti orang" aria-label="Ubah penugasan <?= e($b['penerima_nama']) ?>" data-buka="tiraiUbahTugas" data-reset
                      data-isi="<?= e(json_encode(['id' => (int) $b['id'], 'penerima_id' => (int) $b['penerima_id'], 'uraian' => $b['uraian'], 'tenggat' => (string) $b['tenggat'], 'judul_program' => $teks])) ?>"><?= ikon('sunting', 14) ?></button>
                    <form method="post" class="no-cetak" data-konfirmasi="Batalkan pembagian pekerjaan untuk <?= e($b['penerima_nama']) ?>?">
                      <?= csrf_field() ?><input type="hidden" name="op" value="cabut"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="unit" value="<?= $fUnit ?>">
                      <button class="btn btn-hantu btn-ikon" type="submit" title="Batalkan" aria-label="Batalkan pembagian"><?= ikon('hapus', 14) ?></button></form>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
              <?php if (empty($pembagian[$idP])): ?><span class="lemah">-</span><?php endif; ?>
              <div class="no-cetak" style="display:flex;gap:4px;justify-content:center;margin-top:6px;flex-wrap:wrap">
                <?php if ($calon && !$tolak): ?><button class="btn btn-garis btn-kecil" type="button" data-buka="tiraiBagikan" data-reset data-isi="<?= $isiBagikan($idP, $teks) ?>"><?= ikon('kirim', 14) ?> Bagikan</button><?php endif; ?>
                <?php if (can('kegiatan_isi') && !$tolak && isset($bisaDicatat[$idP])): ?><a class="btn btn-garis btn-kecil" href="<?= e(url('kegiatan', ['program' => $idP])) ?>"><?= ikon('catatan', 14) ?> Catat</a><?php endif; ?>
              </div></td>
            <?php [$selStatus, $selDok] = program_sel_selesai($pembagian[$idP] ?? [], $kerja); ?>
            <td class="tengah rk-selesai"<?= $rentang ?>><?= $selStatus ?></td>
            <td class="tengah rk-selesai"<?= $rentang ?>><?= $selDok ?></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; endforeach; ?>
      </tbody>
      <tfoot><tr>
        <td colspan="12" class="angka">TOTAL<?= $tersaring ? ' (hasil saringan)' : '' ?><?= $ditolak ? ' · di luar ' . $ditolak . ' program ditolak senilai Rp ' . angka($nilaiTolak) : '' ?></td>
        <td class="angka">Rp <?= angka($total) ?></td>
        <td colspan="3"></td>
      </tr></tfoot>
    </table></div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php if ($calon): ?>
<div class="tirai" id="tiraiUbahTugas" hidden>
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="op" value="ubah_tugas"><input type="hidden" name="id" value=""><input type="hidden" name="unit" value="<?= $fUnit ?>">
      <div class="modal-kepala"><h2>Ubah penugasan</h2>
        <button type="button" class="tutup" data-tutup aria-label="Tutup"><?= ikon('tutup', 16) ?></button></div>
      <div class="modal-isi">
        <p style="margin-top:0"><b data-teks="judul_program"></b></p>
        <div class="form-baris"><label class="fl" for="uPenerima">Ditugaskan kepada <span class="wajib">*</span></label>
          <select id="uPenerima" name="penerima_id" required>
            <option value="">Pilih bawahan</option>
            <?php $unitKini = false; foreach ($calon as $c): if ($c['unit_nama'] !== $unitKini): ?>
              <?= $unitKini === false ? '' : '</optgroup>' ?><optgroup label="<?= e($c['unit_nama'] ?? 'Tanpa unit') ?>">
            <?php $unitKini = $c['unit_nama']; endif; ?>
              <option value="<?= (int) $c['id'] ?>"><?= e($c['nama']) ?><?= $c['jabatan'] ? ' — ' . e($c['jabatan']) : '' ?></option>
            <?php endforeach; ?>
            </optgroup>
          </select></div>
        <div class="form-baris"><label class="fl" for="uUraian">Pekerjaan yang diberikan <span class="wajib">*</span></label>
          <textarea id="uUraian" name="uraian" rows="3" maxlength="1000" required></textarea></div>
        <div class="form-baris mb0"><label class="fl" for="uTenggat">Tenggat</label><input type="date" id="uTenggat" name="tenggat"></div>
      </div>
      <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button>
        <button type="submit" class="btn btn-utama"><?= ikon('simpan', 15) ?> Simpan</button></div>
    </form>
  </div>
</div>

<div class="tirai" id="tiraiBagikan" hidden>
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="op" value="bagikan"><input type="hidden" name="program_id" value=""><input type="hidden" name="unit" value="<?= $fUnit ?>">
      <div class="modal-kepala"><h2>Bagikan pekerjaan</h2>
        <button type="button" class="tutup" data-tutup aria-label="Tutup"><?= ikon('tutup', 16) ?></button></div>
      <div class="modal-isi">
        <p style="margin-top:0"><b data-teks="judul_program"></b></p>
        <div class="form-baris"><label class="fl" for="bUraian">Pekerjaan yang diberikan <span class="wajib">*</span></label>
          <textarea id="bUraian" name="uraian" rows="3" maxlength="1000" required placeholder="Contoh: Menyiapkan dokumen dan jadwal pelaksanaan"></textarea></div>
        <div class="form-baris"><label class="fl" for="bTenggat">Tenggat</label><input type="date" id="bTenggat" name="tenggat"></div>
        <div class="form-baris mb0"><label class="fl">Kepada (bawahan)</label>
          <div class="pilih-peserta">
            <?php $unitKini = false; foreach ($calon as $c): if ($c['unit_nama'] !== $unitKini): $unitKini = $c['unit_nama']; ?>
              <div class="peserta-unit"><b><?= e($unitKini ?? 'Tanpa unit') ?></b></div>
            <?php endif; ?>
              <label class="cek peserta-item"><input type="checkbox" name="penerima[]" value="<?= (int) $c['id'] ?>">
                <span><?= e($c['nama']) ?><small><?= e($c['jabatan'] ?: '') ?></small></span></label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button>
        <button type="submit" class="btn btn-utama"><?= ikon('kirim', 15) ?> Bagikan</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

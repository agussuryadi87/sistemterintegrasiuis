<?php
/**
 * INTEGRASI KINERJA ⇄ RKAT
 *
 * Menjembatani modul SIRKAT (program kerja & anggaran unit) dengan SIM Kinerja (sasaran & catatan
 * harian pegawai) melalui unit inti (int_peta_unit) dan tautan eksplisit (int_tautan_program).
 *
 *   ?h=integrasi                     ringkasan semua unit yang terpetakan di kedua modul
 *   ?h=integrasi&unit=N              rincian satu unit: program RKAT, pegawai, dan penautan kegiatan
 */

$periode = rows('SELECT id, tahun, nama, mulai, selesai FROM sirkat_periode ORDER BY tahun DESC');
$periodeId = (int) get('periode') ?: (int) ($periode[0]['id'] ?? 0);
$per = null;
foreach ($periode as $pp) {
    if ((int) $pp['id'] === $periodeId) {
        $per = $pp;
    }
}
$mulai = $per['mulai'] ?? date('Y-01-01');
$selesai = $per['selesai'] ?? date('Y-12-31');
$unitId = (int) get('unit');
$lingkup = lingkup_integrasi(); // 'semua' (superadmin) atau daftar id unit milik pejabat
if ($unitId && !unit_dalam_lingkup($unitId)) {
    flash('galat', 'Unit tersebut di luar lingkup Anda.');
    redirect(url('integrasi'));
}

/* ------------------------------ AKSI ------------------------------ */
if (adalah_post()) {
    csrf_cek();
    $aksi = post('aksi');
    // Unit inti pemilik sebuah program RKAT (untuk memeriksa lingkup pejabat)
    $unitProgram = static fn (int $prog): int => (int) val(
        "SELECT p.core_unit_id FROM sirkat_rkat_program rp JOIN sirkat_rkat r ON r.id = rp.rkat_id
           JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = r.unit_id WHERE rp.id = ?", [$prog], 0);

    if ($aksi === 'tautkan') {
        $prog = (int) post('program_id');
        $objek = in_array(post('objek'), ['kegiatan', 'sasaran'], true) ? post('objek') : 'kegiatan';
        $ids = array_filter(array_map('intval', (array) ($_POST['objek_id'] ?? [])));
        $ada = (int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE id = ?', [$prog]) === 1;
        if ($ada && !unit_dalam_lingkup($unitProgram($prog))) {
            $ada = false; // program di luar lingkup pejabat
        }
        if ($ada && $objek === 'kegiatan' && $ids && lingkup_integrasi() !== 'semua') {
            // hanya kegiatan milik pegawai di lingkup pejabat
            $sah = array_column(rows(
                'SELECT k.id, p.core_unit_id FROM kinerja_kegiatan k JOIN kinerja_pengguna kp ON kp.id = k.pengguna_id
                   JOIN int_peta_unit p ON p.modul_kode = \'kinerja\' AND p.unit_modul_id = kp.unit_id
                  WHERE k.id IN (' . in_placeholder($ids) . ')', array_values($ids)), 'core_unit_id', 'id');
            $ids = array_filter($ids, static fn ($i) => isset($sah[$i]) && unit_dalam_lingkup((int) $sah[$i]));
        }
        if (!$ada || !$ids) {
            flash('galat', 'Pilih program RKAT dan minimal satu catatan kegiatan.');
        } else {
            foreach ($ids as $oid) {
                q('INSERT IGNORE INTO int_tautan_program (sirkat_program_id, objek, objek_id, catatan, dibuat_oleh) VALUES (?, ?, ?, ?, ?)',
                  [$prog, $objek, $oid, mb_substr(post('catatan'), 0, 255), pid()]);
            }
            catat('tautkan_program', 'program', $prog, count($ids) . ' ' . $objek, 'integrasi');
            flash('ok', count($ids) . ' ' . $objek . ' ditautkan ke program RKAT.');
        }
    } elseif ($aksi === 'lepas') {
        $tp = (int) val('SELECT sirkat_program_id FROM int_tautan_program WHERE id = ?', [(int) post('tautan_id')], 0);
        if ($tp && unit_dalam_lingkup($unitProgram($tp))) {
            q('DELETE FROM int_tautan_program WHERE id = ?', [(int) post('tautan_id')]);
            catat('lepas_tautan', 'tautan', (int) post('tautan_id'), '', 'integrasi');
            flash('ok', 'Tautan dilepas.');
        } else {
            flash('galat', 'Tautan tidak ditemukan atau di luar lingkup Anda.');
        }
    }
    redirect(url('integrasi', ['unit' => $unitId ?: null, 'periode' => $periodeId]));
}

/* --------------------------- RINGKASAN --------------------------- */
$ringkas = rows(
    "SELECT cu.id, cu.kode, cu.nama, cu.jenis, induk.nama AS induk_nama,
            (SELECT COUNT(*) FROM sirkat_rkat_program rp JOIN sirkat_rkat r ON r.id = rp.rkat_id
               JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = r.unit_id
              WHERE p.core_unit_id = cu.id AND r.periode_id = ?) AS program,
            (SELECT COALESCE(SUM(ri.jumlah), 0) FROM sirkat_rab_item ri JOIN sirkat_rkat_program rp ON rp.id = ri.program_id
               JOIN sirkat_rkat r ON r.id = rp.rkat_id
               JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = r.unit_id
              WHERE p.core_unit_id = cu.id AND r.periode_id = ?) AS pagu,
            (SELECT COUNT(*) FROM kinerja_pengguna kp
               JOIN int_peta_unit p ON p.modul_kode = 'kinerja' AND p.unit_modul_id = kp.unit_id
              WHERE p.core_unit_id = cu.id AND kp.aktif = 1) AS pegawai,
            (SELECT COUNT(*) FROM kinerja_kegiatan k JOIN kinerja_pengguna kp ON kp.id = k.pengguna_id
               JOIN int_peta_unit p ON p.modul_kode = 'kinerja' AND p.unit_modul_id = kp.unit_id
              WHERE p.core_unit_id = cu.id AND k.tanggal BETWEEN ? AND ?) AS kegiatan,
            (SELECT COUNT(DISTINCT t.sirkat_program_id) FROM int_tautan_program t
               JOIN sirkat_rkat_program rp ON rp.id = t.sirkat_program_id JOIN sirkat_rkat r ON r.id = rp.rkat_id
               JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = r.unit_id
              WHERE p.core_unit_id = cu.id AND r.periode_id = ?) AS program_bertaut
       FROM core_unit cu
       LEFT JOIN core_unit induk ON induk.id = cu.induk_id
      WHERE cu.aktif = 1
        AND EXISTS (SELECT 1 FROM int_peta_unit a WHERE a.core_unit_id = cu.id AND a.modul_kode = 'kinerja')"
        . (is_array($lingkup) ? ' AND cu.id IN (' . in_placeholder($lingkup) . ')' : '') . "
      ORDER BY cu.urut, cu.nama",
    array_merge([$periodeId, $periodeId, $mulai, $selesai, $periodeId], is_array($lingkup) ? $lingkup : [])
);
$tot = ['program' => 0, 'pagu' => 0, 'pegawai' => 0, 'kegiatan' => 0, 'program_bertaut' => 0];
foreach ($ringkas as $r) {
    foreach ($tot as $k => $_) {
        $tot[$k] += (float) $r[$k];
    }
}
$paguKomite = pagu_rkat_per_status(is_array($lingkup) ? $lingkup : (array_column($ringkas, 'id') ?: null), $periodeId);
$jmlUnitSirkat = (int) val("SELECT COUNT(DISTINCT core_unit_id) FROM int_peta_unit WHERE modul_kode = 'sirkat'");
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / <a href="<?= e(url('integrasi')) ?>">Integrasi</a><?= $unitId ? ' / Rincian Unit' : '' ?></div>
    <h1>Integrasi Kinerja &amp; RKAT</h1>
    <p>Program kerja &amp; anggaran (SIRKAT) dihubungkan dengan sasaran dan catatan harian pegawai (SIM Kinerja) melalui unit kerja yang sama.</p>
  </div>
  <form method="get" class="bilah-alat" style="margin:0">
    <input type="hidden" name="h" value="integrasi"><?php if ($unitId): ?><input type="hidden" name="unit" value="<?= $unitId ?>"><?php endif; ?>
    <select name="periode" data-kirim-otomatis>
      <?php foreach ($periode as $pp): ?><option value="<?= (int) $pp['id'] ?>" <?= (int) $pp['id'] === $periodeId ? 'selected' : '' ?>><?= e($pp['nama']) ?></option><?php endforeach; ?>
    </select>
  </form>
</div>

<div class="alur">
  <div class="alur-kotak"><h3><?= ikon_modul('anggaran', '#102544', 26) ?> SIRKAT</h3>
    <p>Unit menyusun <b>program RKAT</b>, indikator, target TW, dan RAB. Disahkan komite anggaran.</p></div>
  <div class="alur-panah"><?= ikon('panah', 22) ?></div>
  <div class="alur-kotak emas"><h3><?= ikon_modul('integrasi', '#102544', 26) ?> Unit Inti &amp; Tautan</h3>
    <p>Unit modul dipetakan ke <b>unit inti</b>; catatan kinerja ditautkan ke program sebagai <b>bukti pelaksanaan</b>.</p></div>
  <div class="alur-panah"><?= ikon('panah', 22) ?></div>
  <div class="alur-kotak hijau"><h3><?= ikon_modul('kinerja', '#3a8a5f', 26) ?> SIM Kinerja</h3>
    <p>Pegawai mencatat <b>kegiatan harian</b>, diverifikasi atasan, lalu dievaluasi per TW.</p></div>
</div>

<?php if (!$unitId): ?>
  <div class="kartu-angka">
    <div><b><?= angka($tot['program']) ?></b><span>Program RKAT unit ber-SIM Kinerja</span></div>
    <div class="emas"><b title="<?= e(rupiah($tot['pagu'])) ?>"><?= rupiah_ringkas($tot['pagu']) ?></b><span>Pagu RAB unit tersebut</span></div>
    <div class="emas"><b title="<?= e(rupiah($paguKomite['terima'])) ?>"><?= rupiah_ringkas($paguKomite['terima']) ?></b>
      <span>Pagu disetujui komite (<?= angka($paguKomite['program_terima']) ?> program) — acuan RAPB</span></div>
    <div class="hijau"><b><?= angka($tot['pegawai']) ?></b><span>Pegawai tercatat di SIM Kinerja</span></div>
    <div class="hijau"><b><?= angka($tot['kegiatan']) ?></b><span>Catatan kegiatan pada periode</span></div>
    <div><b><?= $tot['program'] ? round($tot['program_bertaut'] / $tot['program'] * 100) : 0 ?>%</b><span>Program sudah punya bukti kinerja</span></div>
  </div>

  <section class="kotak tabel-wadah">
    <h2>Unit yang terhubung di kedua modul</h2>
    <table class="tabel">
      <thead><tr><th>Unit</th><th class="angka">Program</th><th class="angka">Pagu RAB</th><th class="angka">Pegawai</th><th class="angka">Kegiatan</th><th class="angka">Program bertaut</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($ringkas as $r): $cak = $r['program'] ? round($r['program_bertaut'] / $r['program'] * 100) : 0; ?>
        <tr>
          <td><b><?= e($r['nama']) ?></b><br><span class="lemah"><?= e($r['induk_nama'] ?: '') ?></span></td>
          <td class="angka"><?= angka($r['program']) ?></td>
          <td class="angka"><?= rupiah($r['pagu']) ?></td>
          <td class="angka"><?= angka($r['pegawai']) ?></td>
          <td class="angka"><?= angka($r['kegiatan']) ?></td>
          <td class="angka"><?= angka($r['program_bertaut']) ?> <span class="label <?= $cak >= 70 ? 'label-hijau' : ($cak > 0 ? 'label-emas' : '') ?>"><?= $cak ?>%</span></td>
          <td class="aksi"><a class="tombol tombol-garis tombol-kecil" href="<?= e(url('integrasi', ['unit' => $r['id'], 'periode' => $periodeId])) ?>">Rincian <?= ikon('panah', 13) ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="lemah" style="margin-bottom:0">Saat ini SIM Kinerja dipakai di <?= count($ringkas) ?> unit (BAUK), sedangkan SIRKAT mencakup <?= $jmlUnitSirkat ?> unit.
      Ketika unit lain mulai memakai modul kinerja, unit tersebut otomatis muncul di sini setelah dipetakan di
      <a href="<?= e(url('unit', ['tab' => 'peta'])) ?>">Pemetaan Unit</a>.</p>
  </section>

<?php else:
    $unit = row('SELECT * FROM core_unit WHERE id = ?', [$unitId]);
    if (!$unit) { redirect(url('integrasi')); }

    $program = rows(
        "SELECT rp.id, rp.kode_renop, rp.kode_program, rp.program, rp.indikator_keluaran, rp.satuan,
                rp.tw1, rp.tw2, rp.tw3, rp.tw4, rp.status_komite, r.status AS status_rkat, su.nama AS unit_sirkat,
                COALESCE((SELECT SUM(ri.jumlah) FROM sirkat_rab_item ri WHERE ri.program_id = rp.id), 0) AS pagu,
                (SELECT COUNT(*) FROM int_tautan_program t WHERE t.sirkat_program_id = rp.id) AS tautan
           FROM sirkat_rkat_program rp
           JOIN sirkat_rkat r  ON r.id = rp.rkat_id AND r.periode_id = ?
           JOIN sirkat_unit su ON su.id = r.unit_id
           JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = su.id AND p.core_unit_id = ?
          ORDER BY rp.urut, rp.id",
        [$periodeId, $unitId]
    );
    $pegawai = rows(
        "SELECT kp.id, kp.nama, kp.jabatan, ku.nama AS unit_kinerja,
                (SELECT COUNT(*) FROM kinerja_kegiatan k WHERE k.pengguna_id = kp.id AND k.tanggal BETWEEN ? AND ?) AS kegiatan
           FROM kinerja_pengguna kp
           JOIN kinerja_unit ku ON ku.id = kp.unit_id
           JOIN int_peta_unit p ON p.modul_kode = 'kinerja' AND p.unit_modul_id = kp.unit_id AND p.core_unit_id = ?
          WHERE kp.aktif = 1 ORDER BY kegiatan DESC, kp.nama",
        [$mulai, $selesai, $unitId]
    );
    $kegiatan = rows(
        "SELECT k.id, k.tanggal, k.judul, k.jenis, k.status, kp.nama,
                (SELECT GROUP_CONCAT(t.sirkat_program_id) FROM int_tautan_program t WHERE t.objek = 'kegiatan' AND t.objek_id = k.id) AS program_ids
           FROM kinerja_kegiatan k
           JOIN kinerja_pengguna kp ON kp.id = k.pengguna_id
           JOIN int_peta_unit p ON p.modul_kode = 'kinerja' AND p.unit_modul_id = kp.unit_id AND p.core_unit_id = ?
          WHERE k.tanggal BETWEEN ? AND ? AND k.kehadiran = 'masuk'
          ORDER BY k.tanggal DESC, k.id DESC LIMIT 150",
        [$unitId, $mulai, $selesai]
    );
    $tautan = rows(
        "SELECT t.id, t.objek, t.objek_id, t.dibuat, rp.kode_program, rp.program, k.judul, k.tanggal, kp.nama
           FROM int_tautan_program t
           JOIN sirkat_rkat_program rp ON rp.id = t.sirkat_program_id
           JOIN sirkat_rkat r ON r.id = rp.rkat_id AND r.periode_id = ?
           JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = r.unit_id AND p.core_unit_id = ?
           LEFT JOIN kinerja_kegiatan k ON t.objek = 'kegiatan' AND k.id = t.objek_id
           LEFT JOIN kinerja_pengguna kp ON kp.id = k.pengguna_id
          ORDER BY t.dibuat DESC LIMIT 100",
        [$periodeId, $unitId]
    );
    $pagu = array_sum(array_column($program, 'pagu'));
    $bertaut = count(array_filter($program, static fn ($x) => (int) $x['tautan'] > 0));
    $statusLabel = ['menunggu' => ['Menunggu', ''], 'terima' => ['Diterima', 'label-hijau'], 'revisi' => ['Revisi', 'label-emas'], 'tolak' => ['Ditolak', 'label-merah']];
?>
  <h2 class="judul-bagian" style="margin-bottom:6px"><?= e($unit['nama']) ?></h2>
  <p class="lemah" style="margin-top:0"><?= e($unit['kode']) ?> · periode <?= e(tgl_indo($mulai)) ?> – <?= e(tgl_indo($selesai)) ?></p>

  <div class="kartu-angka">
    <div><b><?= angka(count($program)) ?></b><span>Program RKAT</span></div>
    <?php $pk = pagu_rkat_per_status([$unitId], $periodeId); ?>
    <div class="emas"><b title="<?= e(rupiah($pagu)) ?>"><?= rupiah_ringkas($pagu) ?></b><span>Total pagu RAB</span></div>
    <div class="hijau"><b title="<?= e(rupiah($pk['terima'])) ?>"><?= rupiah_ringkas($pk['terima']) ?></b>
      <span>Disetujui komite (<?= angka($pk['program_terima']) ?> dari <?= angka($pk['program_total']) ?> program)</span></div>
    <div class="hijau"><b><?= angka(count($pegawai)) ?></b><span>Pegawai (SIM Kinerja)</span></div>
    <div class="hijau"><b><?= angka(array_sum(array_column($pegawai, 'kegiatan'))) ?></b><span>Catatan kegiatan</span></div>
    <div><b><?= count($program) ? round($bertaut / count($program) * 100) : 0 ?>%</b><span>Program punya bukti kinerja</span></div>
  </div>

  <div class="dua-kolom-lebar">
    <section class="kotak tabel-wadah">
      <h2>Program RKAT unit</h2>
      <?php if (!$program): ?><p class="lemah">Unit ini belum memiliki program RKAT pada periode terpilih, atau unitnya belum dipetakan ke SIRKAT.</p><?php else: ?>
      <table class="tabel">
        <thead><tr><th>Program</th><th class="angka">Target TW1–4</th><th class="angka">Pagu</th><th>Komite</th><th class="angka">Bukti</th></tr></thead>
        <tbody>
        <?php foreach ($program as $pr): $sl = $statusLabel[$pr['status_komite']] ?? [$pr['status_komite'], '']; ?>
          <tr>
            <td><span class="lemah"><?= e($pr['kode_program'] ?: $pr['kode_renop']) ?></span><br><?= e(mb_strimwidth((string) $pr['program'], 0, 140, '…')) ?></td>
            <td class="angka"><?= e(implode(' / ', array_map(static fn ($v) => $v === null ? '-' : rtrim(rtrim((string) $v, '0'), '.'), [$pr['tw1'], $pr['tw2'], $pr['tw3'], $pr['tw4']]))) ?><br><span class="lemah"><?= e($pr['satuan']) ?></span></td>
            <td class="angka"><?= rupiah($pr['pagu']) ?></td>
            <td><span class="label <?= e($sl[1]) ?>"><?= e($sl[0]) ?></span></td>
            <td class="angka"><?= (int) $pr['tautan'] ? '<span class="label label-hijau">' . (int) $pr['tautan'] . '</span>' : '<span class="label">0</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </section>

    <div>
      <section class="kotak">
        <h2>Pegawai di unit ini</h2>
        <?php if (!$pegawai): ?><p class="lemah">Belum ada pegawai SIM Kinerja yang dipetakan ke unit ini.</p><?php endif; ?>
        <table class="tabel"><tbody>
        <?php foreach ($pegawai as $pg): ?>
          <tr><td><b><?= e($pg['nama']) ?></b><br><span class="lemah"><?= e($pg['jabatan'] ?: $pg['unit_kinerja']) ?></span></td>
            <td class="angka"><?= angka($pg['kegiatan']) ?><br><span class="lemah">kegiatan</span></td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </section>
    </div>
  </div>

  <?php if ($program && $kegiatan): ?>
  <section class="kotak">
    <h2><?= ikon('tautan', 17) ?> Tautkan catatan kegiatan sebagai bukti pelaksanaan program</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="tautkan"><input type="hidden" name="objek" value="kegiatan">
      <div class="kisi-form">
        <label class="medan penuh"><span>Program RKAT</span>
          <select name="program_id" required><option value="">— pilih program —</option>
            <?php foreach ($program as $pr): ?><option value="<?= (int) $pr['id'] ?>"><?= e(($pr['kode_program'] ?: $pr['kode_renop']) . ' — ' . mb_strimwidth((string) $pr['program'], 0, 110, '…')) ?></option><?php endforeach; ?>
          </select></label>
        <label class="medan penuh"><span>Catatan (opsional)</span><input type="text" name="catatan" maxlength="255" placeholder="mis. Pelaksanaan TW1"></label>
      </div>
      <div class="bilah-alat"><input type="text" placeholder="Saring kegiatan…" data-saring="#tabelKegiatan"><span class="lemah"><?= count($kegiatan) ?> kegiatan terbaru</span></div>
      <div class="tabel-wadah" style="max-height:380px;overflow:auto">
        <table class="tabel" id="tabelKegiatan">
          <thead><tr><th></th><th>Tanggal</th><th>Kegiatan</th><th>Pegawai</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($kegiatan as $k): ?>
            <tr>
              <td><input type="checkbox" name="objek_id[]" value="<?= (int) $k['id'] ?>"></td>
              <td style="white-space:nowrap"><?= e(tgl_indo($k['tanggal'])) ?></td>
              <td><?= e($k['judul']) ?> <?= $k['program_ids'] ? '<span class="label label-hijau">bertaut</span>' : '' ?></td>
              <td><?= e($k['nama']) ?></td>
              <td><span class="label <?= $k['status'] === 'disetujui' ? 'label-hijau' : ($k['status'] === 'revisi' ? 'label-merah' : 'label-biru') ?>"><?= e($k['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <button class="tombol" type="submit" style="margin-top:12px"><?= ikon('tautan', 16) ?> Tautkan yang dipilih</button>
    </form>
  </section>
  <?php endif; ?>

  <section class="kotak tabel-wadah">
    <h2>Tautan yang sudah dibuat</h2>
    <?php if (!$tautan): ?><p class="lemah">Belum ada tautan.</p><?php else: ?>
    <table class="tabel">
      <thead><tr><th>Program</th><th>Bukti kinerja</th><th>Ditautkan</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($tautan as $t): ?>
        <tr>
          <td><span class="lemah"><?= e($t['kode_program']) ?></span><br><?= e(mb_strimwidth((string) $t['program'], 0, 90, '…')) ?></td>
          <td><?= $t['judul'] ? e($t['judul']) . '<br><span class="lemah">' . e($t['nama']) . ' · ' . e(tgl_indo($t['tanggal'])) . '</span>' : e($t['objek'] . ' #' . $t['objek_id']) ?></td>
          <td class="lemah"><?= e(tgl_indo($t['dibuat'], true)) ?></td>
          <td class="aksi"><form method="post" data-konfirmasi="Lepas tautan ini?"><?= csrf_field() ?><input type="hidden" name="aksi" value="lepas"><input type="hidden" name="tautan_id" value="<?= (int) $t['id'] ?>">
            <button class="tombol tombol-garis tombol-kecil" type="submit"><?= ikon('silang', 13) ?></button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
<?php endif; ?>

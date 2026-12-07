<?php
/** Antrean kerja follow-up: dari peminat sampai mendaftar. */
$periode = periode_pilih();
$boleh = boleh_ubah('followup');
$semuaBoleh = pmb_admin() || !empty(pmb_peran()['pimpinan']);
$milik = get('milik', $semuaBoleh ? 'semua' : 'saya') === 'saya' ? 'saya' : 'semua';
$tab = in_array(get('tab'), ['jatuh', 'depan', 'baru', 'panas'], true) ? get('tab') : 'jatuh';

$dasar = "(m.periode_id = ? OR m.periode_id IS NULL) AND m.status IN ('baru','dihubungi','tertarik','ragu')";
$par = [$periode['id']];
if ($milik === 'saya') {
    $dasar .= ' AND m.petugas_id = ?';
    $par[] = pid();
}
$syarat = [
    'jatuh' => sql_peminat_jatuh('m'),
    'depan' => 'm.tindak_lanjut > CURDATE() AND m.tindak_lanjut <= CURDATE() + INTERVAL 7 DAY',
    'baru'  => "m.status = 'baru'",
    'panas' => "m.suhu = 'panas'",
];
$hitung = [];
foreach ($syarat as $k => $s) {
    $hitung[$k] = (int) val("SELECT COUNT(*) FROM pmb_peminat m WHERE $dasar AND $s", $par);
}
$daftar = rows("SELECT m.*, x.nama AS mitra, (SELECT k.catatan FROM pmb_kontak k WHERE k.peminat_id = m.id ORDER BY k.id DESC LIMIT 1) AS terakhir
                  FROM pmb_peminat m LEFT JOIN pmb_mitra x ON x.id = m.mitra_id WHERE $dasar AND {$syarat[$tab]}
                 ORDER BY FIELD(m.suhu,'panas','hangat','dingin'), m.tindak_lanjut IS NULL, m.tindak_lanjut, m.dibuat LIMIT 100", $par);

// corong peminat → daftar ulang
$corong = row('SELECT COUNT(*) AS semua, SUM(m.jumlah_kontak > 0 OR m.status <> \'baru\') AS dihubungi,
        SUM(m.status IN (\'tertarik\',\'mendaftar\')) AS tertarik, SUM(m.status = \'mendaftar\') AS mendaftar,
        SUM(m.pendaftar_id IN (SELECT id FROM pmb_pendaftar WHERE status IN (\'lulus\',\'daftar_ulang\'))) AS lulus,
        SUM(m.pendaftar_id IN (SELECT id FROM pmb_pendaftar WHERE status = \'daftar_ulang\')) AS ulang
      FROM pmb_peminat m WHERE (m.periode_id = ? OR m.periode_id IS NULL)', [$periode['id']]);
$kinerja = rows("SELECT m.petugas_id, COUNT(*) AS pegang, SUM(m.status = 'mendaftar') AS daftar,
        SUM(m.status IN ('baru','dihubungi','tertarik','ragu') AND m.tindak_lanjut <= CURDATE()) AS terlambat,
        (SELECT COUNT(*) FROM pmb_kontak k WHERE k.petugas_id = m.petugas_id AND k.waktu >= CURDATE() - INTERVAL 7 DAY) AS kontak7
      FROM pmb_peminat m WHERE (m.periode_id = ? OR m.periode_id IS NULL) AND m.petugas_id IS NOT NULL GROUP BY m.petugas_id ORDER BY daftar DESC, pegang DESC", [$periode['id']]);
$belumTugas = (int) val("SELECT COUNT(*) FROM pmb_peminat m WHERE (m.periode_id = ? OR m.periode_id IS NULL) AND m.petugas_id IS NULL AND m.status IN ('baru','dihubungi','tertarik','ragu')", [$periode['id']]);
$templat = rows('SELECT * FROM pmb_wa_template ORDER BY id');
$tpl = (int) get('templat') ?: (int) ($templat[0]['id'] ?? 0);
$isiTpl = '';
foreach ($templat as $t) {
    if ((int) $t['id'] === $tpl) {
        $isiTpl = $t['isi'];
    }
}
$umum = wa_data_umum($periode);
$subjudul = 'Dari peminat menjadi pendaftar';
$aksiKepala = '<a class="btn btn-garis" href="' . e(pmb_url('peminat')) . '">' . pmb_ikon('target', 15) . ' Semua peminat</a>'
    . '<a class="btn btn-garis" href="' . e(pmb_url('impor', ['ekspor' => 'kontak'])) . '">' . pmb_ikon('ekspor', 15) . ' Ekspor log kontak</a>';
$tautTab = static fn (string $k): string => pmb_url('followup', ['tab' => $k, 'milik' => $milik, 'templat' => $tpl ?: null]);
?>
<div class="grid-stat">
  <a class="stat merah pmb-stat-taut" href="<?= e($tautTab('jatuh')) ?>"><span class="ik"><?= pmb_ikon('jam', 22) ?></span><div><div class="label">Harus dihubungi hari ini</div><div class="nilai"><?= angka($hitung['jatuh']) ?></div></div></a>
  <a class="stat biru pmb-stat-taut" href="<?= e($tautTab('baru')) ?>"><span class="ik"><?= pmb_ikon('tambah', 22) ?></span><div><div class="label">Peminat baru</div><div class="nilai"><?= angka($hitung['baru']) ?></div></div></a>
  <a class="stat emas pmb-stat-taut" href="<?= e($tautTab('panas')) ?>"><span class="ik"><?= pmb_ikon('bintang', 22) ?></span><div><div class="label">Minat panas</div><div class="nilai"><?= angka($hitung['panas']) ?></div></div></a>
  <a class="stat toska pmb-stat-taut" href="<?= e(pmb_url('peminat', ['petugas' => 'kosong', 'status' => 'terbuka'])) ?>"><span class="ik"><?= pmb_ikon('grup', 22) ?></span><div><div class="label">Belum ditugaskan</div><div class="nilai"><?= angka($belumTugas) ?></div></div></a>
</div>

<div class="pmb-dua">
  <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('grafik', 18) ?> Corong peminat → daftar ulang</h2></div></div><div class="kartu-isi">
    <?php $tot = max(1, (int) $corong['semua']); ?>
    <div class="pmb-corong">
      <?php foreach (['Peminat' => $corong['semua'], 'Sudah dihubungi' => $corong['dihubungi'], 'Tertarik' => $corong['tertarik'], 'Mendaftar' => $corong['mendaftar'], 'Lulus seleksi' => $corong['lulus'], 'Daftar ulang' => $corong['ulang']] as $l => $n): ?>
        <div style="width:<?= max(45, round((int) $n / $tot * 100)) ?>%"><span><?= e($l) ?></span><b><?= angka($n) ?> · <?= persen((int) $n, (int) $corong['semua'], 0) ?></b></div>
      <?php endforeach; ?>
    </div>
  </div></div>
  <div class="kartu"><div class="kartu-kepala"><div><h2><?= pmb_ikon('grup', 18) ?> Kinerja petugas follow-up</h2></div></div>
    <?php if (!$kinerja): ?><?= sel_kosong('Belum ada penugasan', 'Tugaskan peminat dari Data Peminat → Bagi rata.') ?><?php else: ?>
    <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Petugas</th><th class="tengah">Dipegang</th><th class="tengah">Kontak 7 hari</th><th class="tengah">Terlambat</th><th class="tengah">Mendaftar</th><th class="tengah">Konversi</th></tr></thead><tbody>
    <?php foreach ($kinerja as $k): ?><tr><td><a href="<?= e(pmb_url('peminat', ['petugas' => $k['petugas_id']])) ?>"><?= e(nama_pengguna((int) $k['petugas_id'])) ?></a></td><td class="tengah"><?= angka($k['pegang']) ?></td><td class="tengah"><?= angka($k['kontak7']) ?></td><td class="tengah"><?= (int) $k['terlambat'] ? lencana((string) (int) $k['terlambat'], 'merah') : '0' ?></td><td class="tengah"><?= angka($k['daftar']) ?></td><td class="tengah"><b><?= persen($k['daftar'], $k['pegang'], 0) ?></b></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div>
</div>

<form method="get" class="saring no-cetak">
  <input type="hidden" name="h" value="followup"><input type="hidden" name="tab" value="<?= $tab ?>">
  <div class="form-baris"><label class="fl">Antrean</label><select name="milik" data-auto-kirim><?= opsi(['saya' => 'Tugas saya', 'semua' => 'Semua petugas'], $milik) ?></select></div>
  <div class="form-baris" style="flex:1"><label class="fl">Pesan WhatsApp yang dipakai</label><select name="templat" data-auto-kirim><?php foreach ($templat as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === $tpl ? 'selected' : '' ?>><?= e($t['nama']) ?></option><?php endforeach; ?></select></div>
</form>
<div class="pmb-deret no-cetak">
  <?php foreach (['jatuh' => 'Jatuh tempo', 'depan' => '7 hari ke depan', 'baru' => 'Baru', 'panas' => 'Panas'] as $k => $l): ?><a class="pmb-chip<?= $tab === $k ? ' aktif' : '' ?>" href="<?= e($tautTab($k)) ?>"><?= $l ?> <b><?= angka($hitung[$k]) ?></b></a><?php endforeach; ?>
</div>
<div class="kartu">
  <div class="kartu-kepala"><div><h2><?= pmb_ikon('telepon', 18) ?> Antrean tindak lanjut</h2><p class="ket">Urut dari minat paling panas · maksimal 100</p></div></div>
  <?php if (!$daftar): ?><?= sel_kosong('Antrean kosong', $milik === 'saya' ? 'Tidak ada tugas Anda pada antrean ini.' : 'Semua sudah ditindaklanjuti.') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel">
    <thead><tr><th>Peminat</th><th>Asal</th><th>Prodi diminati</th><th>Status</th><th>Jadwal</th><th>Catatan terakhir</th><th class="no-cetak">Tindakan</th></tr></thead>
    <tbody><?php foreach ($daftar as $m): $pesan = wa_isi($isiTpl, $umum + ['nama' => $m['nama'], 'prodi' => prodi_nama($m['prodi_id'], 'pilihanmu'), 'asal' => $m['asal'] ?: (string) $m['mitra'], 'jurusan' => $m['jurusan_asal']]); ?>
    <tr>
      <td><a href="<?= e(pmb_url('peminat', ['aksi' => 'lihat', 'id' => $m['id']])) ?>"><b><?= e($m['nama']) ?></b></a><span class="sub"><?= $m['hp'] ? e(tampil_hp($m['hp'])) : e($m['email']) ?></span></td>
      <td><?= e($m['asal'] ?: ($m['mitra'] ?: '-')) ?></td><td><?= e(prodi_nama($m['prodi_id'])) ?></td>
      <td><?= lencana_dari(STATUS_PEMINAT, $m['status']) ?><span class="sub"><?= lencana_dari(SUHU_PEMINAT, $m['suhu']) ?></span></td>
      <td class="nowrap"><?= $m['tindak_lanjut'] ? e(tanggal_pendek($m['tindak_lanjut'])) : '-' ?><span class="sub"><?= e($m['petugas_id'] ? nama_pengguna((int) $m['petugas_id']) : 'belum ditugaskan') ?></span></td>
      <td><?= e(mb_strimwidth((string) $m['terakhir'], 0, 90, '…') ?: '-') ?><span class="sub"><?= (int) $m['jumlah_kontak'] ?>x kontak</span></td>
      <td class="no-cetak"><div class="aksi-baris">
        <?php if ($m['hp']): ?><a class="btn btn-garis btn-kecil" href="<?= e(wa_tautan($m['hp'], $pesan)) ?>" target="_blank" rel="noopener"><?= pmb_ikon('pesan', 14) ?> WA</a>
        <a class="btn btn-hantu btn-ikon" href="tel:+<?= e($m['hp']) ?>" title="Telepon"><?= pmb_ikon('telepon', 15) ?></a><?php endif; ?>
        <?php if ($boleh): ?><button class="btn btn-utama btn-kecil" type="button" data-buka="tiraiKontak" data-reset data-judul="Hasil kontak · <?= e($m['nama']) ?>" data-isi='<?= e(json_encode(['id' => (int) $m['id']])) ?>'>Catat</button><?php endif; ?>
      </div></td>
    </tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div>
<?php if ($boleh): ?><div class="tirai" id="tiraiKontak" hidden><div class="modal lebar">
  <div class="modal-kepala"><h2>Catat hasil kontak</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi"><?= form_kontak([], 'followup') ?></div>
</div></div><?php endif;

<?php
/** Petugas PMB & seksinya. Orangnya akun SSO portal; akses modul PMB diberikan/dicabut di sini. */
$modul = (int) val("SELECT id FROM core_modul WHERE kode = 'pmb'");

if (adalah_post()) {
    wajib_ubah('atur');
    $op = post('op');
    $orang = (int) post('pengguna_id');
    $u = row('SELECT id, nama FROM core_pengguna WHERE id = ? AND aktif = 1', [$orang]);
    if (!$u) {
        flash('galat', 'Pilih pengguna.');
        ke('petugas');
    }
    if ($op === 'simpan') {
        $d = ['admin' => post('admin') === '1' ? 1 : 0, 'pimpinan' => post('pimpinan') === '1' ? 1 : 0, 'promosi' => post('promosi') === '1' ? 1 : 0,
            'pendaftaran' => post('pendaftaran') === '1' ? 1 : 0, 'followup' => post('followup') === '1' ? 1 : 0, 'tes' => post('tes') === '1' ? 1 : 0, 'aktif' => post('aktif') === '1' ? 1 : 0];
        if ($orang === pid() && !superadmin() && (!$d['admin'] || !$d['aktif'])) {
            flash('galat', 'Anda tidak dapat mencabut hak admin diri sendiri.');
            ke('petugas');
        }
        q('INSERT INTO pmb_petugas (pengguna_id, admin, pimpinan, promosi, pendaftaran, followup, tes, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE admin = VALUES(admin), pimpinan = VALUES(pimpinan), promosi = VALUES(promosi), pendaftaran = VALUES(pendaftaran), followup = VALUES(followup), tes = VALUES(tes), aktif = VALUES(aktif)',
            array_merge([$orang], array_values($d)));
        $seksi = array_values(array_intersect_key(SEKSI_PMB, array_filter($d)));
        $label = $d['admin'] ? 'Administrator' : ($seksi ? implode(', ', $seksi) : ($d['pimpinan'] ? 'Pimpinan' : 'Pembaca'));
        q('INSERT INTO core_akses_modul (pengguna_id, modul_id, akun_modul_id, peran_label, peran_kode, aktif) VALUES (?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE akun_modul_id = VALUES(akun_modul_id), peran_label = VALUES(peran_label), peran_kode = VALUES(peran_kode), aktif = VALUES(aktif)',
            [$orang, $modul, $orang, mb_substr($label, 0, 100), $d['admin'] ? 'admin' : ($d['pimpinan'] ? 'pimpinan' : 'operator'), $d['aktif']]);
        pmb_catat('atur_petugas', 'pengguna', $orang, $label);
        flash('ok', $u['nama'] . ' disimpan sebagai ' . $label . '.');
    } elseif ($op === 'cabut') {
        if ($orang === pid()) {
            flash('galat', 'Anda tidak dapat mencabut akses sendiri.');
            ke('petugas');
        }
        q('DELETE FROM pmb_petugas WHERE pengguna_id = ?', [$orang]);
        q('DELETE FROM core_akses_modul WHERE pengguna_id = ? AND modul_id = ?', [$orang, $modul]);
        q('UPDATE pmb_peminat SET petugas_id = NULL WHERE petugas_id = ?', [$orang]);
        pmb_catat('cabut_petugas', 'pengguna', $orang);
        flash('ok', 'Akses PMB ' . $u['nama'] . ' dicabut; peminat yang dipegangnya kembali belum ditugaskan.');
    }
    ke('petugas');
}

$daftar = rows('SELECT p.id, p.nama, p.username, p.jabatan, p.superadmin, t.admin, t.pimpinan, t.promosi, t.pendaftaran, t.followup, t.tes, t.aktif, a.peran_kode
                  FROM core_akses_modul a JOIN core_pengguna p ON p.id = a.pengguna_id LEFT JOIN pmb_petugas t ON t.pengguna_id = p.id
                 WHERE a.modul_id = ? ORDER BY t.admin DESC, p.nama', [$modul]);
$semua = rows('SELECT p.id, p.nama, p.jabatan, u.nama AS unit FROM core_pengguna p LEFT JOIN core_unit u ON u.id = p.unit_id WHERE p.aktif = 1 ORDER BY p.nama');
$subjudul = 'Siapa mengerjakan seksi apa';
$aksiKepala = '<button class="btn btn-utama" type="button" data-buka="tiraiPetugas" data-reset data-isi=\'{"pengguna_id":"","aktif":1}\'>' . pmb_ikon('tambah', 15) . ' Tambah petugas</button>'
    . (superadmin() ? '<a class="btn btn-garis" href="' . e(uis_portal_url('index.php?h=pengguna')) . '">' . pmb_ikon('profil', 15) . ' Akun baru (portal)</a>' : '');
$centang = static fn ($v): string => $v ? '<span class="lc lc-hijau">✓</span>' : '<span class="lemah">-</span>';
?>
<div class="notif notif-info"><?= pmb_ikon('info', 17) ?><div>Petugas masuk lewat portal dengan akun yang sama seperti modul lain. Superadmin portal otomatis menjadi administrator PMB. Pimpinan hanya dapat melihat.</div></div>
<div class="kartu"><div class="kartu-kepala"><h2><?= pmb_ikon('perisai', 18) ?> Petugas PMB</h2></div>
  <?php if (!$daftar): ?><?= sel_kosong('Belum ada petugas') ?><?php else: ?>
  <div class="tabel-bungkus"><table class="tabel"><thead><tr><th>Nama</th><th class="tengah">Admin</th><th class="tengah">Pimpinan</th><?php foreach (SEKSI_PMB as $l): ?><th class="tengah"><?= e(str_replace('Seksi ', '', $l)) ?></th><?php endforeach; ?><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($daftar as $p): $a = $p['admin'] ?? ($p['peran_kode'] === 'admin' ? 1 : 0); ?><tr>
    <td><b><?= e($p['nama']) ?></b><span class="sub"><?= e($p['username']) ?><?= $p['superadmin'] ? ' · superadmin' : '' ?></span></td>
    <td class="tengah"><?= $centang($a || $p['superadmin']) ?></td><td class="tengah"><?= $centang($p['pimpinan'] ?? ($p['peran_kode'] === 'pimpinan')) ?></td>
    <?php foreach (array_keys(SEKSI_PMB) as $k): ?><td class="tengah"><?= $centang($p[$k] ?? 0) ?></td><?php endforeach; ?>
    <td><?= ($p['aktif'] ?? 1) ? 'Aktif' : lencana('Nonaktif', 'abu') ?></td>
    <td><div class="aksi-baris"><button class="btn btn-hantu btn-ikon" type="button" title="Ubah" data-buka="tiraiPetugas" data-reset data-isi='<?= e(json_encode(['pengguna_id' => $p['id'], 'admin' => $a, 'pimpinan' => $p['pimpinan'] ?? ($p['peran_kode'] === 'pimpinan' ? 1 : 0), 'promosi' => $p['promosi'] ?? 0, 'pendaftaran' => $p['pendaftaran'] ?? 0, 'followup' => $p['followup'] ?? 0, 'tes' => $p['tes'] ?? 0, 'aktif' => $p['aktif'] ?? 1])) ?>'><?= pmb_ikon('ubah', 15) ?></button>
      <?php if ((int) $p['id'] !== pid()): ?><form method="post" data-konfirmasi="Cabut akses PMB <?= e($p['nama']) ?>?"><?= csrf_field() ?><input type="hidden" name="op" value="cabut"><input type="hidden" name="pengguna_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-hantu btn-ikon" type="submit" title="Cabut"><?= pmb_ikon('hapus', 15) ?></button></form><?php endif; ?></div></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<div class="tirai" id="tiraiPetugas" hidden><div class="modal"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="simpan">
  <div class="modal-kepala"><h2>Petugas PMB</h2><button type="button" class="tutup" data-tutup aria-label="Tutup"><?= pmb_ikon('tutup', 16) ?></button></div>
  <div class="modal-isi">
    <div class="form-baris"><label class="fl">Pengguna</label><select name="pengguna_id" required><option value="">— Pilih —</option><?php foreach ($semua as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['nama'] . ($s['jabatan'] ? ' — ' . $s['jabatan'] : '')) ?></option><?php endforeach; ?></select></div>
    <?php foreach (SEKSI_PMB as $k => $l): ?><label class="cek"><input type="checkbox" name="<?= $k ?>" value="1"> <span><?= e($l) ?></span></label><?php endforeach; ?>
    <hr>
    <label class="cek"><input type="checkbox" name="pimpinan" value="1"> <span>Pimpinan (melihat semua data &amp; laporan, tanpa mengubah)</span></label>
    <label class="cek"><input type="checkbox" name="admin" value="1"> <span>Administrator PMB (semua seksi &amp; pengaturan)</span></label>
    <label class="cek"><input type="checkbox" name="aktif" value="1"> <span>Aktif</span></label>
  </div>
  <div class="modal-kaki"><button type="button" class="btn btn-garis" data-tutup>Batal</button><button type="submit" class="btn btn-utama"><?= pmb_ikon('simpan', 15) ?> Simpan</button></div>
</form></div></div>

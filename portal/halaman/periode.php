<?php
/**
 * Data induk TAHUN ANGGARAN & PERIODE — satu daftar untuk seluruh modul.
 *   ?h=periode                daftar tahun anggaran beserta periode tiap modul
 *   ?h=periode&id=N|baru      ubah / tambah tahun anggaran
 */

$id = get('id');
$tanggalSah = static fn (string $t): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) && strtotime($t) !== false;

if (adalah_post()) {
    csrf_cek();
    $aksi = post('aksi');
    $pid = (int) post('id');

    if ($aksi === 'simpan') {
        $data = [
            'nama'    => mb_substr(post('nama'), 0, 120),
            'tahun'   => (int) post('tahun'),
            'mulai'   => post('mulai'),
            'selesai' => post('selesai'),
        ];
        $galat = '';
        if ($data['nama'] === '' || !$tanggalSah($data['mulai']) || !$tanggalSah($data['selesai'])) {
            $galat = 'Nama, tanggal mulai, dan tanggal selesai wajib diisi.';
        } elseif ($data['selesai'] <= $data['mulai'] || strtotime($data['selesai']) - strtotime($data['mulai']) > 550 * 86400) {
            $galat = 'Tanggal selesai harus setelah tanggal mulai, paling lama 18 bulan.';
        } elseif ($data['tahun'] < 2000 || $data['tahun'] > 2100) {
            $galat = 'Tahun anggaran tidak sah.';
        } elseif (!$pid && post('buat_sirkat') === '1' && (int) val('SELECT COUNT(*) FROM sirkat_periode WHERE tahun = ?', [$data['tahun']], 0) > 0) {
            $galat = 'SIRKAT sudah memiliki periode tahun anggaran ' . $data['tahun'] . '.';
        }
        if ($galat) {
            flash('galat', $galat);
            redirect(url('periode', ['id' => $pid ?: 'baru']));
        }
        if ($pid) {
            update('core_periode', $data, 'id = ?', [$pid]);
            catat('ubah_periode', 'periode', $pid, $data['nama']);
            flash('ok', 'Tahun anggaran disimpan. Tanggal periode di modul tidak ikut berubah sampai Anda menekan "Samakan tanggal".');
        } else {
            $pid = insert('core_periode', $data + ['kode' => induk_kode_periode($data['mulai'], $data['selesai']), 'aktif' => 0]);
            $rentang = substr($data['mulai'], 0, 4) . '/' . substr($data['selesai'], 0, 4);
            $peta = static function (string $modul, int $idModul) use ($pid): void {
                q('INSERT INTO int_peta_periode (modul_kode, periode_modul_id, core_periode_id) VALUES (?, ?, ?)', [$modul, $idModul, $pid]);
            };
            if (post('buat_sirkat') === '1') {
                $peta('sirkat', insert('sirkat_periode', ['tahun' => $data['tahun'], 'nama' => 'RKAT ' . $data['nama'], 'status' => 'tutup',
                    'ambang_nonrenop' => 0.1, 'mulai' => $data['mulai'], 'selesai' => $data['selesai'], 'keterangan' => 'Dibuat dari data induk portal.']));
            }
            if (post('buat_kinerja') === '1') {
                $peta('kinerja', insert('kinerja_periode', ['nama' => 'Tahun Kinerja ' . $rentang, 'mulai' => $data['mulai'], 'selesai' => $data['selesai'], 'tahap' => 'pelaksanaan', 'aktif' => 0]));
            }
            catat('tambah_periode', 'periode', $pid, $data['nama']);
            flash('ok', 'Tahun anggaran ditambahkan. Tekan "Jadikan aktif" bila sudah waktunya dipakai.');
        }
        redirect(url('periode'));
    }

    $inti = row('SELECT * FROM core_periode WHERE id = ?', [$pid]);
    if ($aksi === 'selaraskan') {
        $n = induk_periode_selaraskan();
        flash($n ? 'ok' : 'info', $n ? $n . ' periode modul dihubungkan ke data induk.' : 'Semua periode modul sudah terhubung.');
    } elseif ($aksi === 'samakan' && $inti) {
        $modul = post('modul');
        $idModul = (int) post('periode_modul_id');
        if (isset(INDUK_PERIODE_MODUL[$modul]) && (int) val('SELECT COUNT(*) FROM int_peta_periode WHERE modul_kode = ? AND periode_modul_id = ? AND core_periode_id = ?', [$modul, $idModul, $pid], 0) === 1) {
            q('UPDATE ' . INDUK_PERIODE_MODUL[$modul]['tabel'] . ' SET mulai = ?, selesai = ? WHERE id = ?', [$inti['mulai'], $inti['selesai'], $idModul]);
            catat('samakan_periode', 'periode', $pid, $modul . ' ' . $inti['mulai'] . ' s.d. ' . $inti['selesai']);
            flash('ok', 'Tanggal periode ' . INDUK_PERIODE_MODUL[$modul]['nama'] . ' kini sama dengan data induk.');
        }
    } elseif ($aksi === 'aktifkan' && $inti) {
        q('UPDATE core_periode SET aktif = (id = ?)', [$pid]);
        $kena = [];
        foreach (rows('SELECT modul_kode, periode_modul_id FROM int_peta_periode WHERE core_periode_id = ? ORDER BY periode_modul_id', [$pid]) as $m) {
            if ($m['modul_kode'] === 'sirkat') {
                q("UPDATE sirkat_periode SET status = IF(id = ?, 'aktif', IF(status = 'aktif', 'tutup', status))", [$m['periode_modul_id']]);
                $kena['SIRKAT'] = true;
            } elseif ($m['modul_kode'] === 'kinerja') {
                q('UPDATE kinerja_periode SET aktif = (id = ?)', [$m['periode_modul_id']]);
                $kena['SIM Kinerja'] = true;
            }
        }
        catat('aktifkan_periode', 'periode', $pid, $inti['nama']);
        flash('ok', $inti['nama'] . ' dijadikan aktif' . ($kena ? ' di ' . implode(' dan ', array_keys($kena)) : '; belum ada periode modul yang terhubung') . '.');
    }
    redirect(url('periode'));
}

induk_periode_selaraskan(); // periode yang baru dibuat di modul langsung tampil terhubung

if ($id !== '') {
    $p = $id === 'baru'
        ? ['id' => 0, 'nama' => '', 'tahun' => (int) date('Y') + 1, 'mulai' => date('Y') . '-09-01', 'selesai' => (date('Y') + 1) . '-08-31']
        : row('SELECT * FROM core_periode WHERE id = ?', [(int) $id]);
    if (!$p) {
        redirect(url('periode'));
    }
    ?>
    <div class="judul-halaman"><div>
      <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / <a href="<?= e(url('periode')) ?>">Tahun Anggaran</a> / <?= $p['id'] ? e($p['nama']) : 'Baru' ?></div>
      <h1><?= $p['id'] ? 'Ubah Tahun Anggaran' : 'Tambah Tahun Anggaran' ?></h1>
    </div></div>
    <section class="kotak" style="max-width:720px">
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <div class="kisi-form">
          <label class="medan penuh"><span>Nama</span><input type="text" name="nama" value="<?= e($p['nama']) ?>" required maxlength="120" placeholder="mis. Tahun Akademik 2027/2028"></label>
          <label class="medan"><span>Tahun anggaran (tahun berakhir)</span><input type="number" name="tahun" value="<?= (int) $p['tahun'] ?>" min="2000" max="2100" required></label>
          <label class="medan"><span>Mulai</span><input type="date" name="mulai" value="<?= e($p['mulai']) ?>" required></label>
          <label class="medan"><span>Selesai</span><input type="date" name="selesai" value="<?= e($p['selesai']) ?>" required></label>
        </div>
        <?php if (!$p['id']): ?>
          <label class="cek"><input type="checkbox" name="buat_sirkat" value="1" checked> Buat juga periode RKAT di SIRKAT</label>
          <label class="cek"><input type="checkbox" name="buat_kinerja" value="1" checked> Buat juga periode kinerja di SIM Kinerja</label>
        <?php endif; ?>
        <div class="bilah-alat" style="margin:0">
          <button class="tombol" type="submit"><?= ikon('centang', 16) ?> Simpan</button>
          <a class="tombol tombol-garis" href="<?= e(url('periode')) ?>">Batal</a>
        </div>
      </form>
    </section>
    <?php
    return;
}

$daftar = induk_periode_daftar();
?>
<div class="judul-halaman">
  <div>
    <div class="remah"><a href="<?= e(url()) ?>">Daftar Modul</a> / Tahun Anggaran</div>
    <h1>Tahun Anggaran &amp; Periode</h1>
    <p>Data induk bersama. Periode RKAT (SIRKAT) dan periode kinerja (SIM Kinerja) terhubung ke satu tahun anggaran, sehingga capaian dan anggaran dibaca pada rentang yang sama.</p>
  </div>
  <a class="tombol" href="<?= e(url('periode', ['id' => 'baru'])) ?>"><?= ikon('tambah', 16) ?> Tambah Tahun Anggaran</a>
</div>

<?php if (!$daftar): ?>
  <section class="kotak"><p class="lemah">Belum ada data induk periode.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="selaraskan"><button class="tombol" type="submit"><?= ikon('tautan', 15) ?> Bentuk dari periode modul</button></form></section>
<?php endif; ?>

<?php foreach ($daftar as $c): ?>
  <section class="kotak">
    <div class="bilah-alat" style="margin-top:0;justify-content:space-between">
      <h2 style="margin:0"><?= e($c['nama']) ?> <?= (int) $c['aktif'] ? '<span class="label label-hijau">Aktif</span>' : '' ?></h2>
      <div class="bilah-alat" style="margin:0">
        <?php if (!(int) $c['aktif']): ?>
          <form method="post" style="margin:0" data-konfirmasi="Jadikan tahun anggaran ini aktif di SIRKAT dan SIM Kinerja?">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="aktifkan"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <button class="tombol tombol-kecil" type="submit">Jadikan aktif</button></form>
        <?php endif; ?>
        <a class="tombol tombol-garis tombol-kecil" href="<?= e(url('periode', ['id' => $c['id']])) ?>"><?= ikon('ubah', 13) ?> Ubah</a>
      </div>
    </div>
    <p class="lemah">Tahun anggaran <?= (int) $c['tahun'] ?> · <?= e(tgl_indo($c['mulai'])) ?> – <?= e(tgl_indo($c['selesai'])) ?></p>
    <div class="tabel-wadah">
      <table class="tabel">
        <thead><tr><th>Modul</th><th>Periode di modul</th><th>Rentang</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach (INDUK_PERIODE_MODUL as $modul => $cfg): $isi = $c['modul'][$modul] ?? []; ?>
          <?php if (!$isi): ?>
            <tr><td><b><?= e($cfg['nama']) ?></b></td><td colspan="4" class="lemah">Belum ada periode untuk tahun anggaran ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($isi as $pm): $beda = $pm['mulai'] !== $c['mulai'] || $pm['selesai'] !== $c['selesai']; ?>
            <tr>
              <td><b><?= e($cfg['nama']) ?></b></td>
              <td><?= e($pm['nama']) ?></td>
              <td><?= e(tgl_indo($pm['mulai'])) ?> – <?= e(tgl_indo($pm['selesai'])) ?> <?= $beda ? '<span class="label label-emas">Berbeda dari induk</span>' : '<span class="label label-hijau">Sama</span>' ?></td>
              <td><?= (int) $pm['aktif'] ? '<span class="label label-hijau">Aktif</span>' : '<span class="label">Tidak aktif</span>' ?></td>
              <td class="aksi">
                <?php if ($beda): ?>
                  <form method="post" data-konfirmasi="Ubah tanggal periode <?= e($cfg['nama']) ?> menjadi <?= e(tgl_indo($c['mulai'])) ?> – <?= e(tgl_indo($c['selesai'])) ?>? Perhitungan capaian pada modul itu mengikuti tanggal baru.">
                    <?= csrf_field() ?><input type="hidden" name="aksi" value="samakan"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <input type="hidden" name="modul" value="<?= e($modul) ?>"><input type="hidden" name="periode_modul_id" value="<?= (int) $pm['id'] ?>">
                    <button class="tombol tombol-garis tombol-kecil" type="submit">Samakan tanggal</button></form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endforeach; ?>

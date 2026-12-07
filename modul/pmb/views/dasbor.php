<?php
/** Tampilan Beranda PMB. Dibungkus fungsi agar tidak menimpa variabel perute ($judul, $h, dst). */
function dsb_tampil(array $d): void
{
    $r = $d['r'];
    $deret = $d['deret'];
    $target = (int) array_sum(array_column($d['prodi'], 'target'));
    $capaian = $target ? $r['pendaftar'] / $target * 100 : 0;
    $ikon = static fn (string $nama, string $warna): string => '<span class="dsb-ikon" style="--c:' . $warna . '">' . pmb_ikon($nama, 17) . '</span>';
    $kepala = static fn (string $nama, string $warna, string $judul, string $kanan = ''): string => '<header class="dsb-kepala">' . $ikon($nama, $warna)
        . '<div><h2>' . e($judul) . '</h2></div>' . $kanan . '</header>';
    $kosong = static fn (string $teks): string => '<p class="dsb-kosong">' . pmb_ikon('kosong', 30) . e($teks) . '</p>';

    $belumSiap = array_filter($d['siap'], static fn ($s) => !$s[2]);
    $tugas = array_filter($d['tugas'], static fn ($t) => $t[2] > 0); // pekerjaan yang sudah beres tidak ditampilkan
    $perlu = count($tugas);

    /* ---- kartu angka: [kunci, label, nilai, ikon, warna, keterangan, grafik kecil] ---- */
    $naik = static fn (int $n): string => $n ? '<em class="dsb-naik">+' . angka($n) . '</em> dalam 30 hari' : '';
    $meteran = static fn (int $bagian, int $total): string => '<span class="dsb-meter"><i style="width:' . ($total ? round(min(100, $bagian / $total * 100), 1) : 0) . '%"></i></span>';
    $kpi = [
        ['surat', 'Surat sosialisasi', $r['surat'], 'surat', '#6a4ce2', $naik($deret['baru']['surat']), dsb_spark($deret['seri']['surat'])],
        ['peminat', 'Peminat', $r['peminat'], 'target', '#f47230', $naik($deret['baru']['peminat']), dsb_spark($deret['seri']['peminat'])],
        ['pendaftar', 'Pendaftar', $r['pendaftar'], 'grup', 'var(--dsb-utama)', $naik($deret['baru']['pendaftar']), dsb_spark($deret['seri']['pendaftar'])],
        ['lunas', 'Formulir lunas', $r['lunas'], 'uang', '#00957a', $r['pendaftar'] ? '<em>' . dsb_persen($r['lunas'], $r['pendaftar']) . '</em> dari pendaftar' : '', $meteran($r['lunas'], $r['pendaftar'])],
        ['lulus', 'Lulus seleksi', $r['lulus'], 'topi', '#008a17', $r['tes'] ? '<em>' . dsb_persen($r['lulus'], $r['tes']) . '</em> dari peserta' : '', $meteran($r['lulus'], $r['tes'])],
    ];

    /* ---- capaian per fakultas ---- */
    $fak = [];
    foreach ($d['prodi'] as $p) {
        $f = $p['fakultas'] !== '' && $p['fakultas'] !== '-' ? $p['fakultas'] : 'Lainnya';
        $fak[$f] ??= ['pendaftar' => 0, 'target' => 0, 'prodi' => []];
        $fak[$f]['pendaftar'] += $p['pendaftar'];
        $fak[$f]['target'] += $p['target'];
        $fak[$f]['prodi'][] = $p;
    }
    ?>
<div class="dsb">

  <section class="dsb-hero">
    <div class="dsb-hero-isi">
      <div class="dsb-sapa">
        <?= avatar($d['nama'], 'besar') ?>
        <div><span><?= e($d['salam']) ?>,</span><h1><?= e($d['nama']) ?></h1><p><?= e($d['jabatan']) ?></p></div>
      </div>
      <div class="dsb-chip">
        <span class="dsb-hanya-hp"><?= pmb_ikon('kalender', 14) ?><?= e($d['periode']) ?></span>
        <?php if ($d['tahap'] !== ''): ?><span><?= pmb_ikon('target', 14) ?><?= e($d['tahap']) ?></span><?php endif; ?>
        <span id="jamDigital" class="dsb-jam"><b data-jd="hari"><?= e(NAMA_HARI[(int) date('w')]) ?></b>, <span data-jd="tanggal"><?= e(tgl_indo(date('Y-m-d'))) ?></span> · <b data-jd="jam"><?= date('H:i') ?></b>:<span data-jd="detik"><?= date('s') ?></span> WIB</span>
      </div>
      <?php if ($d['aksi']): ?><nav class="dsb-aksi no-cetak" aria-label="Pintasan">
        <?php foreach ($d['aksi'] as [$url, $ik, $label]): ?><a href="<?= e($url) ?>"><?= pmb_ikon($ik, 15) ?><?= e($label) ?></a><?php endforeach; ?>
      </nav><?php endif; ?>
    </div>
    <div class="dsb-capai">
      <?= dsb_cincin($capaian, '<b>' . e($target ? dsb_persen($r['pendaftar'], $target) : '-') . '</b><small>tercapai</small>', 'besar') ?>
      <div><span>Target pendaftar</span><strong><?= angka($r['pendaftar']) ?><small> / <?= $target ? angka($target) : '-' ?></small></strong>
        <?php if (!$target): ?><p>Target program studi belum diisi</p><?php endif; ?></div>
    </div>
  </section>

  <?php if ($belumSiap): ?>
  <section class="dsb-siap no-cetak">
    <div class="dsb-siap-judul"><?= $ikon('seru', '#d97a12') ?><div><b>Perlu disiapkan</b></div></div>
    <ul>
      <?php foreach ($belumSiap as [, $belum, , $url]): $tag = $url !== '' ? 'a' : 'span'; ?>
      <li class="belum"><<?= $tag ?><?= $tag === 'a' ? ' href="' . e($url) . '"' : '' ?>><?= pmb_ikon('seru', 14) ?><?= e($belum) ?></<?= $tag ?>></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <div class="dsb-angka">
    <?php foreach ($kpi as [$k, $label, $n, $ik, $warna, $ket, $gbr]): $url = $d['tautan'][$k]; $tag = $url !== '' ? 'a' : 'div'; ?>
    <<?= $tag ?> class="dsb-kartu dsb-tile" style="--c:<?= $warna ?>"<?= $url !== '' ? ' href="' . e($url) . '"' : '' ?>>
      <span class="dsb-tile-atas"><?= $ikon($ik, $warna) ?><span><?= e($label) ?></span></span>
      <strong><?= angka($n) ?></strong>
      <span class="dsb-tile-ket"><?= $ket ?></span>
      <?= $gbr ?>
    </<?= $tag ?>>
    <?php endforeach; ?>
  </div>

  <div class="dsb-dua">
    <section class="dsb-kartu">
      <?= $kepala('grafik', 'var(--dsb-utama)', 'Pertumbuhan peminat & pendaftar',
          '<ul class="dsb-legenda"><li><i class="peminat"></i>Peminat <b>' . angka(end($deret['seri']['peminat'])) . '</b></li><li><i class="pendaftar"></i>Pendaftar <b>' . angka(end($deret['seri']['pendaftar'])) . '</b></li></ul>') ?>
      <?= dsb_grafik_area($deret) ?>
    </section>
    <section class="dsb-kartu">
      <?= $kepala('seru', '#d9465f', 'Perlu dikerjakan', $d['tugas'] ? '<span class="dsb-pil ' . ($perlu ? 'merah' : 'hijau') . '">' . ($perlu ? $perlu . ' perlu perhatian' : 'Semua beres') . '</span>' : '') ?>
      <?php if (!$tugas): ?><?= $kosong($d['tugas'] ? 'Tidak ada pekerjaan yang menunggu' : 'Tidak ada tugas untuk peran Anda') ?><?php else: ?><ul class="dsb-tugas">
        <?php foreach ($tugas as [$ik, $label, $n, $url, $warna, $mendesak]): ?>
        <li><a href="<?= e($url) ?>"><?= $ikon($ik, $warna) ?><span><?= e($label) ?></span>
          <b class="dsb-pil <?= $mendesak ? 'merah' : 'emas' ?>"><?= angka($n) ?></b></a></li>
        <?php endforeach; ?>
      </ul><?php endif; ?>
    </section>
  </div>

  <div class="dsb-tiga">
    <section class="dsb-kartu">
      <?= $kepala('target', 'var(--dsb-utama)', 'Corong penerimaan') ?>
      <?= dsb_corong($d['corong']) ?>
    </section>
    <?php if ($d['status'] !== null): ?><section class="dsb-kartu">
      <?= $kepala('grup', 'var(--dsb-utama)', 'Status pendaftar') ?>
      <?= $r['pendaftar'] ? dsb_donat($d['status'], 'pendaftar') : $kosong('Belum ada data pendaftar') ?>
    </section><?php endif; ?>
    <?php if ($d['sumber'] !== null): ?><section class="dsb-kartu">
      <?= $kepala('target', '#f47230', 'Sumber peminat') ?>
      <?= $d['sumber'] ? dsb_batang($d['sumber'], 'jingga') : $kosong('Belum ada data peminat') ?>
    </section><?php endif; ?>
  </div>

  <div class="dsb-dua">
    <section class="dsb-kartu">
      <?= $kepala('topi', 'var(--dsb-utama)', 'Capaian target per program studi') ?>
      <?php foreach ($fak as $nama => $f): ?>
      <h3 class="dsb-fak"><?= e($nama) ?><small><?= angka($f['pendaftar']) ?> / <?= $f['target'] ? angka($f['target']) : '-' ?></small></h3>
      <ul class="dsb-prodi">
        <?php $urut = $f['prodi']; usort($urut, static fn ($a, $b) => [$b['target'] ? $b['pendaftar'] / $b['target'] : 0, $b['pendaftar']] <=> [$a['target'] ? $a['pendaftar'] / $a['target'] : 0, $a['pendaftar']]); ?>
        <?php foreach ($urut as $p): $pct = $p['target'] ? $p['pendaftar'] / $p['target'] * 100 : 0; ?>
        <li tabindex="0" data-tip="<?= e(angka($p['pendaftar']) . ' dari target ' . ($p['target'] ? angka($p['target']) : '-') . "\n" . $p['prodi'] . ' · ' . angka($p['peminat']) . ' peminat · ' . angka($p['lulus']) . ' lulus') ?>">
          <span class="nm"><?= e($p['prodi']) ?></span><span class="jalur"><i style="width:<?= round(min(100, $pct), 2) ?>%<?= $p['pendaftar'] ? ';min-width:8px' : '' ?>"></i></span>
          <span class="n"><b><?= angka($p['pendaftar']) ?></b> / <?= $p['target'] ? angka($p['target']) : '-' ?></span><span class="pct"><?= $p['target'] ? dsb_persen($p['pendaftar'], $p['target']) : '-' ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endforeach; ?>
    </section>
    <div class="dsb-tumpuk">
      <section class="dsb-kartu">
        <?= $kepala('gedung', 'var(--dsb-utama)', 'Capaian per fakultas') ?>
        <div class="dsb-fakultas">
          <?php foreach ($fak as $nama => $f): if (!$f['target']) { continue; } ?>
          <div><?= dsb_cincin($f['pendaftar'] / $f['target'] * 100, '<b>' . e(dsb_persen($f['pendaftar'], $f['target'])) . '</b>') ?>
            <span><?= e(preg_replace('/^Fakultas\s+/u', '', $nama)) ?></span><small><?= angka($f['pendaftar']) ?> / <?= angka($f['target']) ?></small></div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php if ($d['surat'] !== null): ?><section class="dsb-kartu">
        <?= $kepala('surat', '#6a4ce2', 'Status surat sosialisasi') ?>
        <?= $r['surat'] ? dsb_batang($d['surat'], 'ungu rapat') : $kosong('Belum ada surat sosialisasi') ?>
      </section><?php endif; ?>
    </div>
  </div>

  <?php if ($d['agenda'] !== null || $d['baru'] !== null): ?>
  <div class="dsb-sejajar">
    <?php if ($d['agenda'] !== null): ?><section class="dsb-kartu">
      <?= $kepala('kalender', 'var(--dsb-utama)', 'Agenda mendatang') ?>
      <?php if (!$d['agenda']): ?><?= $kosong('Belum ada agenda terjadwal') ?><?php else: ?><ol class="dsb-agenda">
        <?php foreach ($d['agenda'] as [$tgl, $nama, $ket, $url, $jenis, $warna]): $t = strtotime($tgl); ?>
        <li style="--c:<?= $warna ?>"><time datetime="<?= e($tgl) ?>"><b><?= date('j', $t) ?></b><span><?= e(mb_substr(NAMA_BULAN[(int) date('n', $t)], 0, 3)) ?></span></time>
          <a href="<?= e($url) ?>"><b><?= e($nama) ?></b><small><?= e($ket) ?></small></a><span class="dsb-tag"><?= e($jenis) ?></span></li>
        <?php endforeach; ?>
      </ol><?php endif; ?>
    </section><?php endif; ?>
    <?php if ($d['baru'] !== null): ?><section class="dsb-kartu">
      <?= $kepala('target', '#f47230', 'Peminat terbaru') ?>
      <?php if (!$d['baru']): ?><?= $kosong('Belum ada peminat') ?><?php else: ?><ul class="dsb-orang">
        <?php foreach ($d['baru'] as [$nama, $asal, $status, $dibuat, $url]): ?>
        <li><?= avatar((string) $nama) ?><a href="<?= e($url) ?>"><b><?= e($nama) ?></b><small><?= e($asal !== '' ? $asal : '-') ?></small></a><?= lencana_dari(STATUS_PEMINAT, $status) ?><time><?= e(tanggal_pendek($dibuat)) ?></time></li>
        <?php endforeach; ?>
      </ul><?php endif; ?>
    </section><?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php
}

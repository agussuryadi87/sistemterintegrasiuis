<?php
/** Beranda PMB: angka utama, grafik pertumbuhan, corong, status, capaian target, dan pekerjaan menunggu. */
require __DIR__ . '/../lib/dasbor.php';
require __DIR__ . '/../views/dasbor.php';

$periode = periode_pilih();
$subjudul = 'PMB ' . $periode['nama'];
dsb_tampil(dsb_data($periode));

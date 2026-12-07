<?php

require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/model.php';

mulai_sesi();

if (!sudah_masuk()) {
    json_out(['galat' => 'Sesi berakhir. Muat ulang halaman lalu masuk kembali.'], 401);
}

$aksi = $_GET['aksi'] ?? '';

switch ($aksi) {

    case 'cari_sbm':
        $q        = trim($_GET['q'] ?? '');
        $kelompok = trim($_GET['kelompok'] ?? '');
        $batas    = 40;

        $sql = 'SELECT id, kode, kategori, kelompok, uraian, satuan, harga, label FROM sirkat_ref_sbm WHERE 1';
        $par = [];

        if ($kelompok !== '') {
            $sql .= ' AND kelompok = ?';
            $par[] = $kelompok;
        }
        if ($q !== '') {
            foreach (preg_split('/\s+/', $q) as $kata) {
                if ($kata === '') continue;
                $sql .= ' AND (uraian LIKE ? OR kode LIKE ? OR kategori LIKE ? OR kelompok LIKE ?)';
                $suka = '%' . $kata . '%';
                array_push($par, $suka, $suka, $suka, $suka);
            }
        }
        $sql .= ' ORDER BY (kategori LIKE "AT COST%"), kode LIMIT ' . $batas;

        $hasil = array_map(static function (array $s): array {
            $atCost = stripos((string) $s['kategori'], 'AT COST') !== false;
            return [
                'id'       => (int) $s['id'],
                'kode'     => $s['kode'],
                'uraian'   => $s['uraian'],
                'kategori' => $s['kategori'],
                'kelompok' => $s['kelompok'],
                'satuan'   => $s['satuan'],
                'harga'    => (float) $s['harga'],
                'harga_fmt'=> $atCost ? 'diisi manual' : rupiah($s['harga']),
                'at_cost'  => $atCost,
            ];
        }, rows($sql, $par));

        json_out(['hasil' => $hasil]);

    case 'sbm_detail':
        $s = row('SELECT * FROM sirkat_ref_sbm WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
        if (!$s) {
            json_out(['galat' => 'Item SBM tidak ditemukan.'], 404);
        }
        $s['at_cost'] = stripos((string) $s['kategori'], 'AT COST') !== false;
        $s['harga']   = (float) $s['harga'];
        json_out($s);

    case 'putus_komite':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_out(['galat' => 'Permintaan harus POST.'], 405);
        }
        csrf_check();
        $hasil = putus_komite_cepat(
            (int) ($_POST['program_id'] ?? 0),
            (string) ($_POST['status'] ?? ''),
            $_POST['catatan'] ?? null
        );
        json_out($hasil, $hasil['ok'] ? 200 : 400);

    case 'simpan_saran':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_out(['galat' => 'Permintaan harus POST.'], 405);
        }
        csrf_check();
        $hasil = simpan_saran_komite(
            (int) ($_POST['program_id'] ?? 0),
            (string) ($_POST['teks'] ?? '')
        );
        json_out($hasil, $hasil['ok'] ? 200 : 400);

    case 'simpan_catatan':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_out(['galat' => 'Permintaan harus POST.'], 405);
        }
        csrf_check();
        $hasil = simpan_catatan_keputusan(
            (int) ($_POST['program_id'] ?? 0),
            (string) ($_POST['teks'] ?? '')
        );
        json_out($hasil, $hasil['ok'] ? 200 : 400);

    case 'simpan_narasi':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_out(['galat' => 'Permintaan harus POST.'], 405);
        }
        csrf_check();
        $kirim = [];
        foreach (['program', 'baseline', 'mekanisme', 'kpi', 'pic_program'] as $m) {
            if (array_key_exists($m, $_POST)) {
                $kirim[$m] = (string) $_POST[$m];
            }
        }
        $hasil = simpan_narasi_program((int) ($_POST['program_id'] ?? 0), $kirim);
        json_out($hasil, $hasil['ok'] ? 200 : 400);

    case 'simpan_aktivitas':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_out(['galat' => 'Permintaan harus POST.'], 405);
        }
        csrf_check();
        $hasil = simpan_aktivitas_item(
            (int) ($_POST['item_id'] ?? 0),
            (string) ($_POST['teks'] ?? '')
        );
        json_out($hasil, $hasil['ok'] ? 200 : 400);

    case 'simpan_laporan':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_out(['galat' => 'Permintaan harus POST.'], 405);
        }
        csrf_check();
        $hasil = simpan_laporan_program(
            (int) ($_POST['program_id'] ?? 0),
            (string) ($_POST['tautan'] ?? ''),
            (string) ($_POST['akar_masalah'] ?? '')
        );
        json_out($hasil, $hasil['ok'] ? 200 : 400);

    case 'kelompok_sbm':
        json_out(['hasil' => array_column(
            rows('SELECT DISTINCT kelompok FROM sirkat_ref_sbm WHERE kelompok <> "" ORDER BY kelompok'),
            'kelompok'
        )]);

    default:
        json_out(['galat' => 'Aksi tidak dikenali.'], 400);
}

<?php
/** Hak akses PMB: admin, pimpinan (lihat semua), dan empat seksi. */

const SEKSI_PMB = [
    'promosi'     => 'Seksi Promosi',
    'pendaftaran' => 'Seksi Pendaftaran',
    'followup'    => 'Seksi Follow-up',
    'tes'         => 'Seksi Tes',
];

/** @return array{admin:bool,pimpinan:bool,promosi:bool,pendaftaran:bool,followup:bool,tes:bool}|null */
function pmb_peran(): ?array
{
    static $hasil = false;
    if ($hasil !== false) {
        return $hasil;
    }
    $kosong = ['admin' => false, 'pimpinan' => false, 'promosi' => false, 'pendaftaran' => false, 'followup' => false, 'tes' => false];
    if (superadmin()) {
        return $hasil = ['admin' => true] + $kosong;
    }
    $akses = row("SELECT a.peran_kode FROM core_akses_modul a JOIN core_modul m ON m.id = a.modul_id AND m.kode = 'pmb'
                   WHERE a.pengguna_id = ? AND a.aktif = 1", [pid()]);
    if (!$akses) {
        return $hasil = null;
    }
    $t = row('SELECT * FROM pmb_petugas WHERE pengguna_id = ?', [pid()]);
    if ($t) {
        if (!$t['aktif']) {
            return $hasil = null;
        }
        foreach ($kosong as $k => $_) {
            $kosong[$k] = (bool) $t[$k];
        }
        return $hasil = $kosong;
    }
    // belum diatur di PMB: ikuti peran yang dipilih administrator portal
    $kosong['admin'] = $akses['peran_kode'] === 'admin';
    $kosong['pimpinan'] = $akses['peran_kode'] === 'pimpinan';
    return $hasil = $kosong;
}

function pmb_admin(): bool
{
    return (bool) (pmb_peran()['admin'] ?? false);
}

/** Boleh melihat data suatu seksi: petugas seksi itu, admin, atau pimpinan. */
function boleh_lihat(string $seksi): bool
{
    $p = pmb_peran();
    if (!$p) {
        return false;
    }
    if ($p['admin']) {
        return true;
    }
    if ($seksi === 'atur') {
        return false;
    }
    if ($seksi === 'umum') {
        return true;
    }
    if ($seksi === 'laporan') {
        return $p['pimpinan'] || $p['promosi'] || $p['pendaftaran'] || $p['followup'] || $p['tes'];
    }
    if ($seksi === 'siaran') {
        return $p['pimpinan'] || $p['followup'] || $p['pendaftaran'];
    }
    // data pendaftar dipakai lintas seksi
    if ($seksi === 'pendaftar') {
        return $p['pimpinan'] || $p['pendaftaran'] || $p['followup'] || $p['tes'];
    }
    return $p['pimpinan'] || !empty($p[$seksi]);
}

/** Boleh menambah/mengubah data suatu seksi (pimpinan hanya membaca). */
function boleh_ubah(string $seksi): bool
{
    $p = pmb_peran();
    if (!$p) {
        return false;
    }
    if ($p['admin']) {
        return true;
    }
    if ($seksi === 'siaran') {
        return $p['followup'] || $p['pendaftaran'];
    }
    if ($seksi === 'pendaftar') {
        return $p['pendaftaran'];
    }
    return !empty($p[$seksi]);
}

/** Data kesehatan bersifat pribadi: hanya Seksi Tes dan admin. */
function boleh_kesehatan(): bool
{
    $p = pmb_peran();
    return $p && ($p['admin'] || $p['tes']);
}

function label_peran(): string
{
    $p = pmb_peran() ?? [];
    if (!empty($p['admin'])) {
        return 'Administrator PMB';
    }
    $s = array_values(array_intersect_key(SEKSI_PMB, array_filter($p)));
    if (!empty($p['pimpinan'])) {
        array_unshift($s, 'Pimpinan');
    }
    return $s ? implode(', ', $s) : 'Pembaca';
}

function pmb_tolak(string $pesan = 'Halaman ini di luar hak akses seksi Anda.'): void
{
    http_response_code(403);
    pmb_layout('Akses ditolak', 'galat', '<div class="kartu">' . sel_kosong('Akses ditolak', $pesan,
        '<a class="btn btn-utama btn-kecil" href="' . e(pmb_url()) . '">Kembali ke Beranda</a>') . '</div>');
    exit;
}

function wajib_lihat(string $seksi): void
{
    if (!boleh_lihat($seksi)) {
        pmb_tolak();
    }
}

/** Dipanggil di awal setiap aksi POST: periksa CSRF dan hak ubah. */
function wajib_ubah(string $seksi): void
{
    csrf_cek();
    if (!boleh_ubah($seksi)) {
        pmb_tolak('Anda hanya dapat melihat data ini.');
    }
}

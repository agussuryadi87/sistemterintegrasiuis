<?php
/**
 * Membuka modul: periksa hak akses → terbitkan tiket SSO sekali pakai → arahkan ke modul.
 * Alamat: index.php?h=buka&modul=<kode>[&kembali=<alamat di dalam modul>]
 */

$m = row('SELECT * FROM core_modul WHERE kode = ?', [get('modul')]);

if (!$m || $m['status'] !== 'aktif' || $m['path'] === '') {
    flash('info', $m ? 'Modul "' . $m['nama'] . '" masih dalam pengembangan.' : 'Modul tidak ditemukan.');
    redirect(url());
}

$akses = row('SELECT * FROM core_akses_modul WHERE pengguna_id = ? AND modul_id = ? AND aktif = 1 AND akun_modul_id IS NOT NULL',
             [pid(), $m['id']]);
if (!$akses && superadmin() && !isset(AKUN_MODUL[$m['kode']])) {
    // Superadmin otomatis menjadi administrator di modul berbasis modul-kit
    q('INSERT INTO core_akses_modul (pengguna_id, modul_id, akun_modul_id, peran_label, peran_kode, aktif) VALUES (?, ?, ?, ?, ?, 1)
       ON DUPLICATE KEY UPDATE akun_modul_id = VALUES(akun_modul_id), aktif = 1', [pid(), $m['id'], pid(), 'Administrator', 'admin']);
    $akses = true;
}
if (!$akses) {
    catat('akses_ditolak', 'modul', (int) $m['id'], $m['kode']);
    flash('galat', 'Anda belum memiliki akses ke ' . $m['nama'] . '. Hubungi administrator untuk diberi akses.');
    redirect(url());
}

catat('buka_modul', 'modul', (int) $m['id'], $m['kode']);
redirect(terbitkan_tiket($m, get('kembali')));

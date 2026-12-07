<?php
/**
 * Keluar dari seluruh sistem. Hanya lewat formulir (POST + CSRF) agar tidak dapat dipicu tautan dari situs lain.
 * Keluar dari modul mencabut sesi inti di modulnya sendiri lalu menuju halaman masuk (lihat uis_portal_keluar()).
 */

if (!adalah_post()) {
    redirect(pengguna() ? url() : url('masuk'));
}
csrf_cek();
keluar();
mulai_sesi();
redirect(url('masuk', ['pesan' => 'keluar']));

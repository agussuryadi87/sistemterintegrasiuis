# Sistem Informasi Terintegrasi — Universitas Ibnu Sina (SITI UIS)

Portal SSO + modul per bidang/unit/lembaga di atas SATU database `uis_terintegrasi` (90 tabel).
Modul saat ini: **SIM Kinerja** (hanya pencatatan kinerja + Administrasi Surat), **BAUK** (Bidang Keuangan, Kepegawaian & BKD, Sarana dan Prasarana, Perencanaan dan Hibah; tabel `bauk_*`, hak akses sendiri; dipisah dari SIM Kinerja lewat `alat/pisah-bauk.php`), **SIRKAT**, dan **SIM PMB** (`modul/pmb`, tabel `pmb_*`: seksi Promosi, Pendaftaran, Follow-up, Tes; surat sosialisasi bernomor otomatis, link biodata publik, impor/ekspor Sevima, siaran WhatsApp, seleksi, laporan; pasang: `php alat/pasang-pmb.php`). Bahasa kode, UI, dokumentasi: **Bahasa Indonesia**. PHP 8.0 native, MariaDB 10.4, XAMPP.

## Aturan mutlak
- **Jangan menyentuh sistem lama yang berjalan:** `C:\xampp\htdocs\sirkat`, `C:\xampp\htdocs\simkinerja`, DB `sirkat_uis`,
  `simkinerja_bauk`. Kerja hanya di folder ini + DB `uis_terintegrasi`.
- **Jangan membangun modul/fitur di luar permintaan pengguna.** (Enam modul tambahan yang pernah dibuat tanpa diminta sudah dihapus
  atas permintaan pengguna.) Tanyakan atau tunggu perintah untuk modul baru.
- Tema visual: SUSUNAN tampilan portal tetap (kepala + kotak modul kiri + panel kanan di atas foto kampus); WARNA/DESAIN mengikuti SIM Kinerja = gaya macOS putih bersih, biru `#1f5fbf` (lapisan di akhir `assets/css/portal.css`). Jangan ubah susunan. Font Segoe UI 15px.
- Desain "macOS" (tema Kantor SIM Kinerja) berlaku untuk portal, SIM Kinerja, DAN SIRKAT (`modul/sirkat/assets/css/tema-macos.css`; warna merek hijau di `app.css` sudah diganti navy). Modul baru wajib memakai desain yang sama.
- Modul tidak menulis tabel modul lain (relasi lewat `int_*`, view, atau membaca). Jangan menimpa status resmi dengan data otomatis.
- Pengguna meminta kerja otomatis tanpa banyak konfirmasi untuk hal yang masuk lingkup perintahnya.

## Peta folder
```
index.php            router portal            assets/   css/portal.css, css/modul-kit.css, js, img
config/              database.php, app.php
core/                db, auth (SSO), modul, integrasi, sinkron, helpers, ikon, jembatan-modul
                     induk (data induk periode & unit), telusur (capaian ⇄ anggaran, hanya baca), beranda (komponen Beranda)
core/kit/            infrastruktur modul berbasis definisi (siap pakai, belum dipakai modul)
portal/halaman/      beranda, masuk, buka, profil, dasbor, integrasi, pengguna, unit, modul, pengumuman, log
modul/kinerja, modul/bauk, modul/sirkat   modul (kode asli + lib/integrasi.php)
modul/pmb            SIM PMB (index.php perute, lib/, pages/, views/, database/skema.sql)
database/            skema-inti.sql, buat-akun-db.sql      alat/   bangun-database, cadangan-db, akun-uji, prefiks-tabel, pasang-pmb,
                                                                  perbaikan-audit-202612, koreksi-target-tw
docs/                ARSITEKTUR, ROADMAP, PANDUAN-MODUL-BARU, PANDUAN-PENGGUNA, OPERASIONAL
```

## Konvensi
- Awalan tabel = kode modul (`core_ int_ kinerja_ bauk_ sirkat_ pmb_`). Helper DB: `q() rows() row() val() insert() update() in_placeholder()`.
- Login hanya di portal; modul memanggil `uis_jembatan_sesi()` di `mulai_sesi()`. Setiap POST `csrf_cek()`; keluaran `e()`.
- Skala tampilan bawaan 110% (layar ≥ 1056px; HP & cetak 100%): blok `html { --skala: 1.1; zoom: var(--skala) }` di akhir
  `assets/css/portal.css` dan `app.css` tiap modul. Di CSS tulis satuan layar sebagai `calc(100vh / var(--skala, 1))`; di JS,
  hasil `clientX/getBoundingClientRect()` dibagi zoom `<html>` sebelum dipakai sebagai posisi/ukuran CSS.

## Perintah
- Bangun ulang DB: `php alat/bangun-database.php --kinerja=<dump> --sirkat=<dump> --ganti` (MENGHAPUS DB terpadu).
- Cadangan/pulihkan: `php alat/cadangan-db.php [--pulihkan=berkas]`. Akun uji: `php alat/akun-uji.php [--hapus]` (hapus setelah dipakai).
- Lint: `for f in $(find . -name '*.php'); do php -l $f; done`.

Status & lanjutan: `docs/ROADMAP.md`.

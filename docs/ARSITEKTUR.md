# Arsitektur Sistem Informasi Terintegrasi UIS

## 1. Gambaran besar

```
                    ┌──────────────────────────────────────────────┐
  Pengguna ───────► │  PORTAL  (index.php)                         │
                    │  Login tunggal · Daftar Modul · Profil       │
                    │  Administrasi · Integrasi · Dasbor Pimpinan  │
                    └───────┬───────────────────────┬──────────────┘
                tiket SSO   │  (60 detik, 1× pakai) │
                            ▼                       ▼
                   modul/kinerja              modul/sirkat           modul berikutnya …
                   SIM Kinerja (BAUK)         RKAT & Anggaran
                            │ kinerja_*              │ sirkat_*
                            ▼                        ▼
  ┌──────────────────────────────────────────────────────────────────────────┐
  │  SATU DATABASE  uis_terintegrasi   (90 tabel + 2 view)                    │
  │  core_*  identitas, unit, modul, sesi, log     int_*  relasi lintas modul  │
  └──────────────────────────────────────────────────────────────────────────┘
```

**Prinsip:** satu bidang/unit/lembaga = satu modul. Data bersama (orang, unit) hanya ada di `core_*`. Modul tidak menulis
tabel modul lain; keterkaitan lewat `int_*`, view `v_int_*`, atau membaca tabel modul lain.

## 2. Modul saat ini
| Modul | Awalan | Isi |
|---|---|---|
| SIM Kinerja | `kinerja_` | catatan harian, evaluasi, aset, RAPB, rapat, dosen |
| SIRKAT | `sirkat_` | RKAT, RAB, komite anggaran, monev |
| SIM PMB | `pmb_` | promosi & surat sosialisasi, link biodata, pendaftar (impor Sevima), follow-up & siaran WA, tes & kelulusan, laporan |

Relasi SIM Kinerja ⇄ SIRKAT:
```
core_unit ◄── int_peta_unit ──► kinerja_unit / sirkat_unit             (satu struktur organisasi)
kinerja_kegiatan ── int_tautan_program ──► sirkat_rkat_program         (bukti pelaksanaan program)
```
Fitur: pilihan Program RKAT di Catatan Harian · label di Pemantauan Tim · Kontribusi program di Evaluasi ·
bukti kinerja & saran status di Monev SIRKAT · menu Integrasi (ringkasan per unit, penautan, pagu disetujui komite) ·
Dasbor Pimpinan · telusur capaian ⇄ anggaran (`core/telusur.php`, hanya membaca):
indikator Renop → program RKAT → target & realisasi (`sirkat_monev`) → RAB & realisasi dana → `kinerja_tugas_program`
→ catatan harian (`int_tautan_program`).

**Data induk bersama** (`core/induk.php`): `core_periode` + `int_peta_periode` (tahun anggaran → periode tiap modul),
`core_unit` + `int_peta_unit`, `core_pengguna` + `core_akses_modul`. **Komponen Beranda bersama:** `core/beranda.php`,
`assets/css/beranda-uis.css`, `assets/js/beranda-uis.js` (SIM Kinerja & SIRKAT).

## 3. Single Sign-On
1. Login di portal → baris `core_sesi`.
2. Klik kartu modul → `?h=buka&modul=<kode>` memeriksa `core_akses_modul`, menerbitkan `core_sso_tiket`
   (SHA-256, 60 detik, 1× pakai) → redirect ke modul `?uis_tiket=…`.
3. `core/jembatan-modul.php` menukar tiket; modul membuat sesinya (cookie sendiri: `UIST_KINERJA`, `UIST_SIRKAT`).
4. Tiap permintaan modul memeriksa `core_sesi` → keluar di mana pun = keluar dari semua.
5. Hak rinci tetap milik modul (peran & izin SIM Kinerja / SIRKAT). Akun jabatan SIRKAT dikelola lewat akun `admin`.

## 4. Hak akses portal
Superadmin (semua) · pejabat (kepala biro/bidang: Integrasi & Dasbor Pimpinan sesuai lingkup unit) · pengguna biasa
(Daftar Modul, Profil). Sinkronisasi akun modul → akun SSO: `core/sinkron.php`.

## 5. Infrastruktur modul baru (`core/kit`)
Mesin modul berbasis definisi (CRUD, peran admin/operator/pimpinan/pembaca, lingkup unit, dasbor, laporan) disiapkan
untuk modul bidang berikutnya; saat ini belum ada modul yang memakainya. Lihat `PANDUAN-MODUL-BARU.md`.

## 6. Hasil migrasi data (14 Nov 2026)
- SIM Kinerja: dump produksi 14 Nov 2026. SIRKAT: dump 12 Okt 2026 (DB lokal `sirkat_uis` rusak).
- 63 unit inti; 157 akun SSO (admin digabung lintas modul; 7 username ganda SIM Kinerja diberi username SSO baru, sandi tetap):
  `andi.humaimah`, `maisarah.pertiwi`, `apriadi`, `andi.taher`, `choirul.anam`, `ishak`, `rosalina`.

## 7. Keamanan
Kata sandi bcrypt; batas percobaan per username & IP; CSRF di setiap POST; header keamanan + CSP; folder
`config/ core/ alat/ database/ docs/ logs/ portal/ cadangan/` ditolak dari web; tiket SSO anti open-redirect.
Rekomendasi produksi: `OPERASIONAL.md`.

## Modul BAUK (dipisah dari SIM Kinerja)
BAUK memuat Bidang Keuangan (RAPB, audit), Kepegawaian & BKD (data dosen), Sarana dan Prasarana (aset, kartu kontrol CS), dan Perencanaan dan Hibah.
Tabel `bauk_*` (pengguna, peran, izin, unit, log sendiri); sesi `UIST_BAUK`; masuk lewat SSO portal. SIM Kinerja kini khusus pencatatan kinerja
(Siklus Kinerja, Laporan, Administrasi Surat, Pengaturan). Pemisahan dari DB lama: `php alat/pisah-bauk.php` (otomatis dipanggil `bangun-database.php`).

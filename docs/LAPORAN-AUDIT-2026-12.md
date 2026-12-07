# Laporan Audit & Perbaikan — Sistem Informasi Terintegrasi UIS

**Tanggal:** 3 Desember 2026 · **Lingkup:** Portal SSO, SIM Kinerja, BAUK, SIRKAT, SIM PMB pada basis data `uis_terintegrasi`
· **Mode kerja:** otomatis penuh · **Sistem lama** (`sirkat`, `simkinerja` dan basis datanya) tidak disentuh.

> Dokumen ini memuat temuan keamanan dan data pribadi pegawai. Simpan untuk pengelola sistem saja.

## Ringkasan

| Tingkat | Jumlah | Selesai | Selesai di sistem, datanya perlu Anda tindak lanjuti | Tindak lanjut manual | Diterima apa adanya |
|---|---:|---:|---:|---:|---:|
| Tinggi | 9 | 7 | 2 | 0 | 0 |
| Sedang | 13 | 8 | 3 | 2 | 0 |
| Rendah | 10 | 8 | 0 | 2 | 0 |
| Info | 7 | 0 | 0 | 5 | 2 |
| **Jumlah** | **39** | **23** | **5** | **9** | **2** |

- Semua cacat program yang ditemukan sudah diperbaiki dan diuji ulang. Yang tersisa adalah **data resmi** yang tidak saya ubah
  tanpa keputusan pemiliknya (target triwulan RKAT, realisasi monev, foto aset, akun yang belum tertaut, dll.) — lihat bagian 9.
- **Belum teruji:** impor dengan berkas ekspor Sevima asli (berkas belum dikirim), pengiriman WhatsApp sungguhan (sengaja tidak
  dilakukan; belum ada gateway), dan pemakaian di server produksi/HTTPS.

**Tingkat keparahan.** *Tinggi:* kebocoran data, akses tanpa hak, angka resmi keliru, atau pengguna tidak bisa masuk.
*Sedang:* fungsi salah atau menyesatkan, dampak terbatas. *Rendah:* tampilan, kerapian, ketahanan. *Info:* catatan, bukan cacat.

**Status.** ✅ selesai · ◐ selesai di sistem, datanya perlu tindak lanjut · ⏳ tindak lanjut manual · ☑ diterima apa adanya.

## 1. Portal & lintas modul

| No | Masalah | Tingkat | Perbaikan | Status |
|---|---|---|---|---|
| P-01 | Ganti/setel ulang kata sandi dan pengelolaan akun dari modul (terutama BAUK dan SIRKAT) tidak mengubah akun portal yang dipakai untuk masuk: sandi lama tetap berlaku, akun baru dari BAUK tidak punya akun portal. | Tinggi | Satu jalur bersama di `core/sinkron.php`: profil dan menu Pengguna (tambah, ubah, setel ulang, kartu akun, hapus) bekerja pada akun portal; sesi di perangkat lain diakhiri. | ✅ |
| P-02 | Akun berkata sandi bawaan dapat memakai portal tanpa menggantinya (97 akun aktif: 67 dosen, 30 tendik). | Tinggi | Wajib ganti sandi saat masuk portal, selaras dengan SIM Kinerja dan BAUK; berlaku sebelum pemeriksaan peran. | ◐ 97 akun belum mengganti |
| P-03 | Masuk yang berhasil menghapus catatan percobaan gagal (jejak audit hilang). | Sedang | Hitungan percobaan dimulai ulang tanpa menghapus log. | ✅ |
| P-04 | Keluar dapat dipicu tautan biasa dari situs lain (portal; SIRKAT tanpa token). | Sedang | Keluar hanya lewat formulir bertoken di portal dan empat modul. | ✅ |
| P-05 | Dasbor Pimpinan menjumlahkan usulan anggaran dan cakupan bukti kinerja termasuk program yang ditolak komite. | Sedang | Program ditolak dikecualikan. | ✅ |
| P-06 | Perubahan nama/jabatan/email di modul tidak sampai ke portal dan modul lain (beda nama: 5 akun SIM Kinerja, 16 akun BAUK). | Sedang | Perubahan dari modul kini diteruskan; tombol **Samakan ke semua modul** di Portal → Pengguna. Nama lama tidak ditimpa otomatis. | ◐ 21 beda nama |
| P-07 | Tombol Simpan yang ditekan berulang menggandakan data. | Sedang | Penjaga kirim ganda di portal dan semua modul. | ✅ |
| P-08 | Tidak ada satu sumber tahun anggaran/periode; tanggal periode SIM Kinerja (1 Agu 2026 – 31 Jul 2027) berbeda dari tahun anggaran (1 Sep 2026 – 31 Agu 2027). | Sedang | Data induk `core_periode` + pemetaan, halaman **Tahun Anggaran & Periode**. Tanggal periode modul hanya berubah bila administrator menyamakannya. | ◐ tanggal masih berbeda |
| P-09 | Unit baru atau ganti nama unit di satu tempat tidak tercermin di tempat lain. | Sedang | Unit modul dipetakan otomatis ke unit induk; ganti nama di portal diteruskan (nama unit SIRKAT yang berupa jabatan tidak diubah). | ✅ |
| P-10 | Di ponsel, pilihan periode pada bilah atas menimpa isi halaman (SIM Kinerja, BAUK, PMB). | Rendah | Bilah atas tumbuh ke baris kedua, pada kedua tema. | ✅ |
| P-11 | Formulir kedaluwarsa dapat mengalihkan ke alamat di luar server (Referer). | Rendah | Hanya kembali ke halaman di server sendiri. | ✅ |
| P-12 | Tautan program RKAT yatim (menunjuk catatan yang sudah dihapus). | Rendah | Dibersihkan oleh `alat/perbaikan-audit-202612.php` (aman diulang). Sisa: 0. | ✅ |
| P-13 | Log Apache mencatat `VirtualProtect() failed [87]` (lingkungan XAMPP, bukan kode aplikasi). | Info | Tidak diubah. | ⏳ |

## 2. SIM Kinerja

| No | Masalah | Tingkat | Perbaikan | Status |
|---|---|---|---|---|
| K-01 | Jam dari catatan yang waktunya beririsan dihitung ganda sehingga capaian membengkak (beranda, laporan, pemantauan, evaluasi). | Tinggi | Irisan waktu digabung dan dihitung sekali; pengguna diberi tahu saat menyimpan. | ✅ |
| K-02 | Catatan yang sama persis dapat tersimpan berkali-kali. | Sedang | Ditolak bila tanggal, jam, dan judul sama. Duplikat lama (akun id 1: catatan 380–382 dan 439–441) **tidak dihapus**. | ◐ duplikat lama |
| K-03 | Daftar Pengguna memunculkan peringatan PHP pada saringan unit yang hanya berisi akun rangkap. | Rendah | Kelompok tersebut dihitung sebagai “orang rangkap”. Diuji pada 72 saringan unit. | ✅ |
| K-04 | Beranda tidak memuat serapan anggaran, status pengajuan, dan pintasan yang ringkas. | Sedang | Beranda baru (bagian 6). | ✅ |

Hak akses diperiksa dengan akun staf: halaman Pengguna, Peran, Unit, Periode, dan Pemantauan ditolak (403).

## 3. BAUK

| No | Masalah | Tingkat | Perbaikan | Status |
|---|---|---|---|---|
| B-01 | Staf dan Cleaning Service dapat menambah, mengubah, dan menghapus data serta dokumen hibah. | Tinggi | Hak baru **Kelola Hibah** (Administrator, Kepala Biro, Kepala Bidang); permintaan lain ditolak 403 dan tombol disembunyikan. | ✅ |
| B-02 | Formulir publik arsip dosen menampilkan tautan folder dokumen pribadi kepada siapa pun yang tahu NIDN. | Tinggi | Tautan lama hanya untuk petugas kepegawaian atau pemegang tautan kiriman; tautan kiriman selalu baru. | ✅ |
| B-03 | 74 foto aset tercatat, seluruh berkasnya tidak ada di folder unggahan. | Sedang | Ditampilkan gambar pengganti; status tetap 404 agar terdeteksi. Berkas harus disalin manual. | ⏳ |
| B-04 | Satu gedung tertulis dengan dua nama sehingga muncul ganda di saringan dan rekap. | Rendah | Nama diseragamkan lewat skrip perbaikan. | ✅ |
| B-05 | Banner Beranda: label “WIB” tidak terbaca di tema hijau; garis pemisah nyasar di ponsel. | Rendah | Warna per tema dan garis dibetulkan; dicek di dua tema, desktop dan ponsel. | ✅ |
| B-06 | Pengajuan barang nomor 7 berstatus *diterima* tanpa barang tercatat. | Rendah | Tidak diubah (perlu konfirmasi pengelola aset). | ⏳ |
| B-07 | Tiga akun BAUK aktif tidak punya akses portal: Andi Awaluddin (id 7), Salsabila Rivania (id 9), Andi Saidah (id 83). | Rendah | Akses tidak diberikan otomatis. | ⏳ |
| B-08 | RAPB/hibah masih memuat data berlabel **[CONTOH]**; audit 2021–2025 berstatus *berjalan* tanpa opini. | Info | Tidak diubah. | ⏳ |
| B-09 | Halaman info barang (tujuan kode QR) dapat dibuka tanpa masuk dengan nomor barang. | Info | Dibiarkan: memang dirancang untuk pemindaian QR dan hanya memuat info barang. | ☑ |

## 4. SIRKAT

| No | Masalah | Tingkat | Perbaikan | Status |
|---|---|---|---|---|
| S-01 | Akun yang dibuat dari menu Pengguna SIRKAT tidak bisa masuk (akun portal tidak dibuat). | Tinggi | Akun portal dibuat sekaligus; daftar akun (PDF) membaca nama pengguna dan status sandi dari portal. | ✅ |
| S-02 | Berita Acara penetapan memuat program yang **ditolak komite** (47 program, Rp1.219.810.000). | Tinggi | Dikecualikan dari penetapan dan disebutkan terpisah. | ✅ |
| S-03 | Target keluaran 243 program (35 unit) tidak sesuai uraian indikator, sehingga capaian akan keliru: 208 program berkolom TW1–TW4 = 1/0 padahal indikator menyebut jumlah nyata (62 di antaranya berupa posisi akhir, jadi cara akumulasinya juga salah), dan 35 program lain angkanya cocok tetapi dijumlahkan sehingga target setahun berlebih. | Tinggi | Diberi peringatan di *Periksa & Ajukan*, *Kinerja vs Anggaran*, *Capaian & Anggaran*; alat koreksi `alat/koreksi-target-tw.php` (tampil dulu, bercadangan, bisa dibatalkan) dan daftar untuk LPMI `docs/Daftar-Koreksi-Target-TW-2026-12-03.xlsx`. **Belum diterapkan.** | ◐ perlu persetujuan LPMI |
| S-04 | Beranda lama menjumlahkan usulan termasuk program ditolak dan tidak memuat serapan serta capaian. | Sedang | Beranda baru (bagian 6). | ✅ |
| S-05 | Daftar akun dapat mencetak sandi standar walau sandi akun sudah berbeda. | Sedang | Sandi standar hanya dicetak bila memang itu yang tersimpan. | ✅ |
| S-06 | Di ponsel, bilah atas melebar melewati layar (menu akun terdorong keluar) dan tabel sulit dibaca. | Rendah | Tata letak ponsel dibetulkan. | ✅ |
| S-07 | Ekspor dokumen yang tidak ada dijawab status 200; parameter alamat berbentuk larik tidak ditangani. | Rendah | Dijawab 404; parameter larik diabaikan. | ✅ |
| S-08 | Data RKAT belum lengkap pada program tidak ditolak: 203 program berpagu Rp0 (62 tanpa item RAB sama sekali), 36 tanpa target triwulan, 3 berkode “(tanpa kode)”, 3 item RAB tanpa triwulan penarikan. | Sedang | Ditandai di Beranda, telusur, dan unduhan *Data perlu dilengkapi*. Pengisian oleh unit. | ⏳ |
| S-09 | Monitoring & Evaluasi belum diisi sama sekali, sehingga capaian keluaran tampil “—” dan serapan 0%. | Info | Tidak diisi dengan angka otomatis. | ⏳ |
| S-10 | Antrean: dari program pada periode aktif, 788 menunggu komite, 101 revisi, 72 diterima, 47 ditolak. Dokumen RKAT: 55 diperiksa, 3 diajukan, 7 draf, belum ada yang disetujui. | Info | — | ⏳ |
| S-11 | Kebijakan keamanan konten masih mengizinkan skrip sebaris. | Info | Dibiarkan: halaman modul bergantung padanya; keluaran sudah disaring. | ☑ |

**Catatan koreksi (sesudah laporan pertama).** Versi awal alat koreksi hanya menyalin angka TW. Saat daftarnya diperiksa
ulang ternyata untuk 62 program itu akan melipatgandakan target setahun (mis. 25/50/75/100 menjadi 250, bukan 100). Alat sudah
diperbaiki sebelum pernah diterapkan: cara akumulasi kini ditentukan dari angka “tahunan” pada indikator, dan 35 program
bermasalah sejenis yang sebelumnya terlewat ikut ditandai. Selain itu, program #28 pada Prodi Sistem Informasi dan Teknik
Informatika menyebut “Program Studi Teknik Industri” pada teksnya (kemungkinan salah salin; perlu dicek unit).

Hak akses diperiksa dengan akun peran unit: komite, verifikasi, fakultas, laporan, berita acara, pengguna, ekspor lintas unit, dan
ekspor dokumen unit lain ditolak (403); parameter `unit=` milik unit lain diabaikan (yang tampil tetap unit sendiri).

## 5. SIM PMB

| No | Masalah | Tingkat | Perbaikan | Status |
|---|---|---|---|---|
| M-01 | Formulir publik biodata dapat menimpa data peminat yang sudah ada hanya dengan memakai nomor HP-nya. | Tinggi | Data yang sudah ditangani atau berasal dari sumber lain tidak ditimpa; hanya kolom kosong yang dilengkapi. | ✅ |
| M-02 | Modul belum siap dipakai: belum ada petugas per seksi, alamat publik tautan biodata dan gateway WhatsApp belum diisi, tanggal gelombang perlu dilengkapi, data contoh masih ada. | Info | Ditampilkan pada panel kesiapan di Beranda PMB. | ⏳ |

Diperiksa tanpa temuan: token formulir, validasi unggahan, pembatasan menu per seksi (akun seksi follow-up ditolak 403 pada
tes, nilai, kelulusan, templat, WhatsApp, petugas, referensi, surat, mitra, jadwal).

## 6. Integrasi SIM Kinerja ⇄ SIRKAT dan Beranda baru

**Satu sumber data induk**

| Data induk | Sumber | Dipakai modul lewat |
|---|---|---|
| Pengguna | `core_pengguna` | `core_akses_modul` |
| Unit kerja | `core_unit` | `int_peta_unit` |
| Tahun anggaran & periode | `core_periode` | `int_peta_periode` |

Diatur di portal: **Pengguna & Akses Modul**, **Struktur Unit Kerja**, **Tahun Anggaran & Periode** (membuat periode SIRKAT dan
SIM Kinerja sekaligus, menyamakan tanggal, atau mengaktifkan). Kode: `core/induk.php`.

**Alur telusur** (hanya membaca, `core/telusur.php`):
indikator Renop → program/kegiatan RKAT → target & realisasi triwulan (Monev) → RAB & realisasi dana → penugasan program di
SIM Kinerja → catatan harian pegawai.

- SIM Kinerja → **Capaian & Anggaran**; SIRKAT → **Kinerja vs Anggaran**. Keduanya punya saringan unit/triwulan, tanda
  (perlu perhatian, belum ada target, target berbeda), dan ekspor Excel.
- Peran unit hanya melihat unitnya sendiri; program ditolak komite tidak dihitung.
- Relasi yang sudah ada tetap berjalan: program RKAT di Catatan Harian, kontribusi program di Evaluasi, bukti kinerja di Monev,
  menu Integrasi dan Dasbor Pimpinan.
- **Batas:** realisasi baru bermakna setelah Monev SIRKAT diisi. RAPB (BAUK) belum menulis otomatis ke/dari RKAT karena
  pemetaan kode akun belum diputuskan.

**Beranda baru SIM Kinerja dan SIRKAT** — satu rangkaian komponen (`core/beranda.php`) dengan identitas UIS yang sama, berlaku
di tema biru (Kantor) dan hijau:

| | SIM Kinerja | SIRKAT |
|---|---|---|
| KPI utama | capaian jam, catatan terverifikasi, kepatuhan mencatat, antrean verifikasi, capaian keluaran RKAT, serapan | usulan anggaran, pengisian unit / status dokumen, putusan komite, capaian keluaran, serapan |
| Isi | capaian per bulan dan per unit, status pengajuan, hal yang perlu ditindaklanjuti | alur 4 langkah, anggaran per triwulan, status dokumen & komite, serapan per unit, kelengkapan data |
| Peran | pimpinan/pengelola dan staf melihat isi sesuai haknya | lintas unit dan unit kerja melihat isi sesuai haknya |
| Navigasi | pintasan ke fitur yang paling sering dipakai | pintasan serupa, dengan lencana antrean |

## 7. Uji ulang

| Pengujian | Hasil |
|---|---|
| Pemeriksaan sintaks seluruh berkas PHP | 225 berkas, 0 gagal |
| Penjelajahan seluruh halaman, tautan, dan saringan (hanya membaca) | 2.717 alamat: tanpa galat PHP, tanpa formulir tanpa token, tanpa baris log baru; hanya 3 alamat foto aset hilang (404, B-03) |
| Alamat ekspor (Excel, PDF, templat) | 166 diperiksa, 0 bermasalah |
| Telusur capaian ⇄ anggaran dan periode induk | 22 lulus, 0 gagal |
| Keamanan: hibah, ganti sandi 4 jalur, wajib ganti sandi bawaan, keluar | semua lulus |
| Hak akses akun terbatas di portal dan empat modul | halaman di luar hak ditolak |
| Beranda SIM Kinerja (admin, staf) dan SIRKAT (admin, unit) | 200, tanpa galat; 24 tautan Beranda unit baik |
| Tampilan ponsel 375 px | Beranda portal, Kinerja, BAUK, SIRKAT, PMB dan halaman telusur tanpa gulir mendatar |
| Penjaga kirim ganda | dicek di peramban pada portal dan empat modul |
| Alat koreksi target (terapkan lalu batalkan pada salinan sementara tabel) | 243 program terkoreksi, 0 sisa; pembatalan mengembalikan persis; tabel asli tidak berubah |

Akun uji dibuat hanya untuk pengujian dan dihapus sesudahnya; entri log aktivitas dibiarkan.

## 8. Keputusan yang diambil otomatis

| No | Keputusan | Alasan |
|---|---|---|
| 1 | Sandi bawaan wajib diganti saat masuk portal. | Akun bersandi sama mudah diambil alih; SIM Kinerja dan BAUK sudah menerapkannya. |
| 2 | Kelola Hibah hanya Administrator, Kepala Biro, Kepala Bidang. | Prinsip hak minimal; peran lain tetap bisa melihat. |
| 3 | Jam yang beririsan dihitung satu kali. | Satu jam kerja tidak boleh menjadi dua jam capaian. |
| 4 | Catatan ganda lama, nama yang berbeda, dan akses portal yang kosong tidak diubah otomatis. | Menyangkut data resmi pegawai; pemiliknya yang tahu mana yang benar. |
| 5 | Berita Acara, Dasbor, dan Beranda mengecualikan program ditolak komite, nilainya disebutkan terpisah. | Program ditolak bukan bagian anggaran. |
| 6 | Tahun anggaran induk mengikuti tanggal SIRKAT; tanggal periode modul hanya berubah atas tindakan administrator. | Mengubah tanggal periode Kinerja memengaruhi catatan dan perhitungan yang sudah ada. |
| 7 | Nama unit SIRKAT yang berupa nama jabatan tidak diubah otomatis. | Nama itu dipakai pada dokumen RKAT resmi. |
| 8 | Capaian tampil “—” bila belum ada realisasi, bukan 0%. | “Belum dilaporkan” berbeda dari “tidak tercapai”. |
| 9 | Target triwulan tidak dikoreksi otomatis; hanya ditandai dan disediakan alatnya. | Target adalah isi dokumen resmi. |
| 10 | Periode SIM Kinerja baru yang dibuat dari portal diawali tahap *pelaksanaan*. | Agar pencatatan harian langsung bisa dipakai. |
| 11 | Halaman telusur memakai saringan unit sendiri, terpisah dari pilihan unit pengisian. | Melihat unit lain tidak boleh mengubah konteks isian. |
| 12 | Banner animasi di Beranda Kinerja diganti kepala beridentitas UIS (jam tetap ada). | Diminta tampil ringkas, profesional, dan sama di kedua modul. |
| 13 | Foto aset yang hilang tetap dijawab 404 disertai gambar pengganti. | Halaman tetap rapi, kehilangan berkas tetap terdeteksi. |
| 14 | Nama gedung ganda diseragamkan. | Jelas satu gedung; tanpa itu rekap terpecah. |

## 9. Yang perlu Anda tindak lanjuti

Urut dari yang paling penting:

1. **Sandi bawaan:** minta 97 pengguna masuk dan mengganti sandi. Sebelum dipakai umum, pertimbangkan mengganti juga kata
   sandi basis data (sempat tampil sekali di keluaran alat selama sesi pengerjaan), aktifkan akun basis data `uis_app`, HTTPS,
   dan jadwal cadangan (`docs/OPERASIONAL.md`).
2. **Target triwulan (S-03):** serahkan `docs/Daftar-Koreksi-Target-TW-2026-12-03.xlsx` ke LPMI/unit. Setelah disetujui
   seluruhnya, jalankan alat dengan `--terapkan` (alat menerapkan seluruh daftar; bila ada yang ditolak, ubah dulu di SIRKAT atau
   minta penyesuaian alat). Daftar yang sama dapat ditampilkan kapan saja:

   ```powershell
   php alat/koreksi-target-tw.php
   ```

   Periksa juga teks program #28 pada Prodi Sistem Informasi dan Teknik Informatika (menyebut prodi lain).

3. **Isi Monitoring & Evaluasi** di SIRKAT agar capaian dan serapan tampil.
4. **Lengkapi data RKAT (S-08)** dan selesaikan antrean komite serta penetapan (S-10).
5. **Samakan periode (P-08):** putuskan apakah periode SIM Kinerja mengikuti 1 Sep – 31 Agu (portal → Tahun Anggaran & Periode).
6. **Foto aset (B-03):** salin berkas ke `modul/bauk/uploads/aset/` dari sumber aslinya, atau unggah ulang.
7. **Akun & identitas:** beri akses portal pada tiga akun BAUK (B-07); samakan 21 beda nama (P-06); periksa catatan ganda
   (K-02) dan pengajuan nomor 7 (B-06).
8. **SIM PMB:** tambah petugas per seksi, isi alamat publik, tanggal gelombang dan kuota, hapus data contoh, siapkan gateway
   WhatsApp bila diperlukan, dan **kirim satu berkas ekspor Sevima asli** untuk uji impor.
9. **BAUK:** ganti data **[CONTOH]** dan lengkapi opini audit (B-08).
10. **Server:** periksa pesan `VirtualProtect()` Apache (P-13), biasanya terkait OPcache/antivirus di XAMPP.
11. **RAPB ⇄ RKAT:** tentukan pemetaan kode akun bila keduanya ingin dihubungkan.

## 10. Cadangan & cara kembali

- Kode sebelum audit: `cadangan/kode-20261203-sebelum-audit/` (sebelum Beranda BAUK: `cadangan/kode-20261203-sebelum-dasbor-bauk/`).
- Basis data sebelum audit: `cadangan/uis_terintegrasi-20261203-052541.sql`. Memulihkan **menimpa** data yang masuk sesudahnya:

  ```powershell
  php alat/cadangan-db.php --pulihkan=cadangan/uis_terintegrasi-20261203-052541.sql
  ```

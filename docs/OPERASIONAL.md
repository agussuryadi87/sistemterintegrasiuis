# Panduan Operasional

## Menjalankan (XAMPP lokal)
1. Apache + MySQL/MariaDB menyala. Buka `http://localhost/SistemTerintegrasiUIS/`.
2. Login administrator: akun `admin` (sandi sama dengan admin SIM Kinerja lama). Akun uji (bila dibuat) hanya untuk
   pengembangan: `php alat/akun-uji.php` (kredensial di `database/.akun-uji.txt`), hapus dengan `--hapus` **sebelum produksi**.

## Membangun ulang database dari nol
```bash
php alat/bangun-database.php --kinerja="<dump SIM Kinerja>.sql" --sirkat="<dump SIRKAT>.sql" --ganti
```
Urutan: impor dump ke DB sementara → pindah tabel berawalan modul → skema inti → master unit & akun SSO → registri modul →
registri modul. `--ganti` MENGHAPUS DB `uis_terintegrasi` lama. DB sistem lama tidak disentuh.

Menu **Program RKAT** di SIM Kinerja memerlukan, setelah membangun ulang:
```bash
mysql uis_terintegrasi < database/kinerja-tugas-program.sql   # tabel pembagian pekerjaan program
php alat/petakan-unit-kinerja.php                             # sambungkan unit SIM Kinerja ke unit inti (aman diulang)
```
Jalankan `petakan-unit-kinerja.php` juga setelah menambah unit baru di menu Unit Kerja.

Jenis pekerjaan **Program RKAT** di Catatan Harian memerlukan `mysql uis_terintegrasi < database/kinerja-jenis-rkat.sql`.

Penilaian **per bulan** di Evaluasi Kinerja memerlukan `mysql uis_terintegrasi < database/kinerja-evaluasi-bulan.sql`.

## Modul PMB (SIM PMB)
```bash
php alat/pasang-pmb.php     # buat/perbarui tabel pmb_* dan data awal (aman diulang; tidak menghapus data)
```
Sudah dipanggil otomatis di akhir `bangun-database.php`; ingat `--ganti` ikut menghapus seluruh data PMB — cadangkan dulu.

Data contoh (dua per menu, untuk mencoba): `php alat/data-contoh-pmb.php`, hapus dengan `--hapus`. Hapus **sebelum** membuat
surat resmi agar penomoran tidak melanjutkan nomor surat contoh.

Atur sekali sebelum dipakai (login administrator → SIM PMB → Pengaturan):
1. **Petugas & Seksi** — tunjuk petugas Promosi, Pendaftaran, Follow-up, Tes; pimpinan hanya membaca.
2. **Referensi PMB → Umum** — isi **Alamat publik** (IP/domain yang bisa dibuka dari HP siswa); selama kosong dan sistem dibuka
   lewat `localhost`, link & QR biodata tidak bisa dibuka dari perangkat lain.
3. **Referensi PMB** — periode aktif, kuota/target/batas nilai per prodi, gelombang, komponen & bobot tes.
4. **Surat & Penomoran** — periksa kop, penandatangan, narahubung, tembusan; bila sebagian nomor sudah terpakai di luar sistem,
   isi **Nomor berikutnya**. Gambar tanda tangan/stempel hanya diunggah dan diaktifkan atas izin pejabatnya.
5. **Gateway WhatsApp** (opsional) — token dari penyedia diisi sendiri oleh administrator. Tanpa gateway, siaran dikirim satu per
   satu lewat WhatsApp Web. Perhatikan jeda & batas harian; layanan tidak resmi berisiko nomor diblokir.

Data pribadi: formulir biodata publik meminta persetujuan dihubungi (siaran ke peminat hanya untuk yang setuju);
hasil tes kesehatan hanya terlihat oleh Seksi Tes dan administrator. `modul/pmb/uploads/` (impor sementara, tanda tangan) ditolak
dari web dan tidak masuk repositori; cadangan database tidak memuat berkas di folder itu.

## Cadangan & pemulihan
```bash
php alat/cadangan-db.php                       # satu berkas .sql ke folder cadangan/, simpan 14 hari
php alat/cadangan-db.php --pulihkan=cadangan/uis_terintegrasi-AAAAMMDD-JJMMDD.sql
```
Jadwalkan harian dengan Task Scheduler (perintahnya ada di komentar `alat/cadangan-db.php`). Salin berkala ke media lain.
Pemulihan sudah diuji ke database sementara (64 tabel, 2 view; sebelum modul PMB dipasang).

## Perawatan data (hasil audit Desember 2026)
```bash
php alat/perbaikan-audit-202612.php     # perbaikan data hasil audit (aman diulang; dipanggil otomatis oleh bangun-database)
php alat/koreksi-target-tw.php          # HANYA menampilkan program yang target/cara akumulasinya berbeda dari uraian indikator
php alat/koreksi-target-tw.php --terapkan          # menyamakan kolom TW dan cara akumulasi dengan indikator (nilai lama dicadangkan)
php alat/koreksi-target-tw.php --batalkan=cadangan/target-tw-sebelum-....json   # mengembalikan nilai lama
```
Jalankan `--terapkan` **hanya setelah LPMI/unit menyetujui**: target adalah data resmi dokumen RKAT. Program yang sama
juga ditandai di SIRKAT (*Periksa & Ajukan*, *Kinerja vs Anggaran*) dan SIM Kinerja (*Capaian & Anggaran*).

**Data induk bersama** (`core/induk.php`): tahun anggaran/periode diatur di portal → **Tahun Anggaran & Periode** (membuat
periode SIRKAT dan SIM Kinerja sekaligus, menyamakan tanggal, atau mengaktifkan). Unit baru di modul dipetakan otomatis ke unit
induk; ganti nama unit di portal diteruskan ke modul (nama unit SIRKAT berupa nama jabatan tidak diubah otomatis).
Nama akun yang berbeda antarmodul disamakan lewat portal → Pengguna → **Samakan ke semua modul**.

## Keamanan produksi (wajib sebelum go-live)
- Buat akun DB khusus (bukan root): `database/buat-akun-db.sql`, lalu set variabel lingkungan `UIS_DB_USER`/`UIS_DB_PASS`
  atau ubah `config/database.php` (berkas ini ditolak dari web & ada di `.gitignore`).
- Pakai HTTPS (cookie otomatis `secure`, HSTS aktif). Ganti semua sandi bawaan (`password123$`): portal menandai akun
  "Sandi bawaan" di Pengguna & Akses Modul.
- Hapus akun uji; ganti kata sandi `admin`; batasi siapa yang `superadmin`.
- Folder `config/ core/ alat/ database/ docs/ logs/ portal/ cadangan/` sudah ditolak dari web; pastikan `AllowOverride All`.
- Log: `logs/portal.log` (portal & modul-kit), `modul/<modul>/logs/galat.log`, tabel `core_log` (jejak audit).

## Pengguna & hak akses (rutin)
- Akun baru: **Pengguna & Akses Modul → Tambah Pengguna**; beri akses modul + peran.
- Akun yang dibuat di dalam modul lama → tombol **Sinkronkan sekarang** (peringatan kuning di daftar Pengguna).
- Pegawai keluar: nonaktifkan di portal (sesi langsung dicabut) dan di Kepegawaian (status aktif = Tidak).

## Uji menyeluruh (checklist rilis)
1. Login portal → buka tiap kartu modul → semua menu tanpa galat; `logs/` kosong.
2. Pengguna biasa tidak dapat membuka Integrasi/Dasbor; pejabat hanya melihat unitnya.
3. Alur: buka SIM Kinerja → catat kegiatan dengan Program RKAT → cek label di Pemantauan Tim, Evaluasi, dan Monev SIRKAT.
4. Logout di satu modul → modul lain meminta login ulang.

## Pemecahan masalah
| Gejala | Penyebab / solusi |
|---|---|
| "Gagal terhubung basis data" | MySQL mati / kredensial `config/database.php` |
| Tiket modul "kedaluwarsa" | tiket 60 detik, 1× pakai — buka lagi dari Daftar Modul |
| Modul terkunci (gembok) | belum diberi akses → Pengguna & Akses Modul |
| Halaman kosong tanpa pesan | cek `logs/portal.log` dan `modul/<modul>/logs/galat.log` |
| `RENAME TABLE`/FK gagal saat bangun | DB lama tidak dibersihkan: jalankan dengan `--ganti` |

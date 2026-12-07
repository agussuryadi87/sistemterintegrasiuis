# Panduan Menambah Modul Baru (modul-kit)

Contoh: **SIM Sarana Prasarana**, kode `sarpras`. Waktu kerja tipikal: beberapa jam untuk modul sederhana.

## 1. Folder & pintu masuk
```
modul/sarpras/index.php            ← 3 baris:  require '../../core/kit/mesin.php'; kit_jalankan(__DIR__);
modul/sarpras/definisi.php         ← inti modul (lihat §3)
modul/sarpras/database/skema.sql   ← tabel berawalan sarpras_
modul/sarpras/database/data-awal.sql (opsional, idempotent)
modul/sarpras/halaman/*.php        (opsional, halaman khusus)
```

## 2. Skema
- Semua tabel berawalan `sarpras_`; `id INT UNSIGNED AUTO_INCREMENT`; kolom opsional `NULL`.
- Relasi ke orang/unit: `core_pengguna.id`, `core_unit.id` (`INT UNSIGNED`).
  Ke tabel SIRKAT: `INT` (bertanda) — mis. `sirkat_rkat_program.id`.
- Idempotent: `CREATE TABLE IF NOT EXISTS`; data awal dengan `WHERE NOT EXISTS (SELECT 1 FROM … LIMIT 1)`.
- Tambahkan kode modul ke daftar muat di `alat/bangun-database.php` (urutan ketergantungan).

## 3. definisi.php
```php
return [
  'kode' => 'sarpras', 'nama' => 'SIM Sarana Prasarana', 'deskripsi' => '…',
  'peran' => ['admin'=>'Administrator','operator'=>'Operator Unit','pimpinan'=>'Pimpinan','pembaca'=>'Pembaca'],
  'menu' => ['Data' => ['ruang','barang'], 'Laporan' => ['rekap']],     // kunci entitas / laporan / halaman
  'entitas' => [ 'ruang' => [
      'judul'=>'Ruangan', 'tabel'=>'sarpras_ruang', 'ikon'=>'unit',
      'kolom'=>['kode','nama','unit_id'], 'cari'=>['kode','nama'], 'filter'=>['unit_id'], 'urut'=>'t.nama',
      'unit'=>'unit_id',                       // operator hanya melihat/ubah unit sendiri
      'tulis'=>['admin','operator'], 'hapus'=>['admin'],
      'anak'=>['barang'=>'ruang_id'],          // tabel anak di halaman ubah
      'sebelum'=>fn(array &$d, ?array $lama, string $aksi): ?string => null,   // validasi bisnis → pesan galat / null
      'sesudah'=>fn(int $id, array $d, string $aksi) => null,
      'field'=>[ 'nama'=>['label'=>'Nama','tipe'=>'teks','wajib'=>true,'maks'=>150],
                 'unit_id'=>['label'=>'Unit','tipe'=>'ref','ref'=>kit_ref_unit()], … ],
  ]],
  'dasbor'  => ['kartu'=>[['judul'=>'Ruangan','sql'=>'SELECT COUNT(*) FROM sarpras_ruang']],
                'bar'=>[…label/nilai…], 'tabel'=>[…]],
  'laporan' => ['rekap'=>['judul'=>'…','sql'=>'… WHERE x = :param','param'=>['tahun'=>['Tahun','angka',2026]],
                          'kolom'=>['Judul'=>'alias','Jumlah'=>['alias','angka']]]],
  'halaman' => ['kunci'=>['judul'=>'…','file'=>'halaman/x.php','peran'=>['admin']]],
];
```
**Tipe field:** `teks, teksPanjang, angka, uang, tanggal, pilih(opsi), ref(ref), ya_tidak, email, url`.
**Opsi field:** `wajib, unik, baca, bawaan, bantu, maks, min, lebar='penuh', sembunyi, warna[nilai]=>hijau|merah|emas|biru`.
**Format sel laporan:** `teks, angka, uang, rupiah, persen, desimal, tanggal`.
Rujukan siap pakai: `kit_ref_unit([$jenis])`; rujukan lain ditulis langsung (tabel, label, where, urut).

## 4. Daftarkan & aktifkan
Portal → Administrasi → **Registri Modul** → Daftarkan Modul: kode `sarpras`, folder `sarpras`, status **Aktif**
(hanya bisa bila `modul/sarpras/index.php` ada). Berikan peran lewat **Pengguna & Akses Modul**
(superadmin otomatis admin). Tambahkan kartu ke Dasbor Pimpinan di `portal/halaman/dasbor.php` bila relevan.

## 5. Aturan emas
1. Jangan menulis tabel modul lain. Perlu data modul lain → **baca**; perlu serah-terima → buat halaman di modul
   PENERIMA yang menulis ke tabelnya sendiri dan menyimpan jejak asal (kolom unik), (halaman khusus di folder modul penerima).
2. Validasi bisnis di `sebelum`, bukan di tampilan. Operator wajib dibatasi dengan `'unit'=>'kolom_unit'`.
3. Semua tampilan memakai `e()`; POST selalu lewat `csrf_cek()` (mesin sudah melakukannya untuk CRUD; halaman khusus wajib sendiri).
4. Uji: buka semua halaman menu + coba sebagai `operator` dan `pembaca` (lihat `OPERASIONAL.md` §Uji).

## 6. Modul yang dipindahkan dari modul lama
Bila kelak SIM Kinerja/SIRKAT dipecah: buat modul-kit baru, migrasikan tabel dengan `RENAME TABLE`
(awalan baru) dan perbarui `int_*`; modul lama tetap berjalan sampai semua rujukan dipindah.

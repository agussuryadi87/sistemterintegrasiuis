-- Data awal modul PMB (referensi diambil dari pmb.uis.ac.id). Idempotent.
SET NAMES utf8mb4;

INSERT IGNORE INTO pmb_periode (nama, tahun_akademik, semester, mulai, selesai, aktif) VALUES
  ('2026/2027 Gasal', '2026/2027', 'gasal', '2026-01-01', '2026-09-30', 0),
  ('2027/2028 Gasal', '2027/2028', 'gasal', '2026-10-01', '2027-09-30', 1);

INSERT IGNORE INTO pmb_prodi (kode, nama, jenjang, fakultas, kuota, target, nilai_min, syarat_warna, urut) VALUES
  ('62401', 'D3 Akuntansi',                       'D3', 'Fakultas Ekonomi dan Bisnis',    40, 30, 60, 0, 10),
  ('62201', 'S1 Akuntansi',                       'S1', 'Fakultas Ekonomi dan Bisnis',   120, 90, 60, 0, 11),
  ('61201', 'S1 Manajemen',                       'S1', 'Fakultas Ekonomi dan Bisnis',   160, 120, 60, 0, 12),
  ('61101', 'S2 Manajemen',                       'S2', 'Fakultas Ekonomi dan Bisnis',    40, 25, 65, 0, 13),
  ('13241', 'S1 Kesehatan dan Keselamatan Kerja', 'S1', 'Fakultas Ilmu Kesehatan',        120, 90, 60, 1, 20),
  ('13251', 'S1 Kesehatan Lingkungan',            'S1', 'Fakultas Ilmu Kesehatan',        60, 40, 60, 1, 21),
  ('13101', 'S2 Magister Kesehatan Masyarakat',   'S2', 'Fakultas Ilmu Kesehatan',        40, 25, 65, 0, 22),
  ('26201', 'S1 Teknik Industri',                 'S1', 'Fakultas Sains dan Teknologi',  160, 120, 60, 0, 30),
  ('55201', 'S1 Teknik Informatika',              'S1', 'Fakultas Sains dan Teknologi',  120, 90, 60, 0, 31),
  ('57201', 'S1 Sistem Informasi',                'S1', 'Fakultas Sains dan Teknologi',   80, 60, 60, 0, 32),
  ('63315', 'S1 Teknik Logistik',                 'S1', 'Fakultas Sains dan Teknologi',   40, 25, 60, 0, 33),
  ('36201', 'S1 Teknik Perkapalan',               'S1', 'Fakultas Sains dan Teknologi',   40, 25, 60, 1, 34);

INSERT IGNORE INTO pmb_jalur (nama, kelompok, urut) VALUES
  ('Mandiri', 'Peserta Didik Baru', 1), ('Mandiri Alumni', 'Peserta Didik Baru', 2), ('Prestasi-A', 'Peserta Didik Baru', 3),
  ('Prestasi-NA', 'Peserta Didik Baru', 4), ('DISABILITAS', 'Peserta Didik Baru', 5), ('Mandiri-S2', 'Peserta Didik Baru', 6),
  ('Mandiri Alumni-S2', 'Peserta Didik Baru', 7), ('RPL Perolehan SKS', 'RPL', 8), ('RPL TRANSFER SKS', 'RPL', 9), ('RPL Perolehan SKS-S2', 'RPL', 10);

INSERT IGNORE INTO pmb_gelombang (periode_id, nama, biaya, urut)
SELECT p.id, g.nama, g.biaya, g.urut FROM pmb_periode p
  JOIN (SELECT 'Gelombang 1' nama, 300000 biaya, 1 urut UNION ALL SELECT 'Gelombang 2 Tahap 1', 400000, 2
        UNION ALL SELECT 'Gelombang 2 Tahap 2', 400000, 3 UNION ALL SELECT 'Gelombang 3 Tahap 1', 500000, 4
        UNION ALL SELECT 'Gelombang 3 Tahap 2', 500000, 5 UNION ALL SELECT 'Gelombang 3 Tahap 3', 500000, 6
        UNION ALL SELECT 'Gelombang 4', 500000, 7) g;

INSERT IGNORE INTO pmb_komponen (jenis, nama, bobot, urut) VALUES
  ('tulis', 'Tes Potensi Akademik', 50, 1), ('tulis', 'Bahasa Inggris', 25, 2), ('tulis', 'Pengetahuan Umum', 25, 3),
  ('wawancara', 'Motivasi', 30, 1), ('wawancara', 'Komunikasi', 25, 2), ('wawancara', 'Wawasan Program Studi', 25, 3), ('wawancara', 'Komitmen Studi', 20, 4);

INSERT INTO pmb_wa_template (nama, isi)
SELECT x.nama, x.isi FROM (
  SELECT 'Sapaan peminat baru' AS nama, 'Halo {nama}, terima kasih sudah tertarik kuliah di Universitas Ibnu Sina (UIS) Batam.\n\nPendaftaran Mahasiswa Baru TA {tahun_akademik} sudah dibuka. Program studi yang kamu minati: {prodi}.\n\nDaftar online: {link_daftar}\n\nAda yang ingin ditanyakan? Balas pesan ini ya.\n- Panitia PMB UIS' AS isi
  UNION ALL SELECT 'Ajakan melengkapi pendaftaran', 'Halo {nama}, kami dari Panitia PMB Universitas Ibnu Sina.\n\nPendaftaran kamu (No. {no_daftar}) di {prodi} sudah kami terima. Mohon segera lengkapi berkas dan pembayaran agar bisa mengikuti seleksi.\n\nInformasi: {kontak_pmb}'
  UNION ALL SELECT 'Undangan seleksi', 'Halo {nama}, kamu diundang mengikuti {jadwal} pada {tanggal_tes} pukul {jam_tes} di {lokasi_tes}.\n\nMohon hadir 30 menit sebelumnya membawa kartu identitas.\n- Panitia PMB UIS'
  UNION ALL SELECT 'Pengumuman kelulusan', 'Selamat {nama}! Kamu dinyatakan LULUS seleksi PMB UIS TA {tahun_akademik} pada program studi {prodi_lulus}.\n\nSilakan lakukan daftar ulang. Informasi: {kontak_pmb}'
) x WHERE NOT EXISTS (SELECT 1 FROM pmb_wa_template LIMIT 1);

INSERT IGNORE INTO core_modul (kode, nama, singkatan, deskripsi, kategori, ikon, warna, path, status, urut)
VALUES ('pmb', 'SIM PMB', 'PMB', 'Penerimaan Mahasiswa Baru: promosi, pendaftaran, follow-up, seleksi, dan laporan', 'akademik', 'pmb', '#1f5fbf', 'pmb', 'aktif', 4);

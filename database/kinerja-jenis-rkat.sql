-- Jenis pekerjaan "Program RKAT" pada Catatan Harian (hanya menambah pilihan; data lama tidak berubah).
ALTER TABLE kinerja_kegiatan MODIFY jenis ENUM('rutin','panitia','insidental','rkat') NOT NULL DEFAULT 'rutin';

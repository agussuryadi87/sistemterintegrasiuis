-- Pembagian pekerjaan program RKAT (SIRKAT) dari pimpinan kepada bawahan, dikelola SIM Kinerja.
-- Program tetap milik SIRKAT (sirkat_rkat_program, hanya dibaca); tabel ini hanya menyimpan penugasannya.
CREATE TABLE IF NOT EXISTS kinerja_tugas_program (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sirkat_program_id INT UNSIGNED NOT NULL,
  pemberi_id        INT UNSIGNED NOT NULL,
  penerima_id       INT UNSIGNED NOT NULL,
  uraian            VARCHAR(1000) NOT NULL DEFAULT '',
  tenggat           DATE NULL,
  status            ENUM('baru','dikerjakan','selesai') NOT NULL DEFAULT 'baru',
  dibuat            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah            DATETIME NULL,
  dilihat_pada      DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_program_penerima (sirkat_program_id, penerima_id),
  KEY idx_penerima (penerima_id),
  KEY idx_pemberi (pemberi_id),
  CONSTRAINT fk_tugas_program_pemberi FOREIGN KEY (pemberi_id) REFERENCES kinerja_pengguna (id) ON DELETE CASCADE,
  CONSTRAINT fk_tugas_program_penerima FOREIGN KEY (penerima_id) REFERENCES kinerja_pengguna (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- tabel yang sudah ada sebelum notifikasi pekerjaan
ALTER TABLE kinerja_tugas_program ADD COLUMN IF NOT EXISTS dilihat_pada DATETIME NULL AFTER diubah;

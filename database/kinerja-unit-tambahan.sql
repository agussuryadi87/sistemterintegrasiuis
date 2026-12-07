-- Unit tambahan (rangkap) pengguna SIM Kinerja, mis. satu Ka. Prodi memimpin dua prodi.
-- Unit utama tetap di kinerja_pengguna.unit_id; baris di sini hanya membuat orangnya ikut tampil di unit lain.
CREATE TABLE IF NOT EXISTS kinerja_unit_tambahan (
  pengguna_id INT UNSIGNED NOT NULL,
  unit_id     INT UNSIGNED NOT NULL,
  PRIMARY KEY (pengguna_id, unit_id),
  CONSTRAINT fk_kinerja_tambahan_pengguna FOREIGN KEY (pengguna_id) REFERENCES kinerja_pengguna (id) ON DELETE CASCADE,
  CONSTRAINT fk_kinerja_tambahan_unit FOREIGN KEY (unit_id) REFERENCES kinerja_unit (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

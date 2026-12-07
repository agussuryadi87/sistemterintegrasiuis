-- ==========================================================================
-- MEMISAHKAN MODUL BAUK DARI SIM KINERJA
-- BAUK = Bidang Keuangan, Kepegawaian & BKD, Sarana dan Prasarana, Perencanaan dan Hibah.
--   1. Tabel milik keempat bidang DIPINDAH (RENAME) ke awalan bauk_.
--   2. Tabel akun / peran / izin / unit DISALIN agar BAUK punya hak akses sendiri
--      (SIM Kinerja tetap memiliki miliknya).
-- Dijalankan sekali oleh alat/pisah-bauk.php (tidak berjalan bila bauk_pengguna sudah ada).
-- ==========================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1) Pindahkan tabel domain
RENAME TABLE
  kinerja_aset_barang TO bauk_aset_barang,
  kinerja_aset_foto TO bauk_aset_foto,
  kinerja_aset_kategori TO bauk_aset_kategori,
  kinerja_aset_kerusakan TO bauk_aset_kerusakan,
  kinerja_aset_mutasi TO bauk_aset_mutasi,
  kinerja_aset_opname TO bauk_aset_opname,
  kinerja_aset_opname_item TO bauk_aset_opname_item,
  kinerja_aset_pengajuan TO bauk_aset_pengajuan,
  kinerja_aset_penghapusan TO bauk_aset_penghapusan,
  kinerja_aset_perawatan TO bauk_aset_perawatan,
  kinerja_aset_ruang TO bauk_aset_ruang,
  kinerja_dosen_data TO bauk_dosen_data,
  kinerja_dosen_eligible TO bauk_dosen_eligible,
  kinerja_keu_audit TO bauk_keu_audit,
  kinerja_keu_rapb TO bauk_keu_rapb,
  kinerja_keu_rapb_item TO bauk_keu_rapb_item,
  kinerja_keu_temuan TO bauk_keu_temuan;

-- 2) Salin struktur akun & hak akses
CREATE TABLE bauk_unit LIKE kinerja_unit;
INSERT INTO bauk_unit SELECT * FROM kinerja_unit;

CREATE TABLE bauk_peran LIKE kinerja_peran;
INSERT INTO bauk_peran SELECT * FROM kinerja_peran;

CREATE TABLE bauk_peran_izin LIKE kinerja_peran_izin;
INSERT INTO bauk_peran_izin SELECT * FROM kinerja_peran_izin
 WHERE izin IN ('modul_keu', 'modul_jad', 'modul_aset', 'aset_kontrol', 'menu_hibah', 'pengguna_kelola', 'peran_kelola', 'unit_kelola');

CREATE TABLE bauk_pengguna LIKE kinerja_pengguna;
INSERT INTO bauk_pengguna SELECT * FROM kinerja_pengguna;

CREATE TABLE bauk_pengguna_izin LIKE kinerja_pengguna_izin;
INSERT INTO bauk_pengguna_izin SELECT * FROM kinerja_pengguna_izin
 WHERE izin IN ('modul_keu', 'modul_jad', 'modul_aset', 'aset_kontrol', 'menu_hibah', 'pengguna_kelola', 'peran_kelola', 'unit_kelola');

CREATE TABLE bauk_log_aktivitas LIKE kinerja_log_aktivitas;

-- Keterkaitan antartabel
ALTER TABLE bauk_unit ADD CONSTRAINT fk_bauk_unit_induk FOREIGN KEY (induk_id) REFERENCES bauk_unit (id) ON DELETE SET NULL;
ALTER TABLE bauk_peran_izin ADD CONSTRAINT fk_bauk_izin_peran FOREIGN KEY (peran_id) REFERENCES bauk_peran (id) ON DELETE CASCADE;
ALTER TABLE bauk_pengguna
  ADD CONSTRAINT fk_bauk_pengguna_peran FOREIGN KEY (peran_id) REFERENCES bauk_peran (id),
  ADD CONSTRAINT fk_bauk_pengguna_unit FOREIGN KEY (unit_id) REFERENCES bauk_unit (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_bauk_pengguna_atasan FOREIGN KEY (atasan_id) REFERENCES bauk_pengguna (id) ON DELETE SET NULL;
ALTER TABLE bauk_pengguna_izin ADD CONSTRAINT fk_bauk_pgizin_pengguna FOREIGN KEY (pengguna_id) REFERENCES bauk_pengguna (id) ON DELETE CASCADE;

-- 3) Pemetaan unit BAUK → unit inti (sama dengan SIM Kinerja)
INSERT IGNORE INTO int_peta_unit (modul_kode, unit_modul_id, core_unit_id)
SELECT 'bauk', unit_modul_id, core_unit_id FROM int_peta_unit WHERE modul_kode = 'kinerja';

SET FOREIGN_KEY_CHECKS = 1;

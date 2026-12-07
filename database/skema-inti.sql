-- =====================================================================
-- SISTEM INFORMASI TERINTEGRASI UNIVERSITAS IBNU SINA
-- Skema INTI (core_*) dan INTEGRASI (int_*)
--
-- Konvensi nama tabel dalam satu database `uis_terintegrasi`:
--   core_*     : data bersama milik portal (pengguna, unit, modul, sesi, log)
--   int_*      : relasi LINTAS modul (modul tidak saling menulis tabel modul lain)
--   kinerja_*  : milik Modul SIM Kinerja
--   sirkat_*   : milik Modul SIRKAT
--   <kode>_*   : modul berikutnya memakai kode modulnya sendiri
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- Struktur organisasi universitas (master unit tunggal)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS core_unit (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  induk_id    INT UNSIGNED NULL,
  kode        VARCHAR(30)  NOT NULL,
  nama        VARCHAR(190) NOT NULL,
  singkatan   VARCHAR(40)  NOT NULL DEFAULT '',
  jenis       ENUM('universitas','pimpinan','biro','lembaga','fakultas','prodi','bidang','upt','unit') NOT NULL DEFAULT 'unit',
  urut        INT NOT NULL DEFAULT 0,
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah      DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_core_unit_kode (kode),
  KEY idx_core_unit_induk (induk_id),
  CONSTRAINT fk_core_unit_induk FOREIGN KEY (induk_id) REFERENCES core_unit (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Identitas tunggal (Single Sign-On)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS core_pengguna (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username       VARCHAR(60)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  nama           VARCHAR(190) NOT NULL,
  nip            VARCHAR(40)  NOT NULL DEFAULT '',
  nidn           VARCHAR(30)  NOT NULL DEFAULT '',
  jabatan        VARCHAR(190) NOT NULL DEFAULT '',
  email          VARCHAR(190) NOT NULL DEFAULT '',
  telepon        VARCHAR(30)  NOT NULL DEFAULT '',
  foto           VARCHAR(120) NULL,
  unit_id        INT UNSIGNED NULL,
  jenis          ENUM('tendik','dosen','pimpinan','akun_unit','mahasiswa','lainnya') NOT NULL DEFAULT 'tendik',
  superadmin     TINYINT(1) NOT NULL DEFAULT 0,
  aktif          TINYINT(1) NOT NULL DEFAULT 1,
  sandi_bawaan   TINYINT(1) NOT NULL DEFAULT 0,
  login_terakhir DATETIME NULL,
  asal_data      VARCHAR(60) NOT NULL DEFAULT '' COMMENT 'jejak migrasi, mis. kinerja:12,sirkat:8',
  dibuat         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah         DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_core_pengguna_username (username),
  KEY idx_core_pengguna_unit (unit_id),
  CONSTRAINT fk_core_pengguna_unit FOREIGN KEY (unit_id) REFERENCES core_unit (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Registri modul (kartu pada "Daftar Modul")
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS core_modul (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode        VARCHAR(30)  NOT NULL COMMENT 'juga awalan tabel modul',
  nama        VARCHAR(120) NOT NULL,
  singkatan   VARCHAR(40)  NOT NULL DEFAULT '',
  deskripsi   VARCHAR(255) NOT NULL DEFAULT '',
  kategori    ENUM('akademik','keuangan','sdm','perencanaan','mutu','sarpras','penelitian','kemahasiswaan','umum') NOT NULL DEFAULT 'umum',
  ikon        VARCHAR(40)  NOT NULL DEFAULT 'modul',
  warna       VARCHAR(20)  NOT NULL DEFAULT '#0b4ea2',
  path        VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'folder di bawah /modul',
  unit_pengelola_id INT UNSIGNED NULL,
  status      ENUM('aktif','pengembangan','nonaktif') NOT NULL DEFAULT 'pengembangan',
  urut        INT NOT NULL DEFAULT 0,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_core_modul_kode (kode),
  CONSTRAINT fk_core_modul_unit FOREIGN KEY (unit_pengelola_id) REFERENCES core_unit (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hak masuk pengguna ke modul + akun lokal modul yang dipetakan
CREATE TABLE IF NOT EXISTS core_akses_modul (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pengguna_id   INT UNSIGNED NOT NULL,
  modul_id      INT UNSIGNED NOT NULL,
  akun_modul_id INT UNSIGNED NULL COMMENT 'id pengguna di tabel <kode>_pengguna milik modul',
  peran_label   VARCHAR(100) NOT NULL DEFAULT '' COMMENT 'tampilan saja; hak rinci tetap diatur di modul',
  peran_kode    VARCHAR(30)  NULL COMMENT 'modul berbasis modul-kit: admin|operator|pimpinan|pembaca',
  aktif         TINYINT(1) NOT NULL DEFAULT 1,
  dibuat        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_akses (pengguna_id, modul_id),
  UNIQUE KEY uq_akses_akun (modul_id, akun_modul_id),
  CONSTRAINT fk_akses_pengguna FOREIGN KEY (pengguna_id) REFERENCES core_pengguna (id) ON DELETE CASCADE,
  CONSTRAINT fk_akses_modul FOREIGN KEY (modul_id) REFERENCES core_modul (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sesi portal (dipakai juga modul untuk logout tunggal)
CREATE TABLE IF NOT EXISTS core_sesi (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pengguna_id    INT UNSIGNED NOT NULL,
  ip             VARCHAR(45)  NOT NULL DEFAULT '',
  agen           VARCHAR(255) NOT NULL DEFAULT '',
  dibuat         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aktif_terakhir DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  dicabut        DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_core_sesi_pengguna (pengguna_id),
  CONSTRAINT fk_sesi_pengguna FOREIGN KEY (pengguna_id) REFERENCES core_pengguna (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tiket sekali pakai: portal -> modul (berlaku 60 detik)
CREATE TABLE IF NOT EXISTS core_sso_tiket (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tiket_hash   CHAR(64) NOT NULL,
  pengguna_id  INT UNSIGNED NOT NULL,
  modul_id     INT UNSIGNED NOT NULL,
  sesi_id      BIGINT UNSIGNED NOT NULL,
  kedaluwarsa  DATETIME NOT NULL,
  dipakai      DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tiket (tiket_hash),
  CONSTRAINT fk_tiket_pengguna FOREIGN KEY (pengguna_id) REFERENCES core_pengguna (id) ON DELETE CASCADE,
  CONSTRAINT fk_tiket_modul FOREIGN KEY (modul_id) REFERENCES core_modul (id) ON DELETE CASCADE,
  CONSTRAINT fk_tiket_sesi FOREIGN KEY (sesi_id) REFERENCES core_sesi (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_log (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pengguna_id INT UNSIGNED NULL,
  modul       VARCHAR(30)  NOT NULL DEFAULT 'portal',
  aksi        VARCHAR(40)  NOT NULL,
  objek       VARCHAR(40)  NOT NULL DEFAULT '',
  objek_id    INT UNSIGNED NULL,
  keterangan  VARCHAR(500) NOT NULL DEFAULT '',
  ip          VARCHAR(45)  NOT NULL DEFAULT '',
  waktu       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_core_log_waktu (waktu),
  KEY idx_core_log_aksi (aksi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_pengumuman (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  judul       VARCHAR(200) NOT NULL,
  isi         TEXT NOT NULL,
  tingkat     ENUM('info','penting','darurat') NOT NULL DEFAULT 'info',
  mulai       DATE NULL,
  selesai     DATE NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  dibuat_oleh INT UNSIGNED NULL,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_pengaturan (
  kunci  VARCHAR(60) NOT NULL,
  nilai  TEXT NULL,
  PRIMARY KEY (kunci)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- INTEGRASI LINTAS MODUL
-- =====================================================================

-- Peta unit modul -> unit inti. Inilah "kunci" yang membuat data unit di
-- SIM Kinerja dan SIRKAT bisa dibaca bersama.
CREATE TABLE IF NOT EXISTS int_peta_unit (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  modul_kode    VARCHAR(30)  NOT NULL,
  unit_modul_id INT UNSIGNED NOT NULL,
  core_unit_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_peta_unit (modul_kode, unit_modul_id),
  KEY idx_peta_core (core_unit_id),
  CONSTRAINT fk_peta_core_unit FOREIGN KEY (core_unit_id) REFERENCES core_unit (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data induk periode: satu daftar tahun anggaran / akademik untuk seluruh modul,
-- dan peta periode tiap modul (kinerja_periode, sirkat_periode) ke periode induk.
CREATE TABLE IF NOT EXISTS core_periode (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode     VARCHAR(20)  NOT NULL,
  nama     VARCHAR(120) NOT NULL,
  tahun    SMALLINT UNSIGNED NOT NULL,
  mulai    DATE NOT NULL,
  selesai  DATE NOT NULL,
  aktif    TINYINT(1) NOT NULL DEFAULT 0,
  dibuat   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah   DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_periode_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS int_peta_periode (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  modul_kode       VARCHAR(30)  NOT NULL,
  periode_modul_id INT UNSIGNED NOT NULL,
  core_periode_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_peta_periode (modul_kode, periode_modul_id),
  KEY idx_peta_periode_core (core_periode_id),
  CONSTRAINT fk_peta_core_periode FOREIGN KEY (core_periode_id) REFERENCES core_periode (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tautan kinerja pegawai <-> program RKAT
--   objek = 'kegiatan' : catatan harian (kinerja_kegiatan) sebagai bukti pelaksanaan program
--   objek = 'sasaran'  : sasaran kinerja pegawai (kinerja_sasaran) yang diturunkan dari program
--   objek = 'rapb'     : RAPB bidang keuangan (kinerja_keu_rapb) yang bersumber dari RKAT
CREATE TABLE IF NOT EXISTS int_tautan_program (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sirkat_program_id INT NOT NULL,
  objek             ENUM('kegiatan','sasaran','rapb') NOT NULL,
  objek_id          INT UNSIGNED NOT NULL,
  catatan           VARCHAR(255) NOT NULL DEFAULT '',
  dibuat_oleh       INT UNSIGNED NULL,
  dibuat            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tautan (sirkat_program_id, objek, objek_id),
  KEY idx_tautan_objek (objek, objek_id),
  CONSTRAINT fk_tautan_program FOREIGN KEY (sirkat_program_id) REFERENCES sirkat_rkat_program (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- VIEW INTEGRASI (dibaca portal; modul tetap bebas berkembang)
-- =====================================================================

-- Satu baris per unit inti: jumlah pegawai (SIM Kinerja) dan program RKAT (SIRKAT)
CREATE OR REPLACE VIEW v_int_unit AS
SELECT cu.id AS core_unit_id, cu.kode, cu.nama, cu.jenis, cu.induk_id,
       (SELECT COUNT(*) FROM int_peta_unit p WHERE p.core_unit_id = cu.id AND p.modul_kode = 'kinerja') AS unit_kinerja,
       (SELECT COUNT(*) FROM int_peta_unit p WHERE p.core_unit_id = cu.id AND p.modul_kode = 'sirkat')  AS unit_sirkat,
       (SELECT COUNT(*) FROM kinerja_pengguna kp
          JOIN int_peta_unit p ON p.modul_kode = 'kinerja' AND p.unit_modul_id = kp.unit_id
         WHERE p.core_unit_id = cu.id AND kp.aktif = 1) AS jumlah_pegawai,
       (SELECT COUNT(*) FROM sirkat_rkat_program rp
          JOIN sirkat_rkat r ON r.id = rp.rkat_id
          JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = r.unit_id
         WHERE p.core_unit_id = cu.id) AS jumlah_program
  FROM core_unit cu
 WHERE cu.aktif = 1;

-- Program RKAT beserta unit inti, pagu RAB, dan jumlah kinerja yang tertaut
CREATE OR REPLACE VIEW v_int_program AS
SELECT rp.id AS program_id, rp.kode_renop, rp.kode_program, rp.program, rp.indikator_keluaran,
       rp.status_komite, r.id AS rkat_id, r.status AS status_rkat, pr.tahun,
       su.id AS sirkat_unit_id, su.nama AS sirkat_unit_nama,
       p.core_unit_id,
       COALESCE((SELECT SUM(ri.jumlah) FROM sirkat_rab_item ri WHERE ri.program_id = rp.id), 0) AS pagu,
       (SELECT COUNT(*) FROM int_tautan_program t WHERE t.sirkat_program_id = rp.id AND t.objek = 'kegiatan') AS kegiatan_tertaut,
       (SELECT COUNT(*) FROM int_tautan_program t WHERE t.sirkat_program_id = rp.id AND t.objek = 'sasaran')  AS sasaran_tertaut
  FROM sirkat_rkat_program rp
  JOIN sirkat_rkat r     ON r.id = rp.rkat_id
  JOIN sirkat_periode pr ON pr.id = r.periode_id
  JOIN sirkat_unit su    ON su.id = r.unit_id
  LEFT JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = su.id;

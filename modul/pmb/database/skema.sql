-- =====================================================================
-- MODUL PMB (Penerimaan Mahasiswa Baru) — Sistem Terintegrasi UIS
-- Semua tabel berawalan pmb_. Identitas pengguna = core_pengguna (SSO).
-- Idempotent: aman dijalankan berulang.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pmb_pengaturan (
  kunci  VARCHAR(80) NOT NULL,
  nilai  MEDIUMTEXT NULL,
  PRIMARY KEY (kunci)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Petugas PMB & seksinya (satu orang boleh merangkap beberapa seksi)
CREATE TABLE IF NOT EXISTS pmb_petugas (
  pengguna_id  INT UNSIGNED NOT NULL,
  admin        TINYINT(1) NOT NULL DEFAULT 0,
  pimpinan     TINYINT(1) NOT NULL DEFAULT 0,
  promosi      TINYINT(1) NOT NULL DEFAULT 0,
  pendaftaran  TINYINT(1) NOT NULL DEFAULT 0,
  followup     TINYINT(1) NOT NULL DEFAULT 0,
  tes          TINYINT(1) NOT NULL DEFAULT 0,
  aktif        TINYINT(1) NOT NULL DEFAULT 1,
  dibuat       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pengguna_id),
  CONSTRAINT pmb_fk_petugas_pengguna FOREIGN KEY (pengguna_id) REFERENCES core_pengguna (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_periode (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama           VARCHAR(60) NOT NULL,
  tahun_akademik VARCHAR(9) NOT NULL,
  semester       ENUM('gasal','genap') NOT NULL DEFAULT 'gasal',
  mulai          DATE NULL,
  selesai        DATE NULL,
  aktif          TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_periode (tahun_akademik, semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_prodi (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode         VARCHAR(10) NOT NULL,
  nama         VARCHAR(120) NOT NULL,
  jenjang      ENUM('D3','D4','S1','S2','S3','Profesi') NOT NULL DEFAULT 'S1',
  fakultas     VARCHAR(120) NOT NULL DEFAULT '',
  core_unit_id INT UNSIGNED NULL,
  kuota        INT UNSIGNED NOT NULL DEFAULT 0,
  target       INT UNSIGNED NOT NULL DEFAULT 0,
  nilai_min    DECIMAL(5,2) NOT NULL DEFAULT 60,
  syarat_warna TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = tidak boleh buta warna',
  aktif        TINYINT(1) NOT NULL DEFAULT 1,
  urut         INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_prodi_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_jalur (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama     VARCHAR(100) NOT NULL,
  kelompok VARCHAR(60) NOT NULL DEFAULT 'Peserta Didik Baru',
  aktif    TINYINT(1) NOT NULL DEFAULT 1,
  urut     INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_jalur (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_gelombang (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  periode_id INT UNSIGNED NOT NULL,
  nama       VARCHAR(60) NOT NULL,
  mulai      DATE NULL,
  selesai    DATE NULL,
  biaya      INT UNSIGNED NOT NULL DEFAULT 0,
  urut       INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_gelombang (periode_id, nama),
  CONSTRAINT pmb_fk_gelombang_periode FOREIGN KEY (periode_id) REFERENCES pmb_periode (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- SEKSI PROMOSI ----------
CREATE TABLE IF NOT EXISTS pmb_mitra (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  jenis        ENUM('sekolah','pemerintah','industri') NOT NULL DEFAULT 'sekolah',
  nama         VARCHAR(190) NOT NULL,
  kategori     VARCHAR(40) NOT NULL DEFAULT '',
  sebutan      VARCHAR(120) NOT NULL DEFAULT '',
  nama_pimpinan VARCHAR(150) NOT NULL DEFAULT '',
  alamat       VARCHAR(300) NOT NULL DEFAULT '',
  kecamatan    VARCHAR(80) NOT NULL DEFAULT '',
  kota         VARCHAR(80) NOT NULL DEFAULT '',
  kontak_nama  VARCHAR(120) NOT NULL DEFAULT '',
  kontak_hp    VARCHAR(20) NOT NULL DEFAULT '',
  kontak_email VARCHAR(150) NOT NULL DEFAULT '',
  catatan      VARCHAR(500) NOT NULL DEFAULT '',
  aktif        TINYINT(1) NOT NULL DEFAULT 1,
  dibuat_oleh  INT UNSIGNED NULL,
  dibuat       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pmb_mitra_jenis (jenis, nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_nomor (
  kunci    VARCHAR(30) NOT NULL,
  tahun    SMALLINT UNSIGNED NOT NULL,
  terakhir INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (kunci, tahun)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_surat (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  jenis           ENUM('sekolah','pemerintah','industri') NOT NULL DEFAULT 'sekolah',
  mitra_id        INT UNSIGNED NULL,
  periode_id      INT UNSIGNED NULL,
  urutan          INT UNSIGNED NOT NULL,
  tahun           SMALLINT UNSIGNED NOT NULL,
  nomor           VARCHAR(100) NOT NULL,
  tanggal         DATE NOT NULL,
  perihal         VARCHAR(200) NOT NULL,
  tujuan_sebutan  VARCHAR(120) NOT NULL,
  tujuan_nama     VARCHAR(190) NOT NULL,
  tujuan_alamat   VARCHAR(300) NOT NULL DEFAULT '',
  isi             MEDIUMTEXT NOT NULL COMMENT 'salinan templat saat terbit (JSON)',
  status          ENUM('dibuat','dikirim','disetujui','terlaksana','ditolak','batal') NOT NULL DEFAULT 'dibuat',
  jadwal_kunjungan DATE NULL,
  petugas         VARCHAR(190) NOT NULL DEFAULT '',
  jumlah_hadir    INT UNSIGNED NULL,
  hasil           VARCHAR(1000) NOT NULL DEFAULT '',
  dibuat_oleh     INT UNSIGNED NULL,
  dibuat          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah          DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_surat_nomor (nomor),
  KEY idx_pmb_surat_mitra (mitra_id),
  KEY idx_pmb_surat_tanggal (tanggal),
  CONSTRAINT pmb_fk_surat_mitra FOREIGN KEY (mitra_id) REFERENCES pmb_mitra (id) ON DELETE SET NULL,
  CONSTRAINT pmb_fk_surat_periode FOREIGN KEY (periode_id) REFERENCES pmb_periode (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_tautan (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode        VARCHAR(16) NOT NULL,
  nama        VARCHAR(190) NOT NULL,
  mitra_id    INT UNSIGNED NULL,
  surat_id    INT UNSIGNED NULL,
  periode_id  INT UNSIGNED NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  berlaku_sampai DATE NULL,
  dibuka      INT UNSIGNED NOT NULL DEFAULT 0,
  dibuat_oleh INT UNSIGNED NULL,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_tautan_kode (kode),
  CONSTRAINT pmb_fk_tautan_mitra FOREIGN KEY (mitra_id) REFERENCES pmb_mitra (id) ON DELETE SET NULL,
  CONSTRAINT pmb_fk_tautan_surat FOREIGN KEY (surat_id) REFERENCES pmb_surat (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- SEKSI PENDAFTARAN (data diimpor dari Excel) ----------
CREATE TABLE IF NOT EXISTS pmb_impor (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  jenis       VARCHAR(30) NOT NULL,
  berkas      VARCHAR(190) NOT NULL DEFAULT '',
  periode_id  INT UNSIGNED NULL,
  baris       INT UNSIGNED NOT NULL DEFAULT 0,
  baru        INT UNSIGNED NOT NULL DEFAULT 0,
  diperbarui  INT UNSIGNED NOT NULL DEFAULT 0,
  dilewati    INT UNSIGNED NOT NULL DEFAULT 0,
  catatan     MEDIUMTEXT NULL,
  oleh        INT UNSIGNED NULL,
  waktu       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  dibatalkan  DATETIME NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_pendaftar (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  periode_id    INT UNSIGNED NOT NULL,
  no_daftar     VARCHAR(40) NOT NULL,
  nama          VARCHAR(150) NOT NULL,
  nik           VARCHAR(20) NOT NULL DEFAULT '',
  jk            ENUM('','L','P') NOT NULL DEFAULT '',
  tempat_lahir  VARCHAR(80) NOT NULL DEFAULT '',
  tgl_lahir     DATE NULL,
  hp            VARCHAR(20) NOT NULL DEFAULT '',
  email         VARCHAR(150) NOT NULL DEFAULT '',
  alamat        VARCHAR(300) NOT NULL DEFAULT '',
  kota          VARCHAR(80) NOT NULL DEFAULT '',
  asal_sekolah  VARCHAR(190) NOT NULL DEFAULT '',
  jurusan_asal  VARCHAR(100) NOT NULL DEFAULT '',
  tahun_lulus   SMALLINT UNSIGNED NULL,
  jalur         VARCHAR(100) NOT NULL DEFAULT '',
  gelombang     VARCHAR(60) NOT NULL DEFAULT '',
  sistem_kuliah VARCHAR(60) NOT NULL DEFAULT '',
  jenjang       VARCHAR(10) NOT NULL DEFAULT '',
  prodi_id      INT UNSIGNED NULL,
  prodi2_id     INT UNSIGNED NULL,
  prodi_teks    VARCHAR(150) NOT NULL DEFAULT '',
  tgl_daftar    DATE NULL,
  lunas         TINYINT(1) NOT NULL DEFAULT 0,
  nominal       INT UNSIGNED NULL,
  status        ENUM('daftar','verifikasi','tes','lulus','cadangan','tidak_lulus','daftar_ulang','mundur') NOT NULL DEFAULT 'daftar',
  nilai_akhir   DECIMAL(5,2) NULL,
  prodi_lulus_id INT UNSIGNED NULL,
  diputuskan    DATETIME NULL,
  diputuskan_oleh INT UNSIGNED NULL,
  catatan_keputusan VARCHAR(500) NOT NULL DEFAULT '',
  nim           VARCHAR(20) NOT NULL DEFAULT '',
  peminat_id    INT UNSIGNED NULL,
  impor_id      INT UNSIGNED NULL,
  data_asli     MEDIUMTEXT NULL COMMENT 'seluruh kolom asli dari Excel (JSON)',
  catatan       VARCHAR(1000) NOT NULL DEFAULT '',
  dibuat        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah        DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_pendaftar (periode_id, no_daftar),
  KEY idx_pmb_pendaftar_hp (hp),
  KEY idx_pmb_pendaftar_nama (nama),
  KEY idx_pmb_pendaftar_status (periode_id, status),
  CONSTRAINT pmb_fk_pendaftar_periode FOREIGN KEY (periode_id) REFERENCES pmb_periode (id),
  CONSTRAINT pmb_fk_pendaftar_prodi FOREIGN KEY (prodi_id) REFERENCES pmb_prodi (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- SEKSI FOLLOW-UP ----------
CREATE TABLE IF NOT EXISTS pmb_peminat (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  periode_id    INT UNSIGNED NULL,
  nama          VARCHAR(150) NOT NULL,
  hp            VARCHAR(20) NOT NULL DEFAULT '',
  email         VARCHAR(150) NOT NULL DEFAULT '',
  asal          VARCHAR(190) NOT NULL DEFAULT '',
  mitra_id      INT UNSIGNED NULL,
  jurusan_asal  VARCHAR(100) NOT NULL DEFAULT '',
  kelas         VARCHAR(30) NOT NULL DEFAULT '',
  prodi_id      INT UNSIGNED NULL,
  tahun_masuk   SMALLINT UNSIGNED NULL,
  sumber        VARCHAR(30) NOT NULL DEFAULT 'manual',
  tautan_id     INT UNSIGNED NULL,
  setuju        TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'bersedia dihubungi',
  status        ENUM('baru','dihubungi','tertarik','ragu','mendaftar','tidak_berminat','tidak_valid') NOT NULL DEFAULT 'baru',
  suhu          ENUM('panas','hangat','dingin') NOT NULL DEFAULT 'hangat',
  petugas_id    INT UNSIGNED NULL,
  tindak_lanjut DATE NULL,
  terakhir_kontak DATETIME NULL,
  jumlah_kontak INT UNSIGNED NOT NULL DEFAULT 0,
  pendaftar_id  INT UNSIGNED NULL,
  impor_id      INT UNSIGNED NULL,
  catatan       VARCHAR(1000) NOT NULL DEFAULT '',
  dibuat        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah        DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pmb_peminat_hp (hp),
  KEY idx_pmb_peminat_email (email),
  KEY idx_pmb_peminat_status (status, tindak_lanjut),
  KEY idx_pmb_peminat_petugas (petugas_id),
  CONSTRAINT pmb_fk_peminat_mitra FOREIGN KEY (mitra_id) REFERENCES pmb_mitra (id) ON DELETE SET NULL,
  CONSTRAINT pmb_fk_peminat_tautan FOREIGN KEY (tautan_id) REFERENCES pmb_tautan (id) ON DELETE SET NULL,
  CONSTRAINT pmb_fk_peminat_prodi FOREIGN KEY (prodi_id) REFERENCES pmb_prodi (id) ON DELETE SET NULL,
  CONSTRAINT pmb_fk_peminat_pendaftar FOREIGN KEY (pendaftar_id) REFERENCES pmb_pendaftar (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_kontak (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  peminat_id   INT UNSIGNED NULL,
  pendaftar_id INT UNSIGNED NULL,
  petugas_id   INT UNSIGNED NULL,
  kanal        ENUM('whatsapp','telepon','email','kunjungan','lainnya') NOT NULL DEFAULT 'whatsapp',
  hasil        ENUM('pesan_terkirim','terhubung','tidak_diangkat','janji_temu','salah_nomor','lainnya') NOT NULL DEFAULT 'pesan_terkirim',
  status_baru  VARCHAR(20) NOT NULL DEFAULT '',
  catatan      VARCHAR(1000) NOT NULL DEFAULT '',
  berikutnya   DATE NULL,
  waktu        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pmb_kontak_peminat (peminat_id),
  KEY idx_pmb_kontak_pendaftar (pendaftar_id),
  KEY idx_pmb_kontak_waktu (waktu),
  CONSTRAINT pmb_fk_kontak_peminat FOREIGN KEY (peminat_id) REFERENCES pmb_peminat (id) ON DELETE CASCADE,
  CONSTRAINT pmb_fk_kontak_pendaftar FOREIGN KEY (pendaftar_id) REFERENCES pmb_pendaftar (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_wa_template (
  id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama   VARCHAR(100) NOT NULL,
  isi    TEXT NOT NULL,
  dibuat DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_siaran (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  judul       VARCHAR(150) NOT NULL,
  sasaran     ENUM('peminat','pendaftar') NOT NULL DEFAULT 'pendaftar',
  saringan    TEXT NULL,
  isi         TEXT NOT NULL,
  mode        ENUM('manual','gateway') NOT NULL DEFAULT 'manual',
  status      ENUM('siap','berjalan','jeda','selesai') NOT NULL DEFAULT 'siap',
  dibuat_oleh INT UNSIGNED NULL,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_siaran_penerima (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  siaran_id    INT UNSIGNED NOT NULL,
  peminat_id   INT UNSIGNED NULL,
  pendaftar_id INT UNSIGNED NULL,
  nama         VARCHAR(150) NOT NULL,
  hp           VARCHAR(20) NOT NULL,
  pesan        TEXT NOT NULL,
  status       ENUM('antre','terkirim','gagal','dilewati') NOT NULL DEFAULT 'antre',
  waktu        DATETIME NULL,
  keterangan   VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_siaran_hp (siaran_id, hp),
  KEY idx_pmb_siaran_status (siaran_id, status),
  CONSTRAINT pmb_fk_penerima_siaran FOREIGN KEY (siaran_id) REFERENCES pmb_siaran (id) ON DELETE CASCADE,
  CONSTRAINT pmb_fk_penerima_peminat FOREIGN KEY (peminat_id) REFERENCES pmb_peminat (id) ON DELETE SET NULL,
  CONSTRAINT pmb_fk_penerima_pendaftar FOREIGN KEY (pendaftar_id) REFERENCES pmb_pendaftar (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- SEKSI TES ----------
CREATE TABLE IF NOT EXISTS pmb_komponen (
  id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  jenis ENUM('tulis','wawancara') NOT NULL,
  nama  VARCHAR(80) NOT NULL,
  bobot DECIMAL(5,2) NOT NULL DEFAULT 0,
  urut  INT NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_komponen (jenis, nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_jadwal (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  periode_id  INT UNSIGNED NOT NULL,
  jenis       ENUM('tulis','wawancara','kesehatan') NOT NULL,
  nama        VARCHAR(150) NOT NULL,
  tanggal     DATE NOT NULL,
  jam_mulai   TIME NULL,
  jam_selesai TIME NULL,
  lokasi      VARCHAR(190) NOT NULL DEFAULT '',
  penguji     VARCHAR(190) NOT NULL DEFAULT '',
  kuota       INT UNSIGNED NOT NULL DEFAULT 0,
  catatan     VARCHAR(500) NOT NULL DEFAULT '',
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pmb_jadwal (periode_id, tanggal),
  CONSTRAINT pmb_fk_jadwal_periode FOREIGN KEY (periode_id) REFERENCES pmb_periode (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_peserta (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  jadwal_id    INT UNSIGNED NOT NULL,
  pendaftar_id INT UNSIGNED NOT NULL,
  hadir        TINYINT(1) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmb_peserta (jadwal_id, pendaftar_id),
  CONSTRAINT pmb_fk_peserta_jadwal FOREIGN KEY (jadwal_id) REFERENCES pmb_jadwal (id) ON DELETE CASCADE,
  CONSTRAINT pmb_fk_peserta_pendaftar FOREIGN KEY (pendaftar_id) REFERENCES pmb_pendaftar (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_nilai (
  pendaftar_id INT UNSIGNED NOT NULL,
  komponen_id  INT UNSIGNED NOT NULL,
  nilai        DECIMAL(5,2) NOT NULL,
  oleh         INT UNSIGNED NULL,
  waktu        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pendaftar_id, komponen_id),
  CONSTRAINT pmb_fk_nilai_pendaftar FOREIGN KEY (pendaftar_id) REFERENCES pmb_pendaftar (id) ON DELETE CASCADE,
  CONSTRAINT pmb_fk_nilai_komponen FOREIGN KEY (komponen_id) REFERENCES pmb_komponen (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_wawancara (
  pendaftar_id INT UNSIGNED NOT NULL,
  pewawancara  VARCHAR(150) NOT NULL DEFAULT '',
  rekomendasi  ENUM('','sangat_disarankan','disarankan','dipertimbangkan','tidak_disarankan') NOT NULL DEFAULT '',
  catatan      VARCHAR(1000) NOT NULL DEFAULT '',
  tanggal      DATE NULL,
  oleh         INT UNSIGNED NULL,
  diubah       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (pendaftar_id),
  CONSTRAINT pmb_fk_wawancara_pendaftar FOREIGN KEY (pendaftar_id) REFERENCES pmb_pendaftar (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pmb_kesehatan (
  pendaftar_id INT UNSIGNED NOT NULL,
  tinggi       DECIMAL(5,1) NULL,
  berat        DECIMAL(5,1) NULL,
  tensi        VARCHAR(15) NOT NULL DEFAULT '',
  buta_warna   ENUM('','tidak','parsial','total') NOT NULL DEFAULT '',
  penglihatan  VARCHAR(100) NOT NULL DEFAULT '',
  riwayat      VARCHAR(500) NOT NULL DEFAULT '',
  hasil        ENUM('','memenuhi','catatan','tidak_memenuhi') NOT NULL DEFAULT '',
  catatan      VARCHAR(500) NOT NULL DEFAULT '',
  pemeriksa    VARCHAR(150) NOT NULL DEFAULT '',
  tanggal      DATE NULL,
  oleh         INT UNSIGNED NULL,
  diubah       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (pendaftar_id),
  CONSTRAINT pmb_fk_kesehatan_pendaftar FOREIGN KEY (pendaftar_id) REFERENCES pmb_pendaftar (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

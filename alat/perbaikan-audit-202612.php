<?php
/**
 * Perbaikan data hasil audit menyeluruh (Desember 2026). Idempotent: aman dijalankan berulang,
 * termasuk setelah basis data dibangun ulang.
 *   php alat/perbaikan-audit-202612.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}
chdir(__DIR__ . '/..');
require 'config/database.php';
require 'core/db.php';
require 'core/induk.php';

/* 1. BAUK — hak "Kelola Hibah" dipisahkan dari hak lihat (sebelumnya semua peran, termasuk Staf dan CS,
      dapat menambah/menghapus data hibah). Diberikan ke Administrator, Kepala Biro, dan Kepala Bidang. */
$n = 0;
foreach (rows("SELECT id, nama FROM bauk_peran WHERE kode IN ('admin','kabiro','kabid')") as $p) {
    $ada = (int) val('SELECT COUNT(*) FROM bauk_peran_izin WHERE peran_id = ? AND izin = ?', [$p['id'], 'hibah_kelola']);
    if (!$ada) {
        insert('bauk_peran_izin', ['peran_id' => (int) $p['id'], 'izin' => 'hibah_kelola']);
        $n++;
    }
}
echo "Hak Kelola Hibah ditambahkan ke $n peran BAUK.\n";

/* 2. Integrasi — tautan program RKAT yang menunjuk kegiatan/sasaran/rencana yang sudah tidak ada (sisa data lama). */
$tabelObjek = ['kegiatan' => 'kinerja_kegiatan', 'sasaran' => 'kinerja_sasaran', 'rapb' => 'bauk_keu_rapb'];
foreach ($tabelObjek as $objek => $tabel) {
    $ada = (int) val('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$tabel]);
    if (!$ada) {
        continue;
    }
    $n = q("DELETE t FROM int_tautan_program t LEFT JOIN $tabel o ON o.id = t.objek_id WHERE t.objek = ? AND o.id IS NULL", [$objek])->rowCount();
    echo "Tautan $objek yang yatim dihapus: $n.\n";
}

/* 3. BAUK — satu gedung ditulis dengan dua nama sehingga muncul dua kali di saringan dan rekap. */
$n = q("UPDATE bauk_aset_ruang SET lantai = IF(lantai = '', '1', lantai), gedung = 'Gedung A' WHERE gedung = 'Gedung A lt 1'")->rowCount();
$n += q("UPDATE bauk_aset_ruang SET gedung = 'Gedung Rektorat' WHERE gedung = 'Rektorat'")->rowCount();
echo "Nama gedung diseragamkan pada $n ruangan.\n";

/* 4. Data induk — satu daftar tahun anggaran/periode untuk semua modul, dan unit modul yang belum terpetakan. */
q('CREATE TABLE IF NOT EXISTS core_periode (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT, kode VARCHAR(20) NOT NULL, nama VARCHAR(120) NOT NULL, tahun SMALLINT UNSIGNED NOT NULL,
  mulai DATE NOT NULL, selesai DATE NOT NULL, aktif TINYINT(1) NOT NULL DEFAULT 0,
  dibuat DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, diubah DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_periode_kode (kode)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
q('CREATE TABLE IF NOT EXISTS int_peta_periode (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT, modul_kode VARCHAR(30) NOT NULL, periode_modul_id INT UNSIGNED NOT NULL, core_periode_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_peta_periode (modul_kode, periode_modul_id), KEY idx_peta_periode_core (core_periode_id),
  CONSTRAINT fk_peta_core_periode FOREIGN KEY (core_periode_id) REFERENCES core_periode (id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
echo 'Periode modul yang dipetakan ke tahun anggaran induk: ' . induk_periode_selaraskan() . ".\n";
$n = 0;
foreach (['kinerja' => 'kinerja_unit', 'bauk' => 'bauk_unit', 'sirkat' => 'sirkat_unit'] as $modul => $tabel) {
    foreach (rows("SELECT u.id FROM $tabel u LEFT JOIN int_peta_unit p ON p.modul_kode = ? AND p.unit_modul_id = u.id WHERE p.id IS NULL", [$modul]) as $u) {
        $n += induk_unit_petakan($modul, (int) $u['id']) ? 1 : 0;
    }
}
echo "Unit modul yang dipetakan ke unit induk: $n.\n";

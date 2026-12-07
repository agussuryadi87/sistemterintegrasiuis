-- Akun database khusus aplikasi (hak minimal). Jalankan sebagai root, ganti sandi!
--   mysql -uroot -p < database/buat-akun-db.sql
-- Lalu set UIS_DB_USER=uis_app dan UIS_DB_PASS=<sandi> (variabel lingkungan) atau ubah config/database.php.

CREATE USER IF NOT EXISTS 'uis_app'@'localhost' IDENTIFIED BY 'GANTI-DENGAN-SANDI-KUAT-32-KARAKTER';
GRANT SELECT, INSERT, UPDATE, DELETE ON uis_terintegrasi.* TO 'uis_app'@'localhost';
FLUSH PRIVILEGES;

-- Catatan: alat/bangun-database.php dan alat/cadangan-db.php memerlukan hak lebih (CREATE/DROP/LOCK TABLES);
-- jalankan keduanya dengan akun admin database, bukan uis_app.

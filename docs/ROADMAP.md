# Peta Jalan Pengembangan

Status per 3 Des 2026. ✅ selesai · ◐ sebagian · 🧭 rencana.

## Lingkup saat ini
Portal terintegrasi + 4 modul: **SIM Kinerja**, **BAUK** (4 bidang dipisah dari SIM Kinerja, 14 Nov 2026), **SIRKAT**, dan
**SIM PMB** (dibangun atas permintaan pengguna, 3 Des 2026), satu database, satu login.

## Fase 1 — Fondasi ✅
Portal SSO + Daftar Modul bertema SIM Kinerja · satu database `uis_terintegrasi` (pembangun DB dapat diulang) ·
login via portal & logout tunggal · master unit tunggal + pemetaan · Pengguna & Akses Modul, Registri Modul, Pengumuman, Log.

## Fase 2 — Relasi Kinerja ⇄ RKAT ✅ (satu butir ditunda)
✅ Pilihan program RKAT di Catatan Harian; label di Pemantauan Tim · ✅ Kontribusi pegawai pada program di Evaluasi ·
✅ Bukti kinerja di Monev SIRKAT + saran status · ✅ Menu Integrasi & Dasbor Pimpinan, akses pejabat berlingkup unit ·
✅ Sinkron akun modul → akun SSO · ✅ Pagu RKAT disetujui komite (`pagu_rkat_per_status()`).
◐ RAPB ⇄ RKAT: tidak menulis otomatis (RAPB berupa berkas JSON dengan kode akun sendiri). Perlu keputusan keuangan:
pemetaan kode COA RKAT → kode akun RAPB.
Catatan: "sasaran dari program" dibatalkan (`kinerja_sasaran` tidak dipakai lagi).

## Audit menyeluruh & integrasi lanjutan (3 Des 2026) ✅
✅ Audit keempat modul + perbaikan (keamanan, hak akses, perhitungan, relasi, tampilan) — `docs/LAPORAN-AUDIT-2026-12.md` ·
✅ Telusur capaian ⇄ anggaran (SIM Kinerja *Capaian & Anggaran*, SIRKAT *Kinerja vs Anggaran*) ·
✅ Data induk bersama tahun anggaran/periode & unit (portal) · ✅ Beranda baru SIM Kinerja dan SIRKAT.
🧭 Isi realisasi Monev SIRKAT · konfirmasi koreksi target TW (LPMI) · lengkapi RAB/target yang kosong.

## Fase 3 — Konsolidasi identitas
✅ Akun jabatan SIRKAT tetap sebagai akun jabatan, dikelola lewat `admin`.
🧭 Modul lama membaca `core_unit` langsung (menggantikan `kinerja_unit`/`sirkat_unit`).
🧭 Ganti/lupa sandi di modul lama sepenuhnya dialihkan ke portal.

## Fase 4 — Modul bidang/unit berikutnya (hanya bila diminta)
Infrastruktur modul-kit (`core/kit`) sudah siap. Modul tambahan percobaan (Akademik, Kepegawaian, Keuangan, Mutu, LPPM, PMB)
**dihapus atas permintaan pengguna** karena di luar perintah awal; tidak ada yang dibangun tanpa diminta.
✅ SIM PMB (rancangan baru, bukan percobaan lama): promosi, pendaftaran, follow-up, siaran WA, tes, laporan.
🧭 PMB: uji dengan berkas ekspor Sevima asli · alamat publik/HTTPS untuk link biodata · gateway WA bila diperlukan.

## Fase 5 — Operasional
✅ Cadangan harian + pemulihan teruji (`alat/cadangan-db.php`) · ✅ `.gitignore`, `docs/OPERASIONAL.md`, akun DB hak-minimal.
🧭 Aktifkan jadwal cadangan, akun `uis_app`, HTTPS, ganti sandi bawaan · repositori Git.

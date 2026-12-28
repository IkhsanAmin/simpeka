# Project Status — SIMPEKA

**Snapshot terbaru:** 28 Desember 2026
**Branch:** `main` · **Commit terakhir:** `0a5330e` (dokumentasi) · **Perubahan shift/hari libur:** belum di-commit
**Kesimpulan singkat:** MVP fungsional untuk presensi GPS, cuti, dua shift otomatis, dan hari libur sudah berjalan serta teruji di SQLite, tetapi **belum production-ready** tanpa hardening keamanan, deployment, pengujian browser, dan migrasi database.

## 1. Status Implementasi Fitur

| Area | Status | Catatan |
|---|---|---|
| Autentikasi login/logout + role | Selesai | Session database; tanpa registrasi/reset password/2FA |
| Dashboard admin & karyawan | Selesai | Data dari DB; info shift/hari libur; grafik admin bergantung Chart.js CDN |
| Manajemen karyawan | Selesai | Tambah/detail/ubah; tanpa hard delete; filter UI sebagian |
| Status kepegawaian + riwayat | Selesai | 5 status; riwayat tercatat |
| Skors otomatis | Selesai | Scheduler `00:05` + fallback login/daftar karyawan; ada isu zona waktu |
| Pengaturan lokasi, dua shift, & hari libur | Selesai | Lokasi singleton; shift `pagi`/`malam` unik dan otomatis berulang; libur manual per tanggal |
| Presensi GPS masuk/pulang | Selesai | Validasi radius, libur, shift, toleransi, batas pulang; JSON internal |
| Monitoring & verifikasi presensi | Selesai | Tidak Hadir setelah shift terakhir, lupa pulang per shift, kolom shift |
| Cuti/izin | Selesai | Pengajuan + persetujuan/penolakan; tanpa kuota/saldo |
| Rekam presensi & laporan | Selesai | Filter shift pada laporan/CSV, kolom shift, pagination |
| Pengujian otomatis | Baik untuk domain PHP | 171 test lulus, 992 assertion; tanpa browser/MySQL test |
| CI | Ada (test saja) | GitHub Actions PHP 8.3, SQLite memory |
| Deployment production | **Belum ada** | Tidak ada artefak deploy/konfigurasi server |
| Dokumentasi | Lengkap (22 file) | Di-commit `0a5330e`; pembaruan 28 Desember 2026 belum di-commit |

## 2. Kualitas dan Verifikasi

| Pemeriksaan | Hasil |
|---|---|
| `php artisan test` | **171 passed, 992 assertions** (SQLite in-memory, 28 Desember 2026) |
| `php artisan migrate:status` / `migrate` | 20 migration proyek `Ran` di database lokal; 2 migration shift/libur berhasil dijalankan |
| `php -l` file PHP yang diubah | Tidak ada syntax error |
| `php artisan view:cache` / `view:clear` | Sukses |
| CI workflow | Ada untuk push `main`/`audit/tahap-1-auth` dan PR ke `main`; hanya test |
| Pint/format check | Tool tersedia; **tidak dijalankan di CI**; tidak ada `pint.json` |
| Browser/E2E | Tidak ada test otomatis; interaksi JS terbaru belum diuji browser |
| MySQL | Belum diuji; konfigurasi tersedia tetapi tidak terpakai |
| Coverage | Tidak diukur; CI `coverage: none` |
| Audit dependensi | `composer audit`/`npm audit` belum dijalankan |
| Uji beban/keamanan | Belum dilakukan |

## 3. Data Lokal Saat Verifikasi

| Tabel | Jumlah | Catatan |
|---|---:|---|
| `pengguna` | 4 | Data lokal; jumlah dapat berubah |
| `pengaturan_lokasi` | 1 | `Kantor Utama`, radius 100, koordinat NULL |
| `pengaturan_jam_kerja` | 1 | Record lama dipetakan ke `pagi` (`08:00–22:00`, toleransi 10, batas 60); `malam` belum dibuat |
| `presensi`, `cuti`, `hari_libur`, riwayat | 0 | — |

> Menyimpan Pengaturan Kantor akan membuat shift `malam` default (`16:00–22:00`) dan menyamakan zona waktu. Jadwal lama berakhir `22:00` dengan batas 60 menit perlu disesuaikan agar tidak tumpang tindih. Presensi memerlukan koordinat kantor terisi.

## 4. Kesiapan per Dimensi

| Dimensi | Status | Alasan |
|---|---|---|
| Fungsionalitas inti | Siap untuk uji coba lokal | Alur utama termasuk shift dan hari libur teruji |
| Kualitas kode | Cukup baik | Struktur MVC jelas; aturan shift/libur terpusat di `JadwalShiftService`; test domain kuat |
| Keamanan | Belum siap production | Default session/HTTPS belum hardened, tanpa header keamanan, CDN tanpa SRI, tanpa reset password, GPS dapat dipalsukan |
| Performa/konkurensi | Belum siap multi-user | SQLite + `lockForUpdate()` tidak efektif; belum ada uji beban |
| Operasional | Belum siap | Tanpa deployment, monitoring, backup otomatis, atau runbook terpasang |
| Dokumentasi | Siap untuk ditinjau | 22 dokumen di `docs/`; pembaruan fitur belum di-commit |

## 5. Risiko Utama

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Zona waktu tidak seragam | Aktivasi skors/tanggal cuti bergeser saat zona jadwal ≠ zona aplikasi | Samakan sumber waktu; test lintas zona |
| `lockForUpdate` tidak efektif di SQLite | Race cuti/verifikasi paralel | MySQL + constraint/penanganan error |
| Jadwal diubah saat shift berjalan | Perilaku clock-out/verifikasi record terbuka berubah seketika (sesuai keputusan) | Konfirmasi UI; komunikasikan ke admin; pertimbangkan audit log perubahan jadwal |
| Migrasi dari database dengan >2 jadwal | Record ketiga dan seterusnya tidak dikenali aplikasi | Periksa jumlah record lama sebelum migrasi production |
| Interaksi JS terbaru belum diuji browser | Regresi tombol/konfirmasi tidak terdeteksi | Test browser/E2E untuk alur admin dan karyawan |
| Default production belum aman | Kebocoran data/session | Checklist [DEPLOYMENT.md](DEPLOYMENT.md) dan [SECURITY.md](SECURITY.md) |
| Tidak ada reset password/admin recovery | Operasional terhambat | Alur reset aman |
| GPS dapat dimanipulasi | Integritas absensi lemah | Kontrol proses tambahan/verifikasi atasan |
| Chart.js CDN tanpa SRI | Supply chain/XSS pihak ketiga | Self-host atau pin + SRI |
| Test hanya PHP/SQLite | Regresi UI/MySQL tidak tertangkap | Test browser + job MySQL |

## 6. Kondisi Repositori

- Commit terakhir: `0a5330e` (`docs: add complete SIMPEKA project documentation`) di branch `main`.
- Perubahan fitur shift/hari libur dan pembaruan dokumentasi masih berada di working tree (modified/untracked, belum di-commit).
- Delapan file lama berstatus `D` (terhapus di working tree, belum di-commit): `AGENTS.md`, `AUDIT.md`, `CHANGELOG_SIMPEKA.md`, `CLAUDE.md`, `README.md`, `TODO_SIMPEKA.md`, `docs/CHANGELOG_SIMPEKA.md`, `docs/TODO_SIMPEKA.md`.
- Tidak ada tag rilis. File terhapus **tidak** dipulihkan karena mungkin merupakan bagian dari pekerjaan pemilik repo. `docs/README.md` adalah indeks dokumentasi, bukan pengganti `README.md` root.

## 7. Langkah Berikutnya

1. Tinjau dan commit perubahan fitur shift/hari libur beserta dokumentasinya bila diminta; putuskan nasib file lama yang terhapus.
2. Sesuaikan jadwal `pagi` lama di Pengaturan Kantor dan isi koordinat kantor sebelum uji coba presensi lokal.
3. Kerjakan perbaikan P0 di [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md): konsistensi zona waktu, hardening production, dan rencana MySQL.
4. Tambahkan test browser (termasuk tombol tutup/buka presensi dan hapus hari libur) dan job CI MySQL.
5. Siapkan staging dengan HTTPS, konfigurasi production, backup, dan scheduler sebelum go-live.

Lihat juga: [KNOWN_ISSUES.md](KNOWN_ISSUES.md), [CHANGELOG.md](CHANGELOG.md), [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

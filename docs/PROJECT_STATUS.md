# Project Status — SIMPEKA

**Snapshot audit:** 25 Desember 2026
**Branch:** `audit/tahap-1-auth` · **Commit terakhir:** `7e62f89` (2026-12-20)
**Kesimpulan singkat:** MVP fungsional untuk presensi GPS dan cuti sudah berjalan serta teruji di SQLite lokal, tetapi **belum production-ready** tanpa hardening keamanan, deployment, dan migrasi database.

## 1. Status Implementasi Fitur

| Area | Status | Catatan |
|---|---|---|
| Autentikasi login/logout + role | Selesai | Session database; tanpa registrasi/reset password/2FA |
| Dashboard admin & karyawan | Selesai | Data dari DB; grafik admin bergantung Chart.js CDN |
| Manajemen karyawan | Selesai | Tambah/detail/ubah; tanpa hard delete; filter UI sebagian |
| Status kepegawaian + riwayat | Selesai | 5 status; riwayat tercatat |
| Skors otomatis | Selesai | Scheduler `00:05` + fallback login/daftar karyawan; ada isu zona waktu |
| Pengaturan lokasi & jam kerja | Selesai | Singleton global; hari kerja fleksibel |
| Presensi GPS masuk/pulang | Selesai | Validasi radius, jadwal, toleransi, batas pulang; JSON internal |
| Monitoring & verifikasi presensi | Selesai | Tidak Hadir dan Lupa Presensi Pulang |
| Cuti/izin | Selesai | Pengajuan + persetujuan/penolakan; tanpa kuota/saldo |
| Rekam presensi & laporan | Selesai | Filter, ringkasan, pagination, ekspor CSV |
| Pengujian otomatis | Baik untuk domain PHP | 146 test lulus, 684 assertion; tanpa browser/MySQL test |
| CI | Ada (test saja) | GitHub Actions PHP 8.3, SQLite memory |
| Deployment production | **Belum ada** | Tidak ada artefak deploy/konfigurasi server |
| Dokumentasi | Lengkap (22 file) | Dibuat pada audit ini; belum di-commit |

## 2. Kualitas dan Verifikasi

| Pemeriksaan | Hasil |
|---|---|
| `php artisan test` | **146 passed, 684 assertions**, ±34,2 detik |
| `php artisan migrate:status` | Seluruh migration proyek `Ran` di database lokal |
| CI workflow | Ada untuk push `main`/`audit/tahap-1-auth` dan PR ke `main`; hanya test |
| Pint/format check | Tool tersedia; **tidak dijalankan di CI**; tidak ada `pint.json` |
| Browser/E2E | Tidak ada test otomatis |
| MySQL | Belum diuji; konfigurasi tersedia tetapi tidak terpakai |
| Coverage | Tidak diukur; CI `coverage: none` |
| Audit dependensi | `composer audit`/`npm audit` belum dijalankan |
| Uji beban/keamanan | Belum dilakukan |

## 3. Data Lokal Saat Audit

| Tabel | Jumlah | Catatan |
|---|---:|---|
| `pengguna` | 1 | Admin aktif; 0 karyawan |
| `pengaturan_lokasi` | 1 | `Kantor Utama`, radius 100, koordinat NULL |
| `pengaturan_jam_kerja` | 0 | Presensi belum dapat dilakukan sebelum diatur |
| `presensi`, `cuti`, riwayat | 0 | — |
| `sessions` / `cache` | 2 / 2 | Infrastruktur lokal |

## 4. Kesiapan per Dimensi

| Dimensi | Status | Alasan |
|---|---|---|
| Fungsionalitas inti | Siap untuk uji coba lokal | Alur utama lengkap dan teruji |
| Kualitas kode | Cukup baik | Struktur MVC jelas, validasi terpusat di controller, test domain kuat |
| Keamanan | Belum siap production | Default session/HTTPS belum hardened, tanpa header keamanan, CDN tanpa SRI, tanpa reset password, GPS dapat dipalsukan |
| Performa/konkurensi | Belum siap multi-user | SQLite + `lockForUpdate()` tidak efektif; belum ada uji beban |
| Operasional | Belum siap | Tanpa deployment, monitoring, backup otomatis, atau runbook terpasang |
| Dokumentasi | Siap | 22 dokumen di `docs/`; perlu ditinjau dan di-commit pemilik repo |

## 5. Risiko Utama

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Zona waktu tidak seragam | Aktivasi skors/tanggal cuti bergeser saat zona jadwal ≠ zona aplikasi | Samakan sumber waktu; test lintas zona |
| `lockForUpdate` tidak efektif di SQLite | Race cuti/verifikasi paralel | MySQL + constraint/penanganan error |
| Default production belum aman | Kebocoran data/session | Checklist [DEPLOYMENT.md](DEPLOYMENT.md) dan [SECURITY.md](SECURITY.md) |
| Tidak ada reset password/admin recovery | Operasional terhambat | Alur reset aman |
| GPS dapat dimanipulasi | Integritas absensi lemah | Kontrol proses tambahan/verifikasi atasan |
| Chart.js CDN tanpa SRI | Supply chain/XSS pihak ketiga | Self-host atau pin + SRI |
| Test hanya PHP/SQLite | Regresi UI/MySQL tidak tertangkap | Test browser + job MySQL |
| Dokumentasi belum di-commit | Hilang/tercampur perubahan lain | Tinjau lalu commit sesuai permintaan pemilik |

## 6. Kondisi Repositori

- `git status` saat audit dokumentasi:
  - **Terhapus di working tree, belum di-commit (`D`)**: `AGENTS.md`, `AUDIT.md`, `CHANGELOG_SIMPEKA.md`, `CLAUDE.md`, `README.md`, `TODO_SIMPEKA.md`, `docs/CHANGELOG_SIMPEKA.md`, `docs/TODO_SIMPEKA.md`.
  - **Untracked (`??`)**: seluruh 22 file baru di `docs/`.
- Tidak ada perubahan source code aplikasi selama audit dokumentasi.
- Tidak ada tag rilis; commit terakhir `7e62f89`; total 482 commit.
- File terhapus **tidak** dipulihkan karena mungkin merupakan bagian dari pekerjaan pemilik repo. `docs/README.md` adalah indeks dokumentasi, bukan pengganti `README.md` root.

## 7. Langkah Berikutnya

1. Tinjau dan commit dokumentasi ini bila sesuai; putuskan nasib file lama yang terhapus.
2. Kerjakan perbaikan P0 di [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md): konsistensi zona waktu, hardening production, dan rencana MySQL.
3. Tambahkan test browser dan job CI MySQL.
4. Siapkan staging dengan HTTPS, konfigurasi production, backup, dan scheduler sebelum go-live.

Lihat juga: [KNOWN_ISSUES.md](KNOWN_ISSUES.md), [CHANGELOG.md](CHANGELOG.md), [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

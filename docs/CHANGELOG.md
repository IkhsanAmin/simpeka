# Changelog — SIMPEKA

Dokumen ini disusun dari riwayat Git lokal, tanggal migration, kode, dan hasil audit. **Tidak ditemukan tag rilis atau nomor versi semantik** di repositori, sehingga tanggal/commit dipakai sebagai penanda, bukan rilis resmi.

- Branch audit: `audit/tahap-1-auth`
- Commit terakhir saat audit: `7e62f89` (`fix: refresh attendance status when clock-out window closes`, 2026-12-20)
- Total commit pada riwayat lokal saat audit: 482 (2026-12-19: 62 commit; 2026-12-20: 420 commit)
- Tanggal audit dokumentasi: 25 Desember 2026

## [Unreleased] — 2026-12-25 (Dokumentasi Audit)

### Documentation

- Menambahkan dokumentasi teknis lengkap di `docs/` (22 file): README, PROJECT_OVERVIEW, TECH_STACK, ARCHITECTURE, DATABASE, FEATURES, SETUP, API_DOCUMENTATION, AUTHENTICATION, CODING_STANDARDS, TESTING, DEPLOYMENT, SECURITY, KNOWN_ISSUES, CHANGELOG, AI_CONTEXT, DEVELOPMENT_RULES, PROJECT_STATUS, IMPLEMENTATION_PLAN, DECISIONS, MIGRATION_PLAN, dan DESIGN.
- Tidak ada perubahan source code aplikasi, skema database, atau konfigurasi runtime pada pekerjaan dokumentasi ini.

### Verified

- `php artisan test`: 146 passed, 684 assertions (SQLite in-memory).
- `php artisan migrate:status`: 18 migration proyek tercatat `Ran` pada database lokal.
- Audit database lokal: 1 admin, 0 karyawan, 0 presensi/cuti, 1 lokasi default tanpa koordinat, 0 pengaturan jam kerja.

## 2026-12-20 — Penyempurnaan Presensi dan Verifikasi Admin

Entri ini merangkum perubahan yang tercatat pada migration bertanggal 2026-12-20 dan commit terakhir; riwayat Git tanggal tersebut memuat 420 commit.

### Added

- Status kepegawaian karyawan (`Aktif`, `Skors`, `Resign`, `Diberhentikan`, `Kontrak Berakhir`) beserta field tanggal/alasan keluar dan detail skors.
- Riwayat status kepegawaian (`riwayat_status_kepegawaian`) dan riwayat skors (`riwayat_skors`), termasuk backfill data lama.
- Aktivasi skors otomatis H+1 setelah `tanggal_akhir_skors` melalui `SkorsService`, command `karyawan:akhiri-skors`, scheduler harian `00:05`, serta fallback saat login dan daftar karyawan.
- Alur cuti/izin: jenis cuti, pengajuan karyawan, persetujuan/penolakan admin, catatan admin, peninjau, dan waktu tinjau.
- Monitoring presensi: penetapan `Tidak Hadir` dan verifikasi `Lupa Presensi Pulang` dengan verifikator, waktu, dan catatan.
- Rekam presensi admin dengan filter karyawan/tanggal, ringkasan, serta laporan presensi dan cuti dengan ekspor CSV.
- Pengaturan hari kerja (`hari_kerja` JSON), `batas_presensi_pulang_menit`, jabatan, dan nomor telepon karyawan.
- Presensi masuk/pulang dengan validasi radius, hari kerja, jendela waktu, dan update atomik untuk mencegah presensi pulang ganda.

### Changed

- `presensi.waktu_masuk` serta koordinat masuk menjadi nullable untuk mendukung record `Tidak Hadir` dan verifikasi admin.
- Status kehadiran diperluas mencakup `Tidak Hadir` dan `Lupa Presensi Pulang`.

### Fixed

- `7e62f89` — status/tombol presensi pada halaman karyawan diperbarui ketika jendela presensi pulang berakhir (`refresh attendance status when clock-out window closes`), dengan commit terkait `5526561` dan penyesuaian test batas waktu (`19f4716`, `ba0f797`, `c5add06`).

## 2026-12-19 — Pengaturan Lokasi Kantor

### Added

- Tabel `pengaturan_lokasi` dengan baris default `id=1` (`Kantor Utama`, radius 100 meter, koordinat `NULL`).
- Migration `2026_12_19_000001_create_pengaturan_lokasi_table.php`.

Catatan: riwayat Git tanggal ini mencatat 62 commit; rincian lain tidak dipisahkan dalam changelog ini agar tidak menebak isi commit.

## 2026-12-14 — Skema Domain Awal

### Added

- Migration awal tabel `pengguna`, `pengaturan_jam_kerja`, `presensi` (dengan unique `pengguna_id` + `tanggal`), dan `cuti`.

## Sebelumnya — Kerangka Laravel

### Added

- Kerangka aplikasi Laravel 13 dengan autentikasi session, Blade, aset statis `public/`, dependency Composer, konfigurasi Vite/Tailwind (tidak dipakai view), dan workflow CI test.

---

## Konvensi Pembaruan

- Tambahkan perubahan pada bagian `[Unreleased]` hingga ada keputusan versioning/tag rilis.
- Kelompokkan dengan `Added`, `Changed`, `Fixed`, `Security`, `Documentation`, `Removed` bila relevan.
- Cantumkan commit/hash atau ID issue bila tersedia, dan perbarui angka test hanya setelah menjalankan `php artisan test`.
- Jangan mencatat perubahan yang belum terverifikasi sebagai fakta rilis.

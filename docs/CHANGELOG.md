# Changelog — SIMPEKA

Dokumen ini disusun dari riwayat Git lokal, tanggal migration, kode, dan hasil audit. **Tidak ditemukan tag rilis atau nomor versi semantik** di repositori, sehingga tanggal/commit dipakai sebagai penanda, bukan rilis resmi.

- Branch audit: `audit/tahap-1-auth`
- Commit terakhir saat audit: `7e62f89` (`fix: refresh attendance status when clock-out window closes`, 2026-12-20)
- Total commit pada riwayat lokal saat audit: 482 (2026-12-19: 62 commit; 2026-12-20: 420 commit)
- Tanggal audit dokumentasi: 25 Desember 2026

## [Unreleased] — 2026-12-29 (Jatah Cuti Tahunan)

### Added

- Kolom `pengaturan_lokasi.jatah_cuti_tahunan` (default 12, validasi 0–365) dan input **Jatah Cuti Tahunan** di halaman Pengaturan Kantor melalui migration `2026_12_29_000001_add_jatah_cuti_tahunan_to_pengaturan_lokasi_table.php`.
- `JatahCutiService`: menghitung hari kerja efektif (minimal satu shift bekerja dan bukan `hari_libur`; fallback Senin–Jumat bila jadwal shift belum ada) serta sisa jatah per karyawan per tahun kalender.
- Kuota tahunan untuk `Cuti tahunan` berstatus `Menunggu`/`Disetujui`; pengajuan ditolak bila 0 hari efektif atau melebihi sisa kuota tahun terkait, termasuk pengecekan terpisah untuk cuti lintas tahun. `Izin`, `Sakit`, dan `Keperluan mendesak` tidak dibatasi kuota.
- Kartu **Sisa jatah cuti** di dashboard dan halaman Cuti karyawan, stat **Sisa Jatah Cuti** di detail karyawan admin, dan sisa jatah di bawah nama karyawan pada daftar cuti admin.
- Test `JatahCutiTest` (14 test) dan pembaruan `KaryawanCutiTest`/`PengaturanJamKerjaTest`.

### Changed

- Halaman Pengaturan Kantor tidak lagi memakai dropdown pemilih shift; kartu **Pagi**/**Malam** dapat diklik sebagai tautan `?shift=pagi|malam` dengan `aria-current` pada pilihan aktif.
- Hitung mundur `Sisa masa cuti X hari lagi` pada halaman cuti karyawan dihapus dan diganti ringkasan sisa jatah cuti tahunan; form pengajuan menampilkan catatan bahwa hanya `Cuti tahunan` yang mengurangi kuota.

### Fixed

- Helper `tests/TestCase.php` disesuaikan dengan alur captcha ber-ID (`/captcha/{captchaId}` + `captcha_id`) agar test login berjalan kembali.

### Documentation

- Sinkronisasi `FEATURES.md`, `DATABASE.md`, `DECISIONS.md` (ADR-018), `API_DOCUMENTATION.md`, `TESTING.md`, `CHANGELOG.md`, `PROJECT_OVERVIEW.md`, `PROJECT_STATUS.md`, `KNOWN_ISSUES.md`, `IMPLEMENTATION_PLAN.md`.

### Verified

- `php artisan test`: 186 passed, 1074 assertions (SQLite in-memory).
- `php artisan migrate`: migration jatah cuti tahunan berhasil dijalankan pada database lokal; total 22 migration `Ran`.
- `php artisan view:clear`: sukses.

## [Unreleased] — 2026-12-28 (Shift Pagi/Malam dan Hari Libur)

### Added

- Jadwal shift otomatis `pagi` dan `malam` berulang pada hari kerja melalui `JadwalShiftService`: `pagi` default `08:00–15:00` dan `malam` default `16:00–22:00`, masing-masing toleransi 15 menit dan batas presensi pulang 30 menit; hari kerja default Senin–Jumat.
- Halaman **Pengaturan Kantor** mengelola dua jadwal (dropdown hanya memilih jadwal yang diedit), membuat shift lain dengan default bila belum ada, memvalidasi overlap jendela operasional dan batas tengah malam, serta menampilkan peringatan bila shift yang diedit sedang beroperasi.
- Tabel `hari_libur` (unique `tanggal`) dan CRUD hari libur terjadwal; tombol **Tutup Presensi Hari Ini** dan **Buka Kembali Presensi Hari Ini**.
- Migration `2026_12_28_000001_add_shift_to_pengaturan_jam_kerja_and_presensi.php` dan `2026_12_28_000002_create_hari_libur_table.php`.
- Kolom shift pada dashboard admin/karyawan, monitoring, rekam presensi, halaman laporan, dan ekspor CSV; filter shift (`semua`/`pagi`/`malam`) berlaku pada ringkasan, tabel, dan CSV laporan presensi.
- Panel kontrol presensi dan banner hari libur di dashboard admin; banner dan info shift di dashboard karyawan.
- Test baru `ShiftAttendanceTest`, `HariLiburTest`, `ShiftMonitoringTest`; `PengaturanJamKerjaTest` ditulis ulang dan test presensi/laporan/rekam/monitoring disesuaikan.

### Changed

- Presensi masuk memilih shift otomatis berdasarkan hari kerja dan jam saat request; masuk hanya diterima pada `[jam_masuk, jam_pulang)`, sehingga ada jeda setelah batas pulang shift Pagi sebelum shift Malam dibuka.
- Presensi pulang memakai jadwal dari `jenis_shift` record dan menerima pada `[jam_pulang, jam_pulang + batas_presensi_pulang_menit)`; record lama tidak dihitung ulang. Perubahan jadwal oleh admin berlaku pada request berikutnya, termasuk saat shift berjalan.
- Data presensi lama selain `Tidak Hadir` di-backfill `jenis_shift = pagi`; record `Tidak Hadir` tanpa shift memakai `jenis_shift = NULL` dan tampil `Tanpa shift`.
- Penetapan `Tidak Hadir` hanya tersedia setelah batas shift terakhir selesai (default `22:30`); verifikasi lupa pulang mengikuti batas shift masing-masing record. Hari libur memblokir presensi masuk/pulang dan menyembunyikan daftar verifikasi tanpa menghapus record lama.
- Setelah Presensi ditutup pada hari yang sudah memiliki presensi, respons menyimpan peringatan jumlah record yang terdampak; record lama tetap tersimpan.

### Documentation

- Sinkronisasi dokumentasi yang terdampak fitur shift dan hari libur: `DATABASE.md`, `FEATURES.md`, `ARCHITECTURE.md`, `API_DOCUMENTATION.md`, `SETUP.md`, `DESIGN.md`, `DEPLOYMENT.md`, `CODING_STANDARDS.md`, `MIGRATION_PLAN.md`, `KNOWN_ISSUES.md`, `CHANGELOG.md`, `AI_CONTEXT.md`, `DECISIONS.md`, `DEVELOPMENT_RULES.md`, `IMPLEMENTATION_PLAN.md`, `PROJECT_OVERVIEW.md`, `PROJECT_STATUS.md`, `README.md`, dan `TESTING.md`.

### Verified

- `php artisan test`: 171 passed, 992 assertions (SQLite in-memory).
- `php artisan migrate`: 2 migration baru berhasil dijalankan pada database lokal; total 20 migration `Ran`.
- Database lokal saat verifikasi memiliki 4 pengguna, 1 lokasi, 1 jadwal lama yang menjadi `pagi` (`08:00–22:00`, toleransi 10, batas 60), 0 presensi, dan 0 hari libur. Shift `malam` belum ada dan akan dibuat default saat Pengaturan Kantor disimpan.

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

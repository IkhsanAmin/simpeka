# AI Context — SIMPEKA

Dokumen ringkas untuk agen AI yang melanjutkan pekerjaan di repositori ini. Baca bersama [DEVELOPMENT_RULES.md](DEVELOPMENT_RULES.md) dan [ARCHITECTURE.md](ARCHITECTURE.md).

## 1. Identitas Proyek

| Item | Nilai |
|---|---|
| Nama | SIMPEKA — Sistem Informasi Manajemen Presensi Karyawan |
| Lokasi lokal | `D:\MyProject\simpeka` |
| Jenis | Aplikasi web monolit Laravel |
| Framework | Laravel 13 (`laravel/framework ^13.17`, terpasang 13.46.0) |
| PHP | `^8.3` (lokal 8.5.14 saat audit) |
| Database lokal | SQLite `database/database.sqlite` |
| Frontend | Blade + CSS/JS statis di `public/`; Vite/Tailwind tidak dipakai |
| Auth | Session guard `web`, provider `Pengguna`, tabel `pengguna` |
| Branch aktif saat audit | `audit/tahap-1-auth` |
| Commit terakhir saat audit | `7e62f89` (2026-12-20) |
| Snapshot data lokal | 1 admin, 0 karyawan, 0 presensi/cuti, 0 jadwal kerja, 1 lokasi default tanpa koordinat |

## 2. Peta Dokumentasi

| Butuh | Baca |
|---|---|
| Gambaran umum & aturan bisnis | [PROJECT_OVERVIEW.md](PROJECT_OVERVIEW.md) |
| Stack & batasan teknis | [TECH_STACK.md](TECH_STACK.md) |
| Alur, layer, routing | [ARCHITECTURE.md](ARCHITECTURE.md) |
| Skema tabel & relasi | [DATABASE.md](DATABASE.md) |
| Daftar fitur & hak akses | [FEATURES.md](FEATURES.md) |
| Instalasi lokal | [SETUP.md](SETUP.md) |
| Endpoint & format JSON/CSV | [API_DOCUMENTATION.md](API_DOCUMENTATION.md) |
| Login, session, role | [AUTHENTICATION.md](AUTHENTICATION.md) |
| Gaya kode | [CODING_STANDARDS.md](CODING_STANDARDS.md) |
| Test & CI | [TESTING.md](TESTING.md) |
| Deployment & hardening | [DEPLOYMENT.md](DEPLOYMENT.md), [SECURITY.md](SECURITY.md) |
| Masalah & batasan | [KNOWN_ISSUES.md](KNOWN_ISSUES.md) |
| Riwayat perubahan | [CHANGELOG.md](CHANGELOG.md) |
| Status & rencana | [PROJECT_STATUS.md](PROJECT_STATUS.md), [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) |
| Keputusan desain | [DECISIONS.md](DECISIONS.md) |
| Migrasi SQLite → MySQL | [MIGRATION_PLAN.md](MIGRATION_PLAN.md) |
| Sistem visual/UI | [DESIGN.md](DESIGN.md) |

## 3. Perintah Penting

```powershell
php artisan test                     # 146 test, SQLite :memory:
php artisan migrate:status           # cek migration
php artisan serve                    # server lokal
php artisan simpeka:admin            # buat admin awal dari env SIMPEKA_ADMIN_*
php artisan schedule:work            # scheduler lokal
php vendor/bin/pint --test           # cek format PHP (Pint default)
```

Jangan menjalankan `migrate:fresh`, `db:wipe`, atau menghapus data lokal kecuali diminta eksplisit.

## 4. Arsitektur Singkat

- **Route**: hanya `routes/web.php` dan `routes/console.php`. Tidak ada API publik. Dua endpoint JSON internal: `POST /karyawan/presensi/masuk` dan `/pulang`.
- **Middleware**: `auth`, `role:admin`/`role:karyawan` (`App\Http\Middleware\EnsureRole`), `throttle:10,1` untuk presensi. Route admin dan karyawan dipisah prefix.
- **Controller**: `AuthController`, `DashboardController`, `PresensiController`, `Admin\{Karyawan,Cuti,MonitoringPresensi,RekamPresensi,Laporan,Pengaturan}Controller`, `Karyawan\CutiController`.
- **Model**: `Pengguna`, `Presensi`, `Cuti`, `PengaturanJamKerja`, `PengaturanLokasi`, `RiwayatSkors`, `RiwayatStatusKepegawaian`.
- **Service**: `SkorsService::aktifkanSkorsSelesai()` untuk aktivasi skors otomatis.
- **Command**: `AkhiriSkorsKaryawan` (`karyawan:akhiri-skors`), dijadwalkan harian `00:05`, fallback saat login dan daftar karyawan admin.
- **View**: 27 Blade, layout `layouts/dashboard.blade.php`, halaman karyawan tunggal `karyawan/dashboard.blade.php` untuk 4 tab, partial admin di `admin/partials`.

## 5. Aturan Domain yang Tidak Boleh Dilanggar

1. **Akun** ada di tabel `pengguna`, bukan `users`. Role hanya `admin`/`karyawan`. Akun karyawan baru role dipaksa `karyawan`.
2. **Tidak ada hard delete pengguna**; siklus hidup lewat `status_akun` dan `status_kepegawaian`.
3. `status_akun` karyawan aktif hanya bila `status_kepegawaian = Aktif`. Status `Skors`/`Resign`/`Diberhentikan`/`Kontrak Berakhir` → `Nonaktif`.
4. **Skors** aktif s.d. `tanggal_akhir_skors`; aktivasi H+1 (`tanggal_akhir_skors < hari ini`) dan idempotent, dengan riwayat `diubah_oleh = null`.
5. Setiap perubahan status kepegawaian mencatat `riwayat_status_kepegawaian`. Perubahan ke/dari `Skors` mengelola `riwayat_skors` (update baris terakhir bila tetap Skors, bukan duplikat).
6. **Pengaturan** lokasi dan jam kerja adalah singleton `id=1`; satu jadwal global dengan `hari_kerja` array hari ISO 1–7.
7. **Presensi**: satu baris per (`pengguna_id`, `tanggal`). Masuk hanya pada hari kerja, setelah `jam_masuk`, dalam radius Haversine. `menit_terlambat` dihitung terhadap `jam_masuk + toleransi_menit`; status `Hadir` atau `Terlambat`.
8. **Pulang**: hanya jika sudah ada presensi hari itu, pada rentang `[jam_pulang, jam_pulang + batas_presensi_pulang_menit)`; update atomik `whereNull('waktu_pulang')`. Lewat batas → verifikasi admin `Lupa Presensi Pulang`.
9. **Monitoring**: `Tidak Hadir` hanya untuk karyawan aktif role karyawan, hari kerja, setelah batas pulang, belum punya presensi, tidak punya cuti disetujui; cuti `Menunggu` menahan aksi. `Lupa Presensi Pulang` hanya untuk record hari itu yang sudah masuk dan belum pulang.
10. **Cuti**: jenis `Cuti tahunan`/`Izin`/`Sakit`/`Keperluan mendesak`; status `Menunggu` → `Disetujui`/`Ditolak`; hanya `Menunggu` yang bisa ditinjau; karyawan tidak dapat mengajukan rentang yang bentrok dengan cuti `Menunggu`/`Disetujui` miliknya.
11. **Tanggal presensi dan jendela waktu** harus memakai `zona_waktu` jadwal, fallback `config('app.timezone')`. Namun `SkorsService` dan beberapa field cuti/rekam masih memakai zona aplikasi — lihat [KNOWN_ISSUES.md](KNOWN_ISSUES.md) sebelum menyentuh tanggal.
12. **CSV export** wajib memakai `safeSpreadsheetValue()` untuk kolom teks, BOM, delimiter `;`, dan `chunk(500)`.
13. **Password**: bcrypt; admin awal minimal 12 karakter; password karyawan minimal 8; jangan pernah menampilkan/menyalin nilai dari `.env` atau database.

## 6. Jebakan Teknis

- **Jangan mengedit `resources/css` atau `resources/js` untuk mengubah UI saat ini**; view memuat `public/css/*.css` dan `public/js/*.js`. Chart.js dimuat dari CDN.
- **Jangan mengandalkan `lockForUpdate()` untuk konsistensi di SQLite.** Gunakan unique constraint/update bersyarat/pengecekan ulang; target produksi MySQL.
- **Jangan me-rename migration yang sudah dijalankan.** Ada dua migration berprefix `2026_12_20_000001`.
- **Jangan menambah aset build/Vite** tanpa migrasi view. Jangan memakai `@vite` di view yang ada.
- **Login** memanggil `SkorsService` sebelum validasi; pesan gagal kredensial generik. Rate limit 5/60 per `lower(email)|IP`.
- **Route `/`** memakai closure; `route:cache`/`optimize` perlu diuji.
- **Tidak ada fitur reset password/registrasi/2FA** meskipun tabel dan config password broker ada.
- **Status working tree saat dokumentasi dibuat**: delapan file lama berstatus `D` (lihat [PROJECT_STATUS.md](PROJECT_STATUS.md)); file `docs/` baru untracked. Jangan restore/commit tanpa instruksi.

## 7. Cara Kerja yang Diharapkan

1. Baca dokumen relevan dan file source terdekat sebelum mengubah apa pun.
2. Jalankan baseline `php artisan test` bila memungkinkan.
3. Buat perubahan sekecil dan sejelas mungkin; pertahankan istilah Indonesia dan pola yang ada.
4. Tambahkan test untuk perilaku baru/bugfix; jangan sentuh database lokal untuk test.
5. Jika menemukan ketidaksesuaian dokumentasi dengan kode, perbarui dokumentasi dan catat asumsi.
6. Jangan mengklaim sesuatu sudah berjalan di MySQL/browser/production tanpa bukti. Tandai “belum diverifikasi” bila perlu.
7. Setelah selesai: jalankan test, cek Pint untuk file PHP yang diubah, dan tinjau `git status`/diff.

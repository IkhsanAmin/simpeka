# Testing — SIMPEKA

## 1. Ringkasan Hasil Verifikasi

| Item | Hasil |
|---|---|
| Perintah | `php artisan test --compact` |
| Tanggal verifikasi | 29 Desember 2026 |
| Framework | PHPUnit `^12.5.12` |
| Hasil | **186 passed, 1074 assertions** |
| Database test | SQLite `:memory:` |
| CI | GitHub Actions `Laravel Tests` (PHP 8.3) |

## 2. Konfigurasi Test

`phpunit.xml`:

- Bootstrap `vendor/autoload.php`, test suite `Unit` (`tests/Unit`) dan `Feature` (`tests/Feature`).
- Source coverage diarahkan ke folder `app`, tetapi CI berjalan dengan `coverage: none` dan tidak ada laporan coverage yang dihasilkan.
- Override environment utama:

| Variabel | Nilai test | Dampak |
|---|---|---|
| `APP_ENV` | `testing` | Lingkungan test Laravel |
| `BCRYPT_ROUNDS` | `4` | Hash lebih cepat |
| `CACHE_STORE` | `array` | Cache tidak menyentuh database |
| `DB_CONNECTION` | `sqlite` | SQLite |
| `DB_DATABASE` | `:memory:` | Database sementara per proses; tidak menyentuh `database/database.sqlite` |
| `SESSION_DRIVER` | `array` | Session tidak ditulis ke tabel |
| `QUEUE_CONNECTION` | `sync` | Job langsung dieksekusi |
| `MAIL_MAILER` | `array` | Email tidak dikirim |
| `BROADCAST_CONNECTION` | `null` | — |
| `APP_MAINTENANCE_DRIVER` | `file` | — |

- Test memakai `RefreshDatabase` (migrasi ulang semua tabel di database memory) dan `PenggunaFactory` (`admin()`, `nonaktif()`).
- Tidak ada `.env.testing` yang ditemukan; nilai berasal dari `phpunit.xml`.
- Test tidak memakai browser sungguhan; JavaScript (modal, GPS API browser, chart, live clock) tidak dieksekusi oleh PHPUnit.

## 3. Sebaran Test per File

Jumlah berikut berasal dari `php artisan test --list-tests` pada verifikasi 29 Desember 2026.

| File test | Jumlah test | Fokus |
|---|---:|---|
| `tests/Feature/AuthenticationTest.php` | 14 | Login, logout, kredensial salah, rate limit, akun nonaktif, role tidak valid, session regeneration, redirect |
| `tests/Feature/DashboardDataTest.php` | 4 | Data dashboard admin dan karyawan |
| `tests/Feature/ExampleTest.php` | 1 | Test contoh route dasar |
| `tests/Feature/HariLiburTest.php` | 6 | CRUD hari libur, tutup/buka presensi hari ini, blokir presensi, data lama tetap, akses role |
| `tests/Feature/JatahCutiTest.php` | 14 | Kartu shift Pengaturan, jatah cuti tahunan, hari kerja efektif + libur + shift, kuota Menunggu/Disetujui, lintas tahun, tampilan karyawan/admin |
| `tests/Feature/KaryawanAccountDeactivationTest.php` | 1 | Penonaktifan akun karyawan |
| `tests/Feature/KaryawanCutiTest.php` | 19 | Pengajuan cuti karyawan, validasi, bentrok, persetujuan/penolakan admin, sisa jatah cuti |
| `tests/Feature/KaryawanEmploymentStatusTest.php` | 33 | CRUD/validasi status kepegawaian, riwayat, skors, aktivasi otomatis |
| `tests/Feature/LaporanCutiTest.php` | 7 | Laporan cuti admin, filter, ekspor CSV |
| `tests/Feature/LaporanPresensiTest.php` | 12 | Laporan presensi admin, filter tanggal/karyawan/shift, ringkasan, ekspor CSV |
| `tests/Feature/MonitoringPresensiTest.php` | 19 | Monitoring harian, tandai tidak hadir, verifikasi lupa pulang |
| `tests/Feature/PengaturanJamKerjaTest.php` | 12 | Validasi/penyimpanan lokasi, dua shift, default shift lain, overlap, tengah malam, peringatan shift berjalan, hari kerja |
| `tests/Feature/PresensiGpsTest.php` | 18 | Presensi masuk/pulang, radius, jam, hari kerja, keterlambatan, batas pulang, data shift |
| `tests/Feature/RekamPresensiTest.php` | 4 | Rekam presensi admin, filter default, kolom shift |
| `tests/Feature/RoleAccessTest.php` | 10 | Matriks akses guest/karyawan/admin, akun nonaktif |
| `tests/Feature/ShiftAttendanceTest.php` | 6 | Jendela masuk/pulang per shift, batas tepat, jeda antar-shift, akhir pekan, presensi ganda lintas shift, edit jadwal langsung tanpa rekalkulasi |
| `tests/Feature/ShiftMonitoringTest.php` | 4 | Cutoff shift terakhir, verifikasi lupa pulang per record, verifikasi tidak bergantung hari kerja sekarang, info shift dashboard |
| `tests/Unit/ExampleTest.php` | 1 | Test contoh unit |
| **Total** | **186** | **1074 assertions** |

Angka dapat berubah ketika test baru ditambahkan; perbarui tabel ini bila menjalankan audit berikutnya.

## 4. Cara Menjalankan

```powershell
# Semua test
php artisan test

# Hanya feature
php artisan test --testsuite=Feature

# Filter nama/class
php artisan test --filter=AuthenticationTest
php artisan test --filter=PresensiGpsTest

# Satu file
php artisan test tests/Feature/KaryawanCutiTest.php

# Script Composer (membersihkan config cache lebih dulu)
composer test
```

Catatan:

- `php artisan test` memakai parallel? Konfigurasi `phpunit.xml` tidak menunjukkan parallel; output audit berjalan sebagai satu suite.
- `composer test` menjalankan `php artisan config:clear` lalu `php artisan test`.
- Test tidak memerlukan server web, Node.js, atau koneksi internet.
- Jangan mengubah `DB_CONNECTION`/`DB_DATABASE` di environment shell menjadi database lokal saat menjalankan test; `phpunit.xml` mengoverride tetapi kebiasaan ini berisiko bila konfigurasi diubah.

## 5. CI

File `.github/workflows/tests.yml`:

- Trigger: `push` ke branch `main` dan `audit/tahap-1-auth`; `pull_request` ke `main`.
- Runner `ubuntu-latest`.
- Setup PHP 8.3 dengan ekstensi `mbstring`, `pdo_sqlite`, `sqlite3`, coverage nonaktif.
- `composer install --no-interaction --prefer-dist`.
- Menyalin `.env.example` ke `.env` dan menjalankan `php artisan key:generate`.
- Menjalankan `php artisan test`.
- Permission workflow: `contents: read`.

Tidak ada job untuk Pint, npm build, MySQL, browser/E2E, coverage threshold, atau deployment.

## 6. Hal yang Sudah Teruji dengan Baik

- Aturan autentikasi dan pembatasan role/akun nonaktif.
- Validasi dan alur presensi GPS sisi server: radius, hari libur, hari kerja, jam masuk/pulang, shift otomatis, toleransi keterlambatan, batas pulang, duplikasi.
- Jadwal shift Pagi/Malam: default, validasi overlap dan tengah malam, shift lain otomatis, edit jadwal saat berjalan tanpa menghitung ulang record lama, satu presensi per hari lintas shift.
- Hari libur: CRUD, tutup/buka presensi hari ini, blokir masuk/pulang, peringatan record lama, libur hanya satu hari, dan monitoring/dashboard.
- Status kepegawaian, riwayat, skors, dan aktivasi otomatis (termasuk batas tanggal).
- Pengajuan cuti, bentrok cuti, keputusan admin, hak akses, kuota cuti tahunan (hari kerja efektif, libur, lintas tahun), dan tampilan sisa jatah.
- Monitoring presensi: antrean tidak hadir setelah shift terakhir, lupa pulang per shift, batas waktu verifikasi.
- Pengaturan lokasi, dua shift, dan hari kerja.
- Laporan presensi/cuti beserta filter (termasuk filter shift), kolom shift, dan keamanan ekspor CSV.
- Data dashboard (termasuk info shift) dan pembatasan akses route.

## 7. Celah Pengujian

| Celah | Dampak | Rekomendasi |
|---|---|---|
| Tidak ada test browser/E2E | Modal, focus trap, tombol presensi setelah JS berjalan, grafik, live clock, dan responsivitas tidak terverifikasi otomatis | Tambahkan Laravel Dusk/Playwright untuk alur kritis admin dan karyawan |
| JavaScript tidak diuji unit | `admin-karyawan.js`, `karyawan-dashboard.js`, `admin-dashboard.js`, `admin-monitoring-presensi.js` dapat regresi tanpa terdeteksi; tombol konfirmasi tutup/buka presensi dan hapus hari libur belum diuji browser | Ekstrak logika murni atau tambahkan test browser untuk perilaku penting |
| Tidak ada test MySQL | Perbedaan `lockForUpdate`, constraint, dan tipe kolom tidak tertangkap | Sediakan job test terhadap MySQL 8 di CI sebelum/sesudah migrasi |
| Tidak ada test konkurensi nyata | Race condition ganda (cuti/presensi) tidak disimulasikan paralel | Tambahkan test dengan dua koneksi/proses atau verifikasi constraint setelah pindah ke MySQL |
| Tidak ada coverage threshold | Persentase dan garis yang belum teruji tidak diketahui | Aktifkan coverage di CI dengan driver seperti Xdebug/PCOV dan target yang disepakati |
| Test contoh bawaan | `ExampleTest` tidak menguji fitur domain | Boleh dipertahankan sebagai smoke check; jangan dianggap cakupan fitur |
| Tidak ada static analysis/format gate | Kesalahan tipe dan gaya lolos CI | Tambahkan `php vendor/bin/pint --test` dan bila siap, PHPStan/Larastan |
| Tidak ada test keamanan/headers | Header keamanan belum dikonfigurasi; tidak ada yang menjaga regresi | Tambahkan pengecekan header di test fitur setelah kebijakan ditetapkan |
| Tidak ada test beban | Perilaku SQLite pada pengguna bersamaan tidak diukur | Uji beban ringan setelah migrasi MySQL |
| Data seed/factory terbatas | Skenario volume besar atau data historis kompleks kurang terwakili | Tambahkan factory/state untuk presensi/cuti/skors bila skenario bertambah |

## 8. Pedoman Menulis Test Baru

1. Tempatkan test fitur di `tests/Feature` dengan nama yang mencerminkan fitur; gunakan `RefreshDatabase`.
2. Buat data dengan factory; jangan bergantung pada database lokal atau urutan eksekusi test lain.
3. Gunakan `Carbon::setTestNow()` untuk skenario batas waktu presensi, shift, hari libur, aktivasi skors, dan tanggal pengajuan; reset di `tearDown` bila perlu. Ingat bahwa perilaku zona waktu bisa berbeda antara `now()` dan `now($zona_waktu)`; uji keduanya bila menyentuh perbaikan zona waktu.
4. Untuk skenario shift, buat record `pengaturan_jam_kerja` dengan `jenis_shift` `pagi`/`malam` (helper di test yang ada) atau gunakan `JadwalShiftService::defaultShift()`; pastikan `hari_kerja` mencakup hari yang diuji dan `setTestNow` memakai zona yang sama dengan jadwal.
5. Uji jalur sukses, validasi, otorisasi (guest/karyawan/admin), akun nonaktif, dan efek samping database.
6. Untuk endpoint presensi JSON, kirim header `Accept: application/json`, `postJson(...)`, dan periksa struktur `message`, `waktu`, `status`, `errors`.
7. Untuk aksi yang dilindungi CSRF, test Laravel secara default menonaktifkan middleware CSRF? **Belum diverifikasi** pada suite ini; bila menguji 419, aktifkan middleware sesuai dokumentasi Laravel.
8. Jangan memakai `sleep()` untuk menunggu rate limiter; gunakan manipulasi waktu/limiter atau `travel()`.
9. Jalankan seluruh suite sebelum menyatakan selesai; jangan menghapus atau melemahkan test untuk membuat kode lulus.

Referensi: [FEATURES.md](FEATURES.md), [KNOWN_ISSUES.md](KNOWN_ISSUES.md), [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

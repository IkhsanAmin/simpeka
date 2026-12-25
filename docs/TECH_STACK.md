# Tech Stack — SIMPEKA

## 1. Bahasa dan Runtime

| Komponen | Versi di kode/lingkungan | Sumber |
|---|---|---|
| PHP | `^8.3` (requirement); lingkungan audit **8.5.14** | `composer.json` |
| Laravel Framework | `^13.17` (terpasang **13.46.0**) | `composer.json`, `php artisan --version` |
| Node.js | Lingkungan audit **v24.21.0** | lingkungan |
| npm | Lingkungan audit **11.21.0** | lingkungan |
| Composer | Lingkungan audit **2.9.2** | lingkungan |

## 2. Dependency PHP (Composer)

### Production (`require`)

| Paket | Versi | Fungsi |
|---|---|---|
| `php` | `^8.3` | Runtime aplikasi |
| `laravel/framework` | `^13.17` | Framework utama (routing, Eloquent, Blade, validasi, session, queue) |
| `laravel/tinker` | `^3.0` | REPL interaktif |

### Development (`require-dev`)

| Paket | Versi | Fungsi |
|---|---|---|
| `phpunit/phpunit` | `^12.5.12` | Test runner |
| `fakerphp/faker` | `^1.23` | Data factory |
| `mockery/mockery` | `^1.6` | Mocking |
| `nunomaduro/collision` | `^8.6` | Error reporting CLI |
| `laravel/pint` | `^1.27` | Code formatter (PSR-12) |
| `laravel/pail` | `^1.2.5` | Log viewer |
| `laravel/pao` | `^1.0.6` | Dashboard agent/developer (terpasang sebagai dev dependency) |

Tidak ada library eksternal untuk auth (memakai session guard bawaan), permission (role dicek manual via middleware), PDF, Excel, maupun API token.

## 3. Dependency Frontend (npm)

| Paket | Versi | Status pemakaian |
|---|---|---|
| `tailwindcss` | `^4.0.0` | Terkonfigurasi di Vite, **tidak direferensikan oleh view** |
| `@tailwindcss/vite` | `^4.0.0` | Plugin Vite |
| `vite` | `^8.0.0` | Build tool |
| `laravel-vite-plugin` | `^3.1` | Integrasi Vite–Laravel |
| `concurrently` | `^10.0.3` | Utilitas script |
| `@laravel/multiplex` | `^0.4.1` | Optional dependency |

**Catatan penting:** seluruh view menggunakan `asset('css/...')` dan `asset('js/...')` dari folder `public/`. Tidak ada `@vite(...)` di Blade. `resources/css/app.css`, `resources/js/app.js`, dan `resources/views/welcome.blade.php` adalah scaffold yang tidak dipakai. Karena itu `npm run build` tidak memengaruhi tampilan aplikasi saat ini.

## 4. Library Frontend Runtime

| Library | Sumber | Pemakaian |
|---|---|---|
| Chart.js | CDN `cdn.jsdelivr.net/npm/chart.js` dengan fallback `unpkg.com/chart.js@4.5.1/dist/chart.umd.js` | Grafik batang 7 hari di dashboard admin |
| Browser Geolocation API | Native browser | Presensi masuk/pulang |
| Fetch API | Native browser | Submit presensi dan modal karyawan |

Tidak ada jQuery, React, Vue, Alpine, atau Axios.

## 5. Database dan Infrastruktur

| Komponen | Nilai |
|---|---|
| Driver default | `sqlite` (`config/database.php`, `.env`) |
| File database lokal | `database/database.sqlite` |
| Koneksi lain tersedia di config | `mysql`, `mariadb`, `pgsql`, `sqlsrv` (belum dikonfigurasi) |
| Session | driver `database`, tabel `sessions`, lifetime 120 menit |
| Cache | driver `database`, tabel `cache`/`cache_locks` |
| Queue | driver `database`, tabel `jobs`/`job_batches`/`failed_jobs` |
| Mail | driver `log` |
| Filesystem | disk `local` |
| Foreign key SQLite | aktif (`foreign_key_constraints` default `true`) |
| Zona waktu aplikasi | `Asia/Jakarta` |
| Locale | `id` (fallback `id`) |

## 6. Tooling dan Otomasi

| Tool | Konfigurasi | Catatan |
|---|---|---|
| PHPUnit | `phpunit.xml` | Dua suite: `Unit` dan `Feature`; database test `sqlite :memory:` |
| GitHub Actions | `.github/workflows/tests.yml` | `composer install`, `key:generate`, `php artisan test` pada push ke `main`/`audit/tahap-1-auth` dan PR ke `main` |
| Pint | dependency `laravel/pint` | Tidak ada config khusus; memakai preset default |
| EditorConfig | `.editorconfig` | UTF-8, LF, 4 spasi, final newline, trim whitespace |
| Vite | `vite.config.js` | Input `resources/css/app.css`, `resources/js/app.js`; font `Instrument Sans` — tidak dipakai view |

## 7. Versi Teknologi pada Lingkungan Audit

| Teknologi | Versi terverifikasi |
|---|---|
| PHP CLI | 8.5.14 |
| Laravel | 13.46.0 |
| Composer | 2.9.2 |
| Node.js | v24.21.0 |
| npm | 11.21.0 |
| PHPUnit | sesuai constraint `^12.5.12` (dijalankan lewat `php artisan test`) |
| Chart.js (fallback) | 4.5.1 (dari URL fallback); CDN utama tanpa pin versi eksplisit |

## 8. Ketergantungan Eksternal Runtime

| Layanan | Wajib? | Dampak bila tidak tersedia |
|---|---|---|
| CDN Chart.js | Tidak wajib untuk fungsi inti | Grafik dashboard admin menampilkan pesan fallback; ringkasan data tetap tampil |
| Browser Geolocation API | Wajib untuk presensi | Presensi tidak dapat dikirim; pesan error ditampilkan |
| HTTPS / localhost | Wajib untuk geolocation di production | Browser modern menolak geolocation pada origin non-secure |
| Scheduler (cron) | Wajib untuk aktivasi skors otomatis tanpa interaksi | Terdapat fallback saat login dan saat admin membuka daftar karyawan |

Tidak ditemukan integrasi WhatsApp, email transaksional, payment gateway, storage cloud, atau layanan peta.

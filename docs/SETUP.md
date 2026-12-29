# Setup — SIMPEKA

Panduan ini berdasarkan kondisi project aktual (Laravel 13, SQLite, aset statis di `public/`).

## 1. Persyaratan Sistem

| Komponen | Kebutuhan | Keterangan |
|---|---|---|
| PHP | `^8.3` | Ekstensi wajib: `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `curl`; disarankan `intl` untuk format tanggal Indonesia |
| Composer | 2.x | Untuk dependency PHP |
| Database | SQLite 3 | File `database/database.sqlite`; membuat file otomatis jika belum ada (di lingkungan dengan izin tulis) |
| Node.js + npm | Opsional saat ini | Hanya diperlukan bila ingin menjalankan Vite/Tailwind; **tidak dipakai view aplikasi** |
| Browser | Modern dengan Geolocation API dan Fetch API | Chrome/Edge/Firefox/Safari; lokasi hanya berfungsi di `https://` atau `http://localhost` |
| Web server (production) | Nginx/Apache | Document root harus mengarah ke `public/` |

Versi yang teramati di lingkungan audit: PHP 8.5.14, Composer 2.9.2, Node v24.21.0, npm 11.21.0, Laravel 13.46.0.

## 2. Instalasi Dependency

```bash
cd D:\MyProject\simpeka
composer install
```

Opsional (tidak memengaruhi tampilan saat ini):

```bash
npm install --ignore-scripts
npm run build
```

> **Catatan:** jangan menjalankan `composer run setup` secara asal pada database yang sudah berisi data penting, karena script tersebut menjalankan `php artisan migrate --force` dan `npm run build`.

## 3. Konfigurasi Environment

Salin template:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

Variabel penting (nilai aktual pada `.env` tidak boleh dicantumkan dalam dokumentasi):

| Variabel | Nilai yang disarankan lokal | Keterangan |
|---|---|---|
| `APP_NAME` | `SIMPEKA` | Nama aplikasi |
| `APP_ENV` | `local` | `local` untuk pengembangan, `production` untuk server |
| `APP_DEBUG` | `true` (lokal) / `false` (production) | Jangan `true` di production |
| `APP_KEY` | hasil `php artisan key:generate` | Wajib terisi |
| `APP_URL` | `http://localhost:8000` | Sesuaikan domain |
| `APP_LOCALE` | `id` | Bahasa Indonesia |
| `APP_FALLBACK_LOCALE` | `id` | — |
| `APP_FAKER_LOCALE` | `id_ID` | Data test |
| `APP_TIMEZONE` | `Asia/Jakarta` (default config) | Dipakai fallback bila pengaturan jam kerja belum ada |
| `BCRYPT_ROUNDS` | `12` | Kekuatan hash password |
| `DB_CONNECTION` | `sqlite` | Driver database |
| `DB_DATABASE` | kosong / path file SQLite | Jika kosong, Laravel memakai `database/database.sqlite` |
| `SESSION_DRIVER` | `database` | Memakai tabel `sessions` |
| `SESSION_LIFETIME` | `120` | Menit |
| `SESSION_ENCRYPT` | `false` (default) | Pertimbangkan `true` di production |
| `SESSION_SECURE_COOKIE` | `true` di production HTTPS | Tidak disetel di `.env.example`; setel eksplisit |
| `CACHE_STORE` | `database` | Tabel `cache` |
| `QUEUE_CONNECTION` | `database` | Belum ada job aplikasi |
| `MAIL_MAILER` | `log` | Notifikasi email belum diimplementasikan |
| `SIMPEKA_ADMIN_NAME` | nama admin awal | Hanya untuk `php artisan simpeka:admin` |
| `SIMPEKA_ADMIN_EMAIL` | email admin awal | Harus unik |
| `SIMPEKA_ADMIN_PASSWORD` | password admin, minimal 12 karakter | **Jangan commit nilai aslinya** |

Konfigurasi admin dipetakan oleh `config/simpeka.php`. Variabel admin wajib diisi sebelum menjalankan perintah bootstrap admin.

## 4. Persiapan Database

1. Pastikan file database tersedia:
   ```powershell
   if (-not (Test-Path database\database.sqlite)) { New-Item -ItemType File database\database.sqlite }
   ```
2. Jalankan migrasi:
   ```bash
   php artisan migrate
   ```
3. Cek status migrasi (semua harus `Ran`):
   ```bash
   php artisan migrate:status
   ```
4. Buat admin awal:
   ```bash
   php artisan simpeka:admin
   ```
   Output sukses: "Akun admin SIMPEKA berhasil dibuat." Bila variabel belum valid, perintah keluar dengan error tanpa membuat data. Bila email sudah terdaftar, perintah gagal tanpa mengubah data.
5. Login sebagai admin, buka **Pengaturan Kantor**, isi:
   - Nama lokasi, latitude, longitude (koordinat kantor sebenarnya), radius meter.
   - Shift **Pagi** (`jenis_shift=pagi`): nama pengaturan, jam masuk, jam pulang, batas presensi pulang, toleransi keterlambatan, zona waktu, dan hari kerja. Default `08:00–15:00`, toleransi 15, batas pulang 30.
   - Simpan, lalu pilih shift **Malam** (`jenis_shift=malam`) untuk meninjau/mengubah default `16:00–22:00`, toleransi 15, batas pulang 30. Bila shift Malam belum ada, menyimpan shift Pagi akan membuatnya otomatis dengan default.
   - Jendela operasional kedua shift (termasuk batas pulang) tidak boleh tumpang tindih dan tidak boleh melewati tengah malam.
   - Tambah hari libur bila perlu melalui bagian **Hari Libur** di halaman yang sama, atau gunakan **Tutup Presensi Hari Ini** untuk menutup presensi hari ini saja.
   - Tanpa langkah ini presensi karyawan akan ditolak dengan pesan "Lokasi kantor belum diatur" atau "Pengaturan shift kerja belum tersedia".

> **Jangan** menjalankan `php artisan migrate:fresh` atau `db:wipe` pada database berisi data penting. Database lokal sudah menjalankan 18 migration awal (batch 1) dan 2 migration shift/hari libur.

## 5. Menjalankan Aplikasi

```bash
php artisan serve
```

- Buka `http://localhost:8000`; root akan diarahkan ke `/login`.
- Aset CSS/JS sudah berada di `public/css` dan `public/js`; tidak perlu build Vite.
- Untuk pengujian di perangkat lain lewat jaringan lokal, gunakan HTTPS atau `localhost` port-forwarding; browser memblokir geolocation pada HTTP non-localhost.
- Scheduler (opsional di lokal): jalankan `php artisan schedule:work` agar `karyawan:akhiri-skors` berjalan sesuai jadwal. Tanpa itu, fallback login/daftar karyawan tetap memicu aktivasi skors.

## 6. Akun dan Data Awal

- Tidak ada akun bawaan dari seeder. Seeder `DatabaseSeeder` dan `PenggunaSeeder` sengaja kosong.
- Factory `PenggunaFactory` hanya untuk test (bukan untuk production).
- Lokasi default dibuat migration (`Kantor Utama`, radius 100, koordinat NULL).
- Pada database baru, jam kerja awalnya kosong dan wajib diatur melalui UI. Setelah migrasi dari versi lama dengan satu jadwal, record tersebut menjadi shift `pagi`; shift `malam` default dibuat saat Pengaturan Kantor disimpan. Zona waktu dan hari kerja juga diatur per shift di UI.
- Password karyawan baru minimal 8 karakter (diatur admin); password admin awal minimal 12 karakter.

## 7. Menjalankan Test

```bash
php artisan test
```

- `phpunit.xml` memakai SQLite `:memory:`, `SESSION_DRIVER=array`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`.
- Test tidak menyentuh database lokal.
- Hasil verifikasi 29 Desember 2026: **186 passed, 1074 assertions**.

## 8. Troubleshooting Instalasi

| Gejala | Kemungkinan penyebab | Solusi |
|---|---|---|
| `no such column: hari_kerja` | Migration belum dijalankan pada database yang digunakan | Pastikan `DB_DATABASE` menunjuk file yang benar lalu `php artisan migrate`; jangan membuat database lain secara tidak sengaja |
| `No application encryption key has been specified` | `APP_KEY` kosong | `php artisan key:generate` |
| Login selalu gagal "Email atau password tidak sesuai." | Admin belum dibuat atau password salah | Jalankan/periksa `php artisan simpeka:admin`; pastikan email terdaftar di tabel `pengguna` |
| "Terlalu banyak percobaan login" | Rate limit 5 percobaan per 60 detik | Tunggu 60 detik; akun tidak terkunci permanen |
| Presensi ditolak "Lokasi kantor belum diatur" | `pengaturan_lokasi` koordinat NULL | Isi Pengaturan Kantor |
| Presensi ditolak "Pengaturan shift kerja belum tersedia" | Tabel `pengaturan_jam_kerja` kosong | Simpan Pengaturan Kantor |
| Presensi ditolak "Presensi ditutup hari ini karena ..." | Tanggal hari ini terdaftar di `hari_libur` | Buka kembali presensi hari ini atau hapus hari libur di Pengaturan Kantor bila memang bukan libur |
| Presensi masuk ditolak "Presensi masuk ... sudah ditutup" / "belum dibuka" | Di luar jendela shift otomatis; presensi masuk hanya `[jam_masuk, jam_pulang)` | Periksa jam dan hari kerja kedua shift di Pengaturan Kantor; tidak ada tombol buka presensi per shift |
| Daftar shift `malam` belum ada setelah migrasi | Database lama hanya punya satu jadwal | Simpan Pengaturan Kantor untuk membuat shift `malam` default |
| Presensi ditolak "Hari ini bukan jadwal hari kerja" | Hari ini tidak dipilih di `hari_kerja` | Ubah hari kerja di Pengaturan Kantor |
| Tombol presensi tidak merespons / "Izin lokasi ditolak" | Izin lokasi browser ditolak atau origin bukan secure context | Aktifkan izin lokasi; gunakan HTTPS atau localhost |
| Grafik dashboard admin tidak muncul | CDN Chart.js tidak dapat diakses | Ringkasan data tetap tampil; pesan fallback muncul; periksa koneksi atau self-host Chart.js di masa depan |
| Halaman tampak tanpa gaya | Aset `public/css` tidak terlayani | Pastikan document root/server mengarah ke `public/` dan file ada di `public/css` |
| Error 419 saat submit | Session/CSRF kedaluwarsa atau cookie tidak tersimpan | Muat ulang halaman, pastikan `SESSION_DRIVER=database` dan tabel `sessions` ada |
| `database is locked` (SQLite) | Proses tulis bersamaan | Hindari akses tulis paralel; untuk production rencanakan MySQL ([MIGRATION_PLAN.md](MIGRATION_PLAN.md)) |
| Test gagal karena database lokal | Test memakai `:memory:`; pastikan tidak ada override env di shell | Periksa `phpunit.xml` dan cache config (`php artisan config:clear`) |
| `npm run build` tidak mengubah tampilan | View memakai aset statis `public/` | Normal; edit CSS/JS di `public/` jika mengikuti pola saat ini |

## 9. Checklist Setelah Instalasi

- [ ] `php artisan migrate:status` menunjukkan seluruh migration `Ran`.
- [ ] `php artisan simpeka:admin` berhasil dan email admin bisa login.
- [ ] Pengaturan Kantor tersimpan (lokasi + shift `pagi` dan `malam` + hari kerja); jendela operasional tidak tumpang tindih; hari libur ditinjau bila perlu.
- [ ] Admin dapat membuka dashboard, monitoring, rekam presensi, karyawan, cuti, laporan.
- [ ] `php artisan test` lulus.
- [ ] Untuk production: lanjutkan ke [DEPLOYMENT.md](DEPLOYMENT.md).

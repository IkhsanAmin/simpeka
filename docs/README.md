# SIMPEKA — Dokumentasi Project

SIMPEKA (Sistem Informasi Manajemen Presensi Karyawan) adalah aplikasi web internal berbasis Laravel untuk mengelola kehadiran karyawan berbasis lokasi (GPS), pengajuan cuti/izin, status kepegawaian, monitoring, dan pelaporan presensi.

Dokumentasi ini disusun dari audit langsung terhadap source code, migration, konfigurasi, isi database lokal, riwayat Git, dan hasil eksekusi test pada 25 Desember 2026, lalu diperbarui 28 Desember 2026 setelah implementasi shift Pagi/Malam dan hari libur, serta 29 Desember 2026 setelah implementasi jatah cuti tahunan (status detail di [CHANGELOG.md](CHANGELOG.md)). Angka dan kondisi data pada dokumen bertanggal audit dipertahankan sebagai catatan historis.

> **Status verifikasi (29 Desember 2026):** Test suite lokal lulus **186 test / 1074 assertion**. Database lokal telah menjalankan 22 migration. Aplikasi belum memiliki konfigurasi production atau CI deployment.

## Ringkasan

| Aspek | Kondisi saat ini |
|---|---|
| Framework | Laravel `^13.17` (terpasang Laravel 13.46.0) |
| Bahasa | PHP `^8.3` (lingkungan audit PHP 8.5.14) |
| Frontend | Blade + CSS/JS statis di `public/` |
| Database | SQLite (`database/database.sqlite`) |
| Autentikasi | Session guard `web`, tabel `pengguna`, role `admin` / `karyawan` |
| Testing | PHPUnit 12 (`php artisan test`) — 186 test lulus, 1074 assertion |
| API publik | Tidak tersedia; hanya endpoint internal JSON untuk presensi |

## Fitur Utama

- Login/logout dengan rate limiting, validasi role, dan penolakan akun nonaktif.
- Manajemen karyawan: tambah, cari/filter, detail, ubah data, ubah password, nonaktifkan akun.
- Status kepegawaian: `Aktif`, `Skors`, `Resign`, `Diberhentikan`, `Kontrak Berakhir` beserta riwayat.
- Skors dengan aktivasi kembali otomatis setelah tanggal akhir skors.
- Pengaturan kantor: koordinat, radius GPS, dua shift `pagi`/`malam` (jam, toleransi, batas pulang, zona waktu, hari kerja), jatah cuti tahunan, serta hari libur manual per tanggal.
- Presensi masuk/pulang berbasis GPS dengan shift otomatis, validasi radius di server, geofence, keterlambatan, hari libur, dan pencegahan duplikasi.
- Tutup/buka kembali presensi hari ini untuk seluruh karyawan tanpa menghapus record lama.
- Monitoring presensi admin: penetapan `Tidak Hadir` setelah shift terakhir dan verifikasi `Lupa Presensi Pulang` per shift, dengan kolom shift.
- Pengajuan cuti/izin oleh karyawan dan persetujuan/penolakan oleh admin, dengan kuota cuti tahunan (default 12 hari kerja efektif per tahun kalender untuk `Cuti tahunan`).
- Laporan presensi (termasuk filter shift) dan cuti dengan ekspor CSV kompatibel Excel.
- Dashboard admin dan dashboard karyawan dengan data langsung dari database.

## Teknologi

| Komponen | Teknologi |
|---|---|
| Backend | PHP 8.3+, Laravel 13, Eloquent ORM |
| View | Blade (`resources/views`) |
| Styling | CSS statis di `public/css` (Vite + Tailwind tersedia tetapi tidak digunakan view) |
| JavaScript | Vanilla JS di `public/js`, Chart.js dari CDN |
| Database | SQLite dengan foreign key aktif |
| Testing | PHPUnit 12, SQLite in-memory |
| CI | GitHub Actions `.github/workflows/tests.yml` |

Detail lengkap: [TECH_STACK.md](TECH_STACK.md).

## Menjalankan Project (Singkat)

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan simpeka:admin   # buat admin awal dari variabel SIMPEKA_ADMIN_* di .env
php artisan serve
```

`npm install` dan `npm run build` tidak diperlukan untuk tampilan saat ini karena view memuat aset dari `public/css` dan `public/js` secara langsung. Buka `http://localhost:8000`, login sebagai admin, lalu atur **Pengaturan Kantor** (koordinat, radius, shift `pagi` dan `malam`, hari kerja, zona waktu, jatah cuti tahunan) sebelum karyawan dapat melakukan presensi. Hari libur dapat ditambahkan di halaman yang sama.

Panduan lengkap: [SETUP.md](SETUP.md).

## Daftar Dokumentasi

### Dokumentasi Utama

| Dokumen | Isi |
|---|---|
| [PROJECT_OVERVIEW.md](PROJECT_OVERVIEW.md) | Latar belakang, tujuan, ruang lingkup, gambaran sistem |
| [TECH_STACK.md](TECH_STACK.md) | Bahasa, framework, dependency, tools, versi |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Arsitektur, struktur folder, modul, alur komponen, design pattern |
| [DATABASE.md](DATABASE.md) | Struktur tabel, kolom, relasi, ERD, migration, seeder |
| [FEATURES.md](FEATURES.md) | Daftar fitur, alur, hak akses, status implementasi |
| [SETUP.md](SETUP.md) | Persiapan lingkungan, instalasi, konfigurasi, troubleshooting |

### Dokumentasi Teknis

| Dokumen | Isi |
|---|---|
| [API_DOCUMENTATION.md](API_DOCUMENTATION.md) | Endpoint internal JSON presensi, request/response, error |
| [AUTHENTICATION.md](AUTHENTICATION.md) | Login/logout, session, role, middleware, permission |
| [CODING_STANDARDS.md](CODING_STANDARDS.md) | Konvensi penulisan kode dan aturan pengembangan |
| [TESTING.md](TESTING.md) | Framework, cakupan test, hasil aktual, gap pengujian |
| [DEPLOYMENT.md](DEPLOYMENT.md) | Persiapan dan checklist deployment production |
| [SECURITY.md](SECURITY.md) | Kontrol keamanan, validasi, risiko yang ditemukan |
| [KNOWN_ISSUES.md](KNOWN_ISSUES.md) | Bug/limitasi, technical debt, rekomendasi |
| [CHANGELOG.md](CHANGELOG.md) | Riwayat perubahan berdasarkan Git |
| [DESIGN.md](DESIGN.md) | Design system, komponen UI, layout, page design, responsif |

### Dokumentasi AI Agent & Perencanaan

| Dokumen | Isi |
|---|---|
| [AI_CONTEXT.md](AI_CONTEXT.md) | Konteks ringkas project untuk agent |
| [DEVELOPMENT_RULES.md](DEVELOPMENT_RULES.md) | Aturan wajib sebelum mengubah kode |
| [PROJECT_STATUS.md](PROJECT_STATUS.md) | Status fitur dan prioritas saat ini |
| [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) | Rencana pengembangan bertahap |
| [DECISIONS.md](DECISIONS.md) | Keputusan teknis yang tercermin di kode |
| [MIGRATION_PLAN.md](MIGRATION_PLAN.md) | Rencana migrasi SQLite ke MySQL |

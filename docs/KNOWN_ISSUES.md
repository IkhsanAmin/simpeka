# Known Issues — SIMPEKA

Disusun dari audit kode dan database lokal per 25 Desember 2026, lalu diperbarui 28 Desember 2026 setelah implementasi shift Pagi/Malam dan hari libur, serta 29 Desember 2026 setelah implementasi jatah cuti tahunan. Dokumen ini membedakan **defect/inkonsistensi terkonfirmasi**, **batasan desain**, dan **hal yang belum diverifikasi**. Temuan yang sudah tidak berlaku karena fitur baru telah disesuaikan.

## 1. Ringkasan Prioritas

| ID | Isu | Tingkat | Status |
|---|---|---|---|
| KI-01 | Zona waktu tidak seragam antar modul (skors, cuti, rekam presensi vs presensi/monitoring/dashboard) | Sedang | Terkonfirmasi |
| KI-02 | Label `WIB` di-hardcode pada modal presensi meskipun jadwal mendukung WITA/WIT | Rendah | Terkonfirmasi |
| KI-03 | `lockForUpdate()` tidak efektif di SQLite; race cuti dan error ramah pada verifikasi paralel | Sedang | Terkonfirmasi |
| KI-04 | Dua migration memakai prefix timestamp sama | Rendah | Terkonfirmasi |
| KI-05 | Sisa scaffold tidak terpakai (Vite/Tailwind, `welcome`, `users`, `password_reset_tokens`) membingungkan | Rendah | Terkonfirmasi |
| KI-06 | Tidak ada reset password, ganti password mandiri, atau manajemen admin di UI | Sedang (operasional) | Batasan desain |
| KI-07 | Perubahan password tidak mencabut session aktif | Sedang | Terkonfirmasi |
| KI-08 | GPS dapat dipalsukan; presensi tidak membuktikan keberadaan fisik | Sedang–Tinggi (integritas) | Batasan desain |
| KI-09 | Chart.js dari CDN tanpa SRI; header keamanan/CSP belum dikonfigurasi | Sedang | Terkonfirmasi |
| KI-10 | Filter `status_kepegawaian` diterima backend tetapi tidak ada kontrol di form daftar karyawan | Rendah | Terkonfirmasi |
| KI-11 | Sebagian status domain tidak dibatasi CHECK/constraint database | Rendah | Batasan desain |
| KI-12 | Bentrok/kuota cuti: kuota tahunan tersedia, tetapi tidak ada constraint eksklusif, batas durasi, atau pembatalan cuti | Rendah | Batasan desain |
| KI-13 | Riwayat working tree: file dokumentasi lama berstatus terhapus dan belum di-commit | Rendah (repo) | Terkonfirmasi |
| KI-14 | Perilaku no-JS, browser, dan beberapa jalur UI belum diuji otomatis | Rendah–Sedang | Belum diverifikasi |

## 2. Detail Isu Terkonfirmasi

### KI-01 — Zona waktu tidak seragam antar modul

**Yang terjadi**

- Presensi, monitoring presensi, dashboard, pengaturan shift/hari libur, dan `JadwalShiftService` memakai `zona_waktu` dari `pengaturan_jam_kerja` (`pagi`, fallback jadwal apa pun, lalu `config('app.timezone')`).
- `SkorsService` memakai `now()` zona waktu aplikasi untuk menentukan `tanggal_akhir_skors < hari ini`.
- `tanggal_diajukan` dan `tanggal_ditinjau` cuti memakai `now()`; validasi `after_or_equal:today` mengikuti zona waktu aplikasi.
- `RekamPresensiController` memakai `now()` untuk default `tanggal_mulai`/`tanggal_selesai`.
- Nama file ekspor memakai `now()` (hanya penamaan, bukan filter data).

**Dampak:** jika admin memilih zona waktu jadwal yang berbeda dari `APP_TIMEZONE` (default `Asia/Jakarta`), aktivasi skors, pengajuan/peninjauan cuti, dan rentang default rekam presensi dapat bergeser satu hari di sekitar tengah malam. Presensi, hari libur, dan dashboard sudah mengikuti zona jadwal. Ini bukan masalah bila organisasi selalu memakai `Asia/Jakarta` dan `APP_TIMEZONE` juga `Asia/Jakarta`.

**Rekomendasi:** tetapkan satu sumber waktu bisnis (gunakan `zona_waktu` jadwal) untuk semua perhitungan tanggal, atau batasi pilihan zona waktu. Tambahkan test dengan `APP_TIMEZONE` dan `zona_waktu` berbeda.

### KI-02 — Label `WIB` di-hardcode

`public/js/karyawan-dashboard.js` menampilkan `data.waktu + ' WIB'` pada modal presensi. Jam live dan informasi shift sudah mengikuti `data-timezone`, tetapi label modal selalu `WIB`. Jika zona jadwal `Asia/Makassar` (WITA) atau `Asia/Jayapura` (WIT), label akan salah. Perbaiki dengan label zona dinamis atau hapus akhiran zona.

### KI-03 — `lockForUpdate()` tidak efektif di SQLite

**Yang terjadi:** `SkorsService`, `Karyawan\CutiController`, `Admin\CutiController`, `MonitoringPresensiController`, dan transaksi terkait memakai `lockForUpdate()`. SQLite mengabaikan `FOR UPDATE`; kunci hanya terjadi saat penulisan aktual. Pada MySQL/InnoDB baris akan terkunci.

**Dampak yang tersisa di SQLite:**

- Dua pengajuan cuti bersamaan dapat sama-sama lolos pengecekan bentrok karena tidak ada unique/exclusion constraint untuk rentang tanggal.
- Dua aksi `Tidak Hadir` paralel dapat bertabrakan pada unique index (`pengguna_id`, `tanggal`); request yang kalah dapat menerima error 500, bukan pesan validasi ramah.
- Presensi masuk ganda tertolong oleh unique index dan penanganan `Throwable`; presensi pulang aman lewat update bersyarat `whereNull('waktu_pulang')`.
- Aktivasi skors ganda dicegah dengan pengecekan ulang di dalam transaksi, tetapi jaminan kuat baru muncul di MySQL.

**Rekomendasi:** jadikan MySQL target produksi ([MIGRATION_PLAN.md](MIGRATION_PLAN.md)), dan/atau tambahkan constraint/penanganan error yang sesuai. Jangan menghapus unique index presensi.

### KI-04 — Duplikat prefix timestamp migration

Dua file memakai prefix `2026_12_20_000001`:

- `2026_12_20_000001_add_employment_status_to_pengguna_table.php`
- `2026_12_20_000001_add_jenis_cuti_to_cuti_table.php`

Laravel memakai nama file penuh sebagai identitas migration sehingga keduanya berjalan dan tercatat. Urutan di antara keduanya mengikuti nama file, dan keduanya tidak saling bergantung. Tidak fatal, tetapi menyulitkan pengurutan. **Jangan me-rename migration yang sudah dijalankan** tanpa prosedur khusus; untuk migration baru gunakan timestamp unik.

### KI-05 — Sisa scaffold yang tidak terpakai

- `resources/views/welcome.blade.php`, `resources/css/app.css`, `resources/js/app.js` tidak direferensikan view; Vite/Tailwind (`npm run build`) tidak memengaruhi UI. View memuat `public/css/*` dan `public/js/*` secara langsung.
- Tabel `users` dan `password_reset_tokens` ada, tetapi provider autentikasi memakai `pengguna`; tidak ada model `User` (perlu diverifikasi bila ada file tersembunyi; pencarian awal tidak menemukan penggunaan).
- `config/auth.php` mendefinisikan password broker tanpa route reset.
- `.gitignore` memiliki entri lokal `/simpeka_21`.

**Dampak:** kontributor dapat mengedit aset yang salah atau mengira fitur reset password sudah tersedia.

### KI-06 — Tidak ada pemulihan akun mandiri / manajemen admin

- Tidak ada lupa password, reset password, ganti password karyawan, atau undangan akun.
- Admin awal hanya dibuat lewat `php artisan simpeka:admin`; perintah gagal bila email sudah terdaftar dan tidak menyediakan mode reset.
- Tidak ada UI untuk menambah/menonaktifkan admin lain.
- Bila admin kehilangan password, pemulihan harus lewat operator CLI/database (di luar fitur aplikasi).

### KI-07 — Session tidak dicabut saat password diubah

Admin dapat mengganti password karyawan melalui form ubah. Session yang sudah ada tidak dihapus/diinvalidasi. Karyawan dengan session aktif tetap dapat memakai session tersebut sampai logout/kedaluwarsa selama akun masih `Aktif`. Menonaktifkan akun memang membuat request berikutnya di-logout paksa oleh `EnsureRole`.

### KI-08 — Geofencing dapat dimanipulasi

Koordinat GPS berasal dari browser dan dikirim ke server. Server memeriksa jarak Haversine terhadap lokasi kantor, tetapi tidak dapat memverifikasi bahwa koordinat berasal dari perangkat fisik di lokasi tersebut. Ini batasan inheren GPS berbasis browser; kontrol proses tambahan diperlukan bila diperlukan bukti kuat.

### KI-09 — CDN Chart.js dan header keamanan

- `resources/views/admin/dashboard.blade.php` memuat Chart.js dari `https://cdn.jsdelivr.net/npm/chart.js` (tanpa versi tetap, tanpa SRI) dan `public/js/admin-dashboard.js` memakai fallback `https://unpkg.com/chart.js@4.5.1/dist/chart.umd.js`.
- Jika kedua CDN gagal, grafik tidak tampil dan pesan fallback ditampilkan; ringkasan data tetap tersedia.
- Tidak ditemukan middleware/konfigurasi header keamanan khusus di aplikasi. Detail di [SECURITY.md](SECURITY.md).

### KI-10 — Filter UI tidak lengkap

`Admin\KaryawanController@index` menerima `status_kepegawaian`, tetapi form filter hanya menampilkan `search` dan `status_akun`. Filter dapat dipakai lewat query string manual, tetapi tidak melalui UI. Selain itu filter UI status kepegawaian membutuhkan verifikasi ulang bila ada perubahan status baru.

### KI-13 — Kondisi working tree

Sejak audit, dokumentasi `docs/` serta fitur shift/hari libur telah di-commit dan di-push ke remote `personal/main` (hingga `bf91101`). Perubahan jatah cuti tahunan 29 Desember 2026 disertai pembaruan dokumentasi pada commit yang sama. Saat verifikasi tidak ada file lama berstatus `D` di working tree.

## 3. Batasan Desain Lain

| ID | Batasan | Catatan |
|---|---|---|
| KI-11 | Nilai status tidak semua dibatasi DB | Hanya `role` dan `status_akun` yang berupa enum/CHECK (SQLite). `status_kepegawaian`, `status_kehadiran`, `cuti.status`, dan `jenis_cuti` divalidasi aplikasi; impor SQL langsung dapat memasukkan nilai tidak sah |
| KI-12 | Kebijakan cuti sederhana | Kuota cuti tahunan tersedia (default 12 hari kerja efektif per tahun kalender; hanya `Cuti tahunan` `Menunggu`/`Disetujui`). Tidak ada batas durasi per pengajuan, carry-over antar tahun, pembatalan oleh karyawan, lampiran bukti (mis. surat sakit), atau constraint eksklusif rentang tanggal; `Izin`/`Sakit`/`Keperluan mendesak` tetap tanpa kuota |
| — | Dua shift tetap dan satu lokasi global | `pengaturan_jam_kerja` hanya mengenal `pagi` dan `malam` untuk seluruh karyawan; tidak ada multi-cabang, shift lebih dari dua, atau rotasi shift per karyawan. `pengaturan_lokasi` tetap singleton `id=1` |
| — | Hari libur manual per tanggal | Admin menambah/menghapus satu tanggal libur; belum ada kalender libur nasional otomatis atau hari libur berulang tahunan |
| — | Tidak ada presensi di luar hari kerja | Karyawan tidak dapat presensi pada hari yang tidak dipilih di `hari_kerja`; tidak ada mekanisme lembur/akhir pekan |
| — | Presensi pulang wajib dalam jendela | Lewat batas → harus verifikasi admin `Lupa Presensi Pulang`; tidak ada koreksi presensi karyawan sendiri |
| — | Laporan hanya CSV | Tidak ada PDF/XLSX native; ekspor memakai delimiter `;` untuk kompatibilitas Excel lokal |
| — | Tidak ada API publik/PWA/notifikasi | Semua route web session; tidak ada mobile app, push, email, atau WhatsApp |
| — | Satu admin awal | Tidak ada pemisahan super-admin/admin biasa atau audit UI perubahan admin |
| — | Role tidak dapat diubah dari UI | Form karyawan tidak mengubah `role`; hanya `admin`/`karyawan` yang dikenali |
| KI-14 | Cakupan test terbatas pada PHP | Tidak ada test browser/E2E: perilaku modal, tombol setelah JS berjalan, chart, live clock, dan interaksi mobile belum diverifikasi otomatis |

## 4. Belum Diverifikasi

- Perilaku persisnya di MySQL/MariaDB (constraint, `lockForUpdate`, tipe ENUM/JSON, performa).
- Apakah semua pesan validasi default Laravel tampil dalam Bahasa Indonesia di browser; pesan kustom sudah Indonesia, tetapi tidak ditemukan folder `lang/`. Sebagian pesan validasi dapat mengikuti locale framework.
- Aksesibilitas menyeluruh (kontras, screen reader, urutan fokus) — lihat [DESIGN.md](DESIGN.md).
- Perilaku pada browser lama/mobile tertentu, khususnya Geolocation dan `Intl.DateTimeFormat` zona waktu.
- Celah keamanan dependensi (`composer audit`, `npm audit` belum dijalankan).
- Perilaku caching route (`route:cache`) dengan closure route `/`; uji sebelum mengandalkan.
- Migrasi data produksi dengan lebih dari dua record `pengaturan_jam_kerja`: migration hanya memetakan record pertama ke `pagi` dan kedua ke `malam`; record ketiga dan seterusnya tetap `jenis_shift = NULL` dan tidak dikenali aplikasi. Unique index tetap dapat dibuat karena beberapa NULL diizinkan. Periksa jumlah record sebelum migrasi produksi.
- Interaksi JS terbaru (tombol konfirmasi tutup/buka presensi, hapus hari libur, modal edit) belum diuji browser/E2E; test yang ada berfokus pada respons server dan HTML.

## 5. Rekomendasi Perbaikan Berurutan

1. Samakan sumber waktu (`zona_waktu` jadwal) dan hapus label `WIB` hardcoded; tambahkan test zona waktu.
2. Terapkan hardening deployment dan header keamanan; self-host Chart.js atau tambahkan versi pin + SRI.
3. Pindah ke MySQL untuk produksi, tambahkan test MySQL dan penanganan error paralel.
4. Tambahkan reset/ganti password aman dan invalidasi session saat password berubah.
5. Lengkapi filter UI dan pesan validasi; tambahkan test browser untuk alur kritis.
6. Rencanakan fitur lanjutan (multi-lokasi, API, lampiran/pembatalan cuti) melalui [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

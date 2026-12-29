# Decisions — SIMPEKA (ADR Retrospektif)

Tidak ditemukan dokumen ADR asli di repositori. Dokumen ini mencatat keputusan arsitektur yang **terlihat dari kode dan migration** per 25 Desember 2026, beserta konsekuensinya. Status bukan berarti keputusan tersebut optimal; beberapa ditandai perlu ditinjau.

## Ringkasan

| ID | Keputusan | Status |
|---|---|---|
| ADR-001 | Tabel/model `pengguna` kustom sebagai identitas autentikasi | Terpasang |
| ADR-002 | Dua role (`admin`, `karyawan`) via kolom `role` + middleware `role` | Terpasang |
| ADR-003 | SQLite sebagai database lokal/default saat ini | Perlu ditinjau untuk production |
| ADR-004 | Blade + aset statis `public/`, tanpa Vite/Tailwind di runtime | Terpasang |
| ADR-005 | Monolit web session; JSON internal hanya untuk presensi | Terpasang |
| ADR-006 | Validasi absensi berbasis GPS browser + Haversine di server | Terpasang, risiko diterima |
| ADR-007 | Satu presensi per hari + verifikasi admin untuk pengecualian | Terpasang |
| ADR-008 | Lifecycle karyawan tanpa hard delete + aktivasi skors otomatis | Terpasang |
| ADR-009 | Pengaturan lokasi dan jam kerja singleton global | Sebagian digantikan ADR-016 (lokasi tetap singleton) |
| ADR-010 | Alur cuti dua status keputusan tanpa kuota | Sebagian digantikan ADR-018 (kuota tahunan) |
| ADR-011 | Ekspor CSV streaming format lokal (`;`, BOM, formula-safe) | Terpasang |
| ADR-012 | PHPUnit + SQLite in-memory; CI test saja | Terpasang |
| ADR-013 | Admin awal lewat Artisan command + env; seeder kosong | Terpasang |
| ADR-014 | Penamaan domain Bahasa Indonesia, istilah framework Inggris | Terpasang |
| ADR-015 | Waktu presensi mengikuti zona jadwal, waktu aplikasi untuk modul lain | Sebagian diterapkan, perlu ditinjau |
| ADR-016 | Dua shift global (`pagi`, `malam`) otomatis berulang; edit jadwal berlaku langsung | Terpasang (28 Des 2026) |
| ADR-017 | Hari libur manual per tanggal dan tutup/buka presensi hari ini | Terpasang (28 Des 2026) |
| ADR-018 | Jatah cuti tahunan per karyawan dengan hari kerja efektif | Terpasang (29 Des 2026) |

---

## ADR-001 — Tabel `pengguna` Kustom untuk Autentikasi

**Konteks:** Aplikasi memiliki data kepegawaian (jabatan, telepon, status) yang melekat pada akun.

**Keputusan:** Memakai model `App\Models\Pengguna` dan tabel `pengguna`; provider `pengguna` di `config/auth.php`; tabel `users` bawaan tetap ada tetapi tidak dipakai.

**Konsekuensi:** Satu tabel untuk login dan data karyawan; password broker/reset default tidak berfungsi tanpa penyesuaian; kontributor harus ingat bukan model `User`. Kolom `password`, timestamps, dan `email` unique tetap kompatibel dengan guard Laravel.

## ADR-002 — Dua Role dengan Middleware `role`

**Konteks:** Hanya ada dua aktor bisnis: admin dan karyawan.

**Keputusan:** Kolom `role` enum `admin`/`karyawan`; alias middleware `role` → `EnsureRole`; route admin dan karyawan dipisah prefix dan middleware. `EnsureRole` juga menolak akun nonaktif dan me-logout sesi.

**Konsekuensi:** Sederhana dan mudah diuji. Tidak ada permission granular/policy; penambahan role baru memerlukan perubahan middleware, UI, dan test.

## ADR-003 — SQLite sebagai Database Lokal

**Konteks:** Pengembangan lokal dan audit membutuhkan database tanpa server terpisah; konfigurasi MySQL tersedia tetapi tidak dikonfigurasi.

**Keputusan:** `DB_CONNECTION=sqlite`, file `database/database.sqlite`; migration ditulis kompatibel SQLite dan MySQL.

**Konsekuensi:** Mudah dijalankan dan di-backup, tetapi `lockForUpdate()` tidak efektif, penulisan bersamaan dapat terkunci, dan tidak cocok untuk produksi multi-pengguna. Perlu [MIGRATION_PLAN.md](MIGRATION_PLAN.md). Test juga memakai SQLite `:memory:` sehingga perbedaan MySQL tidak tertangkap otomatis.

## ADR-004 — Blade dan Aset Statis Publik

**Konteks:** Lingkungan lokal tidak membutuhkan pipeline build frontend; tampilan per area dibuat dengan CSS/JS vanilla.

**Keputusan:** View Blade memuat `asset('css/...')` dan `asset('js/...')` dari `public/`; layout `layouts/dashboard.blade.php`; partial admin. Scaffold Vite/Tailwind dan `resources/css|js` tetap ada tetapi tidak dipakai.

**Konsekuensi:** Tidak perlu Node saat deploy; aset mudah diubah. Tidak ada cache-busting/minifikasi otomatis; sisa scaffold membingungkan; Chart.js bergantung CDN. Jika pindah ke Vite, seluruh view dan proses deploy harus dimigrasikan bersama.

## ADR-005 — Monolit Web Session dengan JSON Internal untuk Presensi

**Konteks:** Presensi membutuhkan interaksi tanpa reload (ambil GPS, kirim koordinat, tampilkan modal).

**Keputusan:** Semua route di `web` dengan session + CSRF; dua endpoint presensi mengembalikan JSON internal, bukan API publik. `bootstrap/app.php` merender exception sebagai JSON hanya untuk `api/*` atau request yang mengharapkan JSON.

**Konsekuensi:** Tidak ada manajemen token/CORS/versioning. Frontend harus mengirim `Accept: application/json` dan `X-CSRF-TOKEN`. API publik untuk mobile memerlukan desain autentikasi baru (mis. Sanctum) dan rate limit tersendiri.

## ADR-006 — Validasi Absensi: GPS Browser + Haversine Server

**Konteks:** Perusahaan ingin membatasi presensi pada radius kantor tanpa perangkat khusus.

**Keputusan:** Browser mengambil koordinat dengan Geolocation API; server memvalidasi rentang koordinat, menyimpan titik, dan menghitung jarak Haversine (radius bumi 6.371.000 m) terhadap `pengaturan_lokasi`. Radius dan koordinat wajib diatur admin.

**Konsekuensi:** Tidak memerlukan hardware tambahan; hanya berfungsi di HTTPS/localhost. Koordinat dapat dipalsukan sehingga tidak membuktikan keberadaan fisik. Validasi hanya bersifat deterrent; kontrol proses tambahan diperlukan bila integritas harus kuat. UI menampilkan pratinjau jarak di browser, tetapi keputusan akhir tetap di server.

## ADR-007 — Satu Presensi per Hari dan Verifikasi Admin untuk Pengecualian

**Konteks:** Perlu mencegah presensi ganda dan menangani karyawan yang lupa pulang atau tidak hadir.

**Keputusan:**

- Unique (`pengguna_id`, `tanggal`).
- Keterlambatan dihitung terhadap `jam_masuk + toleransi_menit`; status `Hadir`/`Terlambat`.
- Pulang hanya dalam jendela `[jam_pulang, jam_pulang + batas_presensi_pulang_menit)` dengan update atomik `whereNull('waktu_pulang')`.
- Admin dapat menetapkan `Tidak Hadir` (setelah batas shift terakhir selesai, default `22:30`) dan `Lupa Presensi Pulang` (record masuk tanpa pulang, setelah batas shift record) dengan verifikator, waktu, catatan. Sejak 28 Desember 2026 jendela mengikuti shift pada record; lihat ADR-016.

**Konsekuensi:** Aturan konsisten dan dapat diuji. Karyawan tidak dapat mengoreksi presensi sendiri; kasus di luar jadwal memerlukan prosedur manual. `Tidak Hadir` disimpan sebagai baris `presensi` dengan `waktu_masuk` NULL dan `jenis_shift` NULL.

## ADR-008 — Lifecycle Karyawan Tanpa Hard Delete

**Konteks:** Data presensi/cuti historis harus tetap terkait dengan karyawan yang keluar.

**Keputusan:** Tidak ada hapus pengguna. Admin mengubah `status_kepegawaian`; `status_akun` diturunkan otomatis. Setiap perubahan dicatat di `riwayat_status_kepegawaian`; skors memiliki `riwayat_skors` dan diaktifkan kembali otomatis H+1 melalui scheduler + fallback login/daftar karyawan.

**Konsekuensi:** Riwayat dan integritas laporan terjaga. Tidak ada reaktivasi manual untuk `Resign`/`Diberhentikan`/`Kontrak Berakhir` dari UI. Aktivasi otomatis memakai `now()` zona aplikasi sehingga dapat bergeser bila zona jadwal berbeda (ADR-015). Hapus data secara SQL akan cascade ke presensi/cuti/riwayat.

## ADR-009 — Pengaturan Lokasi dan Jam Kerja Singleton

**Konteks:** Satu kantor dengan satu jadwal kerja reguler.

**Keputusan awal:** `pengaturan_lokasi` (`id=1`) dan `pengaturan_jam_kerja` (`id=1`) di-update via `updateOrCreate`; `hari_kerja` disimpan sebagai array hari ISO; `presensi` merujuk `pengaturan_jam_kerja_id`.

**Konsekuensi:** Sederhana untuk satu lokasi. Tidak mendukung multi-cabang atau jadwal per karyawan. Awalnya juga tidak mendukung shift bergilir dan detail jam historis tidak di-snapshot.

**Status 28 Desember 2026:** Bagian jam kerja telah digantikan [ADR-016](#adr-016--dua-shift-global-otomatis-berulang): `pengaturan_jam_kerja` kini berisi dua baris unik `jenis_shift` (`pagi`, `malam`), bukan singleton `id=1`. `pengaturan_lokasi` tetap singleton `id=1`.

## ADR-010 — Alur Cuti Sederhana

**Keputusan:** Karyawan mengajukan cuti/izin dengan tanggal dan alasan; status `Menunggu`, lalu admin memutuskan `Disetujui`/`Ditolak` dengan catatan. Bentrok dicek terhadap pengajuan `Menunggu`/`Disetujui` milik karyawan yang sama; cuti disetujui mengecualikan karyawan dari antrean `Tidak Hadir`.

**Konsekuensi:** Saldo/kuota cuti tahunan kemudian ditambahkan melalui [ADR-018](#adr-018--jatah-cuti-tahunan-per-karyawan-dengan-hari-kerja-efektif); lampiran, pembatalan, dan persetujuan berjenjang tetap tidak ada. Perlindungan bentrok bergantung pada transaksi dan `lockForUpdate()` yang tidak efektif di SQLite; tidak ada constraint eksklusif rentang tanggal.

## ADR-011 — Ekspor CSV Format Lokal dan Aman

**Keputusan:** Ekspor laporan memakai `StreamedResponse`, `chunk(500)`, BOM UTF-8, delimiter `;`, tanggal `d-m-Y`, dan prefix `'` untuk nilai teks yang dapat ditafsirkan sebagai formula spreadsheet.

**Konsekuensi:** Ramah Excel berlocale Indonesia dan hemat memori. Bukan format standar RFC 4180 murni (delimiter koma); tidak ada PDF/XLSX. Setiap kolom teks baru wajib melewati `safeSpreadsheetValue()`.

## ADR-012 — PHPUnit + SQLite In-Memory dan CI Test Saja

**Keputusan:** Suite PHPUnit dijalankan pada SQLite `:memory:` dengan `RefreshDatabase`; GitHub Actions hanya menjalankan `php artisan test` pada PHP 8.3.

**Konsekuensi:** Cepat, tidak menyentuh database lokal, dan domain PHP cukup terlindungi. Tidak ada browser test, MySQL test, coverage gate, atau lint gate; regresi UI dan perbedaan driver database tidak tertangkap.

## ADR-013 — Admin Awal via Artisan Command dan Environment

**Keputusan:** Seeder sengaja kosong; admin awal dibuat dengan `php artisan simpeka:admin` menggunakan `SIMPEKA_ADMIN_*` dari `config/simpeka.php`. Password admin minimal 12 karakter; command gagal bila email sudah ada.

**Konsekuensi:** Tidak ada kredensial default yang di-commit dan tidak ada akun otomatis saat seeding. Tidak ada reset password admin atau UI manajemen admin; variabel env harus ditangani hati-hati dan dihapus setelah bootstrap.

## ADR-014 — Penamaan Domain Bahasa Indonesia

**Keputusan:** Tabel, model, kolom, status, route, dan teks UI memakai Bahasa Indonesia (`pengguna`, `presensi`, `cuti`, `skors`, `hari_kerja`); istilah teknis framework tetap Bahasa Inggris.

**Konsekuensi:** Kode dekat dengan bahasa bisnis dan pengguna. Kontributor baru perlu konsisten; jangan mencampur `employee`/`attendance` untuk entitas domain yang sama tanpa alasan. Beberapa pesan default framework mungkin belum diterjemahkan karena tidak ada folder `lang/`.

## ADR-015 — Zona Waktu Presensi Mengikuti Jadwal

**Keputusan:** `PresensiController`, dashboard, monitoring, pengaturan/hari libur, dan `JadwalShiftService` menghitung tanggal/jam memakai `pengaturan_jam_kerja.zona_waktu` (shift `pagi`, fallback jadwal apa pun, lalu `config('app.timezone')`, default `Asia/Jakarta`). Semua shift berbagi satu zona.

**Konsekuensi:** Jadwal dapat memakai WITA/WIT untuk presensi dan hari libur. Namun `SkorsService`, timestamp/validasi cuti, dan default rekam presensi masih memakai zona aplikasi, dan label `WIB` di modal presensi di-hardcode. Perlu konsistensi lebih lanjut (F1-01/F1-02 di [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md)); sampai diperbaiki, gunakan `Asia/Jakarta` untuk `APP_TIMEZONE` dan zona jadwal agar tidak terjadi pergeseran hari.

## ADR-016 — Dua Shift Global Otomatis Berulang

**Konteks:** Karyawan bekerja dalam dua shift tetap harian (Pagi dan Malam) yang berulang pada hari kerja; tidak diperlukan penugasan shift per karyawan atau tombol buka-tutup presensi harian.

**Keputusan (28 Desember 2026):**

- `pengaturan_jam_kerja` memiliki maksimal dua baris unik `jenis_shift`: `pagi` (default `08:00–15:00`) dan `malam` (default `16:00–22:00`); toleransi default 15 menit dan batas pulang 30 menit; hari kerja default Senin–Jumat; zona waktu dipakai bersama.
- Kartu shift di Pengaturan Kantor (`?shift=pagi|malam`) hanya memilih jadwal yang diedit, bukan mengaktifkan shift. Menyimpan satu shift membuat shift lain dengan default bila belum ada.
- `JadwalShiftService` memilih shift otomatis dari hari kerja dan waktu request. Masuk menerima `[jam_masuk, jam_pulang)`; pulang menerima `[jam_pulang, jam_pulang + batas)`; jendela operasional kedua shift tidak boleh tumpang tindih dan tidak boleh melewati tengah malam. Tidak ada cron atau flag aktif.
- `presensi` menyimpan `jenis_shift`; satu record per (`pengguna_id`, `tanggal`), sehingga tidak bisa dua shift sehari. `Tidak Hadir` tanpa shift memakai `jenis_shift = NULL`. Data lama non-`Tidak Hadir` di-backfill `pagi`.
- Admin dapat mengubah jadwal kapan saja; perubahan berlaku pada request berikutnya. `waktu_masuk`, `waktu_pulang`, dan `menit_terlambat` tidak dihitung ulang; batas pulang/verifikasi mengikuti jadwal terbaru shift record. UI memberi peringatan bila shift yang diedit sedang beroperasi.
- Penetapan `Tidak Hadir` menunggu batas shift terakhir selesai (default `22:30`); verifikasi lupa pulang mengikuti batas shift record masing-masing.

**Konsekuensi:** Aturan shift terpusat di satu service dan berjalan tanpa scheduler. Hanya dua shift global yang didukung; tidak ada rotasi per karyawan, lebih dari dua shift, atau shift yang melewati tengah malam. Mengubah jadwal saat shift berjalan mengubah perilaku clock-out dan verifikasi record yang sedang terbuka secara sengaja; jadwal bukan snapshot historis penuh. Database lama dengan satu jadwal tidak otomatis mendapat `malam` sampai admin menyimpan Pengaturan Kantor.

## ADR-017 — Hari Libur Manual dan Tutup/Buka Presensi Hari Ini

**Konteks:** Admin perlu menutup presensi pada hari libur atau keadaan darurat tanpa menghapus data presensi yang sudah tercatat.

**Keputusan (28 Desember 2026):**

- Tabel `hari_libur` dengan `tanggal` unik, `nama`, `dibuat_oleh`; hari libur terjadwal ditambah/dihapus manual.
- Tombol **Tutup Presensi Hari Ini** membuat record tanggal hari ini (`Presensi ditutup hari ini`) dan **Buka Kembali Presensi Hari Ini** menghapusnya; bila sudah ada presensi, respons menyertakan peringatan dan record lama dipertahankan.
- Pada tanggal libur, tidak ada shift aktif; presensi masuk/pulang ditolak; monitoring menyembunyikan antrean Tidak Hadir/verifikasi lupa pulang; dashboard menampilkan banner. Hari kerja berikutnya berjalan normal.

**Konsekuensi:** Operasi sederhana dan aman terhadap data lama. Libur hanya satu hari per record; tidak ada kalender libur nasional otomatis, rentang libur sekaligus, atau hari libur berulang tahunan. Presensi yang sudah masuk sebelum penutupan tidak dapat pulang selama hari itu ditutup; admin harus membuka kembali bila perlu.

## ADR-018 — Jatah Cuti Tahunan per Karyawan dengan Hari Kerja Efektif

**Konteks:** Karyawan membutuhkan batas cuti tahunan yang adil tanpa mengubah alur pengajuan/persetujuan yang sudah ada dan tanpa membebani jenis izin lain.

**Keputusan (29 Desember 2026):**

- `pengaturan_lokasi` (singleton `id=1`) menyimpan `jatah_cuti_tahunan` default 12, dapat diubah admin pada rentang 0–365.
- Kuota berlaku per karyawan per tahun kalender. Hanya `Cuti tahunan` berstatus `Menunggu`/`Disetujui` yang mengurangi kuota; `Ditolak` tidak. `Izin`, `Sakit`, dan `Keperluan mendesak` tidak dibatasi kuota.
- Jumlah hari dihitung sebagai **hari kerja efektif**: tanggal dihitung bila minimal satu shift bekerja pada hari ISO tersebut dan tanggal bukan `hari_libur`; bila belum ada `pengaturan_jam_kerja`, fallback Senin–Jumat. Cuti lintas tahun dipecah dan dicek per tahun kalender.
- Pengajuan `Cuti tahunan` ditolak bila tidak memiliki hari kerja efektif atau melebihi sisa kuota tahun terkait. Pengajuan berstatus `Menunggu` langsung memakai kuota; perhitungan berjalan dalam transaksi yang sama dengan kunci baris karyawan.
- Tampilan karyawan memakai kartu **Sisa jatah cuti** di beranda dan halaman cuti; hitung mundur sisa hari cuti berlangsung dihapus. Admin melihat sisa jatah di detail karyawan dan daftar cuti.

**Konsekuensi:** Kuota terpusat di `JatahCutiService` dan mengikuti hari kerja shift serta hari libur. Tidak ada carry-over antar tahun, saldo per jenis cuti lain, pembatalan pengajuan, atau batas durasi khusus. `lockForUpdate()` tetap tidak efektif di SQLite sehingga dua pengajuan paralel masih memerlukan MySQL/constraint untuk jaminan penuh. Mengubah jadwal shift atau jatah tahunan langsung memengaruhi sisa kuota tahun berjalan karena kuota dihitung ulang dari data yang ada.

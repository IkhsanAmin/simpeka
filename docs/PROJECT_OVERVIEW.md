# Project Overview — SIMPEKA

## 1. Identitas Project

| Item | Nilai |
|---|---|
| Nama | SIMPEKA |
| Kepanjangan | Sistem Informasi Manajemen Presensi Karyawan |
| Jenis | Aplikasi web internal (monolit Laravel) |
| Repository | Git lokal `D:\MyProject\simpeka`; remote `personal` (`https://github.com/IkhsanAmin/simpeka.git`) |
| Branch aktif saat verifikasi | `main` |
| Bahasa antarmuka | Indonesia |
| Zona waktu aplikasi | `Asia/Jakarta` (default `config/app.php`; dapat diatur per pengaturan jam kerja) |

## 2. Latar Belakang dan Tujuan

SIMPEKA dibuat untuk mendigitalkan pencatatan kehadiran karyawan di kantor. Sistem mencatat presensi masuk dan pulang berdasarkan waktu server dan koordinat GPS perangkat, memvalidasi apakah karyawan berada dalam radius kantor, mencatat keterlambatan, serta menyediakan alur cuti/izin dan pelaporan bagi administrator.

Tujuan yang tercermin dari implementasi:

1. Menyediakan presensi karyawan yang terikat pada lokasi dan jadwal kantor.
2. Menyediakan kontrol administratif atas data karyawan, status kepegawaian, dan pengaturan kerja.
3. Menyediakan monitoring harian untuk menangani ketidakhadiran dan lupa presensi pulang.
4. Menyediakan alur pengajuan dan persetujuan cuti/izin.
5. Menyediakan laporan presensi dan cuti yang dapat diekspor ke spreadsheet.
6. Menjaga jejak historis presensi, cuti, skors, dan perubahan status kepegawaian.

Dokumen kebutuhan formal/asli (PRD) tidak ditemukan di repository saat audit; uraian di atas disimpulkan dari kode, view, dan riwayat Git.

## 3. Ruang Lingkup

### Termasuk dalam ruang lingkup (terimplementasi)

- Autentikasi session untuk dua peran: **admin** dan **karyawan**.
- **Captcha gambar internal** pada login (PHP GD, 6 karakter, single-use, TTL 600 detik).
- Pengelolaan akun karyawan (buat, baca detail, ubah, nonaktifkan; tanpa hard delete).
- **Biodata karyawan wajib**: NIK 16 digit (unique), jenis kelamin (Laki-laki/Perempuan), alamat tempat tinggal (maks 500 karakter).
- Status kepegawaian dan riwayatnya, termasuk skors dan aktivasi otomatis.
- Pengaturan lokasi kantor, dua shift kerja global (`pagi`, `malam`) yang berulang otomatis pada hari kerja, dan **jatah cuti tahunan** (default 12 hari kerja efektif per tahun kalender).
- **Placeholder radius presensi**: "Masukkan batas radius presensi (maksimal 1000 Meter)".
- Pengelolaan hari libur manual per tanggal serta tutup/buka kembali presensi hari ini.
- Presensi masuk/pulang berbasis GPS dan shift otomatis.
- Monitoring presensi harian admin dan verifikasi kasus khusus per shift.
- Pengajuan cuti karyawan, kuota cuti tahunan, dan keputusan admin.
- Laporan presensi/cuti dengan filter dan ekspor **CSV atau Excel (.xlsx)**.
- Dashboard admin dan karyawan.

### Tidak ditemukan dalam kode saat ini

- Registrasi mandiri, lupa/reset password, verifikasi email, 2FA (captcha internal sudah ada pada login).
- Manajemen akun admin tambahan melalui UI.
- REST API publik (`routes/api.php` tidak ada) maupun token API.
- Notifikasi email (mailer lokal `log`), WhatsApp, atau push notification.
- PWA (manifest/service worker), dark mode, lebih dari satu bahasa.
- Lembur, koreksi presensi oleh karyawan, QR code, carry-over cuti, atau lampiran bukti cuti.
- Kalender hari libur nasional otomatis, lebih dari dua shift, atau rotasi shift per karyawan (hari libur manual dan dua shift global sudah tersedia).
- Ekspor PDF (CSV dan XLSX native sudah ada).
- Docker/container, infrastruktur as code, atau pipeline deployment.

## 4. Aktor dan Hak Akses

| Aktor | Gambaran |
|---|---|
| Guest | Hanya dapat membuka halaman login; root `/` redirect ke login. |
| Admin | Mengelola karyawan, cuti, pengaturan, monitoring presensi, laporan, dan verifikasi. |
| Karyawan | Melihat beranda/riwayat/cuti sendiri, mengajukan cuti, melakukan presensi masuk/pulang. |

Admin dan karyawan dipisahkan oleh middleware `role:admin` dan `role:karyawan`. Akun dengan `status_akun != Aktif` ditolak saat login dan sesi yang sedang berjalan diakhiri oleh middleware.

## 5. Gambaran Umum Sistem

```mermaid
flowchart LR
    subgraph Klien
        B[Browser Admin]
        K[Browser Karyawan]
    end

    subgraph Laravel
        R[Router web.php]
        MW[Middleware auth + role]
        C[Controller Admin / Karyawan]
        V[Blade Views]
        S[SkorsService / JadwalShiftService]
        DB[(SQLite)]
    end

    subgraph Eksternal
        GPS[Browser Geolocation API]
        CDN[Chart.js CDN]
    end

    B --> R
    K --> R
    R --> MW
    MW --> C
    C --> DB
    C --> V
    V --> B
    K --> GPS
    K -->|JSON presensi| C
    C --> S --> DB
    V --> CDN
```

### Alur ringkas

1. Pengguna membuka `/` → diarahkan ke `/login`.
2. Halaman login menampilkan **gambar captcha** (route GET `/captcha`); user mengisi email, password, dan kode captcha.
3. Login diproses `AuthController@login`: validasi captcha (case-insensitive, single-use, cek ekspirasi), rate limit, verifikasi password, status akun, role valid, regenerasi session.
4. Admin diarahkan ke `/admin/dashboard`; karyawan ke `/karyawan/dashboard`.
5. Setiap request berikutnya melewati middleware `auth` dan `role:{peran}`.
6. Admin mengelola karyawan (tambah wajib **NIK 16 digit unique, jenis kelamin, alamat**) dan pengaturan (termasuk **placeholder radius presensi**, kartu shift, dan jatah cuti tahunan).
7. Karyawan mengambil lokasi via browser, mengirim koordinat ke endpoint JSON presensi; server memvalidasi radius (Haversine), hari libur, shift otomatis, duplikasi, dan menyimpan.
8. Admin meninjau monitoring, cuti, laporan, dan **mengekspor ke CSV atau XLSX** melalui dropdown "Unduh Laporan".

## 6. Aturan Bisnis Utama yang Terlihat di Kode

| Aturan | Lokasi implementasi |
|---|---|
| Captcha login wajib, case-insensitive, single-use, TTL 600 detik | `AuthController@showCaptcha`, `@login` |
| Biodata karyawan (NIK 16 digit unique, jenis kelamin, alamat) wajib saat tambah/edit | `KaryawanController@store`, `@update`, validasi |
| NIK, jenis kelamin, alamat, nomor telepon hanya tampil di halaman detail karyawan (tidak di tabel daftar) | `karyawan/show.blade.php`, biodata panel |
| Satu karyawan hanya satu record presensi per tanggal, termasuk lintas shift | Unique index `presensi(pengguna_id, tanggal)` + pengecekan controller |
| Shift Pagi/Malam dipilih otomatis dari hari kerja dan jam; masuk hanya pada `[jam_masuk, jam_pulang)` | `JadwalShiftService`, `PresensiController` |
| Hari libur memblokir presensi masuk/pulang tanpa menghapus record lama | `JadwalShiftService`, `PresensiController`, `Admin\HariLiburController` |
| Terlambat dihitung setelah `jam_masuk + toleransi_menit` shift yang dipilih | `PresensiController` |
| Presensi pulang hanya antara `jam_pulang` dan `jam_pulang + batas_presensi_pulang_menit` shift record | `PresensiController`, `JadwalShiftService`, view karyawan |
| Koordinat harus berada dalam `radius_meter` dari lokasi kantor | `PresensiController` (Haversine); placeholder radius di pengaturan |
| Presensi pulang tidak dapat ditimpa; update atomik `whereNull('waktu_pulang')` | `PresensiController` |
| Edit jadwal oleh admin berlaku pada request berikutnya tanpa menghitung ulang `waktu_masuk`/`waktu_pulang`/`menit_terlambat` lama | `Admin\PengaturanController`, `JadwalShiftService` |
| Pengajuan cuti tidak boleh bentrok dengan cuti `Menunggu`/`Disetujui` milik sendiri | `Karyawan\CutiController` |
| Hanya `Cuti tahunan` `Menunggu`/`Disetujui` yang mengurangi jatah tahunan; hari dihitung sebagai hari kerja efektif (shift + hari libur), dicek per tahun kalender | `JatahCutiService`, `Karyawan\CutiController` |
| Cuti hanya dapat ditinjau sekali (dari `Menunggu` ke `Disetujui`/`Ditolak`) | `Admin\CutiController` |
| Status kepegawaian selain `Aktif` membuat `status_akun = Nonaktif` | `Admin\KaryawanController@update` |
| Karyawan `Skors` diaktifkan kembali otomatis setelah `tanggal_akhir_skors` terlewati | `SkorsService` via scheduler dan fallback login/daftar karyawan |
| `Tidak Hadir` hanya setelah batas shift terakhir selesai; `Lupa Presensi Pulang` setelah batas shift record | `Admin\MonitoringPresensiController`, `JadwalShiftService` |
| Karyawan dengan cuti disetujui pada hari itu dikecualikan dari daftar perlu verifikasi | `Admin\MonitoringPresensiController` |
| Pencatatan admin bawaan tidak ada; admin awal dibuat lewat `php artisan simpeka:admin` | `CreateInitialAdmin`, seeder kosong |
| Laporan presensi/cuti dapat diekspor ke CSV atau XLSX via dropdown "Unduh Laporan" | `LaporanController@export`, `@exportXlsx`, `@exportCuti`, `@exportCutiXlsx` |

## 7. Kondisi Data Lokal Saat Verifikasi (29 Desember 2026)

Database `database/database.sqlite` setelah migration shift/hari libur dan jatah cuti tahunan berisi:

| Tabel | Jumlah baris | Catatan |
|---|---:|---|
| `pengguna` | 4 | Data lokal; jumlah dapat berubah |
| `pengaturan_lokasi` | 1 | Record default `id = 1`, `Kantor Utama`, koordinat masih `NULL`, radius 100, `jatah_cuti_tahunan = 12` |
| `pengaturan_jam_kerja` | 1 | Record lama menjadi `pagi` (`08:00–22:00`, toleransi 10, batas 60); `malam` belum ada |
| `presensi` | 0 | — |
| `cuti` | 0 | — |
| `hari_libur` | 0 | — |
| `riwayat_skors` | 0 | — |
| `riwayat_status_kepegawaian` | 0 | — |

Konsekuensi: admin dapat login, tetapi presensi karyawan memerlukan koordinat kantor dan jadwal yang sesuai. Menyimpan **Pengaturan Kantor** membuat shift `malam` default (`16:00–22:00`); jadwal `pagi` lama perlu disesuaikan agar jendela operasional tidak tumpang tindih dengan `malam`. Lihat [DATABASE.md](DATABASE.md).

## 8. Tingkat Kesiapan

| Area | Status |
|---|---|
| Fitur inti (auth + captcha, biodata, presensi, cuti, monitoring, laporan) | Tersedia dan tercakup test otomatis |
| Kualitas otomatis | 186 test lulus, 1074 assertion (29 Desember 2026) |
| Ekspor laporan | CSV dan XLSX (native ZipArchive + OpenXML) tersedia |
| Operasional production | Belum siap tanpa konfigurasi HTTPS, scheduler, backup, dan environment production |
| Migrasi database | Masih SQLite; rencana MySQL ada di [MIGRATION_PLAN.md](MIGRATION_PLAN.md) |
| UI/UX | Fungsional; ada technical debt CSS dan aset scaffold yang tidak terpakai |

Lihat [PROJECT_STATUS.md](PROJECT_STATUS.md) dan [KNOWN_ISSUES.md](KNOWN_ISSUES.md) untuk detail.

# Project Overview — SIMPEKA

## 1. Identitas Project

| Item | Nilai |
|---|---|
| Nama | SIMPEKA |
| Kepanjangan | Sistem Informasi Manajemen Presensi Karyawan |
| Jenis | Aplikasi web internal (monolit Laravel) |
| Repository | Repository Git lokal `D:\MyProject\simpeka`; remote tidak diverifikasi pada audit ini |
| Branch aktif | `audit/tahap-1-auth` |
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
- Pengelolaan akun karyawan (buat, baca detail, ubah, nonaktifkan; tanpa hard delete).
- Status kepegawaian dan riwayatnya, termasuk skors dan aktivasi otomatis.
- Pengaturan lokasi kantor dan jadwal kerja (tunggal, id = 1).
- Presensi masuk/pulang berbasis GPS dan jadwal.
- Monitoring presensi harian admin dan verifikasi kasus khusus.
- Pengajuan cuti karyawan dan keputusan admin.
- Laporan presensi/cuti dengan filter dan ekspor CSV.
- Dashboard admin dan karyawan.

### Tidak ditemukan dalam kode saat ini

- Registrasi mandiri, lupa/reset password, verifikasi email, 2FA.
- Manajemen akun admin tambahan melalui UI.
- REST API publik (`routes/api.php` tidak ada) maupun token API.
- Notifikasi email (mailer lokal `log`), WhatsApp, atau push notification.
- PWA (manifest/service worker), dark mode, lebih dari satu bahasa.
- Saldo/jatah cuti tahunan, lembur, koreksi presensi oleh karyawan, QR code.
- Ekspor PDF atau `.xlsx` native (hanya CSV).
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
        S[SkorsService]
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
2. Login diproses `AuthController@login`: rate limit, verifikasi password, status akun, role valid, regenerasi session.
3. Admin diarahkan ke `/admin/dashboard`; karyawan ke `/karyawan/dashboard`.
4. Setiap request berikutnya melewati middleware `auth` dan `role:{peran}`.
5. Karyawan mengambil lokasi via browser, mengirim koordinat ke endpoint JSON presensi; server memvalidasi jadwal, radius (Haversine), duplikasi, dan menyimpan.
6. Admin meninjau monitoring, cuti, laporan, dan mengelola data melalui halaman web.

## 6. Aturan Bisnis Utama yang Terlihat di Kode

| Aturan | Lokasi implementasi |
|---|---|
| Satu karyawan hanya satu record presensi per tanggal | Unique index `presensi(pengguna_id, tanggal)` + pengecekan controller |
| Presensi masuk hanya pada hari kerja dan mulai `jam_masuk` | `PresensiController`, `PengaturanJamKerja::bekerjaPada` |
| Terlambat dihitung setelah `jam_masuk + toleransi_menit` | `PresensiController` |
| Presensi pulang hanya antara `jam_pulang` dan `jam_pulang + batas_presensi_pulang_menit` | `PresensiController`, view karyawan |
| Koordinat harus berada dalam `radius_meter` dari lokasi kantor | `PresensiController` (Haversine) |
| Presensi pulang tidak dapat ditimpa; update atomik `whereNull('waktu_pulang')` | `PresensiController` |
| Pengajuan cuti tidak boleh bentrok dengan cuti `Menunggu`/`Disetujui` milik sendiri | `Karyawan\CutiController` |
| Cuti hanya dapat ditinjau sekali (dari `Menunggu` ke `Disetujui`/`Ditolak`) | `Admin\CutiController` |
| Status kepegawaian selain `Aktif` membuat `status_akun = Nonaktif` | `Admin\KaryawanController@update` |
| Karyawan `Skors` diaktifkan kembali otomatis setelah `tanggal_akhir_skors` terlewati | `SkorsService` via scheduler dan fallback login/daftar karyawan |
| `Tidak Hadir` dan `Lupa Presensi Pulang` hanya dapat ditetapkan admin setelah batas presensi pulang | `Admin\MonitoringPresensiController` |
| Karyawan dengan cuti disetujui pada hari itu dikecualikan dari daftar perlu verifikasi | `Admin\MonitoringPresensiController` |
| Pencatatan admin bawaan tidak ada; admin awal dibuat lewat `php artisan simpeka:admin` | `CreateInitialAdmin`, seeder kosong |

## 7. Kondisi Data Lokal Saat Audit

Database `database/database.sqlite` pada lingkungan audit berisi:

| Tabel | Jumlah baris | Catatan |
|---|---|---|
| `pengguna` | 1 | Satu akun `admin`, `status_akun = Aktif` |
| `pengaturan_lokasi` | 1 | Record default `id = 1`, `Kantor Utama`, koordinat masih `NULL`, radius 100 |
| `pengaturan_jam_kerja` | 0 | **Belum ada jadwal kerja** |
| `presensi` | 0 | — |
| `cuti` | 0 | — |
| `riwayat_skors` | 0 | — |
| `riwayat_status_kepegawaian` | 0 | — |
| `users` | 0 | Tabel bawaan Laravel, tidak digunakan aplikasi |
| `sessions` | 2 | Sesi aktif lingkungan lokal |

Konsekuensi: pada kondisi ini admin dapat login, tetapi presensi karyawan belum dapat dilakukan dan halaman presensi menampilkan pesan pengaturan belum tersedia sampai admin mengisi **Pengaturan Kantor**.

## 8. Tingkat Kesiapan

| Area | Status |
|---|---|
| Fitur inti (auth, presensi, cuti, monitoring, laporan) | Tersedia dan tercakup test otomatis |
| Kualitas otomatis | 146 test lulus, 684 assertion |
| Operasional production | Belum siap tanpa konfigurasi HTTPS, scheduler, backup, dan environment production |
| Migrasi database | Masih SQLite; rencana MySQL ada di [MIGRATION_PLAN.md](MIGRATION_PLAN.md) |
| UI/UX | Fungsional; ada technical debt CSS dan aset scaffold yang tidak terpakai |

Lihat [PROJECT_STATUS.md](PROJECT_STATUS.md) dan [KNOWN_ISSUES.md](KNOWN_ISSUES.md) untuk detail.

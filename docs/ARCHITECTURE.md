# Architecture — SIMPEKA

## 1. Gaya Arsitektur

SIMPEKA adalah **monolit Laravel berbasis MVC** dengan **server-rendered Blade** dan **session authentication**. Tidak ada pemisahan frontend/backend, tidak ada REST API publik, dan tidak ada layer repository terpisah.

```mermaid
flowchart TB
    subgraph Presentation
        Blade[Blade Views\nresources/views]
        PublicAssets[Css/JS statis\npublic/css, public/js]
    end

    subgraph HTTP["HTTP Layer"]
        Routes[routes/web.php]
        Middleware[Middleware\nauth, guest, role, throttle]
        Controllers[Controllers\nAuth, Dashboard, Presensi,\nAdmin/*, Karyawan/*]
        Requests[FormRequest?\nTidak ada — validasi inline]
    end

    subgraph Domain["Domain / Service"]
        Models[Eloquent Models\nPengguna, Presensi, Cuti,\nPengaturan*, Riwayat*]
        Service[SkorsService]
        Commands[Console Commands\nsimpeka:admin, karyawan:akhiri-skors]
        Schedule[routes/console.php\nSchedule]
    end

    subgraph Data
        SQLite[(SQLite)]
    end

    Blade --> Routes
    PublicAssets --> Blade
    Routes --> Middleware --> Controllers
    Controllers --> Models --> SQLite
    Controllers --> Service --> Models
    Commands --> Models
    Schedule --> Commands
    Controllers --> Blade
```

## 2. Struktur Folder Penting

```text
simpeka/
├── app/
│   ├── Console/Commands/
│   │   ├── AkhiriSkorsKaryawan.php      # karyawan:akhiri-skors
│   │   └── CreateInitialAdmin.php       # simpeka:admin
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── AuthController.php
│   │   │   ├── DashboardController.php
│   │   │   ├── PresensiController.php
│   │   │   ├── Admin/
│   │   │   │   ├── CutiController.php
│   │   │   │   ├── KaryawanController.php
│   │   │   │   ├── LaporanController.php
│   │   │   │   ├── MonitoringPresensiController.php
│   │   │   │   ├── PengaturanController.php
│   │   │   │   └── RekamPresensiController.php
│   │   │   └── Karyawan/CutiController.php
│   │   └── Middleware/EnsureRole.php
│   ├── Models/                          # 7 model domain
│   ├── Providers/AppServiceProvider.php # kosong (tidak ada binding)
│   └── Services/SkorsService.php
├── bootstrap/app.php                    # alias middleware 'role', health '/up'
├── config/
│   ├── auth.php                         # guard web -> provider pengguna
│   ├── simpeka.php                      # config admin awal dari env
│   └── ...                              # config Laravel standar
├── database/
│   ├── database.sqlite
│   ├── factories/PenggunaFactory.php
│   ├── migrations/                      # 18 file migration
│   └── seeders/                         # kosong (tanpa kredensial)
├── public/
│   ├── css/                             # 11 file CSS per halaman/fitur
│   └── js/                              # 4 file JS
├── resources/
│   ├── css/app.css, js/app.js           # scaffold Vite tidak dipakai
│   └── views/
│       ├── auth/                        # login
│       ├── layouts/                     # dashboard, modal-fragment
│       ├── admin/                       # dashboard + fitur admin
│       ├── karyawan/dashboard.blade.php # 4 halaman karyawan dalam 1 view
│       └── welcome.blade.php            # scaffold tidak dipakai
├── routes/
│   ├── web.php                          # 30 route
│   └── console.php                      # jadwal harian skors
├── tests/
│   ├── Feature/                         # 13 file test fitur
│   └── Unit/ExampleTest.php
└── .github/workflows/tests.yml
```

## 3. Modul dan Tanggung Jawab

| Modul | Controller/Service | Model utama | View |
|---|---|---|---|
| Autentikasi | `AuthController` | `Pengguna` | `auth/login.blade.php` |
| Dashboard | `DashboardController` (`admin`, `karyawan`) | `Presensi`, `Cuti`, `Pengguna`, `Pengaturan*` | `admin/dashboard`, `karyawan/dashboard` |
| Presensi karyawan | `PresensiController` | `Presensi`, `PengaturanLokasi`, `PengaturanJamKerja` | `karyawan/dashboard` (mode presensi) |
| Karyawan (admin) | `Admin\KaryawanController` | `Pengguna`, `RiwayatSkors`, `RiwayatStatusKepegawaian` | `admin/karyawan/*` |
| Cuti (admin) | `Admin\CutiController` | `Cuti` | `admin/cuti/index` |
| Cuti (karyawan) | `Karyawan\CutiController` | `Cuti`, `Pengguna` | `karyawan/dashboard` (mode cuti) |
| Monitoring | `Admin\MonitoringPresensiController` | `Presensi`, `Pengguna`, `Cuti` | `admin/monitoring-presensi/index` |
| Rekam presensi | `Admin\RekamPresensiController` | `Presensi` | `admin/rekam-presensi/index` |
| Laporan | `Admin\LaporanController` | `Presensi`, `Cuti` | `admin/laporan/index`, `cuti` |
| Pengaturan | `Admin\PengaturanController` | `PengaturanLokasi`, `PengaturanJamKerja` | `admin/pengaturan/index` |
| Skors otomatis | `SkorsService` + command + schedule | `Pengguna`, `RiwayatStatusKepegawaian` | — |

## 4. Routing dan Middleware

```mermaid
flowchart LR
    G[Guest] -->|GET /| L[Redirect /login]
    G -->|GET/POST /login| A[AuthController]
    G -->|POST /logout| X[401/redirect]
    U[User terautentikasi] -->|POST /logout| LO[AuthController@logout]
    U -->|/admin/* + role:admin| AD[Controllers Admin]
    U -->|/karyawan/* + role:karyawan| EK[Controllers Karyawan]
    AD -->|role salah| F[403]
    EK -->|role salah| F
    subgraph Middleware route
      auth[auth]
      role[role:admin / role:karyawan -> EnsureRole]
      guest[guest]
      throttle[throttle:10,1 pada presensi]
    end
```

- Semua route terdaftar di `routes/web.php`; tidak ada `routes/api.php`.
- Alias middleware `role` didaftarkan di `bootstrap/app.php`.
- Prefix URL dan nama route: `admin.` untuk admin, `karyawan.` untuk karyawan.
- `EnsureRole` memeriksa `status_akun === 'Aktif'`; jika tidak, logout + invalidasi session + regenerate token, lalu redirect login dengan error. Role tidak sesuai → `403`.
- Beberapa method controller admin memiliki pengecekan ganda `abort_unless(auth()->user()?->role === 'admin', 403)` (CutiController). Controller admin lain mengandalkan middleware.
- Endpoint presensi memakai `throttle:10,1` (10 request per menit per key throttle).

## 5. Alur Komunikasi Komponen

### 5.1 Login

```mermaid
sequenceDiagram
    participant Browser
    participant Auth as AuthController
    participant Skors as SkorsService
    participant DB as SQLite
    Browser->>Auth: POST /login (email, password)
    Auth->>Skors: aktifkanSkorsSelesai()
    Skors->>DB: update karyawan Skors yang tanggal_akhir < hari ini
    Auth->>DB: cari Pengguna by email
    Auth->>Auth: RateLimiter check (5x/60s per email+IP)
    Auth->>Auth: Hash::check(password)
    Auth->>Auth: cek status_akun Aktif & role valid
    Auth->>DB: session regenerate
    Auth-->>Browser: redirect admin.dashboard / karyawan.dashboard
```

### 5.2 Presensi Masuk/Pulang (AJAX JSON)

```mermaid
sequenceDiagram
    participant B as Browser Karyawan
    participant G as Geolocation API
    participant P as PresensiController
    participant DB as SQLite
    B->>G: getCurrentPosition()
    G-->>B: latitude, longitude
    B->>P: POST /karyawan/presensi/masuk (JSON + X-CSRF-TOKEN)
    P->>P: validasi koordinat
    P->>DB: ambil pengaturan lokasi & jam kerja
    P->>P: hitung Haversine, cek radius, hari kerja, jam
    P->>DB: INSERT presensi (masuk) / atomic UPDATE (pulang)
    P-->>B: JSON {message, waktu, status, menit_terlambat}
    B->>B: tampilkan modal hasil
```

### 5.3 Pengajuan Cuti

```mermaid
sequenceDiagram
    participant K as Browser Karyawan
    participant KC as Karyawan\CutiController
    participant DB as SQLite
    participant A as Admin\CutiController
    K->>KC: POST /karyawan/cuti
    KC->>DB: lock baris pengguna (FOR UPDATE)
    KC->>DB: cek bentrok cuti Menunggu/Disetujui
    KC->>DB: INSERT cuti status Menunggu
    Note over DB: SQLite tidak mendukung row-level lock; lockForUpdate diabaikan, unique/bentrok dicek aplikasi
    A->>DB: PUT /admin/cuti/{cuti}/status
    A->>DB: lock pengguna lalu cuti, cek status Menunggu
    A->>DB: UPDATE status + catatan_admin + id_peninjau + tanggal_ditinjau
```

### 5.4 Aktivasi Skors Otomatis

- Dijadwalkan di `routes/console.php`: `karyawan:akhiri-skors` setiap hari pukul `00:05`, `withoutOverlapping()`.
- Command memanggil `SkorsService::aktifkanSkorsSelesai()`.
- Fallback juga dipanggil saat login (`AuthController@login`) dan saat admin membuka daftar karyawan (`Admin\KaryawanController@index`).
- Kondisi aktivasi: `role = karyawan`, `status_kepegawaian = Skors`, `tanggal_akhir_skors < hari ini` (aktivasi dilakukan H+1 setelah tanggal akhir).
- Mengubah `status_kepegawaian = Aktif`, `status_akun = Aktif`, dan mencatat `riwayat_status_kepegawaian` dengan `diubah_oleh = null` dan keterangan tanggal.

## 6. Design Pattern yang Digunakan

| Pattern | Penerapan |
|---|---|
| MVC | Controller → Eloquent Model → Blade View |
| Active Record | Eloquent model dengan relasi `hasMany`/`belongsTo` |
| Middleware | `EnsureRole` untuk otorisasi berbasis peran |
| Service layer (sederhana) | `SkorsService` untuk logika aktivasi skors |
| Transaction Script | Logika bisnis utama berada di method controller dengan `DB::transaction` |
| Singleton config row | `pengaturan_lokasi` dan `pengaturan_jam_kerja` selalu record `id = 1`; `PengaturanLokasi::kantor()` = `find(1)` |
| Snapshot reference | `presensi.pengaturan_jam_kerja_id` merujuk jadwal yang dipakai saat presensi dicatat |
| Optimistic/atomic guard | Update pulang atomik: `whereNull('waktu_pulang')->update(...)` dan cek affected rows |
| Pessimistic lock | `lockForUpdate()` pada transaksi cuti, verifikasi monitoring, dan skors (efektif di MySQL/PostgreSQL; tidak berefek di SQLite) |
| Streamed response | Ekspor CSV via `response()->streamDownload()` dan `chunk(500)` |
| Factory | `PenggunaFactory` dengan state `admin()` dan `nonaktif()` untuk test |
| Console command | `simpeka:admin`, `karyawan:akhiri-skors` |
| Scheduler | `Schedule::command(...)->dailyAt('00:05')->withoutOverlapping()` |
| Fragment/partial view | `admin/partials/*`, `admin/karyawan/partials/*`, `layouts/modal-fragment` |

Tidak ditemukan pattern Repository, DTO, Event/Listener kustom, Policy, Form Request, Observers, atau Job/Queue.

## 7. Komponen Frontend

| Komponen | Lokasi | Cara kerja |
|---|---|---|
| Layout dashboard | `resources/views/layouts/dashboard.blade.php` | Jika admin: sidebar + topbar; jika karyawan: header karyawan. Memuat `dashboard-layout.css` |
| Modal fragment | `layouts/modal-fragment.blade.php` | `@yield('content')` saja; dipakai `admin/karyawan/edit` dan `show` saat `?modal=1` |
| Halaman karyawan tunggal | `karyawan/dashboard.blade.php` | Empat route memakai view ini; konten ditentukan `request()->routeIs(...)` |
| JS modal karyawan | `public/js/admin-karyawan.js` | Fetch HTML modal, submit FormData, tampilkan error 422, fokus trap, Escape |
| JS presensi karyawan | `public/js/karyawan-dashboard.js` | Jam live, geolocation, Haversine sisi klien untuk pratinjau, fetch JSON, modal hasil, modal konfirmasi cuti |
| JS dashboard admin | `public/js/admin-dashboard.js` | Inisialisasi Chart.js; fallback memuat CDN lalu menampilkan pesan |
| JS monitoring | `public/js/admin-monitoring-presensi.js` | Konfirmasi `window.confirm` untuk form `data-confirm` |

## 8. Batasan Arsitektur dan Implikasi

1. **Tidak ada service layer untuk presensi/cuti** — logika bisnis berada di controller; perubahan aturan harus menyentuh controller dan test terkait.
2. **Dua sumber tanggal/waktu** — presensi menggunakan zona waktu dari `pengaturan_jam_kerja`; `SkorsService`, `AuthController`, `RekamPresensiController`, dan beberapa bagian dashboard memakai `now()` (zona waktu aplikasi `Asia/Jakarta`). Perlu konsistensi bila zona waktu kantor diubah.
3. **Pengaturan singleton** — hanya satu lokasi dan satu jadwal untuk seluruh karyawan. Tidak ada multi-cabang/shift.
4. **SQLite di lokal** — `lockForUpdate()` tidak benar-benar mengunci baris; race condition hanya terlindungi sebagian oleh constraint/atomic update. MySQL direncanakan di [MIGRATION_PLAN.md](MIGRATION_PLAN.md).
5. **Aset frontend tidak melalui Vite** — CSS/JS statis; pipeline Tailwind/Vite tidak terhubung.
6. **Tidak ada lapisan API** — endpoint presensi mengembalikan JSON tetapi berada di route `web` dengan session + CSRF.

Referensi: [DATABASE.md](DATABASE.md), [FEATURES.md](FEATURES.md), [DESIGN.md](DESIGN.md), [DECISIONS.md](DECISIONS.md).

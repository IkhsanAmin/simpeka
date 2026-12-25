# Database — SIMPEKA

## 1. Database yang Digunakan Saat Ini

| Item | Nilai |
|---|---|
| DBMS | SQLite 3 (file-based) |
| Koneksi default | `sqlite` (`DB_CONNECTION=sqlite`) |
| Lokasi file lokal | `database/database.sqlite` |
| Konfigurasi | `config/database.php` |
| Foreign key | Aktif (`DB_FOREIGN_KEYS` default `true`) |
| Charset aplikasi | UTF-8 |
| Migrasi | 18 file, seluruhnya berstatus `Ran` di database lokal (batch 1) |
| Akses aplikasi | Eloquent ORM; query builder untuk transaksi/streaming |

Database MySQL sudah tersedia definisinya di `config/database.php` tetapi belum dikonfigurasi/diuji. Rencana pemindahan ada di [MIGRATION_PLAN.md](MIGRATION_PLAN.md).

## 2. Kondisi Data Aktual (Audit 25 Desember 2026)

| Tabel | Jumlah | Keterangan |
|---|---:|---|
| `pengguna` | 1 | 1 admin aktif; tidak ada karyawan |
| `pengaturan_lokasi` | 1 | `id=1`, `Kantor Utama`, latitude/longitude `NULL`, radius 100 |
| `pengaturan_jam_kerja` | 0 | Belum dikonfigurasi |
| `presensi` | 0 | — |
| `cuti` | 0 | — |
| `riwayat_skors` | 0 | — |
| `riwayat_status_kepegawaian` | 0 | — |
| `users` | 0 | Tabel bawaan Laravel, tidak dipakai |
| `sessions` | 2 | Sesi lokal |
| `cache` | 2 | Cache lokal |
| `jobs` / `failed_jobs` | 0 | — |

> Database lokal belum memiliki jadwal kerja sehingga presensi karyawan belum bisa dilakukan sampai **Pengaturan Kantor** disimpan oleh admin.

## 3. Tabel Domain Aplikasi

### 3.1 `pengguna`

Menyimpan akun admin dan karyawan sekaligus data kepegawaian. Model: `App\Models\Pengguna`. Provider autentikasi `pengguna` mengarah ke model ini.

| Kolom | Tipe (migration) | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT auto-increment | No | — | Primary key |
| `nama` | VARCHAR(100) | No | — | Nama lengkap |
| `jabatan` | VARCHAR(100) | Yes | NULL | Ditambahkan migration `000008` |
| `email` | VARCHAR(150) | No | — | **UNIQUE**, dipakai untuk login |
| `no_telp` | VARCHAR(20) | Yes | NULL | Ditambahkan migration `000008` |
| `password` | VARCHAR(255) | No | — | Hash; cast `hashed` |
| `role` | ENUM('admin','karyawan') | No | `karyawan` | Di SQLite berupa CHECK constraint |
| `status_akun` | ENUM('Aktif','Nonaktif') | No | `Aktif` | Menentukan izin login/sesi |
| `status_kepegawaian` | VARCHAR(30) | No | `Aktif` | Nilai aplikasi: `Aktif`, `Skors`, `Resign`, `Diberhentikan`, `Kontrak Berakhir` |
| `tanggal_keluar` | DATE | Yes | NULL | Wajib secara validasi untuk status keluar |
| `alasan_keluar` | TEXT | Yes | NULL | Alasan resign/diberhentikan/kontrak berakhir |
| `tanggal_mulai_skors` | DATE | Yes | NULL | Detail skors aktif |
| `tanggal_akhir_skors` | DATE | Yes | NULL | Dasar aktivasi otomatis |
| `alasan_skors` | TEXT | Yes | NULL | Alasan skors |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL | Audit waktu |

- Index: `email` unique.
- Tidak ada soft delete; penonaktifan melalui `status_akun = Nonaktif`.
- Relasi: `hasMany` ke `presensi`, `cuti`, `riwayat_skors`, `riwayat_status_kepegawaian`.

### 3.2 `pengaturan_jam_kerja`

Menyimpan satu jadwal kerja global (singleton `id = 1`). Model: `PengaturanJamKerja`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT PK | No | — | Selalu `1` dari controller |
| `nama_pengaturan` | VARCHAR | No | — | Contoh: `Jam Kerja Reguler` |
| `jam_masuk` | TIME | No | — | Jadwal masuk |
| `jam_pulang` | TIME | No | — | Jadwal pulang; validasi `after:jam_masuk` |
| `batas_presensi_pulang_menit` | INT UNSIGNED | No | `60` | Jendela presensi pulang setelah `jam_pulang` (1–360) |
| `toleransi_menit` | INT UNSIGNED | No | `0` | Toleransi keterlambatan (0–180) |
| `zona_waktu` | VARCHAR(50) | No | `Asia/Jakarta` | Dipakai untuk perhitungan waktu presensi |
| `hari_kerja` | JSON | Yes | NULL | Array hari ISO 1–7, mis. `[1,2,3,4,5]`; cast `array`; accessor fallback `[1..5]` |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL | — |

### 3.3 `pengaturan_lokasi`

Menyimpan satu lokasi kantor global (singleton `id = 1`). Model: `PengaturanLokasi` (`kantor()` = `find(1)`).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT PK | No | — | Selalu `1` |
| `nama_lokasi` | VARCHAR | No | `Kantor Utama` | Nama lokasi |
| `latitude` | DECIMAL(10,7) | Yes | NULL | Koordinat kantor |
| `longitude` | DECIMAL(10,7) | Yes | NULL | Koordinat kantor |
| `radius_meter` | INT UNSIGNED | No | `100` | Radius validasi GPS (10–1000 dari UI) |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL | — |

Migration `2026_12_19_000001` menyisipkan baris default `id=1` (`Kantor Utama`, radius 100, koordinat NULL).

### 3.4 `presensi`

Menyimpan catatan kehadiran harian. Model: `Presensi`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT PK | No | — | — |
| `pengguna_id` | BIGINT FK → `pengguna.id` | No | — | `ON DELETE CASCADE` |
| `pengaturan_jam_kerja_id` | BIGINT FK → `pengaturan_jam_kerja.id` | No | — | `ON DELETE RESTRICT` |
| `tanggal` | DATE | No | — | Tanggal presensi menurut zona waktu jadwal |
| `waktu_masuk` | DATETIME | Yes | NULL | Null untuk record `Tidak Hadir` |
| `waktu_pulang` | DATETIME | Yes | NULL | Null bila belum pulang / lupa pulang |
| `latitude_masuk` | DECIMAL(10,7) | Yes | NULL | Koordinat saat masuk |
| `longitude_masuk` | DECIMAL(10,7) | Yes | NULL | Koordinat saat masuk |
| `latitude_pulang` | DECIMAL(10,7) | Yes | NULL | Koordinat saat pulang |
| `longitude_pulang` | DECIMAL(10,7) | Yes | NULL | Koordinat saat pulang |
| `status_kehadiran` | VARCHAR(20) | No | `Hadir` | Nilai aplikasi: `Hadir`, `Terlambat`, `Tidak Hadir`, `Lupa Presensi Pulang` |
| `menit_terlambat` | INT UNSIGNED | No | `0` | Selisih menit setelah batas toleransi |
| `diverifikasi_oleh` | BIGINT FK → `pengguna.id` | Yes | NULL | Admin yang memverifikasi; `ON DELETE SET NULL` |
| `diverifikasi_pada` | DATETIME | Yes | NULL | Waktu verifikasi |
| `catatan_verifikasi` | TEXT | Yes | NULL | Catatan admin |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL | — |

- **UNIQUE** (`pengguna_id`, `tanggal`) — mencegah presensi ganda per hari.
- Migration `000006` mengubah `waktu_masuk`, `latitude_masuk`, `longitude_masuk` menjadi nullable dan menambahkan kolom verifikasi.

### 3.5 `cuti`

Menyimpan pengajuan cuti/izin. Model: `Cuti`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT PK | No | — | — |
| `pengguna_id` | BIGINT FK → `pengguna.id` | No | — | Pemohon; `ON DELETE CASCADE` |
| `jenis_cuti` | VARCHAR(50) | No | `Cuti tahunan` | `Cuti tahunan`, `Izin`, `Sakit`, `Keperluan mendesak` |
| `id_peninjau` | BIGINT FK → `pengguna.id` | Yes | NULL | Admin peninjau; `ON DELETE SET NULL` |
| `tanggal_mulai` | DATE | No | — | — |
| `tanggal_selesai` | DATE | No | — | Validasi `>= tanggal_mulai` |
| `alasan` | TEXT | No | — | Min 5, max 2000 karakter (validasi) |
| `status` | VARCHAR(20) | No | `Menunggu` | `Menunggu`, `Disetujui`, `Ditolak` |
| `catatan_admin` | TEXT | Yes | NULL | Max 5000 karakter |
| `tanggal_diajukan` | DATETIME | No | — | Diisi `now()` saat pengajuan |
| `tanggal_ditinjau` | DATETIME | Yes | NULL | Diisi saat admin memutuskan |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL | — |

### 3.6 `riwayat_skors`

Model: `RiwayatSkors`. Mencatat periode skors.

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `id` | BIGINT PK | No | — |
| `pengguna_id` | BIGINT FK → `pengguna.id` | No | `ON DELETE CASCADE` |
| `tanggal_mulai` | DATE | No | Mulai skors |
| `tanggal_akhir` | DATE | No | Akhir skors |
| `alasan` | TEXT | No | Alasan skors |
| `created_at`, `updated_at` | TIMESTAMP | Yes | — |

Index: (`pengguna_id`, `tanggal_mulai`).

### 3.7 `riwayat_status_kepegawaian`

Model: `RiwayatStatusKepegawaian`. Mencatat perubahan status kepegawaian.

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `id` | BIGINT PK | No | — |
| `pengguna_id` | BIGINT FK → `pengguna.id` | No | `ON DELETE CASCADE` |
| `status_sebelumnya` | VARCHAR(30) | Yes | Null untuk status awal |
| `status_baru` | VARCHAR(30) | No | Status baru |
| `keterangan` | TEXT | Yes | Catatan perubahan |
| `diubah_oleh` | BIGINT FK → `pengguna.id` | Yes | Admin pengubah; `ON DELETE SET NULL`; null = sistem |
| `created_at`, `updated_at` | TIMESTAMP | Yes | — |

Index: (`pengguna_id`, `created_at`).

## 4. Tabel Infrastruktur Laravel

| Tabel | Kolom utama | Dipakai aplikasi? |
|---|---|---|
| `users` | `id`, `name`, `email` unique, `email_verified_at`, `password`, `remember_token`, timestamps | **Tidak** — tidak ada model `User`; provider memakai `pengguna` |
| `password_reset_tokens` | `email` PK, `token`, `created_at` | Tidak ada fitur reset password |
| `sessions` | `id` PK, `user_id` (index, tanpa FK), `ip_address(45)`, `user_agent`, `payload`, `last_activity` (index) | Ya — session driver `database` |
| `cache` | `key` PK, `value`, `expiration` (index) | Ya — cache database |
| `cache_locks` | `key` PK, `owner`, `expiration` (index) | Ya — lock cache |
| `jobs` | `id`, `queue` (index), `payload`, `attempts`, `reserved_at`, `available_at`, `created_at` | Disiapkan; belum ada job aplikasi |
| `job_batches` | `id` PK, `name`, statistik job, `options`, waktu | Disiapkan |
| `failed_jobs` | `id`, `uuid` unique, `connection`, `queue`, `payload`, `exception`, `failed_at`; index gabungan | Disiapkan |
| `migrations` | `id`, `migration`, `batch` | Ya — pencatatan migrasi |

## 5. Relasi Antar-Tabel (ERD)

```mermaid
erDiagram
    PENGGUNA ||--o{ PRESENSI : "mencatat"
    PENGGUNA ||--o{ PRESENSI : "memverifikasi (diverifikasi_oleh)"
    PENGGUNA ||--o{ CUTI : "mengajukan"
    PENGGUNA ||--o{ CUTI : "meninjau (id_peninjau)"
    PENGGUNA ||--o{ RIWAYAT_SKORS : "memiliki"
    PENGGUNA ||--o{ RIWAYAT_STATUS_KEPEGAWAIAN : "memiliki"
    PENGGUNA ||--o{ RIWAYAT_STATUS_KEPEGAWAIAN : "mengubah (diubah_oleh)"
    PENGATURAN_JAM_KERJA ||--o{ PRESENSI : "dirujuk"

    PENGGUNA {
        bigint id PK
        string nama
        string jabatan
        string email UK
        string no_telp
        string password
        enum role
        enum status_akun
        string status_kepegawaian
        date tanggal_keluar
        text alasan_keluar
        date tanggal_mulai_skors
        date tanggal_akhir_skors
        text alasan_skors
    }

    PRESENSI {
        bigint id PK
        bigint pengguna_id FK
        bigint pengaturan_jam_kerja_id FK
        date tanggal
        datetime waktu_masuk
        datetime waktu_pulang
        decimal latitude_masuk
        decimal longitude_masuk
        decimal latitude_pulang
        decimal longitude_pulang
        string status_kehadiran
        int menit_terlambat
        bigint diverifikasi_oleh FK
        datetime diverifikasi_pada
        text catatan_verifikasi
    }

    CUTI {
        bigint id PK
        bigint pengguna_id FK
        string jenis_cuti
        bigint id_peninjau FK
        date tanggal_mulai
        date tanggal_selesai
        text alasan
        string status
        text catatan_admin
        datetime tanggal_diajukan
        datetime tanggal_ditinjau
    }

    PENGATURAN_JAM_KERJA {
        bigint id PK
        string nama_pengaturan
        time jam_masuk
        time jam_pulang
        int batas_presensi_pulang_menit
        int toleransi_menit
        string zona_waktu
        json hari_kerja
    }

    PENGATURAN_LOKASI {
        bigint id PK
        string nama_lokasi
        decimal latitude
        decimal longitude
        int radius_meter
    }

    RIWAYAT_SKORS {
        bigint id PK
        bigint pengguna_id FK
        date tanggal_mulai
        date tanggal_akhir
        text alasan
    }

    RIWAYAT_STATUS_KEPEGAWAIAN {
        bigint id PK
        bigint pengguna_id FK
        string status_sebelumnya
        string status_baru
        text keterangan
        bigint diubah_oleh FK
    }
```

Catatan ERD: `PENGATURAN_LOKASI` tidak memiliki relasi foreign key (digunakan sebagai konfigurasi singleton); `PRESENSI` memiliki unique (`pengguna_id`, `tanggal`); `*_oleh`/`id_peninjau` adalah relasi opsional ke `pengguna`.

## 6. Migration

Seluruh migration sudah dijalankan (batch 1) pada database lokal.

| # | File Migration | Isi |
|---|---|---|
| 1 | `0001_01_01_000000_create_users_table.php` | `users`, `password_reset_tokens`, `sessions` |
| 2 | `0001_01_01_000001_create_cache_table.php` | `cache`, `cache_locks` |
| 3 | `0001_01_01_000002_create_jobs_table.php` | `jobs`, `job_batches`, `failed_jobs` |
| 4 | `2026_12_14_120331_create_pengguna_table.php` | `pengguna` (awal) |
| 5 | `2026_12_14_120536_create_pengaturan_jam_kerja_table.php` | `pengaturan_jam_kerja` |
| 6 | `2026_12_14_120624_create_presensi_table.php` | `presensi` + unique + FK |
| 7 | `2026_12_14_120711_create_cuti_table.php` | `cuti` + FK |
| 8 | `2026_12_19_000001_create_pengaturan_lokasi_table.php` | `pengaturan_lokasi` + insert default id=1 |
| 9 | `2026_12_20_000001_add_employment_status_to_pengguna_table.php` | `status_kepegawaian`, `tanggal_keluar`, `alasan_keluar` |
| 10 | `2026_12_20_000001_add_jenis_cuti_to_cuti_table.php` | `jenis_cuti` (prefix timestamp sama dengan #9) |
| 11 | `2026_12_20_000002_add_suspension_details_to_pengguna_table.php` | `tanggal_mulai_skors`, `tanggal_akhir_skors`, `alasan_skors` |
| 12 | `2026_12_20_000003_create_riwayat_skors_table.php` | `riwayat_skors` + backfill dari kolom skors lama |
| 13 | `2026_12_20_000004_create_riwayat_status_kepegawaian_table.php` | `riwayat_status_kepegawaian` + backfill status awal karyawan |
| 14 | `2026_12_20_000005_backfill_existing_suspension_history.php` | Backfill aman, idempotent untuk riwayat skors |
| 15 | `2026_12_20_000006_add_absence_verification_to_presensi_table.php` | Nullablekan kolom masuk, tambah `diverifikasi_oleh`, `diverifikasi_pada`, `catatan_verifikasi` |
| 16 | `2026_12_20_000007_add_working_days_to_pengaturan_jam_kerja_table.php` | `hari_kerja` JSON nullable |
| 17 | `2026_12_20_000008_add_job_and_phone_to_pengguna_table.php` | `jabatan`, `no_telp` |
| 18 | `2026_12_20_000009_add_batas_presensi_pulang_to_pengaturan_jam_kerja_table.php` | `batas_presensi_pulang_menit` default 60 |

*Catatan: terdapat 18 file migration proyek (3 bawaan Laravel + 15 migration domain); nomor di atas menunjukkan urutan eksekusi aktual.*

Hal yang perlu diperhatikan:

- Dua file memakai prefix `2026_12_20_000001`; Laravel memakai nama file sebagai nama migrasi sehingga keduanya tercatat, tetapi urutan antar-keduanya bergantung nama file.
- Migration backfill hanya berjalan saat migrasi; perubahan data selanjutnya dilakukan aplikasi.
- Jangan mengedit migration yang sudah pernah dijalankan bersama; buat migration baru.
- `down()` pada migration backfill sengaja tidak menghapus data riwayat.

## 7. Seeder dan Factory

| File | Isi |
|---|---|
| `database/seeders/DatabaseSeeder.php` | Kosong secara sengaja; tidak membuat akun/kredensial bawaan |
| `database/seeders/PenggunaSeeder.php` | Kosong secara sengaja |
| `database/factories/PenggunaFactory.php` | Definisi default karyawan aktif; state `admin()`, `nonaktif()`; password default hanya untuk testing |

Admin awal dibuat melalui `php artisan simpeka:admin` yang membaca `SIMPEKA_ADMIN_NAME`, `SIMPEKA_ADMIN_EMAIL`, `SIMPEKA_ADMIN_PASSWORD` dari environment. Password minimal 12 karakter; bila email sudah terdaftar perintah gagal tanpa mengubah data.

## 8. Ketentuan Integritas Data

- `presensi` dan `cuti` memakai `ON DELETE CASCADE` terhadap `pengguna`; aplikasi tidak menyediakan hard delete pengguna.
- `riwayat_*` juga cascade bila pengguna dihapus (manual/SQL); referensi admin memakai `SET NULL`.
- `pengaturan_jam_kerja` tidak dapat dihapus selama masih dirujuk `presensi` (`RESTRICT`).
- Nilai `status_kehadiran`, `status`, dan `jenis_cuti` tidak dibatasi constraint database (hanya `role` dan `status_akun` di SQLite yang memiliki CHECK); validasi bergantung pada controller.
- Tanggal disimpan sesuai format DATE; waktu tanggal-penuh disimpan dengan zona waktu dari jadwal (`waktu_masuk`, `waktu_pulang`, `diverifikasi_pada`, `tanggal_diajukan`), sementara beberapa perhitungan lain memakai `now()` zona waktu aplikasi.

Lihat juga: [MIGRATION_PLAN.md](MIGRATION_PLAN.md), [ARCHITECTURE.md](ARCHITECTURE.md), [FEATURES.md](FEATURES.md).

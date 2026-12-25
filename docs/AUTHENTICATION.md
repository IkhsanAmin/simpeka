# Authentication — SIMPEKA

## 1. Ringkasan

SIMPEKA memakai autentikasi web berbasis **session** dengan model pengguna kustom `App\Models\Pengguna` dan tabel `pengguna`. Hanya ada login/logout; tidak ada registrasi mandiri, reset password, verifikasi email, atau 2FA.

| Komponen | Nilai |
|---|---|
| Guard default | `web` (driver `session`) |
| Provider | `pengguna` (driver `eloquent`, model `Pengguna::class`) |
| Tabel akun | `pengguna` |
| Tabel `users` bawaan Laravel | Tidak dipakai karena provider diarahkan ke `Pengguna` (tetap ada di database) |
| Password broker | Didefinisikan di `config/auth.php` (`users` → provider `pengguna`, token table `password_reset_tokens`), tetapi **tidak ada route, controller, maupun notifikasi reset password** |
| Timeout password | `10800` detik (konfigurasi default, tanpa fitur terkait) |
| Session driver lokal | `database`, lifetime 120 menit |
| Hashing | Cast `hashed` pada model; password di-hash bcrypt dengan `BCRYPT_ROUNDS` (lokal 12) |
| Remember me | Tidak dipakai (`Auth::login($pengguna)` tanpa argumen remember) |

File utama: `config/auth.php`, `app/Models/Pengguna.php`, `app/Http/Controllers/AuthController.php`, `app/Http/Middleware/EnsureRole.php`, `bootstrap/app.php`, `routes/web.php`.

## 2. Alur Login

Route: `GET /login` (`login`), `POST /login` (`login.process`), middleware `guest`.

```mermaid
sequenceDiagram
    participant B as Browser
    participant AC as AuthController@login
    participant SS as SkorsService
    participant P as Tabel pengguna
    participant R as RateLimiter

    B->>AC: POST email, password + CSRF
    AC->>SS: aktifkanSkorsSelesai()
    SS->>P: aktifkan karyawan Skors dengan tanggal_akhir_skors < hari ini
    AC->>AC: validasi email (required|email) dan password (required|string)
    AC->>R: tooManyAttempts(lower(email)|IP, 5)
    alt Terlalu banyak
        R-->>AC: sisa detik
        AC-->>B: back + error email, simpan old email
    else Diizinkan
        AC->>P: where email = input
        P-->>AC: pengguna atau null
        alt pengguna tidak ada / Hash::check gagal
            AC->>R: hit(key, 60)
            AC-->>B: back + "Email atau password tidak sesuai."
        else Kredensial benar
            AC->>AC: cek status_akun === Aktif
            AC->>AC: cek role in [admin, karyawan]
            AC->>R: clear(key)
            AC->>AC: Auth::login(pengguna); session regenerate
            AC-->>B: redirect admin.dashboard / karyawan.dashboard
        end
    end
```

Hal penting:

- `SkorsService::aktifkanSkorsSelesai()` dijalankan **sebelum validasi input** pada setiap `POST /login`, sebagai fallback jika scheduler tidak berjalan. Aktivasi skors memakai `now()` zona waktu aplikasi (bukan `zona_waktu` jadwal) — lihat [KNOWN_ISSUES.md](KNOWN_ISSUES.md).
- Pencarian email memakai nilai input apa adanya; rate limiter menormalkan email ke huruf kecil untuk key.
- Pesan gagal kredensial bersifat generik: `Email atau password tidak sesuai.` (tidak membedakan email tidak ditemukan vs password salah).
- Pesan akun nonaktif: `Akun Anda nonaktif. Silakan hubungi admin.` Hanya muncul bila password benar.
- Pesan role tidak valid: `Role akun tidak valid. Hubungi administrator.` Hanya muncul bila password benar.
- Pesan validasi: `Email wajib diisi.`, `Format email tidak valid.`, `Password wajib diisi.`
- Login sukses selalu redirect: role `admin` → `/admin/dashboard`; role `karyawan` → `/karyawan/dashboard`.
- `RateLimiter::clear($key)` dipanggil saat login sukses.

### 2.1 Rate Limiter Login

| Aspek | Perilaku |
|---|---|
| Key | `Str::lower(email).'|'.$request->ip()` |
| Ambang | 5 percobaan (`tooManyAttempts($key, 5)`) |
| Jendela | 60 detik per hit; setiap kegagalan kredensial memanggil `hit($key, 60)` |
| Yang dihitung | Hanya pengguna tidak ditemukan atau password salah |
| Yang tidak dihitung | Akun nonaktif atau role tidak valid dengan password benar tidak menambah hit dan tidak membersihkan hit |
| Respons saat terblokir | Kembali ke form dengan error `Terlalu banyak percobaan login. Coba lagi dalam {seconds} detik.` |
| Efek setelah 60 detik | Percobaan diizinkan kembali; tidak ada penguncian akun permanen |

Catatan: limiter tidak membedakan email terdaftar/tidak. Penyerang yang berganti-ganti email atau IP tidak tertahan oleh limiter ini; tidak ada CAPTCHA atau lockout akun.

### 2.2 Logout

`POST /logout` (middleware `auth`): `Auth::logout()`, `$request->session()->invalidate()`, `$request->session()->regenerateToken()`, redirect ke `login`. Form logout di layout admin dan karyawan memakai konfirmasi JavaScript `confirm(...)`, tetapi server tidak bergantung pada konfirmasi itu.

## 3. Otorisasi Berbasis Role

Alias middleware `role` didaftarkan di `bootstrap/app.php` → `App\Http\Middleware\EnsureRole`.

```php
public function handle(Request $request, Closure $next, string $role): Response
{
    $pengguna = $request->user();

    if (! $pengguna || $pengguna->status_akun !== 'Aktif') {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => 'Akun Anda nonaktif atau sesi tidak valid. Silakan login kembali.',
        ]);
    }

    abort_unless($pengguna->role === $role, 403);

    return $next($request);
}
```

| Kondisi | Efek |
|---|---|
| Belum login / user tidak ada | Middleware `auth` mengarahkan ke login (atau 401 untuk request JSON) |
| User login tetapi `status_akun !== 'Aktif'` | Logout paksa, invalidasi session, regenerasi token CSRF, redirect login dengan error |
| Role tidak cocok | `403 Forbidden`; session **tidak** dihapus |
| Role cocok dan akun aktif | Request diteruskan |

Role yang valid: `admin` dan `karyawan` (kolom enum dengan default `karyawan`). Tidak ada role lain, permission granular, atau policy/global scope terpisah.

### 3.1 Matriks Akses

| Area | Guest | Karyawan | Admin |
|---|---|---|---|
| `/login` (GET/POST) | Ya | Redirect ke/dari sesuai `guest` middleware | Sama |
| `/logout` | Redirect login | Ya | Ya |
| `/admin/*` | Redirect login | 403 | Ya |
| `/karyawan/*` GET | Redirect login | Ya | 403 |
| `/karyawan/cuti` POST | Redirect login | Ya | 403 |
| `/karyawan/presensi/*` POST | Redirect/401 | Ya | 403 |
| `/up` | Ya | Ya | Ya |

Catatan perilaku: user dengan role tidak dikenal yang lolos login (seharusnya tidak mungkin karena validasi login) akan mendapat 403 di semua area ber-role.

## 4. Siklus Akun dan Status

### 4.1 Pembuatan Akun

- **Admin awal**: `php artisan simpeka:admin`, membaca `SIMPEKA_ADMIN_NAME`, `SIMPEKA_ADMIN_EMAIL`, `SIMPEKA_ADMIN_PASSWORD` via `config/simpeka.php`. Password admin minimal 12 karakter. Perintah gagal bila email sudah ada dan tidak mengubah data. Tidak ada UI untuk menambah/mengubah admin.
- **Karyawan**: dibuat admin lewat `/admin/karyawan` (`POST /admin/karyawan`). Role dipaksa `karyawan`, `status_akun = Aktif`, `status_kepegawaian = Aktif`, password minimal 8 karakter. Admin menentukan password awal; karyawan tidak bisa menggantinya sendiri.
- Seeder kosong; tidak ada akun default.

### 4.2 Status Akun dan Kepegawaian

| `status_kepegawaian` | `status_akun` hasil aplikasi | Dampak autentikasi |
|---|---|---|
| `Aktif` | `Aktif` | Dapat login dan mengakses area sesuai role |
| `Skors` | `Nonaktif` | Login ditolak; sesi yang masih aktif akan di-logout saat request berikutnya |
| `Resign`, `Diberhentikan`, `Kontrak Berakhir` | `Nonaktif` | Sama seperti Skors; tidak dapat diaktifkan kembali lewat UI |

- Perubahan status kepegawaian dilakukan admin lewat `PUT /admin/karyawan/{id}`; riwayat dicatat di `riwayat_status_kepegawaian`.
- Skors berakhir otomatis H+1 setelah `tanggal_akhir_skors` (`tanggal_akhir_skors < hari ini`): `SkorsService` mengubah `status_kepegawaian` dan `status_akun` menjadi `Aktif` serta menambah riwayat dengan `diubah_oleh = null`. Dipicu scheduler `karyawan:akhiri-skors` (`00:05` harian), fallback saat login dan saat admin membuka daftar karyawan.
- Reaktivasi mengembalikan akses login; tidak mengubah `role`.

### 4.3 Dampak Perubahan Password dan Nonaktifkan Akun

- Password karyawan hanya dapat diubah admin melalui form ubah karyawan (opsional; kosongkan untuk mempertahankan password).
- Perubahan password **tidak** secara eksplisit menghapus session atau token "remember" pengguna. Session aktif yang masih valid tetap dikenali sampai logout/kedaluwarsa, selama `status_akun` masih `Aktif`.
- Menonaktifkan akun membuat request berikutnya pada route ber-`role` melakukan logout paksa. Request ke route `auth` tanpa `role` (praktis hanya `POST /logout`) tidak memeriksa `status_akun`; user bisa logout manual.
- Tidak ada fitur "logout semua perangkat", daftar sesi aktif, atau pembersihan session saat password diganti.

## 5. Sesi, Cookie, dan CSRF

| Aspek | Konfigurasi / Perilaku |
|---|---|
| Driver | `SESSION_DRIVER=database` (tabel `sessions`) |
| Lifetime | `SESSION_LIFETIME=120` menit (default template) |
| Enkripsi | `SESSION_ENCRYPT=false` pada template lokal; disarankan `true` di production |
| Cookie | `HttpOnly` default Laravel; `SESSION_SECURE_COOKIE` perlu diaktifkan manual di HTTPS production |
| ID sesi | Diregenerasi saat login sukses (`session()->regenerate()`) |
| Logout | Session diinvalidasi dan token CSRF diregenerasi |
| CSRF | Semua route `web` non-GET dilindungi middleware CSRF; form memakai `@csrf`; fetch memakai header `X-CSRF-TOKEN` |
| Session fixation | Ditangani oleh `regenerate()` saat login |

Catatan: `config/session.php` memakai default Laravel untuk opsi cookie lainnya; audit tidak mengubah konfigurasi tersebut.

## 6. Celah dan Rekomendasi Keamanan Autentikasi

| Area | Kondisi saat ini | Rekomendasi |
|---|---|---|
| Reset password | Tidak ada; lupa password harus ditangani manual oleh pengelola database/CLI | Tambahkan alur reset via email atau token sekali pakai, atau setidaknya fasilitas admin reset yang aman |
| Ganti password mandiri | Tidak tersedia untuk karyawan | Tambahkan halaman profil dengan verifikasi password lama |
| 2FA | Tidak ada | Opsional untuk akun admin |
| Manajemen admin | Hanya admin awal via CLI; tidak ada CRUD admin | Bila diperlukan, tambahkan pengelolaan admin dengan audit log dan pembatasan ketat |
| Session saat password berubah | Tidak diinvalidasi | Hapus session pengguna di database saat password direset/diganti paksa |
| Rate limit login | Per email+IP, tanpa penguncian akun/CAPTCHA | Pertimbangkan kombinasi per akun dan monitoring; jangan menurunkan perlindungan DoS |
| Enumerasi akun | Pesan kredensial generik; pesan nonaktif/role hanya setelah password benar | Pertahankan pesan generik |
| HTTPS | Tidak diatur aplikasi | Wajib di production; tanpa HTTPS session dan password rentan di jaringan |
| Persistensi cookie production | `SESSION_ENCRYPT=false`, secure cookie belum diaktifkan di template | Setel `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, HTTPS, SameSite sesuai kebutuhan |

## 7. Test Terkait

| File test | Jumlah test | Cakupan utama |
|---|---:|---|
| `tests/Feature/AuthenticationTest.php` | 14 | Login/logout, kredensial, rate limit, akun nonaktif, regenerasi session, redirect role |
| `tests/Feature/RoleAccessTest.php` | 10 | Akses route per role, akun nonaktif, tamu |
| `tests/Feature/KaryawanAccountDeactivationTest.php` | 1 | Penonaktifan akun karyawan |
| `tests/Feature/KaryawanEmploymentStatusTest.php` | 33 | Status kepegawaian, skors, aktivasi otomatis, riwayat |

Lihat [TESTING.md](TESTING.md) untuk detail.

# Security — SIMPEKA

## 1. Ruang Lingkup dan Batasan Audit

- Audit dilakukan dengan membaca kode dan konfigurasi lokal (25 Desember 2026). Tidak ada penetration test, scanning dependensi (`composer audit`/`npm audit`), atau uji beban yang dijalankan.
- Tidak ada temuan eksekusi kode jarak jauh atau SQL injection langsung pada kode yang ditinjau. Beberapa kontrol sudah ada (lihat bagian 2), tetapi aplikasi **belum cukup tangguh untuk disebut production-hardened** tanpa penerapan checklist bagian 5.
- Seluruh nilai credential lokal tidak dicantumkan dalam dokumen ini.

## 2. Kontrol yang Sudah Ada

| Area | Implementasi |
|---|---|
| Password | Cast `hashed` (bcrypt, `BCRYPT_ROUNDS`); tidak ada password plaintext di kolom database |
| Login gagal | Pesan generik `Email atau password tidak sesuai.`; rate limit 5 kegagalan/60 detik per `lower(email)|IP`; captcha login wajib sebelum pemeriksaan kredensial |
| Session | Driver database; ID diregenerasi saat login; invalidasi + regenerasi token saat logout; cookie `HttpOnly` default Laravel |
| Otorisasi | Middleware `role:admin` / `role:karyawan` di semua area; user nonaktif di-logout paksa |
| CSRF | Middleware `web` + `@csrf` pada form; fetch presensi mengirim `X-CSRF-TOKEN` |
| Validasi input | Validasi server-side untuk login (termasuk captcha), karyawan, pengaturan, presensi, cuti, filter, dan catatan verifikasi |
| SQL | Eloquent/query builder dengan binding parameter; tidak ditemukan raw query yang menyisipkan input pengguna |
| Output HTML | Blade `{{ }}` meng-escape data; JS modal escape input cuti sebelum `innerHTML` |
| Presensi | Jarak Haversine dihitung di server terhadap koordinat kantor dan radius; aturan waktu, hari kerja, keterlambatan, dan batas pulang diperiksa server |
| Konkurensi presensi | Unique (`pengguna_id`, `tanggal`) dan update bersyarat `whereNull('waktu_pulang')` |
| Ekspor data | Prefix `'` untuk nilai yang diawali/didahului karakter formula spreadsheet (CSV & XLSX); streaming + BOM untuk CSV |
| Secret repository | `.env` dan `database/*.sqlite` ada di `.gitignore`; `.env.example` berisi kosong untuk `APP_KEY` dan `SIMPEKA_ADMIN_*` |
| Error disclosure | JSON exception hanya untuk `api/*` atau `expectsJson()`; production harus `APP_DEBUG=false` |

## 3. Temuan dan Risiko

| ID | Temuan | Tingkat | Status | Bukti / dampak |
|---|---|---|---|---|
| SEC-01 | Default production belum aman: `APP_DEBUG=true` di template lokal, `SESSION_ENCRYPT=false`, cookie `Secure` belum diaktifkan, status HTTPS tidak diatur aplikasi | Tinggi bila terbawa ke production | Perlu tindakan deployment | Stack trace/kebocoran data, session sniffing bila tanpa HTTPS; lihat [DEPLOYMENT.md](DEPLOYMENT.md) |
| SEC-02 | Validasi lokasi GPS sepenuhnya bergantung pada koordinat yang dikirim browser; koordinat dapat dipalsukan | Sedang–Tinggi (integritas absensi) | Batasan desain | Server memeriksa radius, tetapi tidak membuktikan keberadaan fisik; gunakan sebagai deterrent, bukan bukti kuat |
| SEC-03 | Tidak ada reset password mandiri, ganti password karyawan, atau pengelolaan admin di UI; pemulihan admin bergantung operator CLI/DB | Sedang (operasional) | Batasan fitur | Akun tidak dapat dipulihkan dengan aman tanpa proses manual; risiko password sharing/penyimpanan tidak aman |
| SEC-04 | Perubahan password oleh admin tidak menginvalidasi session pengguna yang masih aktif | Sedang | Terkonfirmasi di kode | Session lama tetap valid sampai logout/kedaluwarsa atau pengguna mencoba mengakses route yang dicek middleware `EnsureRole` (mengulang query cek status) |
| SEC-05 | Tidak ada header keamanan khusus (CSP, HSTS, X-Content-Type-Options, Referrer-Policy, frame-ancestors) di aplikasi/web server | Sedang (hardening) | Perlu konfigurasi server | Clickjacking, MIME sniffing, dan dampak XSS meningkat; CSP perlu menyesuaikan inline `onclick`/`onsubmit` dan CDN |
| SEC-06 | Chart.js dimuat dari dua CDN (`cdn.jsdelivr.net`, fallback `unpkg.com`) tanpa integritas SRI; kebijakan pin versi: URL utama tanpa versi | Sedang (supply chain) | Terkonfirmasi | Jika CDN disusupi/diblokir, skrip pihak ketiga berjalan di origin aplikasi; fallback juga eksternal |
| SEC-07 | `lockForUpdate()` tidak efektif di SQLite; pengajuan cuti hanya mengandalkan cek bentrok aplikasi tanpa constraint eksklusif DB | Sedang | Terkonfirmasi | Dua pengajuan paralel berpotensi sama-sama lolos; `Tidak Hadir` paralel mengandalkan unique index presensi (dapat memicu error 500, bukan pesan ramah) |
| SEC-08 | Rate limit login per email+IP tidak membatasi brute force terdistribusi; tidak ada lockout akun/2FA; namun sudah ditambahkan CAPTCHA internal | Sedang | Batasan desain | Penyerang dengan banyak IP/email dapat mencoba terus; CAPTCHA menurunkan risiko otomatisasi |
| SEC-09 | `{!! $linkText !!}` di `admin/partials/section-heading.blade.php` tidak meng-escape; saat ini semua pemanggil mengirim literal statis | Rendah | Perlu disiplin | Jangan pernah mengirim input pengguna ke `linkText`; lebih aman ganti ke markup terstruktur/escape |
| SEC-10 | `admin-karyawan.js` menyuntikkan HTML respons server via `innerHTML` | Rendah (bergantung escaping Blade) | Perlu disiplin | Semua data dinamis pada respons modal harus tetap memakai `{{ }}`; jangan menambah `{!! !!}` untuk data pengguna |
| SEC-11 | Zona waktu skors/laporan tidak konsisten dengan zona jadwal | Rendah–Sedang (logika) | Terkonfirmasi | Dampak pada waktu aktivasi/isolasi tanggal, bukan kebocoran data; lihat [KNOWN_ISSUES.md](KNOWN_ISSUES.md) |
| SEC-12 | Database SQLite lokal berada di dalam folder project (`database/database.sqlite`) | Tinggi bila docroot salah | Mitigasi deployment | Dengan document root `public/` file tidak terekspos; jika web server diarahkan ke root project, `.env`, database, storage, dan log dapat diunduh |
| SEC-13 | `lockForUpdate` dan constraint database lainnya belum diuji di MySQL | Sedang (verifikasi) | Belum diverifikasi | Pastikan semua FK, unique, dan transaksi berjalan setelah migrasi |
| SEC-14 | Tidak ada audit log terpusat/alert untuk login gagal, perubahan status, atau verifikasi admin | Rendah–Sedang | Batasan fitur | Riwayat domain ada di tabel, tetapi tidak ada monitoring/notifikasi keamanan |

## 4. Analisis per Kategori OWASP

| Kategori | Penilaian singkat |
|---|---|
| Broken Access Control | Relatif baik: middleware role di semua area, resource karyawan dibatasi role, IDOR dicek (404 untuk non-karyawan). Tidak ada policy granular karena hanya dua role. |
| Cryptographic Failures | Password bcrypt; HTTPS/cookie flags dan enkripsi session belum diaktifkan pada template. Wajib HTTPS produksi. |
| Injection | Eloquent/binding aman; escaping Blade; CSV formula dinetralkan. Waspadai `{!! !!}` dan `innerHTML` pada perubahan baru. |
| Insecure Design | GPS dapat dipalsukan; tidak ada reset password/2FA; belum ada rate limit per akun. Perlu kontrol tambahan dan kebijakan operasional. |
| Security Misconfiguration | Risiko utama saat ini: `APP_DEBUG`, cookie/session flags, header keamanan, CDN tanpa SRI, document root salah. Mitigasi di [DEPLOYMENT.md](DEPLOYMENT.md). |
| Vulnerable Components | Belum diaudit. Jalankan `composer audit` dan `npm audit` secara berkala; hapus dependency npm yang tidak dipakai bila tidak direncanakan. |
| Identification/Auth Failures | Rate limit 5/60 per email+IP; tidak ada MFA; session password-change belum diinvalidasi. |
| Software/Data Integrity | Tidak ada tanda tangan/checksum untuk ekspor; integritas absensi bergantung pada GPS klien dan aturan server. |
| Logging/Monitoring | Hanya log Laravel standar; tidak ada alert keamanan, audit trail login, atau pemantauan uptime terpasang. |

## 5. Rekomendasi Prioritas

1. **Production hardening (sebelum go-live)**: `APP_ENV=production`, `APP_DEBUG=false`, HTTPS wajib, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, docroot `public/`, blokir dotfile, user DB least-privilege, backup teruji.
2. **Header keamanan**: tambahkan HSTS, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `X-Frame-Options`/`frame-ancestors`, dan CSP setelah menyingkirkan inline handler/CDN atau memakai nonce; uji di staging.
3. **Chart.js**: self-host aset Chart.js yang dipin versinya (dan fallback lokal) atau minimal gunakan versi tetap + SRI; CSP `script-src` disesuaikan.
4. **Manajemen sesi/akun**: invalidasi seluruh session pengguna saat password diubah/direset; tambahkan reset password aman, ganti password mandiri, dan pengelolaan admin yang terbatas.
5. **Integritas absensi**: sadari GPS dapat dipalsukan; bila perlu bukti lebih kuat, tambahkan kontrol proses (verifikasi atasan, pencatatan perangkat/IP, audit anomali) bukan hanya mengandalkan radius.
6. **Migrasi MySQL**: pindahkan beban tulis bersamaan ke MySQL InnoDB agar `lockForUpdate()` bekerja; tambahkan test MySQL dan uji konkurensi cuti/presensi.
7. **Dependensi dan monitoring**: jalankan `composer audit`/`npm audit`, tambahkan logging keamanan dan alert untuk aktivitas admin sensitif.
8. **Perbaiki zoning time** agar batas hari konsisten di semua modul (lihat [KNOWN_ISSUES.md](KNOWN_ISSUES.md)).

## 6. Penanganan Insiden dan Rahasia

- Jangan pernah menempelkan isi `.env`, password, token CSRF, cookie session, atau file `database/database.sqlite` ke issue/chat/dokumentasi.
- Bila credential lokal atau `APP_KEY` bocor: ganti password terkait, rotasi `APP_KEY` (semua session akan logout), periksa log akses, dan audit perubahan data admin.
- Laporkan kerentanan secara privat ke pengelola repositori; dokumen ini tidak menetapkan alamat kontak resmi karena belum ditemukan di repositori.

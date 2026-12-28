# Deployment — SIMPEKA

## 1. Status Deployment Saat Ini

**Belum ada artefak atau otomasi deployment di repositori.**

| Komponen | Status |
|---|---|
| Docker/Compose/Kubernetes | Tidak ada |
| Workflow deploy | Tidak ada; `.github/workflows/tests.yml` hanya menjalankan test |
| Konfigurasi Nginx/Apache | Tidak ada di repo selain folder `public/` |
| Konfigurasi production / secrets | Tidak tersedia dan tidak diverifikasi |
| Database production | Belum ada; lokal memakai SQLite |
| Queue worker | Tidak ada job antrean aplikasi |
| Scheduler cron | Diperlukan untuk `karyawan:akhiri-skors`; belum terpasang di server |

Dokumen ini adalah **rencana yang disarankan** berdasarkan kode saat ini, bukan deskripsi infrastruktur yang sudah berjalan.

## 2. Arsitektur Target yang Disarankan

```mermaid
flowchart LR
    U[Browser] -->|HTTPS| W[Nginx / Apache]
    W -->|FastCGI| A[Laravel<br/>docroot public/]
    A --> DB[(MySQL 8 InnoDB)]
    A --> L[(storage/logs)]
    C[Cron tiap menit] -->|schedule:run| A
    A -->|00:05| J[karyawan:akhiri-skors]
```

- **Web server**: Nginx/Apache + PHP-FPM. Document root **wajib** ke `public/`, bukan root project.
- **PHP**: 8.3+ (`composer.json` membutuhkan `^8.3`), plus ekstensi aplikasi dan `pdo_mysql` bila memakai MySQL.
- **Database**: MySQL 8/InnoDB disarankan untuk produksi multi-pengguna; SQLite hanya untuk trafik tulis rendah satu server. Lihat [MIGRATION_PLAN.md](MIGRATION_PLAN.md).
- **HTTPS wajib**: Geolocation API browser hanya aktif pada secure context (`https://` atau `localhost`); cookie sesi juga perlu `Secure`.
- **Scheduler**: cron tiap menit; jadwal bisnis saat ini hanya `karyawan:akhiri-skors` pukul `00:05` dengan `withoutOverlapping()`. Shift Pagi/Malam dan jendela presensi tidak memakai cron; semuanya dihitung dari waktu request.
- **Queue worker**: belum diperlukan; siapkan supervisor bila fitur antrean ditambahkan.

## 3. Environment Production

Contoh variabel kunci (nilai rahasia jangan masuk repo):

```dotenv
APP_NAME=SIMPEKA
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...            # hasil `php artisan key:generate`
APP_URL=https://simpeka.example.id
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=simpeka
DB_USERNAME=simpeka_app
DB_PASSWORD=<secret>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true

CACHE_STORE=database
QUEUE_CONNECTION=database

LOG_CHANNEL=stack
LOG_LEVEL=warning
```

- `APP_ENV=production` dan `APP_DEBUG=false` wajib; stack trace tidak boleh tampil ke pengguna.
- `APP_KEY` dibuat sekali dan diamankan. Rotasi membatalkan session/cookie terenkripsi; jangan lakukan tanpa rencana.
- `SESSION_SECURE_COOKIE=true` dan `SESSION_ENCRYPT=true` disarankan. Template `.env.example` masih `SESSION_ENCRYPT=false` dan tidak mencantumkan `SESSION_SECURE_COOKIE`.
- User database production harus least-privilege, bukan `root`.
- `SIMPEKA_ADMIN_*` hanya dibutuhkan saat bootstrap admin awal; setelah itu dapat dihapus dari environment server.
- Bila tetap memakai SQLite: gunakan path absolut di luar `public/`, pastikan izin tulis dan backup konsisten. Ingat `lockForUpdate()` tidak efektif di SQLite ([KNOWN_ISSUES.md](KNOWN_ISSUES.md)).
- Setelah `config:cache`, perubahan `.env` baru berlaku setelah cache dibangun ulang.

## 4. Langkah Rilis

### 4.1 Persiapan Awal (sekali per server)

1. Siapkan database MySQL dan user aplikasi; backup sebelum migrasi.
2. Tempatkan kode di luar document root, mis. `/var/www/simpeka/current`.
3. Jalankan:

```bash
cd /var/www/simpeka/current
composer install --no-dev --optimize-autoloader --no-interaction
cp .env.example .env
# isi .env production secara aman
php artisan key:generate
php artisan migrate --force
php artisan simpeka:admin
```

4. Atur izin:

```bash
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
```

Pastikan `.env`, `database/`, `storage/logs`, dan source lain tidak dapat diakses lewat web.

### 4.2 Rilis Berikutnya

```bash
# opsional: php artisan down --retry=60
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache
php artisan view:cache
# opsional: php artisan up
```

- **Hati-hati `php artisan route:cache` / `php artisan optimize`**: route `/` memakai closure (`fn () => redirect()->route('login')`). Uji caching route di staging; bila gagal, ubah route tersebut menjadi redirect yang dapat di-cache atau jangan paksa route cache. `optimize` juga menjalankan route cache.
- `view:cache` harus diulang setiap rilis yang mengubah Blade.
- `migrate --force` wajib untuk non-interaktif. **Jangan** menjalankan `migrate:fresh` di production.
- `npm install`/`npm run build` bukan syarat rilis saat ini karena view memakai aset statis `public/`. Bila Vite diadopsi, build menjadi langkah wajib.

## 5. Web Server

Inti konfigurasi Nginx (sesuaikan versi PHP-FPM, TLS, dan host):

```nginx
server {
    listen 443 ssl http2;
    server_name simpeka.example.id;
    root /var/www/simpeka/current/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}

server {
    listen 80;
    server_name simpeka.example.id;
    return 301 https://$host$request_uri;
}
```

Apache: arahkan `DocumentRoot` ke `.../public`; pastikan `.htaccess`/`AllowOverride` sesuai dan dotfile seperti `.env` ditolak. Bila berada di belakang reverse proxy, konfigurasikan trusted proxies di `bootstrap/app.php` (saat audit belum ada) agar skema URL dan IP klien benar.

## 6. Scheduler, Queue, dan Health Check

```cron
* * * * * cd /var/www/simpeka/current && php artisan schedule:run >> /dev/null 2>&1
```

- `karyawan:akhiri-skors` berjalan `dailyAt('00:05')` dengan `withoutOverlapping()`; lock memakai cache database.
- Fallback aktivasi skors juga berjalan saat login karyawan dan saat admin membuka daftar karyawan, sehingga cron yang terlambat tidak selalu memblokir login. Cron tetap dipasang untuk aktivasi tepat waktu.
- `QUEUE_CONNECTION=database` belum membutuhkan worker karena belum ada job aplikasi. Tambahkan `php artisan queue:work` di bawah supervisor bila antrean dipakai.
- Health check tersedia di `GET /up`. Pantau `storage/logs/laravel.log`, ukuran database, dan backup.

## 7. Backup dan Rollback

- Backup database sebelum setiap migrasi dan secara terjadwal; backup `.env` terpisah dengan akses terbatas.
- MySQL: gunakan dump konsisten. SQLite: hentikan penulisan atau gunakan backup API SQLite.
- Rilis kode: gunakan direktori rilis bernomor + symlink `current`; rollback dengan mengarahkan symlink ke rilis sebelumnya lalu bangun ulang cache config/view.
- `php artisan migrate:rollback --step=N` hanya aman bila `down()` teruji. Migration penambah kolom/tabel dapat kehilangan data saat rollback; bila ragu, restore backup penuh.
- Hentikan penulisan selama restore production dan uji prosedur restore di staging secara berkala.

## 8. Checklist Go-Live

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` aman.
- [ ] HTTPS aktif; `SESSION_SECURE_COOKIE=true`; `SESSION_ENCRYPT=true` disarankan.
- [ ] Document root ke `public/`; `.env`, `database/`, `storage/`, `vendor/` tidak terekspos.
- [ ] Database production terpisah, user least-privilege, backup otomatis berjalan.
- [ ] Semua migrasi `Ran`; admin awal dibuat; `SIMPEKA_ADMIN_*` bootstrap sudah tidak diperlukan.
- [ ] Pengaturan Kantor (koordinat, radius, shift `pagi` dan `malam`, zona waktu, hari kerja) sudah diisi dan diuji di HTTPS; jendela operasional tidak tumpang tindih dan hari libur sudah ditinjau.
- [ ] Migrasi 28 Desember (`jenis_shift` pada presensi/pengaturan dan tabel `hari_libur`) sudah berjalan di staging/production; backup tersedia sebelum migrasi database berisi data lama (lihat [DATABASE.md](DATABASE.md)).
- [ ] Cron scheduler aktif dan `GET /up` dipantau.
- [ ] Log tidak berisi data sensitif; rotasi log dan backup diuji.
- [ ] Bila memakai MySQL, seluruh test/smoke test lulus; lihat [MIGRATION_PLAN.md](MIGRATION_PLAN.md).
- [ ] Tim memiliki kontak insiden dan prosedur rollback tertulis.

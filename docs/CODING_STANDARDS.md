# Coding Standards — SIMPEKA

Dokumen ini merangkum konvensi yang **terlihat pada kode saat audit** dan aturan yang perlu diikuti agar perubahan konsisten. Project belum memiliki `pint.json`, aturan ESLint, Prettier, TypeScript, atau pedoman tertulis lain; `AGENTS.md`/`CLAUDE.md` yang sebelumnya ada berstatus terhapus di working tree dan tidak dijadikan acuan.

## 1. Prinsip Umum

1. **Ikuti pola file terdekat** sebelum membuat abstraksi atau memilih library baru.
2. **Jangan menambah dependency tanpa kebutuhan jelas.** Frontend saat ini tidak memakai build tool; menambah framework JS atau Tailwind tanpa merencanakan integrasi hanya akan menghasilkan kode tidak terpakai.
3. **Pertahankan istilah domain Bahasa Indonesia** (`pengguna`, `presensi`, `cuti`, `skors`, `hari_kerja`) agar konsisten dengan database, route, dan UI. Istilah framework tetap Bahasa Inggris (`controller`, `middleware`, `request`, `transaction`).
4. **Validasi dan otorisasi di server.** JavaScript di browser hanya membantu UX; jangan mengandalkan pengecekan `role`, jam kerja, atau radius di sisi klien.
5. **Jangan mengubah migration yang sudah berjalan** di database nyata; buat migration baru.
6. **Jangan pernah menaruh kredensial** di source, view, test, commit, atau dokumentasi. Gunakan `.env` dan variabel yang sudah dipetakan di `config/`.
7. **Perubahan perilaku harus disertai test** yang relevan dan pembaruan dokumentasi di `docs/`.

## 2. PHP / Laravel

### 2.1 Struktur dan Penamaan

| Hal | Konvensi observed |
|---|---|
| Autoload | PSR-4: `App\` → `app/`, `Tests\` → `tests/` |
| Controller | `App\Http\Controllers\...`; admin di subnamespace `Admin`, area karyawan di `Karyawan`; nama `*Controller` |
| Model | Tunggal, PascalCase, Bahasa Indonesia: `Pengguna`, `Presensi`, `Cuti`, `PengaturanJamKerja`, `PengaturanLokasi`, `RiwayatSkors`, `RiwayatStatusKepegawaian` |
| Tabel | snake_case jamak: `pengaturan_jam_kerja`, `riwayat_status_kepegawaian` |
| Route | Dikelompokkan dengan `prefix`, `name`, dan middleware di `routes/web.php`; nama route bertitik (`admin.karyawan.index`) |
| Middleware | Alias pendek `role` di `bootstrap/app.php`; class `EnsureRole` |
| Service | Logika lintas controller yang berdiri sendiri di `app/Services`, contoh `SkorsService` |
| Command | `app/Console/Commands`, nama artisan `domain:aksi`, terjadwal di `routes/console.php` |
| Request/Resource | Tidak ada FormRequest/API Resource; validasi inline di controller |

### 2.2 Gaya Penulisan

- Standar PSR-12/Laravel Pint (preset default Laravel, karena tidak ada konfigurasi Pint). Gunakan 4 spasi, single quote untuk string tanpa interpolasi, koma trailing pada array multi-baris, spasi setelah `!` (`! $x`), dan kurung kurawal class-style.
- Type hint parameter dan return type digunakan bila jelas; beberapa method controller lama belum memiliki return type. Untuk method baru, ikuti jenis deklarasi di sekitarnya dan tambahkan return type yang akurat.
- Gunakan `use` import di atas file, bukan nama class fully-qualified di tengah kode.
- Hindari komentar yang mengulang kode. Komentar Bahasa Indonesia dipakai pada keputusan non-obvious (misalnya alasan fallback skors atau atomisitas update); pertahankan komentar jenis ini.
- Gunakan `config('...')`/env hanya lewat config; jangan membaca `$_ENV` langsung.

### 2.3 Controller, Validasi, dan Pesan

- Validasi memakai `$request->validate([...])` atau `ValidationException::withMessages([...])` untuk aturan bisnis yang tidak dapat diekspresikan rule validasi.
- Pesan error utama dan pesan validasi UI berbahasa Indonesia (contoh: `'Email wajib diisi.'`, `'Kamu berada di luar radius presensi...'`). Pesan default framework untuk rule tanpa pesan kustom dapat mengikuti locale; jangan menambah campuran bahasa baru.
- Ambil data memakai Eloquent; gunakan eager loading (`with`, `withCount`) untuk menghindari N+1. Pola filter yang ada: `when($value, fn ($q, $v) => ...)`.
- Operasi multi-langkah yang harus konsisten dibungkus `DB::transaction`.
- **Jangan menjadikan `lockForUpdate()` sebagai satu-satunya pengaman konkurensi di SQLite.** Di SQLite opsi itu tidak efektif. Untuk aksi kritis gunakan constraint unik, pengecekan ulang di dalam transaksi, atau update bersyarat (`whereNull(...)->update(...)`) seperti pada presensi pulang.
- Otorisasi memakai middleware `role:admin`/`role:karyawan` di route. Untuk resource milik pengguna (presensi/cuti karyawan), query selalu dibatasi `auth()->id()`/`auth()->user()`; jangan percaya ID dari request.
- Status dan string domain (role, status kepegawaian, status cuti, status kehadiran) saat ini berupa string; gunakan nilai yang sudah ada dan validasi input. Jangan memperkenalkan nilai baru tanpa migration/penyesuaian UI dan test.

### 2.4 Tanggal dan Zona Waktu

- Presensi, shift, hari libur, cutoff, dan jendela waktu harus melalui `JadwalShiftService` dan mengikuti `zona_waktu` jadwal (fallback `config('app.timezone')`); jangan menduplikasi logika waktu di controller/view atau memakai `now()` polos untuk batas waktu presensi.
- `pengaturan_jam_kerja` berisi dua shift global unik (`pagi`, `malam`); `pengaturan_lokasi` tetap singleton `id=1`. Jangan mengasumsikan `pengaturan_jam_kerja` hanya satu baris atau memiliki `id=1`.
- Ketidakonsistenan yang sudah diketahui: `SkorsService`, `tanggal_diajukan`/`tanggal_ditinjau`, serta default tanggal `RekamPresensiController` memakai zona waktu aplikasi. Perbaikan ke arah satu sumber waktu harus dilakukan sadar dan diuji; lihat [KNOWN_ISSUES.md](KNOWN_ISSUES.md).
- Format tanggal tampilan Indonesia memakai `translatedFormat`/`locale('id')` atau `format('d-m-Y')` sesuai pola halaman.

### 2.5 Ekspor dan Data Tidak Tepercaya

- Ekspor CSV admin memakai streaming + BOM + delimiter `;` dan wajib membersihkan nilai teks yang dapat dieksekusi sebagai formula spreadsheet melalui `safeSpreadsheetValue()` sebelum `fputcsv`.
- Di Blade gunakan escaping default `{{ }}`; `{!! !!}` hanya untuk konten tepercaya.
- Di JS, bila memakai `innerHTML`, escape data pengguna terlebih dahulu (contoh `escapeSummary()`). Utamakan `textContent`/DOM API untuk data dinamis baru.

## 3. Blade, CSS, dan JavaScript

### 3.1 Blade

- Layout utama: `resources/views/layouts/dashboard.blade.php` dengan `@yield('title')` dan `@yield('content')`.
- Halaman admin memakai partial di `resources/views/admin/partials/` (`page-intro`, `flash-alerts`, `status-pill`, `pagination`, dll).
- Form wajib `@csrf`; untuk update gunakan `@method('PUT')`.
- Aset dimuat dengan `asset('css/...')` / `asset('js/...')`; **jangan menambahkan `@vite` ke view yang ada** tanpa memigrasikan seluruh aset dan menghapus ketergantungan file statis.
- Tulis teks UI dan atribut aksesibilitas (`label for`, `aria-*`, `role`) berbahasa Indonesia.
- Modal yang sudah ada memakai pola `.simpeka-modal`, `is-open`, `aria-hidden`, dan focus trap di `karyawan-dashboard.js`; pertahankan perilaku fokus dan tombol Escape saat mengubah modal.

### 3.2 CSS

- Gaya diletakkan di file statis per area di `public/css/` (misalnya `dashboard-layout.css`, `karyawan-dashboard.css`, `admin-karyawan.css`, `admin-pengaturan.css`).
- `dashboard-layout.css` mendefinisikan variabel global `:root` (navy, blue, blue-light, background, text, muted, border, white); file lain banyak memakai warna hex langsung. Untuk perubahan visual, ikuti palet biru-navy yang ada dan halaman terkait.
- Font UI adalah Arial/Helvetica sans-serif; halaman login memakai Arial.
- Breakpoint yang lazim: `max-width: 1100px`, `700px`, `600px`, `380px`/`360px`; `karyawan-dashboard.css` menggunakan `min-width: 701px` untuk desktop dan mobile nav fixed di `<=700px`. Uji perubahan di lebar desktop dan ponsel.
- Hindari memformat ulang seluruh file minified satu baris (banyak aturan di `karyawan-dashboard.css`). Edit terarah agar diff tetap dapat ditinjau.
- Jika menambah komponen, pertimbangkan konsistensi token dan pola dari `DESIGN.md`.

### 3.3 JavaScript

- Vanilla JavaScript, tanpa framework, tanpa build. File di `public/js/`: `admin-dashboard.js`, `admin-karyawan.js`, `admin-monitoring-presensi.js`, `karyawan-dashboard.js`.
- Gaya: `const`/`let`, arrow function, `fetch`, `FormData`, `Intl.DateTimeFormat('id-ID', ...)`, event listener langsung.
- Untuk request non-GET: sertakan `X-CSRF-TOKEN` (dari data attribute/meta) dan `Accept: application/json`, lalu tangani `response.ok` serta format error Laravel (`message`, `errors`).
- Jangan menaruh logika bisnis kritis hanya di JS. Presensi tetap divalidasi penuh di server; UI hanya menampilkan ketersediaan tombol.
- Chart.js dimuat dari CDN di halaman dashboard admin (dengan fallback bila gagal dimuat). Jangan menambah CDN baru tanpa pertimbangan keamanan; lihat [SECURITY.md](SECURITY.md).

## 4. Test

- Framework: PHPUnit 12; test di `tests/Feature` dan `tests/Unit`.
- Test fitur memakai database SQLite `:memory:` sesuai `phpunit.xml`; jangan mengarahkan test ke database lokal.
- Pola yang tersedia: factory `PenggunaFactory` dengan state `admin()`, `nonaktif()`; `$this->actingAs($pengguna)`; pengujian route + status + isi database + redirect/error session.
- Nama file mengikuti fitur (`AuthenticationTest`, `KaryawanCutiTest`, `MonitoringPresensiTest`, dst). Tambahkan test di file yang sesuai atau file fitur baru bila cakupannya baru.
- Untuk bugfix, tulis test yang gagal sebelum perbaikan (red-green) dan pastikan seluruh suite tetap lulus.

## 5. Perintah Pemeriksaan

```powershell
# seluruh test
php artisan test

# subset test
php artisan test --filter=AuthenticationTest
php artisan test tests/Feature/PresensiGpsTest.php

# cek gaya kode (Pint default Preset Laravel; tidak mengubah file)
php vendor/bin/pint --test

# perbaiki format otomatis (tinjau diff setelahnya)
php vendor/bin/pint

# status migrasi
php artisan migrate:status
```

- CI (`.github/workflows/tests.yml`) saat ini hanya menjalankan `php artisan test` pada PHP 8.3; tidak ada job Pint atau build frontend.
- Pint belum tercatat sebagai script Composer (`composer.json` hanya menyediakan `setup`, `dev`, `test`, dan script Composer bawaan). Gunakan perintah di atas secara manual.
- Jangan menjalankan `migrate:fresh`, `db:wipe`, atau formatter massal pada file yang tidak terkait tanpa persetujuan.

## 6. Checklist Sebelum Menyatakan Selesai

- [ ] Perilaku baru/diperbaiki memiliki test dan `php artisan test` lulus.
- [ ] Tidak ada data sensitif yang masuk ke source, log, atau output (token, password, isi `.env`).
- [ ] Validasi server, otorisasi role, dan kepemilikan data diperiksa.
- [ ] Perhitungan waktu memakai zona waktu yang benar atau mendokumentasikan penyimpangan yang ada.
- [ ] Konkurensi dipertimbangkan; jangan hanya bergantung pada `lockForUpdate()` di SQLite.
- [ ] Format CSS/JS/Blade konsisten dan halaman diuji di desktop serta mobile.
- [ ] `php vendor/bin/pint --test` bersih untuk file PHP yang diubah.
- [ ] Dokumentasi terkait di `docs/` diperbarui bila perilaku, route, konfigurasi, atau batasan berubah.

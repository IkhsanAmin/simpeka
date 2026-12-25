# Features — SIMPEKA

Dokumen ini memetakan fitur berdasarkan route, controller, view, dan test yang ada. Status **Tersedia** berarti implementasi ditemukan; **Tercakup test** berarti ada test otomatis untuk alur tersebut.

## 1. Ringkasan Status Fitur

| # | Fitur | Aktor | Status | Bukti utama |
|---|---|---|---|---|
| 1 | Login & logout | Semua | Tersedia, tercakup test | `AuthController`, `AuthenticationTest` |
| 2 | Pembatasan akses berbasis role | Semua | Tersedia, tercakup test | `EnsureRole`, `RoleAccessTest` |
| 3 | Penolakan akun nonaktif & pengakhiran sesi | Semua | Tersedia, tercakup test | `AuthController`, `EnsureRole`, `RoleAccessTest` |
| 4 | Dashboard admin real-time dari DB | Admin | Tersedia, tercakup test | `DashboardController@admin`, `DashboardDataTest` |
| 5 | Dashboard karyawan (beranda) | Karyawan | Tersedia, tercakup test | `DashboardController@karyawan`, `DashboardDataTest` |
| 6 | Manajemen karyawan (tambah, detail, ubah) | Admin | Tersedia, tercakup test | `Admin\KaryawanController`, `KaryawanEmploymentStatusTest` |
| 7 | Pencarian & filter karyawan | Admin | Tersedia; filter UI terbatas | `Admin\KaryawanController@index` |
| 8 | Status kepegawaian + riwayat | Admin | Tersedia, tercakup test | `KaryawanController@update`, `KaryawanEmploymentStatusTest` |
| 9 | Skors + aktivasi otomatis | Admin/Sistem | Tersedia, tercakup test | `SkorsService`, `AkhiriSkorsKaryawan`, test |
| 10 | Pengaturan kantor & jam kerja | Admin | Tersedia, tercakup test | `Admin\PengaturanController`, `PengaturanJamKerjaTest` |
| 11 | Presensi masuk berbasis GPS | Karyawan | Tersedia, tercakup test | `PresensiController@masuk`, `PresensiGpsTest` |
| 12 | Presensi pulang berbasis GPS + jendela waktu | Karyawan | Tersedia, tercakup test | `PresensiController@pulang`, `PresensiGpsTest` |
| 13 | Riwayat presensi (5 terakhir) | Karyawan | Tersedia, tercakup test | `DashboardController@karyawan`, `DashboardDataTest` |
| 14 | Pengajuan cuti/izin | Karyawan | Tersedia, tercakup test | `Karyawan\CutiController`, `KaryawanCutiTest` |
| 15 | Persetujuan/penolakan cuti | Admin | Tersedia, tercakup test | `Admin\CutiController`, `KaryawanCutiTest` |
| 16 | Monitoring presensi harian | Admin | Tersedia, tercakup test | `Admin\MonitoringPresensiController`, `MonitoringPresensiTest` |
| 17 | Penetapan Tidak Hadir | Admin | Tersedia, tercakup test | `MonitoringPresensiController@tandaiTidakHadir` |
| 18 | Verifikasi Lupa Presensi Pulang | Admin | Tersedia, tercakup test | `MonitoringPresensiController@verifikasiLupaPulang` |
| 19 | Rekam presensi dengan filter | Admin | Tersedia, tercakup test | `Admin\RekamPresensiController`, `RekamPresensiTest` |
| 20 | Laporan presensi & cuti | Admin | Tersedia, tercakup test | `Admin\LaporanController`, `Laporan*Test` |
| 21 | Ekspor CSV kompatibel Excel | Admin | Tersedia, tercakup test | `LaporanController@export`, `@exportCuti` |
| 22 | Detail karyawan (semua riwayat) | Admin | Tersedia, tercakup test | `KaryawanController@show` |
| 23 | Modal tambah/ubah/detail karyawan | Admin | Tersedia; belum ada test browser | `admin-karyawan.js`, view |
| 24 | Pemeriksaan lokasi manual di halaman presensi | Karyawan | Tersedia; JS tidak diuji otomatis | `karyawan-dashboard.js` |
| 25 | Modal konfirmasi pengajuan cuti | Karyawan | Tersedia; JS tidak diuji otomatis | `karyawan-dashboard.js` |

## 2. Detail Fitur dan Alur

### 2.1 Autentikasi

- **Login** (`GET /login`, `POST /login`): email + password, validasi format, rate limit 5 percobaan gagal per 60 detik per kombinasi email+IP, pengecekan `status_akun = Aktif`, role harus `admin`/`karyawan`, regenerasi session.
- **Logout** (`POST /logout`): invalidasi session dan regenerasi token CSRF; hanya untuk user terautentikasi.
- **Tidak tersedia:** registrasi mandiri, lupa password, verifikasi email, 2FA.
- Hak akses: guest hanya login; user terautentikasi sesuai role.
- Detail: [AUTHENTICATION.md](AUTHENTICATION.md).

### 2.2 Dashboard

**Admin** (`GET /admin/dashboard`):
- Jumlah karyawan aktif & akun nonaktif.
- Presensi masuk hari ini, terlambat hari ini, tidak hadir hari ini, cuti menunggu.
- Grafik batang 7 hari (jumlah presensi masuk per hari).
- 5 cuti terbaru, 5 karyawan terbaru, 8 presensi terbaru hari ini.
- "Hari ini" mengikuti zona waktu dari `pengaturan_jam_kerja` (fallback `config('app.timezone')`).

**Karyawan** (`GET /karyawan/dashboard`, `/presensi`, `/riwayat`, `/cuti`):
- Satu view (`karyawan/dashboard.blade.php`) dengan konten berbeda per route.
- Beranda: status presensi hari ini, jam masuk/pulang, total presensi, jumlah cuti menunggu, tombol menuju presensi.
- Presensi: jam live, status lokasi, info shift, tombol presensi masuk / ketersediaan tombol pulang, modal hasil.
- Riwayat: 5 presensi terbaru milik sendiri (tanggal, jam, status, verifikator jika lupa pulang).
- Cuti: cuti yang sedang berlangsung, form pengajuan, 3 riwayat cuti terbaru.

### 2.3 Manajemen Karyawan (Admin)

- **Daftar** (`GET /admin/karyawan`): pencarian `search` pada `nama`, `email`, `jabatan`, `no_telp`; filter `status_akun` (Aktif/Nonaktif) di form; controller juga menerima filter `status_kepegawaian` (5 nilai) melalui query string meskipun belum ada kontrol di form; pagination 10; ringkasan total/aktif/nonaktif.
- **Tambah** (`GET /admin/karyawan/create`, `POST /admin/karyawan`): modal di halaman index atau halaman terpisah; field nama, jabatan, no_telp, email, password (min 8). Role dipaksa `karyawan`, `status_akun = Aktif`, `status_kepegawaian = Aktif`; dibuat riwayat status awal "Akun karyawan dibuat."
- **Detail** (`GET /admin/karyawan/{id}`): data singkat, jumlah presensi/cuti, riwayat status kepegawaian, 30 presensi terbaru, 30 cuti terbaru, seluruh riwayat skors; dibuka sebagai modal lewat `?modal=1` atau halaman penuh.
- **Ubah** (`GET /admin/karyawan/{id}/edit`, `PUT /admin/karyawan/{id}`): nama, jabatan, no_telp, email unik, status kepegawaian (+ field kondisional), password opsional min 8. Role tidak dapat diubah dari form; `status_akun` diturunkan otomatis: `Aktif` hanya jika status kepegawaian `Aktif`.
- **Tidak ada hapus karyawan**; penonaktifan lewat status.
- Hanya target dengan `role = karyawan` yang dapat diakses melalui route karyawan; admin lain → 404.

#### Aturan status kepegawaian

| Status | Field wajib | Efek |
|---|---|---|
| `Aktif` | — | `status_akun = Aktif`; detail keluar/skors dikosongkan |
| `Skors` | `tanggal_mulai_skors`, `tanggal_akhir_skors` (≥ mulai), `alasan_skors` | `status_akun = Nonaktif`; membuat/memperbarui baris `riwayat_skors` terakhir |
| `Resign` | `tanggal_keluar` (≤ hari ini), `alasan_keluar` | `status_akun = Nonaktif`; detail skors dikosongkan |
| `Diberhentikan` | sama seperti Resign | sama |
| `Kontrak Berakhir` | sama seperti Resign | sama |

Setiap perubahan status kepegawaian mencatat `riwayat_status_kepegawaian` (`diubah_oleh = auth()->id()`). Jika status tetap `Skors` saat update, baris riwayat skors terakhir di-update (bukan duplikat).

### 2.4 Skors Otomatis

- Scheduler `karyawan:akhiri-skors` harian 00:05.
- Fallback dijalankan saat login dan saat admin membuka daftar karyawan.
- Aktivasi bila `tanggal_akhir_skors < hari ini` (H+1), mengubah status ke `Aktif` dan akun `Aktif`, serta mencatat riwayat dengan keterangan tanggal dan `diubah_oleh = null`.
- Idempotent: pemanggilan berulang tidak membuat riwayat ganda.

### 2.5 Pengaturan Kantor

- Satu halaman `GET /admin/pengaturan`, simpan `PUT /admin/pengaturan`.
- Validasi: nama lokasi (≤100), lat (-90..90), lng (-180..180), radius 10–1000 m, nama pengaturan, `jam_masuk` format H:i, `jam_pulang` setelah `jam_masuk`, batas pulang 1–360 menit, toleransi 0–180 menit, zona waktu valid (UI: Asia/Jakarta, Asia/Makassar, Asia/Jayapura), hari kerja array unik 1–7 minimal 1.
- `updateOrCreate(['id' => 1])` untuk lokasi dan jam kerja dalam satu transaksi.

### 2.6 Presensi

**Masuk** (`POST /karyawan/presensi/masuk`, JSON):
1. Validasi `latitude` (-90..90), `longitude` (-180..180).
2. Lokasi kantor harus ada dan koordinat terisi.
3. Hitung jarak Haversine; tolak jika > `radius_meter`.
4. Pengaturan jam kerja harus ada.
5. Tolak jika hari ini bukan hari kerja (`hari_kerja`).
6. Tolak jika waktu sekarang < `jam_masuk`.
7. Tolak jika sudah ada presensi hari ini (pengguna+tanggal).
8. Hitung `menit_terlambat` = selisih menit dari `jam_masuk + toleransi_menit` (0 jika belum lewat).
9. Simpan status `Terlambat` bila menit > 0, selain itu `Hadir`; koordinat masuk disimpan.

**Pulang** (`POST /karyawan/presensi/pulang`, JSON):
1. Validasi koordinat dan radius yang sama.
2. Harus ada presensi masuk hari ini.
3. Tolak jika sekarang < `jam_pulang`.
4. Tolak jika sekarang ≥ `jam_pulang + batas_presensi_pulang_menit`.
5. Update atomik hanya jika `waktu_pulang IS NULL` (request kedua ditolak).
6. Simpan koordinat pulang.

**Tampilan:** waktu server, zona waktu jadwal, jam digital live (diperbarui tiap detik dari offset server), pratinjau jarak di browser, tombol pulang muncul otomatis saat jendela waktu masuk; reload saat jendela berakhir.

### 2.7 Monitoring Presensi (Admin)

- Halaman `GET /admin/monitoring-presensi` menampilkan tanggal hari ini (format Indonesia), ringkasan total/terlambat/belum pulang, dan daftar presensi hari ini.
- **Perlu Verifikasi:** daftar karyawan role `karyawan`, `status_akun= Aktif`, `status_kepegawaian = Aktif`, belum punya presensi hari ini, tidak punya cuti `Disetujui` yang mencakup hari ini; muncul hanya jika hari kerja dan waktu ≥ batas presensi pulang. Jika ada cuti `Menunggu` yang mencakup hari ini, baris tetap muncul dengan catatan menunggu keputusan dan tombol Tidak Hadir tidak ditampilkan.
- **Tetapkan Tidak Hadir** (`POST /admin/monitoring-presensi/{pengguna}/tidak-hadir`): validasi target karyawan aktif, hari kerja, sudah lewat batas presensi pulang, belum ada presensi, tidak ada cuti disetujui, tidak ada cuti menunggu; membuat record presensi `waktu_masuk = NULL`, status `Tidak Hadir`, `menit_terlambat = 0`, mengisi `diverifikasi_oleh`, `diverifikasi_pada`, `catatan_verifikasi`.
- **Belum Presensi Pulang:** daftar presensi hari ini yang sudah masuk, belum pulang, status bukan `Tidak Hadir`/`Lupa Presensi Pulang`, muncul setelah batas presensi pulang.
- **Verifikasi Lupa Pulang** (`POST /admin/monitoring-presensi/{presensi}/verifikasi-lupa-pulang`): hanya untuk record hari ini yang memenuhi syarat; mengubah status menjadi `Lupa Presensi Pulang`, simpan verifikator, waktu, catatan; `waktu_pulang` tetap kosong. Verifikasi ganda ditolak.

### 2.8 Cuti/Izin

- **Karyawan mengajukan** (`POST /karyawan/cuti`): jenis (`Cuti tahunan`, `Izin`, `Sakit`, `Keperluan mendesak`), `tanggal_mulai ≥ hari ini`, `tanggal_selesai ≥ tanggal_mulai`, alasan 5–2000 karakter. Transaksi mengunci baris karyawan lalu menolak bila bentrok dengan cuti miliknya berstatus `Menunggu`/`Disetujui`. Status awal `Menunggu`, `tanggal_diajukan = now()`.
- **Admin meninjau** (`PUT /admin/cuti/{cuti}/status`): hanya cuti berstatus `Menunggu`; input `status` (`Disetujui`/`Ditolak`) dan `catatan_admin` (≤5000). Transaksi mengunci baris karyawan lalu cuti, memastikan masih `Menunggu`, menyimpan peninjau dan waktu tinjau. Cuti yang sudah ditinjau tidak dapat diubah.
- Karyawan melihat cuti berlangsung (Disetujui yang mencakup hari ini) dan sisa hari, serta 3 riwayat terbaru dengan catatan admin.
- Tidak ada kuota/saldo cuti dan tidak ada pembatalan pengajuan.

### 2.9 Rekam Presensi (Admin)

- `GET /admin/rekam-presensi`: filter karyawan, `tanggal_mulai`, `tanggal_selesai` (default awal bulan s.d. hari ini); ringkasan total, hadir (waktu_masuk terisi), terlambat, tidak hadir, total menit terlambat; pagination 15; menampilkan verifikator, waktu, dan catatan verifikasi.

### 2.10 Laporan dan Ekspor

- **Laporan presensi** (`GET /admin/laporan`): filter tanggal presensi, karyawan; ringkasan total/hadir/terlambat; pagination 15; kolom verifikator & catatan.
- **Laporan cuti** (`GET /admin/laporan/cuti`): filter tanggal pengajuan, karyawan, status; ringkasan total/menunggu/disetujui/ditolak; pagination 15.
- **Ekspor CSV** (`GET /admin/laporan/export`, `/admin/laporan/cuti/export`): UTF-8 BOM, delimiter `;`, `chunk(500)`, nama file bertimestamp; nilai teks yang diawali karakter formula spreadsheet diberi prefix `'` untuk mencegah CSV injection; cache filter tervalidasi.
- Filter tidak valid (tanggal salah, karyawan tidak ada, status tidak dikenal) mengembalikan error validasi.

### 2.11 Navigasi UI dan Lain-lain

- Sidebar admin: Dashboard, Monitoring Presensi, Rekam Presensi, Data Karyawan, Pengajuan Cuti, Pengaturan Kantor, Laporan, Keluar.
- Header karyawan: nama + tombol Logout; navigasi bawah/atas: Beranda, Presensi, Riwayat, Cuti.
- Konfirmasi logout dan aksi verifikasi admin memakai `confirm()` browser.

## 3. Matriks Hak Akses

| Resource / Aksi | Guest | Karyawan | Admin |
|---|---|---|---|
| Halaman login & proses login | Ya | Redirect (guest middleware) | Redirect |
| Logout | Tidak (redirect) | Ya | Ya |
| `/admin/*` (dashboard, monitoring, rekam, karyawan, cuti, laporan, pengaturan) | Redirect login | 403 | Ya |
| `/karyawan/dashboard`, `/presensi`, `/riwayat`, `/cuti` (GET) | Redirect login | Ya | 403 |
| `POST /karyawan/cuti` | Redirect login | Ya | 403 |
| `POST /karyawan/presensi/masuk`, `/pulang` | Redirect login (419/redirect) | Ya | 403 |
| `POST/PUT` endpoint admin (tambah/ubah karyawan, cuti, monitoring, pengaturan) | Redirect login | 403 | Ya |
| Resource karyawan milik orang lain | — | Tidak relevan (query memakai `auth()->user()->id`) | Hanya target `role=karyawan` |

## 4. Fitur yang Belum Tersedia / Belum Diverifikasi

| Fitur | Status | Catatan |
|---|---|---|
| Registrasi akun | Belum tersedia | Akun hanya dibuat admin |
| Lupa/reset password | Belum tersedia | Tabel `password_reset_tokens` ada tetapi tidak ada route/controller |
| Ganti password sendiri (karyawan) | Belum tersedia | Hanya admin yang dapat mengganti password karyawan |
| Kelola admin tambahan | Belum tersedia | Admin awal via CLI; tidak ada UI |
| Notifikasi email/WhatsApp | Belum tersedia | Mailer lokal `log` |
| API publik/token | Belum tersedia | Tidak ada `routes/api.php` |
| PWA/offline | Belum tersedia | Tidak ada manifest/service worker |
| Laporan PDF / XLSX | Belum tersedia | Hanya CSV |
| Kuota cuti, lembur, koreksi presensi karyawan, QR | Belum tersedia | Tidak ditemukan pada kode |
| Filter `status_kepegawaian` di UI daftar karyawan | Sebagian | Backend menerima; form belum menyediakan kontrol |
| Integrasi pembayaran/storage cloud | Tidak relevan | Di luar kebutuhan yang terlihat |

Referensi implementasi: `routes/web.php`, `app/Http/Controllers/`, `resources/views/`, `tests/Feature/`.

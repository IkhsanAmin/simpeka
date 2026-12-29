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
| 10 | Pengaturan kantor & jadwal shift Pagi/Malam | Admin | Tersedia, tercakup test | `Admin\PengaturanController`, `JadwalShiftService`, `PengaturanJamKerjaTest` |
| 11 | Presensi masuk berbasis GPS | Karyawan | Tersedia, tercakup test | `PresensiController@masuk`, `PresensiGpsTest` |
| 12 | Presensi pulang berbasis GPS + jendela waktu | Karyawan | Tersedia, tercakup test | `PresensiController@pulang`, `PresensiGpsTest` |
| 13 | Riwayat presensi (5 terakhir) | Karyawan | Tersedia, tercakup test | `DashboardController@karyawan`, `DashboardDataTest` |
| 14 | Pengajuan cuti/izin | Karyawan | Tersedia, tercakup test | `Karyawan\CutiController`, `KaryawanCutiTest` |
| 15 | Persetujuan/penolakan cuti | Admin | Tersedia, tercakup test | `Admin\CutiController`, `KaryawanCutiTest` |
| 16 | Monitoring presensi harian (dengan info shift) | Admin | Tersedia, tercakup test | `Admin\MonitoringPresensiController`, `MonitoringPresensiTest`, `ShiftMonitoringTest` |
| 17 | Penetapan Tidak Hadir setelah shift terakhir selesai | Admin | Tersedia, tercakup test | `MonitoringPresensiController@tandaiTidakHadir`, `ShiftMonitoringTest` |
| 18 | Verifikasi Lupa Presensi Pulang per shift | Admin | Tersedia, tercakup test | `MonitoringPresensiController@verifikasiLupaPulang`, `ShiftMonitoringTest` |
| 19 | Rekam presensi dengan filter dan kolom shift | Admin | Tersedia, tercakup test | `Admin\RekamPresensiController`, `RekamPresensiTest` |
| 20 | Laporan presensi (filter shift) & cuti | Admin | Tersedia, tercakup test | `Admin\LaporanController`, `LaporanPresensiTest` |
| 21 | Ekspor CSV & Excel (.xlsx) untuk presensi dan cuti | Admin | Tersedia, tercakup test | `LaporanController@export`, `@exportXlsx`, `@exportCuti`, `@exportCutiXlsx`, `LaporanPresensiTest` |
| 22 | Detail karyawan (semua riwayat) | Admin | Tersedia, tercakup test | `KaryawanController@show` |
| 23 | Modal tambah/ubah/detail karyawan | Admin | Tersedia; belum ada test browser | `admin-karyawan.js`, view |
| 24 | Pemeriksaan lokasi manual di halaman presensi | Karyawan | Tersedia; JS tidak diuji otomatis | `karyawan-dashboard.js` |
| 25 | Modal konfirmasi pengajuan cuti | Karyawan | Tersedia; JS tidak diuji otomatis | `karyawan-dashboard.js` |
| 26 | Shift Pagi/Malam otomatis berulang | Admin/Sistem | Tersedia, tercakup test | `JadwalShiftService`, `ShiftAttendanceTest` |
| 27 | Hari libur terjadwal (tambah/hapus) | Admin | Tersedia, tercakup test | `Admin\HariLiburController`, `HariLiburTest` |
| 28 | Tutup/buka kembali presensi hari ini | Admin | Tersedia, tercakup test | `HariLiburController@tutupHariIni`, `@bukaHariIni`, `HariLiburTest` |
| 29 | Info shift berjalan/berikutnya di dashboard | Admin/Karyawan | Tersedia, tercakup test | `DashboardController`, `ShiftMonitoringTest` |
| 30 | Banner hari libur & penolakan presensi pada libur | Admin/Karyawan | Tersedia, tercakup test | `DashboardController`, `PresensiController`, `HariLiburTest` |
| 31 | Biodata karyawan (NIK, Jenis Kelamin, Alamat) | Admin | Tersedia, tercakup test | `KaryawanController`, `KaryawanEmploymentStatusTest` |
| 32 | Captcha gambar internal pada login | Semua | Tersedia, tercakup test | `AuthController@showCaptcha`, `AuthenticationTest` |
| 33 | Placeholder radius presensi | Admin | Tersedia | `resources/views/admin/pengaturan/index.blade.php` |
| 34 | Jatah cuti tahunan & sisa jatah | Admin/Karyawan | Tersedia, tercakup test | `JatahCutiService`, `JatahCutiTest` |

## 2. Detail Fitur dan Alur

### 2.1 Autentikasi

- **Login** (`GET /login`, `POST /login`): email + password, captcha gambar internal (6 karakter alfanumerik, session TTL 300 detik, single-use, case-insensitive), validasi format, rate limit 5 percobaan gagal per 60 detik per kombinasi email+IP, pengecekan `status_akun = Aktif`, role harus `admin`/`karyawan`, regenerasi session.
- **Captcha** (`GET /captcha`): Menghasilkan gambar PNG captcha dengan PHP GD (170×52px, 6 karakter acak, noise dan garis), kode disimpan di session dengan batas waktu 5 menit.
- **Logout** (`POST /logout`): invalidasi session dan regenerasi token CSRF; hanya untuk user terautentikasi.
- **Tidak tersedia:** registrasi mandiri, lupa password, verifikasi email, 2FA.
- Hak akses: guest hanya login; user terautentikasi sesuai role.
- Detail: [AUTHENTICATION.md](AUTHENTICATION.md).

### 2.2 Dashboard

**Admin** (`GET /admin/dashboard`):
- Jumlah karyawan aktif & akun nonaktif.
- Presensi masuk hari ini, terlambat hari ini, tidak hadir hari ini, cuti menunggu.
- Grafik batang 7 hari (jumlah presensi masuk per hari).
- 5 cuti terbaru, 5 karyawan terbaru, 8 presensi terbaru hari ini dengan kolom Shift.
- Panel kontrol presensi: info shift yang sedang beroperasi/berikutnya, tombol **Tutup Presensi Hari Ini** (konfirmasi), atau **Buka Kembali Presensi Hari Ini** saat hari ini libur.
- Banner hari libur dan flash alert `warning`/`error` ditampilkan bila relevan.
- "Hari ini" mengikuti `zona_waktu` dari jadwal shift (fallback `config('app.timezone')`, terutama jadwal `pagi`).

**Karyawan** (`GET /karyawan/dashboard`, `/presensi`, `/riwayat`, `/cuti`):
- Satu view (`karyawan/dashboard.blade.php`) dengan konten berbeda per route.
- Beranda: status presensi hari ini, jam masuk/pulang, total presensi, jumlah cuti menunggu, tombol menuju presensi, info shift berjalan/berikutnya, dan banner libur.
- Presensi: jam live, status lokasi, info shift masuk yang tersedia, tombol presensi masuk / ketersediaan tombol pulang sesuai jendela shift pada record hari ini, modal hasil.
- Riwayat: 5 presensi terbaru milik sendiri (tanggal, jam, status, verifikator jika lupa pulang).
- Cuti: cuti yang sedang berlangsung, form pengajuan, 3 riwayat cuti terbaru.

### 2.3 Manajemen Karyawan (Admin)

- **Daftar** (`GET /admin/karyawan`): pencarian `search` pada `nama`, `email`, `jabatan`, `no_telp`; filter `status_akun` (Aktif/Nonaktif) di form; controller juga menerima filter `status_kepegawaian` (5 nilai) melalui query string meskipun belum ada kontrol di form; pagination 10; ringkasan total/aktif/nonaktif. Kolom nomor telepon tidak ditampilkan di tabel daftar (hanya di detail).
- **Tambah** (`GET /admin/karyawan/create`, `POST /admin/karyawan`): modal di halaman index atau halaman terpisah; field wajib: nama, NIK (16 digit, unik), jenis kelamin (Laki-laki/Perempuan), alamat tempat tinggal (maks 500 karakter), email, password (min 8); field opsional: jabatan, no_telp. Role dipaksa `karyawan`, `status_akun = Aktif`, `status_kepegawaian = Aktif`; dibuat riwayat status awal "Akun karyawan dibuat."
- **Detail** (`GET /admin/karyawan/{id}`): data singkat, panel biodata karyawan sensitif (NIK, jenis kelamin, nomor telepon, alamat tempat tinggal - hanya tampil di halaman detail), jumlah presensi/cuti, riwayat status kepegawaian, 30 presensi terbaru, 30 cuti terbaru, seluruh riwayat skors; dibuka sebagai modal lewat `?modal=1` atau halaman penuh.
- **Ubah** (`GET /admin/karyawan/{id}/edit`, `PUT /admin/karyawan/{id}`): nama, NIK (16 digit, unik, wajib), jenis kelamin (wajib), alamat (wajib), jabatan, no_telp, email unik, status kepegawaian (+ field kondisional), password opsional min 8. Role tidak dapat diubah dari form; `status_akun` diturunkan otomatis: `Aktif` hanya jika status kepegawaian `Aktif`. Biodata wajib diisi untuk data lama yang belum memiliki NIK/jenis kelamin/alamat.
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

### 2.5 Pengaturan Kantor, Shift, dan Hari Libur

- Satu halaman `GET /admin/pengaturan`, simpan `PUT /admin/pengaturan`.
- Halaman memuat lokasi kantor (dengan placeholder "Masukkan batas radius presensi (maksimal 1000 Meter)" pada input radius), **kartu shift yang dapat diklik** (**Pagi**/**Malam**), form jadwal shift terpilih, ringkasan kedua shift, jatah cuti tahunan, daftar hari libur, dan tombol tutup presensi hari ini. Kartu shift adalah tautan ke `?shift=pagi|malam` (kartu terpilih memakai `aria-current="true"`); nilai tidak dikenal kembali ke `pagi`.
- Kartu shift hanya memilih jadwal untuk diedit, bukan mengaktifkan/menonaktifkan shift; tidak ada dropdown pemilih shift dan tidak ada tombol buka presensi harian untuk shift.
- Default shift:
  - `pagi`: `08:00–15:00`, toleransi 15 menit, batas pulang 30 menit.
  - `malam`: `16:00–22:00`, toleransi 15 menit, batas pulang 30 menit.
  - Keduanya default hari kerja Senin–Jumat `[1,2,3,4,5]`, zona `Asia/Jakarta`, dan dapat diedit per shift.
- Validasi: `jenis_shift` `pagi|malam`; nama lokasi (≤100); lat (-90..90); lng (-180..180); radius 10–1000 m; `jatah_cuti_tahunan` integer 0–365 (default 12); nama pengaturan; `jam_masuk`/`jam_pulang` format `H:i`; `jam_pulang` setelah `jam_masuk`; batas pulang 1–360 menit; toleransi 0–180 menit; zona waktu valid (UI: Asia/Jakarta, Asia/Makassar, Asia/Jayapura); `hari_kerja` array unik hari ISO 1–7 minimal 1.
- **Batas tengah malam:** `jam_pulang + batas_presensi_pulang_menit` tidak boleh melewati 1440 menit (00:00); shift tidak boleh melewati tengah malam.
- **Tidak tumpang tindih:** jendela operasional `[jam_masuk, jam_pulang + batas_presensi_pulang_menit)` pada hari kerja yang sama tidak boleh beririsan dengan shift lain. Dengan default, jendela operasional Pagi `08:00–15:30` dan Malam `16:00–22:30`; presensi masuk sendiri ditutup tepat pada `jam_pulang` sehingga ada jeda `15:30–16:00`.
- **Efek langsung edit jadwal:** admin boleh mengubah jadwal kapan saja, termasuk saat shift berjalan. Controller mengembalikan peringatan bila shift yang diedit sedang beroperasi. Request berikutnya langsung memakai jadwal terbaru (tanpa cron); `waktu_masuk`, `waktu_pulang`, dan `menit_terlambat` record lama tidak dihitung ulang; batas verifikasi lupa pulang mengikuti jadwal terbaru shift record tersebut. Karyawan yang sudah masuk tetap dapat menyelesaikan pulang meski hari kerjanya diubah.
- Dalam satu transaksi: `updateOrCreate(['id' => 1])` untuk lokasi (termasuk `jatah_cuti_tahunan`), `updateOrCreate(['jenis_shift' => $jenis])` untuk shift yang disimpan, `firstOrCreate` shift lain dengan default bila belum ada, lalu menyamakan `zona_waktu` semua shift dengan zona yang disubmit.
- **Hari libur terjadwal** (`POST /admin/hari-libur`): `tanggal` wajib date, hari ini atau setelahnya menurut zona kantor, unik; `nama` wajib string ≤100. `DELETE /admin/hari-libur/{hariLibur}` menghapusnya.
- **Tutup presensi hari ini** (`POST /admin/presensi/tutup-hari-ini`): idempoten; membuat hari libur tanggal hari ini bernama `Presensi ditutup hari ini` bila belum ada. Bila sudah ada catatan presensi hari ini, respons menyertakan peringatan jumlah record; record lama tidak dihapus.
- **Buka kembali presensi hari ini** (`DELETE /admin/presensi/buka-hari-ini`): menghapus hari libur tanggal hari ini bila ada; sukses idempoten bila tidak ada.
- **Efek hari libur:** tanggal tersebut tidak memiliki shift aktif; presensi masuk dan pulang ditolak; monitoring menyembunyikan daftar Tidak Hadir dan verifikasi lupa pulang; dashboard menampilkan banner/informasi libur. Hari libur hanya berlaku untuk tanggalnya; hari kerja berikutnya jadwal berjalan otomatis. Tidak ada kalender libur nasional otomatis.
- Migration lama yang hanya memiliki satu jadwal tidak otomatis membuat `malam`; shift `malam` default dibuat saat admin menyimpan Pengaturan Kantor.

### 2.6 Presensi

**Masuk** (`POST /karyawan/presensi/masuk`, JSON):
1. Validasi `latitude` (-90..90), `longitude` (-180..180).
2. Lokasi kantor harus ada dan koordinat terisi; hitung jarak Haversine, tolak jika > `radius_meter`.
3. Tolak jika tanggal hari ini terdaftar di `hari_libur`.
4. Minimal satu jadwal shift harus ada.
5. Tolak jika sudah ada presensi milik pengguna pada tanggal hari ini (`pengguna_id` + `tanggal`), termasuk record `Tidak Hadir`; satu karyawan hanya satu presensi per hari dan tidak bisa dua shift.
6. Pilih shift otomatis dari shift yang bekerja pada hari ini: harus `jam_masuk ≤ waktu sekarang < jam_pulang`. Bila tidak ada shift yang menerima: hari bukan hari kerja untuk shift mana pun → pesan bukan hari kerja; masih sebelum shift berikutnya → info jam buka shift berikutnya; setelah shift terakhir ditutup → pesan presensi masuk sudah ditutup.
7. Hitung `menit_terlambat` = selisih menit dari `jam_masuk + toleransi_menit` (0 jika belum lewat). Simpan status `Terlambat` bila menit > 0, selain itu `Hadir`; simpan `pengaturan_jam_kerja_id`, `jenis_shift`, waktu masuk (zona kantor), dan koordinat masuk.
8. Respons JSON berisi `message`, `waktu`, `status`, `menit_terlambat`, dan `shift`.

**Pulang** (`POST /karyawan/presensi/pulang`, JSON):
1. Validasi koordinat dan radius yang sama.
2. Tolak jika tanggal hari ini terdaftar di `hari_libur` (termasuk bila karyawan sudah masuk sebelum presensi ditutup).
3. Harus ada presensi milik pengguna pada tanggal hari ini.
4. Ambil jadwal shift dari `presensi.jenis_shift` (fallback ke relasi `pengaturan_jam_kerja`); tolak bila jadwal tidak ditemukan.
5. Tolak jika sekarang < `jam_pulang` shift; tolak jika sekarang ≥ `jam_pulang + batas_presensi_pulang_menit` shift.
6. Update atomik hanya jika `waktu_pulang IS NULL` (request kedua ditolak); simpan waktu pulang dan koordinat pulang.
- Zona waktu diambil dari jadwal `pagi` (fallback jadwal apa pun, lalu `config('app.timezone')`); semua shift berbagi zona yang sama.

**Tampilan:** waktu server, zona waktu jadwal, jam digital live (diperbarui tiap detik dari offset server), pratinjau jarak di browser, info shift dan ketersediaan presensi, tombol pulang muncul otomatis saat jendela shift record masuk; halaman menyesuaikan diri setelah refresh (validasi server tetap sumber kebenaran).

### 2.7 Monitoring Presensi (Admin)

- Halaman `GET /admin/monitoring-presensi` menampilkan tanggal hari ini (format Indonesia), ringkasan total/terlambat/belum pulang, info shift hari ini, batas akhir hari, banner bila hari ini libur, dan daftar presensi hari ini dengan kolom shift.
- Pada hari libur, daftar **Perlu Verifikasi** dan verifikasi lupa pulang tidak ditampilkan; tombol penetapan/verifikasi juga ditolak server.
- **Perlu Verifikasi (tidak hadir):** daftar karyawan role `karyawan` aktif (`status_akun= Aktif`, `status_kepegawaian = Aktif`), belum punya presensi hari ini, tidak punya cuti `Disetujui` yang mencakup hari ini; muncul hanya jika hari ini hari kerja (bukan libur) dan waktu ≥ batas akhir shift terakhir hari ini (`shiftTerakhir.jam_pulang + batas`, default Malam `22:30`). Jika ada cuti `Menunggu` yang mencakup hari ini, baris tetap muncul dengan catatan menunggu keputusan dan tombol Tidak Hadir tidak ditampilkan.
- **Tetapkan Tidak Hadir** (`POST /admin/monitoring-presensi/{pengguna}/tidak-hadir`): validasi target karyawan aktif, bukan hari libur, minimal satu jadwal ada, tanggal ini hari kerja, waktu ≥ batas shift terakhir (default `22:30`), belum ada presensi, tidak ada cuti disetujui/menunggu; membuat record dengan `pengaturan_jam_kerja_id = shiftTerakhir.id`, `jenis_shift = NULL`, `waktu_masuk = NULL`, status `Tidak Hadir`, `menit_terlambat = 0`, `diverifikasi_oleh`, `diverifikasi_pada`, `catatan_verifikasi`. Record ditampilkan sebagai `Tanpa shift` dan hanya cocok dengan filter laporan `Semua shift`.
- **Belum Presensi Pulang / lupa pulang:** record hari ini yang sudah masuk, belum pulang, status bukan `Tidak Hadir`/`Lupa Presensi Pulang`; verifikasi tersedia per record setelah `jam_pulang + batas` shift record tersebut (Pagi dapat diverifikasi mulai `15:30`, Malam mulai `22:30`).
- **Verifikasi Lupa Pulang** (`POST /admin/monitoring-presensi/{presensi}/verifikasi-lupa-pulang`): hanya untuk record tanggal hari ini, punya `waktu_masuk`, belum punya `waktu_pulang`, status bukan `Tidak Hadir`/`Lupa Presensi Pulang`, bukan hari libur, jadwal ditemukan, dan waktu ≥ batas pulang shift record. Mengubah status menjadi `Lupa Presensi Pulang`, simpan verifikator, waktu, catatan; `waktu_pulang` tetap kosong. Verifikasi ganda ditolak.

### 2.8 Cuti/Izin

- **Karyawan mengajukan** (`POST /karyawan/cuti`): jenis (`Cuti tahunan`, `Izin`, `Sakit`, `Keperluan mendesak`), `tanggal_mulai ≥ hari ini`, `tanggal_selesai ≥ tanggal_mulai`, alasan 5–2000 karakter. Transaksi mengunci baris karyawan lalu menolak bila bentrok dengan cuti miliknya berstatus `Menunggu`/`Disetujui`. Status awal `Menunggu`, `tanggal_diajukan = now()`.
- **Kuota cuti tahunan:** `pengaturan_lokasi.jatah_cuti_tahunan` (default 12) dibagi per karyawan per tahun kalender. Hanya `Cuti tahunan` berstatus `Menunggu`/`Disetujui` yang mengurangi kuota; `Ditolak` tidak. Penghitungan memakai **hari kerja efektif**: tanggal dihitung bila minimal satu shift bekerja pada hari ISO tersebut dan tanggal bukan `hari_libur`; bila belum ada `pengaturan_jam_kerja`, fallback Senin–Jumat. `Izin`, `Sakit`, dan `Keperluan mendesak` tidak dibatasi dan tidak mengurangi kuota.
- **Validasi kuota:** `Cuti tahunan` ditolak bila rentang tidak punya hari kerja efektif atau jumlah hari efektif per tahun kalender melebihi sisa kuota tahun tersebut. Cuti lintas tahun dicek per tahun kalender. Pengajuan `Cuti tahunan` berstatus `Menunggu` langsung memakai kuota.
- **Admin meninjau** (`PUT /admin/cuti/{cuti}/status`): hanya cuti berstatus `Menunggu`; input `status` (`Disetujui`/`Ditolak`) dan `catatan_admin` (≤5000). Transaksi mengunci baris karyawan lalu cuti, memastikan masih `Menunggu`, menyimpan peninjau dan waktu tinjau. Cuti yang sudah ditinjau tidak dapat diubah.
- Karyawan melihat kartu **Sisa jatah cuti** di beranda dan halaman cuti (tahun berjalan, terpakai, sisa), cuti berlangsung tanpa hitung mundur sisa hari, catatan bahwa hanya Cuti tahunan yang mengurangi kuota, serta 3 riwayat terbaru dengan catatan admin. Admin melihat sisa jatah pada detail karyawan dan daftar pengajuan cuti.
- Tidak ada saldo/kuota lintas tahun (carry-over), pembatalan pengajuan, atau lampiran bukti.

### 2.9 Rekam Presensi (Admin)

- `GET /admin/rekam-presensi`: filter karyawan, `tanggal_mulai`, `tanggal_selesai` (default awal bulan s.d. hari ini); ringkasan total, hadir (waktu_masuk terisi), terlambat, tidak hadir, total menit terlambat; pagination 15; menampilkan kolom **Shift** (`Pagi`/`Malam`/`Tanpa shift`), verifikator, waktu, dan catatan verifikasi.

### 2.10 Laporan dan Ekspor

- **Laporan presensi** (`GET /admin/laporan`): filter tanggal presensi, karyawan, dan **shift** (`semua`, `pagi`, `malam`; default `semua`); ringkasan total/hadir/terlambat mengikuti filter shift; pagination 15; kolom Shift, verifikator, dan catatan. Filter `pagi`/`malam` hanya mencocokkan `jenis_shift` tersebut; record `Tidak Hadir` tanpa shift hanya muncul pada `semua`.
- **Laporan cuti** (`GET /admin/laporan/cuti`): filter tanggal pengajuan, karyawan, status; ringkasan total/menunggu/disetujui/ditolak; pagination 15.
- **Ekspor CSV** (`GET /admin/laporan/export`, `/admin/laporan/cuti/export`): UTF-8 BOM, delimiter `;`, `chunk(500)`, nama file bertimestamp; nilai teks yang diawali karakter formula spreadsheet diberi prefix `'` untuk mencegah CSV injection; cache filter tervalidasi. CSV presensi memuat kolom `Shift` dan menghormati filter shift yang sama dengan halaman laporan.
- Filter tidak valid (tanggal salah, karyawan tidak ada, status/shift tidak dikenal) mengembalikan error validasi.

### 2.11 Navigasi UI dan Lain-lain

- Sidebar admin: Dashboard, Monitoring Presensi, Rekam Presensi, Data Karyawan, Pengajuan Cuti, Pengaturan Kantor, Laporan, Keluar.
- Header karyawan: nama + tombol Logout; navigasi bawah/atas: Beranda, Presensi, Riwayat, Cuti.
- Konfirmasi logout dan aksi admin berisiko (verifikasi, hapus hari libur, tutup/buka presensi, edit shift yang sedang beroperasi) memakai `data-confirm` dan `window.confirm()`; halaman tetap berfungsi tanpa JS karena server tetap memvalidasi.
- Tombol pengelolaan hari libur dan tutup/buka presensi harian berada di halaman **Pengaturan Kantor**; panel kontrol ringkas juga tampil di dashboard admin.

## 3. Matriks Hak Akses

| Resource / Aksi | Guest | Karyawan | Admin |
|---|---|---|---|
| Halaman login & proses login | Ya | Redirect (guest middleware) | Redirect |
| Logout | Tidak (redirect) | Ya | Ya |
| `/admin/*` (dashboard, monitoring, rekam, karyawan, cuti, laporan, pengaturan, hari libur, tutup/buka presensi) | Redirect login | 403 | Ya |
| `/karyawan/dashboard`, `/presensi`, `/riwayat`, `/cuti` (GET) | Redirect login | Ya | 403 |
| `POST /karyawan/cuti` | Redirect login | Ya | 403 |
| `POST /karyawan/presensi/masuk`, `/pulang` | Redirect login (419/redirect) | Ya | 403 |
| `POST/PUT/DELETE` endpoint admin (tambah/ubah karyawan, cuti, monitoring, pengaturan, hari libur, tutup/buka presensi) | Redirect login | 403 | Ya |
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
| Kalender hari libur nasional otomatis | Belum tersedia | Admin menambah/menghapus hari libur manual; satu tanggal satu nama libur |
| Lebih dari dua shift atau rotasi shift per karyawan | Belum tersedia | Hanya `pagi` dan `malam` global yang berulang otomatis |
| Filter `status_kepegawaian` di UI daftar karyawan | Sebagian | Backend menerima; form belum menyediakan kontrol |
| Integrasi pembayaran/storage cloud | Tidak relevan | Di luar kebutuhan yang terlihat |

Referensi implementasi: `routes/web.php`, `app/Http/Controllers/`, `resources/views/`, `tests/Feature/`.

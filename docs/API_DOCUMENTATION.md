# API Documentation — SIMPEKA

## 1. Ruang Lingkup dan Status

SIMPEKA saat ini adalah aplikasi web monolit berbasis session. **Tidak ada API publik, token API, versioning `/api/v1`, maupun dokumentasi OpenAPI.** `bootstrap/app.php` hanya mendaftarkan `routes/web.php` dan `routes/console.php`; tidak ada `routes/api.php`.

Dokumen ini mencatat:

1. Endpoint JSON internal yang dipanggil frontend karyawan via `fetch`.
2. Katalog seluruh route web beserta metode, autentikasi, dan bentuk respons.
3. Endpoint unduhan CSV admin.
4. Format error, rate limit, dan batasan keamanan.

Semua route web berada di middleware group `web` milik Laravel (session, cookie, CSRF `VerifyCsrfToken`), kecuali route health bawaan `/up`.

| Kategori | Prefix | Konsumen | Format respons |
|---|---|---|---|
| Autentikasi | `/login`, `/logout` | Form browser | Redirect HTML |
| Halaman admin | `/admin/*` | Browser admin | HTML; CSV untuk export |
| Halaman karyawan | `/karyawan/*` | Browser karyawan | HTML |
| JSON presensi | `/karyawan/presensi/masuk`, `/pulang` | `public/js/karyawan-dashboard.js` | JSON |
| Health check | `/up` | Infrastruktur | Route bawaan Laravel |

## 2. Autentikasi dan Header

- Autentikasi JSON internal memakai **session cookie** yang sama dengan halaman web. Tidak ada Bearer token atau Basic Auth.
- Setiap request non-GET wajib menyertakan token CSRF. Frontend presensi mengirim header `X-CSRF-TOKEN` yang diambil dari atribut `data-csrf-token` pada elemen `.employee-attendance`.
- Header yang dikirim frontend:

```http
Accept: application/json
Content-Type: application/json
X-CSRF-TOKEN: <token-session-halaman>
```

- Cookie sesi bersifat `HttpOnly` secara default. Untuk deployment HTTPS, setel `SESSION_SECURE_COOKIE=true`; default template `SESSION_ENCRYPT=false` (lihat [SECURITY.md](SECURITY.md)).
- Middleware route karyawan: `auth` → `role:karyawan` → `throttle:10,1` (khusus dua endpoint presensi).
- Pengguna nonaktif yang sesinya masih ada akan di-logout dan diarahkan ke halaman login saat mengakses route ber-middleware `role`.

## 3. Endpoint JSON Internal

### 3.1 `POST /karyawan/presensi/masuk`

| Item | Nilai |
|---|---|
| Nama route | `karyawan.presensi.masuk` |
| Middleware | `web`, `auth`, `role:karyawan`, `throttle:10,1` |
| Controller | `App\Http\Controllers\PresensiController@masuk` |
| Request | JSON body |
| Respons sukses | `200 OK`, `application/json` |

**Body request**

| Field | Tipe | Wajib | Aturan |
|---|---|---|---|
| `latitude` | number | Ya | `-90` sampai `90` |
| `longitude` | number | Ya | `-180` sampai `180` |

Contoh (koordinat harus berada dalam radius lokasi kantor yang disimpan admin):

```json
{
  "latitude": -6.200000,
  "longitude": 106.816666
}
```

**Respons sukses — 200**

```json
{
  "message": "Presensi masuk berhasil disimpan.",
  "waktu": "08:03",
  "status": "Terlambat",
  "menit_terlambat": 3
}
```

- `waktu` diformat `H:i` sesuai zona waktu pengaturan jam kerja.
- `status` bernilai `Hadir` bila `menit_terlambat = 0`, atau `Terlambat` bila lebih dari 0.
- `menit_terlambat` dihitung terhadap `jam_masuk + toleransi_menit`. Jika belum melewati batas tersebut nilainya `0`.

**Aturan yang dapat menghasilkan 422**

| Key `errors` | Kondisi / contoh pesan |
|---|---|
| `latitude`, `longitude` | Field kosong, bukan angka, atau di luar rentang |
| `lokasi` | Lokasi kantor belum diatur, atau di luar radius: `Kamu berada di luar radius presensi. Jarak dari kantor sekitar ... meter, sedangkan radius yang diizinkan ... meter.` |
| `jam_kerja` | `Pengaturan jam kerja belum tersedia. Hubungi admin.` |
| `presensi` | Hari bukan jadwal kerja; belum pukul `jam_masuk`; atau sudah ada presensi untuk pengguna dan tanggal yang sama |

### 3.2 `POST /karyawan/presensi/pulang`

| Item | Nilai |
|---|---|
| Nama route | `karyawan.presensi.pulang` |
| Middleware | `web`, `auth`, `role:karyawan`, `throttle:10,1` |
| Controller | `App\Http\Controllers\PresensiController@pulang` |
| Request | JSON body dengan `latitude` dan `longitude` seperti di atas |

**Respons sukses — 200**

```json
{
  "message": "Presensi pulang berhasil disimpan.",
  "waktu": "17:02"
}
```

> Respons pulang tidak memiliki field `status` maupun `menit_terlambat`. Frontend memakai fallback status `Tercatat` pada modal.

**Aturan yang dapat menghasilkan 422**

| Key `errors` | Kondisi / contoh pesan |
|---|---|
| `latitude`, `longitude` | Validasi koordinat |
| `lokasi` | Lokasi belum diatur atau di luar radius |
| `jam_kerja` | Pengaturan jam kerja belum tersedia |
| `presensi` | Bukan hari kerja; belum ada presensi masuk hari ini; belum pukul `jam_pulang`; sudah pukul `jam_pulang + batas_presensi_pulang_menit` atau lebih; atau presensi pulang sudah tercatat |

**Perilaku konkurensi:** update pulang memakai `WHERE id = ? AND waktu_pulang IS NULL`. Jika dua request pulang berhasil lolos pengecekan awal, hanya satu yang memperbarui data; request kedua mendapat 422 `Presensi pulang hari ini sudah tercatat.` (atau gagal pada pengecekan awal).

### 3.3 Format Error

Semua endpoint JSON yang memvalidasi input mengembalikan format standar Laravel ketika request mengharapkan JSON:

```json
{
  "message": "Kamu berada di luar radius presensi. ...",
  "errors": {
    "lokasi": [
      "Kamu berada di luar radius presensi. ..."
    ]
  }
}
```

| Status | Kapan | Bentuk |
|---|---|---|
| `200` | Berhasil | JSON sukses |
| `302` | Belum login / sesi tidak valid / akun nonaktif pada route dengan role middleware | Redirect (meskipun `Accept: application/json`, `EnsureRole` mengembalikan redirect) |
| `401` | Request JSON tanpa sesi valid yang ditolak middleware `auth` | JSON `{"message":"Unauthenticated."}` (default Laravel) |
| `403` | Role tidak sesuai (`role:karyawan` diakses admin atau sebaliknya) | Halaman/JSON 403 |
| `419` | Token CSRF hilang/kedaluwarsa | Error CSRF Laravel |
| `422` | Validasi atau aturan bisnis ditolak | `message` + `errors` |
| `429` | Melebihi rate limit | Respons throttle Laravel, disertai header `Retry-After` |
| `500` | Error tak tertangani | Jangan tampilkan stack trace di production (`APP_DEBUG=false`) |

Frontend membaca error dengan urutan: `data.message`, nilai pertama `data.errors`, lalu pesan fallback `Presensi gagal disimpan.` (lihat `public/js/karyawan-dashboard.js`).

### 3.4 Rate Limit

| Aksi | Aturan |
|---|---|
| Login | Maksimal **5 percobaan kredensial gagal per 60 detik** untuk kombinasi `lower(email)|IP`; percobaan berikutnya ditolak dengan pesan berisi sisa detik |
| Presensi masuk/pulang | `throttle:10,1` — maksimal **10 request per menit** per pengguna terautentikasi (key default throttle Laravel) |

## 4. Katalog Route Web

Semua route di bawah group `web` kecuali disebut lain. Nama route mengikuti `->name(...)` di `routes/web.php`.

### 4.1 Umum dan Autentikasi

| Metode | URI | Nama | Akses | Respons |
|---|---|---|---|---|
| GET | `/` | — | Publik | Redirect ke `login` |
| GET | `/login` | `login` | Guest | HTML form login |
| POST | `/login` | `login.process` | Guest | Redirect dashboard sesuai role, atau kembali dengan error |
| POST | `/logout` | `logout` | Auth | Redirect ke login |
| GET | `/up` | — | Publik | Health check bawaan framework |

### 4.2 Admin (`prefix: /admin`, `name: admin.*`, middleware `auth`, `role:admin`)

| Metode | URI | Nama | Controller | Respons |
|---|---|---|---|---|
| GET | `/admin/dashboard` | `admin.dashboard` | `DashboardController@admin` | HTML dashboard |
| GET | `/admin/monitoring-presensi` | `admin.monitoring-presensi` | `MonitoringPresensiController@index` | HTML |
| GET | `/admin/rekam-presensi` | `admin.rekam-presensi` | `RekamPresensiController@index` | HTML |
| POST | `/admin/monitoring-presensi/{pengguna}/tidak-hadir` | `admin.monitoring-presensi.tidak-hadir` | `MonitoringPresensiController@tandaiTidakHadir` | Redirect dengan flash/error |
| POST | `/admin/monitoring-presensi/{presensi}/verifikasi-lupa-pulang` | `admin.monitoring-presensi.verifikasi-lupa-pulang` | `MonitoringPresensiController@verifikasiLupaPulang` | Redirect dengan flash/error |
| GET | `/admin/karyawan` | `admin.karyawan.index` | `KaryawanController@index` | HTML, pagination 10; query `search`, `status_akun`, `status_kepegawaian` |
| GET | `/admin/karyawan/create` | `admin.karyawan.create` | `KaryawanController@create` | HTML form |
| POST | `/admin/karyawan` | `admin.karyawan.store` | `KaryawanController@store` | Redirect |
| GET | `/admin/karyawan/{karyawan}` | `admin.karyawan.show` | `KaryawanController@show` | HTML; `?modal=1` untuk mode modal |
| GET | `/admin/karyawan/{karyawan}/edit` | `admin.karyawan.edit` | `KaryawanController@edit` | HTML form |
| PUT | `/admin/karyawan/{karyawan}` | `admin.karyawan.update` | `KaryawanController@update` | Redirect |
| GET | `/admin/cuti` | `admin.cuti.index` | `Admin\CutiController@index` | HTML |
| PUT | `/admin/cuti/{cuti}/status` | `admin.cuti.updateStatus` | `Admin\CutiController@updateStatus` | Redirect |
| GET | `/admin/laporan` | `admin.laporan.index` | `Admin\LaporanController@index` | HTML laporan presensi |
| GET | `/admin/laporan/export` | `admin.laporan.export` | `Admin\LaporanController@export` | CSV presensi |
| GET | `/admin/laporan/cuti` | `admin.laporan.cuti` | `Admin\LaporanController@cuti` | HTML laporan cuti |
| GET | `/admin/laporan/cuti/export` | `admin.laporan.cuti.export` | `Admin\LaporanController@exportCuti` | CSV cuti |
| GET | `/admin/pengaturan` | `admin.pengaturan.index` | `Admin\PengaturanController@index` | HTML |
| PUT | `/admin/pengaturan` | `admin.pengaturan.update` | `Admin\PengaturanController@update` | Redirect |

Parameter path `{karyawan}` hanya dicari pada pengguna ber-role `karyawan`; ID admin/tidak ditemukan → 404. Form HTML menggunakan method spoofing `_method=PUT`.

### 4.3 Karyawan (`prefix: /karyawan`, `name: karyawan.*`, middleware `auth`, `role:karyawan`)

| Metode | URI | Nama | Controller | Respons |
|---|---|---|---|---|
| GET | `/karyawan/dashboard` | `karyawan.dashboard` | `DashboardController@karyawan` | HTML |
| GET | `/karyawan/presensi` | `karyawan.presensi` | `DashboardController@karyawan` | HTML |
| GET | `/karyawan/riwayat` | `karyawan.riwayat` | `DashboardController@karyawan` | HTML |
| GET | `/karyawan/cuti` | `karyawan.cuti.index` | `DashboardController@karyawan` | HTML |
| POST | `/karyawan/cuti` | `karyawan.cuti.store` | `Karyawan\CutiController@store` | Redirect dengan flash/error |
| POST | `/karyawan/presensi/masuk` | `karyawan.presensi.masuk` | `PresensiController@masuk` | JSON; `throttle:10,1` |
| POST | `/karyawan/presensi/pulang` | `karyawan.presensi.pulang` | `PresensiController@pulang` | JSON; `throttle:10,1` |

## 5. Filter Halaman (Query String)

| Halaman | Parameter | Validasi |
|---|---|---|
| `GET /admin/karyawan` | `search` | String; mencari `nama`, `email`, `jabatan`, `no_telp` |
| | `status_akun` | `Aktif` atau `Nonaktif` |
| | `status_kepegawaian` | Salah satu `Aktif`, `Skors`, `Resign`, `Diberhentikan`, `Kontrak Berakhir` (diterima backend; belum ada kontrol di form) |
| `GET /admin/rekam-presensi` | `pengguna_id` | Nullable, integer, harus ada di `pengguna` |
| | `tanggal_mulai`, `tanggal_selesai` | Nullable date; `tanggal_selesai >= tanggal_mulai`; default awal bulan s.d. hari ini |
| `GET /admin/laporan` dan `/export` | `tanggal_mulai`, `tanggal_selesai` | Nullable date; filter pada kolom `presensi.tanggal` |
| | `pengguna_id` | Nullable, integer, `exists:pengguna,id` |
| `GET /admin/laporan/cuti` dan `/cuti/export` | `tanggal_mulai`, `tanggal_selesai` | Nullable date; filter pada `cuti.tanggal_diajukan` (bukan tanggal cuti) |
| | `pengguna_id` | Nullable, integer, `exists:pengguna,id` |
| | `status` | Nullable, `in:Menunggu,Disetujui,Ditolak` |

Filter tidak valid pada halaman laporan mengembalikan error validasi (redirect back dengan error atau 422 untuk request JSON).

## 6. Endpoint Ekspor CSV

| Endpoint | Filter | Nama file | Kolom (urutan) |
|---|---|---|---|
| `GET /admin/laporan/export` | `tanggal_mulai`, `tanggal_selesai`, `pengguna_id` | `laporan-presensi-YYYYMMDD-HHMMSS.csv` | Tanggal, Nama Karyawan, Email, Jam Masuk, Jam Pulang, Status Kehadiran, Menit Terlambat, Diverifikasi Oleh, Waktu Verifikasi, Catatan Verifikasi |
| `GET /admin/laporan/cuti/export` | `tanggal_mulai`, `tanggal_selesai`, `pengguna_id`, `status` | `laporan-cuti-YYYYMMDD-HHMMSS.csv` | Tanggal Pengajuan, Nama Karyawan, Email, Tanggal Mulai, Tanggal Selesai, Alasan, Status, Catatan Admin |

Karakteristik teknis (`App\Http\Controllers\Admin\LaporanController`):

- Respons `StreamedResponse`, `Content-Type: text/csv; charset=UTF-8`, diunduh sebagai attachment.
- BOM UTF-8 (`EF BB BF`) di awal file; delimiter titik koma (`;`).
- Data diambil per chunk 500 baris.
- Format tanggal di CSV `d-m-Y`; waktu `H:i:s` atau `d-m-Y H:i`.
- Nilai teks yang berpotensi menjadi formula spreadsheet (diawali `=`, `+`, `-`, `@`, atau whitespace/kontrol di depannya, serta tab/CR/LF) diberi prefix apostrof `'`.
- Hanya admin yang dapat mengakses (middleware `role:admin`).

## 7. Yang Tidak Tersedia

- Tidak ada API publik untuk mobile app/pihak ketiga, API key, OAuth, Sanctum/Passport, atau JWT.
- Tidak ada endpoint registrasi, lupa/reset password, ganti password mandiri, atau manajemen admin.
- Tidak ada webhook, notifikasi, upload file, atau endpoint PDF/XLSX.
- Tidak ada header CORS khusus; aplikasi dirancang same-origin.
- Tidak ada dokumentasi Postman/OpenAPI.

Rencana bila API publik dibutuhkan ada di [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md). Aturan autentikasi internal dijelaskan di [AUTHENTICATION.md](AUTHENTICATION.md).

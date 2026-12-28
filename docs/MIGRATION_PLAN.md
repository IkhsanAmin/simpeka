# Migration Plan — SQLite ke MySQL

**Status:** Rencana, belum dijalankan. Tidak ada perubahan database yang dilakukan selama audit dokumentasi.

## 1. Tujuan dan Alasan

Memindahkan database aplikasi dari SQLite (`database/database.sqlite`) ke MySQL 8 (InnoDB) untuk produksi multi-pengguna.

| Alasan | Penjelasan |
|---|---|
| Konkurensi tulis | SQLite mengunci database saat menulis; akses bersamaan dapat menghasilkan `database is locked` |
| Row-level locking | `lockForUpdate()` dipakai di skors, cuti, dan verifikasi presensi, tetapi tidak efektif di SQLite |
| Integritas transaksi | MySQL InnoDB memberi transaksi/lock yang dapat diandalkan untuk alur cuti dan presensi |
| Operasional | Backup, monitoring, dan skala server lebih mapan untuk MySQL |

SQLite tetap memadai untuk pengembangan lokal, demo, atau instalasi satu pengguna dengan trafik tulis sangat rendah.

## 2. Target

- MySQL 8.x (atau MariaDB kompatibel yang didukung Laravel 13), engine InnoDB, charset `utf8mb4`.
- Database kosong khusus aplikasi, user least-privilege.
- PHP dengan ekstensi `pdo_mysql` dan `mysqli` (bila diperlukan tooling).
- Aplikasi tetap pada kode yang sama; tidak ada perubahan perilaku yang direncanakan dalam migrasi ini. Perbaikan zona waktu dianjurkan selesai lebih dulu (F1-01 di [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md)).
- Tidak ada migrasi data dari SQL Server/PostgreSQL; hanya SQLite → MySQL.

## 3. Strategi yang Disarankan

**Buat skema baru dengan migration Laravel di MySQL, lalu pindahkan data domain dari SQLite.** Jangan mengandalkan dump SQL SQLite untuk diimpor langsung ke MySQL (perbedaan tipe, quoting, dan constraint).

Yang dipindahkan (urutan aman foreign key):

1. `pengguna` (termasuk seluruh kolom status kepegawaian, skors, jabatan, telepon, hash password, timestamps).
2. `pengaturan_lokasi` (atau cukup konfigurasi ulang lewat UI bila hanya baris default).
3. `pengaturan_jam_kerja`.
4. `presensi` (wajib setelah `pengguna` dan `pengaturan_jam_kerja`).
5. `cuti` (setelah `pengguna`).
6. `riwayat_skors` (setelah `pengguna`).
7. `riwayat_status_kepegawaian` (setelah `pengguna`).
8. `hari_libur` (setelah `pengguna` untuk `dibuat_oleh`; unique `tanggal`).

Yang **tidak perlu** dipindahkan:

- `migrations` — dibuat ulang oleh `php artisan migrate`.
- `sessions`, `cache`, `cache_locks` — sesi lama sebaiknya diinvalidasi; semua pengguna login ulang.
- `jobs`, `job_batches`, `failed_jobs` — belum ada job aplikasi; bila ada failed job yang perlu diaudit, ekspor terpisah.
- `users`, `password_reset_tokens` — tidak dipakai aplikasi.

**Penting:** migration `2026_12_19_000001` sudah menyisipkan baris default `pengaturan_lokasi` `id=1` pada database MySQL kosong. Saat memindahkan data, jangan `INSERT` baris `id=1` kedua; lakukan update/upsert pada baris tersebut atau lewati jika nilai default memang diinginkan.

## 4. Langkah Pra-Migrasi

1. **Bekukan perubahan yang belum stabil**: selesaikan perbaikan skema dan commit kode yang akan dirilis.
2. **Backup SQLite** (file dan/atau backup API) serta simpan salinan terpisah; catat checksum file.
3. **Siapkan MySQL** database kosong dan user aplikasi:
   - grant minimal: SELECT/INSERT/UPDATE/DELETE + DDL untuk user migrasi; pisahkan user migrasi dan user runtime bila memungkinkan.
4. **Audit data SQLite** sebelum transfer:
   - Jumlah baris tiap tabel.
   - Duplikat yang melanggar unique (`pengguna.email`, `presensi(pengguna_id, tanggal)`, `pengaturan_jam_kerja.jenis_shift`, `hari_libur.tanggal`).
   - Yatim FK: presensi/cuti/riwayat/libur dengan `pengguna_id`/`dibuat_oleh` tidak ada; presensi dengan `pengaturan_jam_kerja_id` tidak ada; `diverifikasi_oleh`/`id_peninjau`/`diubah_oleh` yang menunjuk pengguna tidak ada.
   - Nilai status di luar daftar yang diizinkan (terutama `role`, `status_akun`, `status_kepegawaian`, `status_kehadiran`, `cuti.status`, `jenis_cuti`); `jenis_shift` hanya `pagi`/`malam` atau `NULL` untuk record `Tidak Hadir` lama.
   - Format tanggal valid; `hari_kerja` adalah JSON array yang valid; `jam_pulang` setelah `jam_masuk`; zona waktu valid; range tanggal cuti/presensi/libur masuk akal.
5. **Siapkan environment staging** dengan salinan aplikasi dan MySQL; jangan mengarahkan production ke MySQL sebelum uji selesai.

## 5. Langkah Eksekusi

### 5.1 Staging / Latihan

1. Set environment staging:
   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=simpeka_staging
   DB_USERNAME=simpeka_app
   DB_PASSWORD=<secret>
   ```
2. Jalankan migrasi pada database kosong:
   ```bash
   php artisan config:clear
   php artisan migrate --force
   php artisan migrate:status
   ```
3. Pindahkan data dari salinan SQLite menggunakan script/Artisan command sekali pakai (di luar aplikasi runtime) atau ekspor-impor terkontrol. Ketentuan:
   - Pertahankan `id` asli dan timestamp asli (gunakan `insert` dengan ID eksplisit).
   - Konversi format tanggal/waktu ke `Y-m-d` / `Y-m-d H:i:s`; periksa perbedaan zona waktu antara nilai tersimpan dan konfigurasi MySQL.
   - Pastikan urutan FK; hindari menonaktifkan `FOREIGN_KEY_CHECKS` kecuali terpaksa dan aktifkan kembali sebelum validasi.
   - Untuk `pengaturan_lokasi`, update baris `id=1` yang dibuat migration atau upsert.
   - Setelah import, sesuaikan `AUTO_INCREMENT` tiap tabel ke `MAX(id)+1` (MySQL biasanya melakukannya saat insert ID eksplisit, tetapi verifikasi).
4. Verifikasi data (bagian 6) dan jalankan smoke test aplikasi (bagian 7) di staging.
5. Ukur durasi dan siapkan langkah rollback.

### 5.2 Cutover Production

1. Umumkan jendela maintenance; aktifkan mode maintenance aplikasi (`php artisan down`) atau blokir akses tulis.
2. Backup final SQLite setelah semua penulisan berhenti; catat waktu dan checksum.
3. Ulangi transfer data dari backup final ke MySQL production (atau sinkronkan selisih jika proses Latihan sudah dekat).
4. Verifikasi jumlah baris/checksum/FK dan jalankan smoke test terbatas dengan akun uji.
5. Ubah `.env` production ke MySQL; bersihkan cache config; pastikan scheduler cron diarahkan ke aplikasi.
6. Nonaktifkan maintenance; pantau log, error 500, dan fungsi presensi/cuti.
7. Simpan backup SQLite dan kode versi sebelumnya sampai cutover dinyatakan stabil.

## 6. Verifikasi Data

Jalankan pembandingan pada SQLite sumber dan MySQL target:

- Jumlah baris per tabel: `pengguna`, `pengaturan_lokasi`, `pengaturan_jam_kerja`, `presensi`, `cuti`, `hari_libur`, `riwayat_skors`, `riwayat_status_kepegawaian`.
- Agregat: `MIN/MAX(tanggal)` presensi dan cuti, `SUM(menit_terlambat)`, jumlah per status/role.
- Duplikat:
  ```sql
  SELECT pengguna_id, tanggal, COUNT(*) FROM presensi GROUP BY pengguna_id, tanggal HAVING COUNT(*) > 1;
  SELECT email, COUNT(*) FROM pengguna GROUP BY email HAVING COUNT(*) > 1;
  ```
- Yatim FK:
  ```sql
  SELECT COUNT(*) FROM presensi p LEFT JOIN pengguna u ON u.id = p.pengguna_id WHERE u.id IS NULL;
  SELECT COUNT(*) FROM presensi p LEFT JOIN pengaturan_jam_kerja j ON j.id = p.pengaturan_jam_kerja_id WHERE j.id IS NULL;
  SELECT COUNT(*) FROM cuti c LEFT JOIN pengguna u ON u.id = c.pengguna_id WHERE u.id IS NULL;
  SELECT COUNT(*) FROM hari_libur h LEFT JOIN pengguna u ON u.id = h.dibuat_oleh WHERE u.id IS NULL;
  ```
- Validasi nilai domain: role hanya `admin`/`karyawan`; `status_akun` hanya `Aktif`/`Nonaktif`; status cuti dan status kehadiran sesuai daftar.
- Cek `hari_kerja` valid JSON array; cek `tanggal_selesai >= tanggal_mulai` pada cuti.
- Bandingkan beberapa record sampel (termasuk password hash dan timestamp) antara sumber dan target.

Catat hasil di laporan cutover; jangan lanjut bila ada selisih yang belum dijelaskan.

## 7. Smoke Test Setelah Migrasi

Gunakan lingkungan staging atau akun uji, bukan data produksi nyata:

1. Login admin dan karyawan; pastikan redirect role benar dan session berjalan.
2. Buka dashboard, daftar karyawan, detail riwayat, cuti, laporan, rekam presensi, pengaturan.
3. Simpan pengaturan lokasi dan kedua shift `pagi`/`malam` (atau verifikasi data yang dimigrasikan), lalu muat halaman presensi karyawan di HTTPS/localhost.
4. Uji presensi masuk/pulang dengan akun uji pada jendela waktu yang diizinkan (atau ubah jadwal shift sementara di staging), termasuk penolakan shift di luar jendela dan hari libur.
5. Uji pengajuan cuti, persetujuan/penolakan admin, penetapan `Tidak Hadir` setelah shift terakhir, verifikasi `Lupa Presensi Pulang`, serta tutup/buka presensi hari ini.
6. Uji ekspor CSV laporan presensi (termasuk filter shift) dan cuti.
7. Jalankan `php artisan karyawan:akhiri-skors` untuk skenario skors yang sudah jatuh tempo di data uji.
8. Jalankan `php artisan test` terhadap kode yang sama; bila memungkinkan, suite terhadap MySQL test database.
9. Periksa log: tidak ada error SQL, FK violation, atau peringatan tipe data.

## 8. Rollback

| Titik waktu | Tindakan |
|---|---|
| Sebelum cutover production | Hapus/timpa database MySQL staging; SQLite tidak berubah |
| Cutover gagal sebelum ada penulisan baru di MySQL | Kembalikan `.env` ke SQLite, clear config cache, nyalakan kembali aplikasi; backup final tersedia |
| Gagal setelah ada penulisan di MySQL | Jangan langsung kembali ke SQLite (data baru akan hilang). Hentikan penulisan, selidiki error, perbaiki di MySQL. Bila harus kembali, lakukan sinkronisasi balik data MySQL → SQLite atau terima kehilangan data yang terdokumentasi dan disetujui |
| Rollback migration | `migrate:rollback` hanya untuk staging atau bila yakin tidak ada data production yang hilang; restore backup MySQL lebih aman untuk production |

## 9. Pasca-Migrasi

- Aktifkan backup MySQL otomatis (dump terjadwal + uji restore).
- Pantau ukuran database, koneksi, slow query, dan error deadlock.
- Tambahkan job CI yang menjalankan test terhadap MySQL agar perbedaan driver tertangkap.
- Tinjau ulang [KNOWN_ISSUES.md](KNOWN_ISSUES.md): KI-03 (locking) dan KI-13 (verifikasi MySQL) dapat ditutup setelah terbukti.
- Hapus file SQLite lokal dari server production setelah backup terverifikasi dan masa retensi berakhir; jangan pernah menaruhnya di dalam document root.
- Jangan mengubah `DB_CONNECTION` global pengembangan lokal tanpa memperbarui dokumentasi setup; developer dapat tetap memakai SQLite lokal.

## 10. Checklist Cutover

- [ ] Perbaikan zona waktu/kode telah dirilis lebih dulu atau risiko diterima.
- [ ] Backup SQLite final tersimpan dan checksum dicatat.
- [ ] MySQL production kosong, user least-privilege, InnoDB/utf8mb4.
- [ ] Semua migration `Ran` di MySQL.
- [ ] Data 7 tabel domain dipindahkan sesuai urutan FK; baris default `pengaturan_lokasi` ditangani.
- [ ] Jumlah baris, agregat, duplikat, FK, dan nilai status terverifikasi.
- [ ] Smoke test lulus di staging dan production terbatas.
- [ ] `.env` production diarahkan ke MySQL; config cache dibangun ulang.
- [ ] Cron scheduler aktif; login admin/karyawan berhasil.
- [ ] Backup MySQL otomatis dan prosedur rollback siap.
- [ ] Tim mengetahui bahwa sesi lama diinvalidasi dan pengguna perlu login ulang.

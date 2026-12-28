# Development Rules — SIMPEKA

Aturan kerja untuk kontributor manusia dan agen AI. Bagian ini melengkapi [CODING_STANDARDS.md](CODING_STANDARDS.md) (gaya kode) dan [AI_CONTEXT.md](AI_CONTEXT.md) (konteks cepat).

## 1. Sebelum Mengubah Apa Pun

1. Baca [README.md](README.md), dokumen fitur/arsitektur yang relevan, dan file source terdekat.
2. Periksa `git status` dan `git diff` agar tidak menimpa pekerjaan orang lain. Saat audit, ada file lama berstatus terhapus di working tree; **jangan mengembalikannya tanpa permintaan pemilik repo**.
3. Jalankan baseline `php artisan test` bila lingkungan siap.
4. Jika instruksi bertentangan dengan kondisi kode, catat asumsi dan minta klarifikasi untuk keputusan yang berdampak data/keamanan.

## 2. Batasan Repositori dan Data

- **Jangan mengubah source code di luar tujuan tugas.** Dokumentasi bukan alasan untuk merapikan kode sekaligus.
- **Jangan commit/push/merge** tanpa permintaan eksplisit. Jangan menulis atau menampilkan isi `.env`, password, token, `APP_KEY`, atau dump database di dokumen/commit.
- **Jangan menjalankan `php artisan migrate:fresh`, `db:wipe`, `db:seed` yang menghapus data, atau menghapus `database/database.sqlite`** tanpa izin eksplisit. Database lokal berisi data pengguna.
- **Jangan mengedit migration yang sudah dijalankan.** Buat migration baru. Ingat duplikat prefix `2026_12_20_000001` (lihat [KNOWN_ISSUES.md](KNOWN_ISSUES.md)).
- **Jangan mengubah skema database production secara manual**; semua perubahan skema melalui migration yang ditinjau.
- Jangan mengubah tabel `pengguna` menjadi model bawaan `User`/`users`; provider autentikasi terikat ke `pengguna`.
- Jangan menambah hard delete untuk pengguna; gunakan status kepegawaian/akun.

## 3. Aturan Bisnis yang Wajib Dipertahankan

- Role hanya `admin` dan `karyawan`; akun karyawan baru selalu dibuat role `karyawan`.
- `EnsureRole` harus tetap menolak akun nonaktif dan me-logout sesi; perubahan aturan ini memerlukan test keamanan khusus.
- Semua route admin/karyawan baru wajib berada dalam group dengan middleware `auth` dan `role:...` yang sesuai.
- Data milik karyawan (presensi, cuti) harus dibatasi ke `auth()->id()`; jangan menerima `pengguna_id` dari body/query untuk aksi karyawan.
- Status `Aktif`/`Skors`/`Resign`/`Diberhentikan`/`Kontrak Berakhir` dan status cuti `Menunggu`/`Disetujui`/`Ditolak` tidak boleh ditambah/diubah tanpa memperbarui validasi, tampilan, riwayat, laporan, dan test.
- Skors berakhir H+1, idempotent, dan tercatat di riwayat; scheduler + fallback login/daftar karyawan harus tetap sinkron.
- Perhitungan presensi harus di server. Browser hanya boleh menampilkan status; jangan menghapus validasi radius, hari libur, hari kerja, shift, jam, keterlambatan, atau batas pulang.
- Presensi pulang harus tetap memakai update bersyarat `whereNull('waktu_pulang')`; jangan menggantinya dengan `save()` biasa.
- Presensi masuk ganda harus dicegah oleh unique index dan pesan validasi ramah; jangan menghapus unique (`pengguna_id`, `tanggal`).
- Pengaturan lokasi tetap singleton `id=1`. `pengaturan_jam_kerja` hanya dua shift global unik (`pagi`, `malam`) dengan aturan di [FEATURES.md](FEATURES.md); jangan menambah jenis shift, rotasi per karyawan, atau membuat shift melewati tengah malam tanpa keputusan eksplisit.
- Perhitungan shift, hari libur, jendela masuk/pulang, cutoff, dan zona waktu harus melalui `JadwalShiftService`, bukan logika waktu terduplikasi di controller/view.
- `hari_libur.tanggal` unik dan bersifat satu hari; jangan menghapus record presensi lama saat menutup presensi. Penetapan `Tidak Hadir` tanpa shift harus menyimpan `jenis_shift = NULL`; perubahan jadwal tidak boleh menghitung ulang `waktu_masuk`, `waktu_pulang`, atau `menit_terlambat` record lama.
- Ekspor CSV wajib memakai BOM, delimiter `;`, streaming chunk, dan `safeSpreadsheetValue()` untuk kolom teks.
- Jangan mengandalkan `lockForUpdate()` sebagai jaminan tunggal pada SQLite; pertahankan pengaman tambahan dan uji perilaku paralel di MySQL.

## 4. Keamanan

- Validasi semua input di server; jangan percaya `role`, status, koordinat, atau ID dari klien.
- Gunakan `{{ }}` di Blade. Hindari `{!! !!}`; jika terpaksa, hanya untuk konten statis/tepercaya dan dokumentasikan alasannya.
- Di JavaScript, gunakan `textContent` untuk data dinamis; escape sebelum `innerHTML`.
- Form non-GET wajib `@csrf`; fetch non-GET wajib `X-CSRF-TOKEN` dan `Accept: application/json`.
- Jangan menambah endpoint tanpa rate limit/otorisasi yang sesuai. Endpoint sensitif baru sebaiknya diberi throttle.
- Jangan menambah CDN, skrip eksternal, atau dependency baru tanpa pertimbangan keamanan dan persetujuan.
- Jangan akui GPS browser sebagai bukti kuat keberadaan fisik; dokumentasikan batasan bila menambah fitur absensi.
- Temuan keamanan dan credential asli tidak boleh ditulis di issue publik/dokumen.

## 5. Frontend dan UI

- Sebelum mengubah tampilan, baca [DESIGN.md](DESIGN.md) dan file CSS/JS terkait di `public/`.
- View saat ini memuat `public/css` dan `public/js` langsung. **Jangan mengedit `resources/css`/`resources/js` atau menjalankan Vite** seolah-olah itu sumber UI aktif.
- Jangan menambahkan `@vite` ke view tanpa rencana migrasi aset menyeluruh.
- Pertahankan modal yang ada: `aria-modal`, `aria-hidden`, focus trap, Escape, dan pengembalian fokus. Uji keyboard.
- Gunakan Bahasa Indonesia untuk teks UI, pesan error, dan validasi baru. Pertahankan palet/nama kelas yang sudah ada.
- Periksa tampilan di desktop dan lebar ponsel (`<=700px`, `<=380px`) untuk perubahan layout.
- Jangan memformat ulang file CSS/JS minified secara massal.

## 6. Alur Perubahan

1. **Rencanakan** perubahan kecil yang dapat diverifikasi; pecah pekerjaan besar.
2. **Tulis test lebih dulu** untuk bugfix/fitur baru, atau minimal tambahkan test bersamaan. Gunakan `RefreshDatabase`, factory, dan `Carbon::setTestNow()`.
3. **Implementasikan** mengikuti konvensi terdekat; jangan menambah abstraksi/dependency tanpa kebutuhan.
4. **Perbarui dokumentasi** di `docs/` bila route, skema, aturan bisnis, konfigurasi, atau batasan berubah.
5. **Verifikasi** dengan `php artisan test` dan `php vendor/bin/pint --test` untuk file PHP yang diubah; tinjau diff.
6. Laporkan hasil secara jujur: sebutkan test yang lulus, yang belum dijalankan, dan verifikasi yang belum dilakukan (mis. MySQL/browser).

## 7. Testing dan Verifikasi

- Test tidak boleh menyentuh `database/database.sqlite`; gunakan konfigurasi `phpunit.xml` (`:memory:`).
- Jangan menghapus, melemahkan, atau men-skip test untuk membuat perubahan lulus. Perbaiki kode atau diskusikan test yang salah.
- Setiap perubahan aturan presensi/cuti/skors/hak akses harus memiliki test positif, negatif, dan batas waktu bila relevan.
- Perubahan JavaScript wajib diverifikasi manual di browser atau dengan test browser; PHPUnit tidak menjalankan JS.
- Perubahan yang menyentuh SQL/transaksi harus diuji juga di MySQL sebelum rilis production; suite saat ini hanya SQLite.
- Jangan mengklaim caching route berhasil tanpa menguji `route:cache` (ada closure di route `/`).

## 8. Git dan Kolaborasi

- Buat commit kecil dan fokus hanya jika diminta; jangan mencampur dokumentasi, formatting massal, dan perubahan perilaku.
- Jangan force-push, reset hard, atau membersihkan file yang tidak Anda buat tanpa izin.
- Jangan meng-commit `.env`, `database/*.sqlite`, `storage/logs`, atau artefak lokal.
- Saat melaporkan perubahan, sebutkan file utama yang diubah dan cara memverifikasinya.

## 9. Definition of Done

- [ ] Perilaku sesuai permintaan dan tidak melanggar aturan domain bagian 3.
- [ ] Test relevan ditambahkan/diperbarui; `php artisan test` lulus.
- [ ] `php vendor/bin/pint --test` bersih untuk file PHP yang disentuh.
- [ ] Tidak ada secret/data sensitif baru di repo atau output.
- [ ] UI diuji di desktop dan mobile bila berubah; JS diverifikasi di browser.
- [ ] Dampak ke SQLite/MySQL, zona waktu, dan konkurensi sudah dipertimbangkan.
- [ ] Dokumentasi di `docs/` diperbarui dan tautan tidak rusak.
- [ ] `git status`/diff bersih dari perubahan yang tidak disengaja.

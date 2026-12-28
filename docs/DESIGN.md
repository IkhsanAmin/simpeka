# Design — SIMPEKA

Dokumen ini mendokumentasikan sistem visual dan interaksi yang **benar-benar ada di kode** (audit 25 Desember 2026), lalu mencatat peluang perbaikan. Tidak ada file desain (Figma/Sketch), design token terpusat, atau panduan merek resmi yang ditemukan.

Sumber utama: `public/css/*.css`, `public/js/*.js`, `resources/views/**/*.blade.php`.

## 1. Karakter Visual

SIMPEKA adalah dashboard internal untuk operasi kehadiran. Karakternya:

- **Fungsional dan padat data**: tabel, filter, kartu ringkasan, dan form menjadi fokus utama.
- **Palet biru–navy di atas latar terang**: navy untuk teks/angka penting, biru untuk aksi dan penanda aktif, putih untuk kartu/panel.
- **Dua pengalaman berbeda**:
  - **Admin**: sidebar tetap di kiri, topbar ringkas, konten lebar hingga 1800px, table-heavy.
  - **Karyawan**: header atas sederhana, area konten maksimal 860px, navigasi bawah khusus ponsel, kartu presensi dan cuti yang lebih besar dan ramah sentuh.
- **Login minimal**: satu kartu terpusat tanpa gambar/ilustrasi.
- **Tanpa fotografi atau ilustrasi**: identitas dibangun dari tipografi, warna, kartu, dan ikon glyph Unicode.
- **Motion sangat ringan**: transisi hover 0,15–0,2 detik, jam live, dan perubahan status tombol; tidak ada animasi dekoratif berat.

## 2. Palet Warna

Token global hanya didefinisikan di `:root` pada `public/css/dashboard-layout.css`:

| Token | Hex | Pemakaian utama |
|---|---|---|
| `--navy` | `#172554` | Judul halaman, angka statistik, teks penting, brand karyawan |
| `--blue` | `#2563eb` | Tombol utama, ikon aktif, tautan/aksi, bar chart, border fokus login |
| `--blue-light` | `#eff6ff` | Latar hover/aktif menu, pill, tombol logout sekunder |
| `--background` | `#f4f7fc` | Latar halaman dashboard |
| `--text` | `#1e293b` | Teks utama |
| `--muted` | `#64748b` | Teks sekunder, deskripsi, tanggal topbar |
| `--border` | `#e2e8f0` | Border kartu/panel |
| `--white` | `#ffffff` | Latar kartu, panel, sidebar, topbar |

Warna lain yang banyak ditulis langsung (belum menjadi token):

| Kelompok | Contoh | Catatan |
|---|---|---|
| Biru pendukung | `#1d4ed8`, `#3b82f6`, `#2864e8`, `#2860ba`, `#2458ad`, `#4f83e5` | Gradien banner, tautan/ikon, bar Chart.js |
| Netral | `#334155`, `#475569`, `#52627b`, `#71819a`, `#8290a5`, `#8793a5`, `#8996a9`, `#94a3b8` | Sidebar, label kecil, teks muted sekunder |
| Border turunan | `#e8edf3`, `#e8edf5`, `#e5eaf2`, `#d8e1ed`, `#e1e7f0`, `#dbe2ec` | Border kartu, form, pemisah |
| Hijau (sukses/tepat waktu) | teks `#16834a`/`#166534`; latar `#e9f8ef`, `#e5f8ec`, `#e2f7e9`, `#dcfce7`; aksen `#16a34a` | Status selesai, sukses, lokasi valid, cuti aktif |
| Kuning/oranye (menunggu) | teks `#a16207`/`#d97706`/`#c47a20`; latar `#fff7e8`, `#fff3e6` | Status menunggu, ringkasan cuti, cuti/izin |
| Merah (error/terlambat) | teks `#c13b3b`/`#dc2626`/`#b91c1c`; latar `#fff0f0`, `#fff8f8`, `#fee2e2` | Terlambat, error validasi, lokasi di luar radius |
| Login | latar `#f5f7fb`, border kartu `#e5eaf2`, input border `#dbe2ec` | Ditulis inline di `auth/login.blade.php` |

**Implikasi:** palet konsisten secara visual, tetapi banyak nilai hex diduplikasi di 12 file CSS. Perubahan warna massal harus mencari seluruh `public/css`, bukan hanya `:root`.

## 3. Tipografi

- **Font**: `Arial, Helvetica, sans-serif` pada layout dashboard; login memakai `Arial, sans-serif`. Tidak ada web font yang dimuat, sehingga tampilan bergantung pada font sistem.
- **Bobot**: 600–700 untuk tombol/label/heading; 750–800 untuk judul/harga/angka penting (variabel weight 750 bekerja pada font yang mendukung; Arial akan memetakan ke bold).
- **Skala yang sering muncul**:

| Peran | Ukuran | Contoh |
|---|---|---|
| Micro label/eyebrow | 9–10px, uppercase, letter-spacing ~0.5–1px, weight 700–800 | `sidebar-caption`, `eyebrow`, label waktu |
| Body/UI kecil | 11–13px | Menu sidebar 12px, deskripsi halaman 13px, teks kartu |
| Body utama/aksi | 14px | Input login, tombol utama, nama di header |
| Heading kartu | 14–18px | Judul panel/section |
| Heading halaman | 20–27px | `page-intro h1` 24px (21px mobile), welcome 23px, login 23px |
| Angka statistik | 18–30px | Stat card admin 28px, ringkasan presensi 25px, waktu presensi 24px |
| Jam live | 34px (31px mobile), `tabular-nums` | Kartu jam presensi karyawan |
| Modal | Judul 18px, waktu 26px | Modal presensi |

- Letter-spacing negatif ringan (`-0.25px` s.d. `-0.7px`) dipakai pada brand dan heading besar.
- **Catatan aksesibilitas**: banyak informasi penting memakai 9–11px dan warna muted yang sangat terang. Ini berisiko sulit dibaca di layar kecil atau penglihatan lemah; ukuran dan kontras perlu diaudit terhadap WCAG.

## 4. Spacing, Radius, dan Bayangan

| Elemen | Padding | Radius | Bayangan |
|---|---|---|---|
| Kartu/panel admin | 17–24px (panel admin 22px; mobile 18px) | 12px | `0 3px 10px rgba(15,23,42,.035)` |
| Kartu karyawan | 17–22px | 14px | `0 3px 12px rgba(30,55,90,.035)` |
| Kartu waktu/ringkasan | 11–17px | 10–12px | tanpa bayangan |
| Tombol/input | 10–14px vertikal | 8–11px | — |
| Modal dialog | 23–25px | 18px | `0 20px 60px rgba(15,23,42,.2)` |
| Banner sambutan admin | 26–30px | 12–14px | gradien `120deg, #1d4ed8 → #3b82f6`, bayangan biru tipis |
| Login card | 36px 30px (mobile 24px 10px) | 14px | `0 8px 30px rgba(15,23,42,.05)` |

- Gap grid statistik admin: 16–18px (12px mobile); margin antar-section 14–24px.
- Lebar konten: admin `.admin-main .container` maksimal 1800px dengan padding 26px 30px 38px; karyawan `employee-main .container` maksimal 920px (desktop) / 1440px umum, `.employee-page` 860px.

## 5. Layout per Area

### 5.1 Login (`auth/login.blade.php`)

- Satu layar terpusat vertikal/horizontal, latar `#f5f7fb`, kartu putih maksimal 390px.
- Urutan: brand `SIMPEKA` (25px, biru, bold), subtitle layanan, judul "Selamat datang kembali", deskripsi, field Email, Password, tombol "Masuk" penuh, footer hak cipta.
- Gaya ditulis **inline di view** (bukan file `public/css`), termasuk media query `max-width: 480px`: latar putih penuh, kartu tanpa border/bayangan, padding lebih kecil, input/tombol `min-height: 46px`, dukungan `env(safe-area-inset-*)`.
- Fokus input hanya mengubah `border-color` ke biru; tidak ada pesan error global, error ditampilkan per field.

### 5.2 Admin (`layouts/dashboard.blade.php` + `dashboard-layout.css`)

- **Sidebar** tetap 210px, putih, border kanan; brand `SIMPEKA` biru dengan subjudul "Administrasi presensi"; caption "Menu Utama"; 7 item menu dengan ikon glyph dan label; logout di dasar sidebar.
- Item aktif: teks biru, latar `#eff6ff`, garis biru 3px di kiri (`inset` box-shadow). Hover serupa tanpa garis.
- **Topbar**: putih, tinggi minimal 60px, rata kanan; tanggal Indonesia dan nama admin + label "Administrator".
- **Konten**: banner sambutan gradien hanya di dashboard utama; halaman lain memakai `.page-intro` polos (judul navy 24px + deskripsi).
- **Pola halaman**: `.panel` putih berisi heading, filter/tabel/ringkasan; `.stats-grid` 4 kolom → 2 kolom (`<=1100px`) → 1 kolom (`<=380px`).
- **Tabel**: gaya data-table, pill status, tombol aksi, dan ringkasan ada di CSS per halaman (`admin-karyawan.css`, `admin-rekam-presensi.css`, `admin-laporan.css`, dsb.). Halaman admin padat dan berorientasi desktop, dengan penyesuaian lebar untuk tablet/ponsel.
- **Modal admin**: dua modal di halaman karyawan (`employeeModal` untuk tambah, `employeeActionModal` untuk detail/edit); JS mengelola fokus, focus trap, dan pengembalian fokus. Detail/edit dimuat via fetch `?modal=1` lalu HTML disuntikkan.
- **Pengaturan Kantor**: pemilih jadwal (`shift=pagi|malam`) dan kartu ringkasan kedua shift (jam, cutoff, hari kerja); formulir mengedit shift terpilih dan menampilkan peringatan bila shift sedang berjalan. Bagian **Hari Libur** memuat aksi tutup/buka presensi hari ini, form tambah libur terjadwal, dan daftar libur dengan konfirmasi hapus. Tombol simpan/hapus memakai atribut `data-confirm` yang diproses `public/js/app.js`.
- **Dashboard admin**: banner libur hari ini dan ringkasan per shift; tabel monitoring/rekam/laporan menampilkan label shift (termasuk `Tanpa shift`). Filter shift menjadi dropdown pada laporan.

### 5.3 Karyawan (`karyawan/dashboard.blade.php` + `karyawan-dashboard.css`)

- Satu halaman dengan empat tab: **Beranda, Presensi, Riwayat, Cuti**. Navigasi atas berbentuk pill bar (`employee-mobile-nav`) pada desktop; pada `<=700px` berubah menjadi **bottom navigation fixed 4 kolom** dengan safe-area inset dan padding bawah halaman 80px.
- Header putih: brand navy + tagline, nama karyawan (ellipsis), tombol Logout biru muda; pada ponsel header disusun vertikal.
- **Kartu presensi**: judul + pill status (Menunggu/Sedang berlangsung/Selesai/Terlambat), dua kartu waktu (masuk/pulang) dengan ikon, tombol utama penuh biru, pesan status, info lokasi. Saat hari libur menampilkan status `Hari Libur` dan pesan penutupan tanpa tombol presensi. Kartu info shift menampilkan nama jadwal dan jam kerja; state lain mencakup `Menunggu Shift`, `Bukan Hari Kerja`, dan `Presensi Ditutup`.
- **Kartu lokasi**: ikon bulat, judul, detail jarak, tombol "Periksa lokasi"; state netral/kuning, sukses hijau, error merah.
- **Jam live**: kartu putih terpusat, waktu 34px tabular, tanggal; dihitung dari offset waktu server dan zona jadwal.
- **Ringkasan**: dua kartu (total presensi, cuti menunggu) dengan simbol berwarna.
- **Riwayat**: baris dengan ikon tanggal/kotak, judul, detail (termasuk label shift dan jam masuk/pulang), status di kanan; catatan admin ditampilkan penuh.
- **Cuti**: kartu cuti aktif bergaya hijau bila ada, form (jenis, tanggal mulai/selesai, alasan), tombol kirim memicu **modal konfirmasi** berisi ringkasan; modal hasil presensi menampilkan waktu dan status.
- **Modal**: backdrop gelap `rgba(15,23,42,.52)` + blur 2px, dialog maksimal 360px, radius 18px; fokus awal ke elemen pertama, Tab trap, Escape menutup; dikelola `karyawan-dashboard.js`.
- Sebagian besar aturan CSS ditulis satu baris per selector (minified-like), sehingga perubahan terarah lebih aman daripada reformat massal.

## 6. Komponen dan State

| Komponen | Gaya/State yang terlihat |
|---|---|
| Tombol utama | Biru `#2563eb`, teks putih, radius 9–11px, lebar penuh untuk aksi presensi; `:disabled` opacity 0.65 + cursor wait |
| Tombol sekunder | Latar `#f1f5f9`/`#eef2f7`, teks slate, atau outline biru (`logout-button`) |
| Tautan kartu | `.dashboard-primary-link` biru `#2864e8`, teks putih |
| Status pill | Menunggu kuning (`#fff7e8`/`#a16207`), progres biru (`#eaf2ff`/`#2458ad`), selesai/tepat waktu hijau (`#e9f8ef`/`#16834a`), terlambat merah (`#fff0f0`/`#c13b3b`) |
| Alert sukses/error | Hijau muda atau merah muda; di pengaturan memakai border kiri 4px |
| Input/form | Border tipis `#d8e1ed`/`#e1e7f0`, radius 8–9px, label 12px, fokus login memakai border biru |
| Kartu lokasi | Netral → `is-success` hijau / `is-error` merah, titik status berubah warna |
| Modal | Tersembunyi (`display:none`), `.is-open` → flex; `aria-hidden` diubah via JS |
| Chart | Chart.js bar `#4f83e5`, `borderRadius: 6`, `maxBarThickness: 38`, tanpa legend, sumbu Y mulai 0 presisi integer, grid X disembunyikan; fallback teks jika CDN gagal |
| Ikon | Glyph Unicode: `▦ ◷ ▤ ♙ ⚙ ▥ ↪ ◎ ⌖ ✓ ?`; tidak ada library ikon |
| Logo/gambar | Hanya teks "SIMPEKA" dan `public/favicon.ico`; tidak ada gambar konten |

## 7. Responsif

| Breakpoint | Perubahan utama |
|---|---|
| `<=1100px` | Grid statistik admin 4 → 2 kolom; padding container menyusut |
| `<=1000px` | Ringkasan rekam presensi menyesuaikan grid |
| `<=700px` | Sidebar admin menjadi blok statis di atas, menu horizontal scroll, `admin-main` tanpa margin kiri; header karyawan vertikal; navigasi karyawan menjadi bottom fixed; tanggal cuti satu kolom; tombol kirim penuh; padding kartu lebih kecil |
| `<=600px` | Grid filter/ringkasan tertentu 2 kolom; grid pengaturan 1 kolom; tombol aksi melebar |
| `<=480px` | Login menjadi latar putih penuh, kartu tanpa border, target sentuh input/tombol minimal 46px |
| `<=380px` / `<=360px` | Statistik admin 1 kolom; heading presensi dan kartu ringkasan karyawan menumpuk vertikal |

Perilaku aktual di perangkat dan browser tertentu belum diuji otomatis; verifikasi manual diperlukan saat mengubah layout.

## 8. Aksesibilitas dan Interaksi

**Sudah ada:**

- Label form dan atribut `for`/`id` pada login dan form utama.
- Modal memakai `role="dialog"`, `aria-modal="true"`, `aria-labelledby`/`aria-describedby`, focus trap, tombol Escape, dan pengembalian fokus.
- Pesan error validasi ditampilkan dalam elemen ber-role alert pada modal admin dan ringkasan error per field.
- Navigasi karyawan memiliki teks + ikon, bukan ikon saja.
- `prefers-reduced-motion` belum ditemukan; animasi yang ada minimal.

**Perlu perbaikan / audit:**

- **Kontras**: warna muted terang (`#94a3b8`, `#8793a5`, `#8996a9`, `#8290a5`) di atas putih berpotensi tidak memenuhi kontras teks normal; hitung dan gelapkan bila perlu.
- **Ukuran teks**: 9–11px untuk label/riwayat terlalu kecil untuk banyak pengguna; naikkan bertahap, prioritaskan informasi penting.
- **Target sentuh**: beberapa tombol kecil (mis. cek lokasi, tombol modal, logout 38–40px) di bawah rekomendasi 44×44px.
- **Fokus keyboard**: selain border fokus input login, belum ditemukan gaya `:focus-visible` global yang konsisten; tombol/link perlu indikator fokus jelas.
- **Penanda navigasi aktif**: layout admin memakai kelas `.active`; belum terlihat `aria-current="page"` pada markup yang diperiksa.
- **Inline handler**: banyak `onclick`/`onsubmit` di Blade dan gaya inline login; menyulitkan penerapan CSP ketat dan pemeliharaan.
- **Ikon Unicode**: rendering berbeda antar-OS/font, dapat terbaca aneh oleh screen reader; pertimbangkan SVG dengan `aria-hidden` dan teks alternatif.
- **Status langsung**: perubahan status live (tombol pulang muncul, modal) belum diuji dengan pembaca layar; pertimbangkan `aria-live` bila relevan.
- **Tabel**: perlu audit `<th scope>`, caption, dan scroll horizontal di layar sempit.
- **Konsistensi bahasa sapaan**: login memakai "Anda", area presensi memakai "Kamu"; pilih satu gaya atau sesuaikan konteks secara sengaja.

## 9. Pedoman untuk Perubahan Desain

1. **Sumber aset aktif adalah `public/css` dan `public/js`.** Jangan mengubah `resources/css/js` atau mengandalkan Vite/Tailwind tanpa migrasi menyeluruh.
2. **Gunakan palet yang ada**: navy untuk teks penting, biru untuk aksi/aktif, putih untuk kartu, latar `#f4f7fc`; hijau/kuning/merah hanya untuk makna semantik. Bila menambah warna, definisikan token di `dashboard-layout.css` dan dokumentasikan di sini.
3. **Pertahankan hierarki dua area**: admin padat dan lebar; karyawan fokus, maksimal 860px, mobile-first dengan bottom nav.
4. **Radius dan bayangan**: kartu 12–14px, tombol/input 8–11px, bayangan sangat halus; hindari bayangan berat kecuali modal.
5. **Tipografi**: Arial/Helvetica; hindari memuat font eksternal baru tanpa keputusan produk. Untuk teks baru, jangan menurunkan ukuran di bawah 12px untuk informasi penting dan pastikan kontras minimal 4,5:1 untuk teks normal.
6. **Aksesibilitas sejak awal**: target sentuh ≥44px bila memungkinkan, fokus terlihat, label eksplisit, `aria-current` untuk navigasi, modal mengikuti pola focus trap yang ada, jangan mengandalkan warna saja untuk menyampaikan status.
7. **Mobile**: uji pada lebar `<=700px`, `<=480px`, dan `<=360px`; pastikan bottom nav karyawan tidak menutupi konten (padding bawah 80px) dan form cuti tetap dapat digunakan satu tangan.
8. **Grafik**: Chart.js berasal dari CDN tanpa SRI; jangan menambah CDN baru. Rencana self-host/pin+SRI ada di [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).
9. **Copy**: Bahasa Indonesia, ringkas, langsung, konsisten dalam satu halaman; pesan error menjelaskan penyebab dan langkah berikutnya.
10. **Jangan reformat massal** `karyawan-dashboard.css` atau file minified lain; edit aturan yang relevan dan pertahankan diff kecil.

## 10. Peluang Peningkatan (Roadmap Desain)

1. **Tokenisasi**: pindahkan warna, radius, spacing, dan tipografi yang berulang ke variabel CSS; satukan komponen tombol/kartu/pill/form.
2. **Audit aksesibilitas**: kontras, ukuran font, target sentuh, fokus, tabel, dan screen reader; tambahkan test manual/otomatis.
3. **Pecah CSS**: pisahkan gaya karyawan dari `dashboard-layout.css`, tambahkan cache-busting versi aset.
4. **Ikon**: ganti glyph Unicode dengan set SVG inline yang konsisten.
5. **Komponen UI berulang**: pertimbangkan partial/komponen Blade untuk tombol, alert, pill, modal agar tidak duplication.
6. **Chart yang tangguh**: self-host Chart.js, keadaan loading/error yang jelas, dan tampilan tabel alternatif.
7. **Modernisasi frontend opsional**: hanya bila ada kebutuhan nyata; rencanakan migrasi Vite/Tailwind bersama CSP dan penghapusan aset lama.
8. **Dark mode / tema**: belum ada; pertimbangkan hanya setelah tokenisasi dan audit kontras selesai.

# Implementation Plan — SIMPEKA

Rencana kerja yang **disarankan** berdasarkan audit 25 Desember 2026, diperbarui 29 Desember 2026. Fase 0 (audit/dokumentasi), implementasi shift Pagi/Malam serta hari libur (bagian 2.1), dan jatah cuti tahunan (bagian 2.2) sudah selesai; item fase lain belum dikerjakan. Urutan mengikuti prioritas risiko; estimasi waktu sengaja tidak dicantumkan karena belum ada perencanaan kapasitas tim.

## 1. Prinsip Prioritas

- **P0 (sebelum production)**: memperbaiki risiko data/keamanan dan menyiapkan infrastruktur minimum.
- **P1 (setelah go-live awal / paralel)**: menutup celah operasional dan kualitas.
- **P2 (backlog)**: fitur pengembangan; dikerjakan hanya bila kebutuhan bisnis jelas.
- Setiap item selesai harus memenuhi kriteria penerimaan, memiliki test, dan memperbarui dokumen di `docs/`.

## 2. Fase 0 — Audit dan Dokumentasi (Selesai)

| Item | Status | Output |
|---|---|---|
| Audit struktur, database, fitur, test, UI | Selesai | 22 dokumen di `docs/` |
| Baseline test (historis, 25 Des 2026) | Selesai | 146 passed, 684 assertions |
| Perubahan source code saat audit | Tidak dilakukan | Working tree source tidak diubah pada pekerjaan dokumentasi audit |

**Tindak lanjut non-teknis:** dokumentasi sudah di-commit dan di-push; tidak ada file lama berstatus terhapus di working tree per 29 Desember 2026.

## 2.1 Implementasi 28 Desember 2026 — Shift Pagi/Malam dan Hari Libur (Selesai)

| Item | Status | Output |
|---|---|---|
| Dua shift global otomatis berulang (`pagi`, `malam`) | Selesai | `JadwalShiftService`, migration `jenis_shift`, halaman Pengaturan Kantor, test `ShiftAttendanceTest` |
| Hari libur manual + tutup/buka presensi hari ini | Selesai | Tabel `hari_libur`, `Admin\HariLiburController`, tombol di pengaturan/dashboard, test `HariLiburTest` |
| Integrasi monitoring, dashboard, rekam, laporan, CSV | Selesai | Info/kolom shift, filter shift laporan/CSV, cutoff dan verifikasi per shift, test `ShiftMonitoringTest` |
| Verifikasi | Selesai | 171 passed, 992 assertions saat implementasi; 20 migration `Ran` di lokal; `php -l`, `view:cache` lolos |
| Dokumentasi | Selesai | `DATABASE`, `FEATURES`, `ARCHITECTURE`, `KNOWN_ISSUES`, `CHANGELOG`, `PROJECT_STATUS`, `TESTING`, `SETUP`, `AI_CONTEXT`, `DECISIONS`, `DEVELOPMENT_RULES`, `IMPLEMENTATION_PLAN` |

**Tidak termasuk:** >2 shift/rotasi per karyawan, kalender libur nasional otomatis, browser/E2E test untuk JS terbaru, MySQL test. Perubahan sudah di-commit.

## 2.2 Implementasi 29 Desember 2026 — Jatah Cuti Tahunan (Selesai)

| Item | Status | Output |
|---|---|---|
| Kuota cuti tahunan per karyawan (default 12 hari kerja efektif) | Selesai | Kolom `pengaturan_lokasi.jatah_cuti_tahunan`, `JatahCutiService`, validasi pengajuan, test `JatahCutiTest` |
| Kartu shift dapat diklik dan input jatah cuti di Pengaturan Kantor | Selesai | Tautan kartu `?shift=pagi\|malam`, input `jatah_cuti_tahunan`, test halaman pengaturan |
| Tampilan sisa jatah cuti | Selesai | Kartu dashboard/cuti karyawan, stat detail karyawan, sisa jatah di daftar cuti admin |
| Verifikasi | Selesai | 186 passed, 1074 assertions; 22 migration `Ran` di lokal; `view:clear` sukses |
| Dokumentasi | Selesai | `FEATURES`, `DATABASE`, `DECISIONS` (ADR-018), `API_DOCUMENTATION`, `TESTING`, `CHANGELOG`, `PROJECT_OVERVIEW`, `PROJECT_STATUS`, `KNOWN_ISSUES`, `IMPLEMENTATION_PLAN` |

**Tidak termasuk:** carry-over antar tahun, kuota untuk `Izin`/`Sakit`/`Keperluan mendesak`, pembatalan cuti, lampiran bukti, batas durasi khusus, dan constraint eksklusif rentang tanggal.

## 3. Fase 1 (P0) — Perbaikan Kebenaran dan Konsistensi

| ID | Pekerjaan | Kriteria penerimaan |
|---|---|---|
| F1-01 | Samakan sumber waktu bisnis: gunakan `zona_waktu` jadwal untuk `SkorsService`, validasi/timestamp cuti, dan default tanggal rekam presensi; atau batasi zona waktu yang diizinkan | Test dengan `APP_TIMEZONE` ≠ `zona_waktu` lulus untuk aktivasi skors, pengajuan cuti, rekam presensi, dan presensi; tidak ada pergeseran tanggal di sekitar tengah malam |
| F1-02 | Hapus label `WIB` hardcoded di modal presensi; tampilkan label zona dinamis atau tanpa akhiran zona | Test/manual check untuk `Asia/Jakarta`, `Asia/Makassar`, `Asia/Jayapura` |
| F1-03 | Tampilkan filter `status_kepegawaian` di form daftar karyawan (backend sudah menerima) | Filter bekerja dan mempertahankan query string |
| F1-04 | Pastikan pesan validasi default tampil konsisten Bahasa Indonesia | Verifikasi di browser; tambahkan file bahasa jika diperlukan |
| F1-05 | Audit ulang `{!! $linkText !!}` dan penggunaan `innerHTML`; ganti ke markup aman bila memungkinkan | Tidak ada input pengguna yang masuk ke output tanpa escaping |

**Dependensi:** tidak ada. **Risiko:** perubahan zona waktu dapat mengubah perilaku laporan/test lama; siapkan test batas hari.

## 4. Fase 2 (P0) — Hardening Keamanan dan Operasional

| ID | Pekerjaan | Kriteria penerimaan |
|---|---|---|
| F2-01 | Terapkan konfigurasi production: `APP_DEBUG=false`, HTTPS, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, docroot `public/`, blokir dotfile | Checklist [DEPLOYMENT.md](DEPLOYMENT.md) lolos di staging |
| F2-02 | Tambahkan header keamanan (HSTS, nosniff, Referrer-Policy, frame-ancestors/X-Frame-Options) dan CSP setelah refactor inline handler/CDN | Header terverifikasi di response staging; tidak memutus fungsi |
| F2-03 | Self-host Chart.js dengan versi dipin (dan fallback lokal) atau minimal pin versi + SRI; hilangkan CDN tanpa integritas | Dashboard tetap berfungsi tanpa koneksi CDN; tidak ada skrip eksternal tanpa integritas |
| F2-04 | Invalidasi seluruh session pengguna saat password diubah/direset | Session lama tidak dapat mengakses route setelah reset; test fitur |
| F2-05 | Tambahkan alur reset password yang aman dan/atau halaman ganti password mandiri | Token sekali pakai/kedaluwarsa, rate limit, pesan tidak membocorkan akun, test |
| F2-06 | Sediakan manajemen admin minimal (buat/nonaktifkan/reset) atau prosedur operator terdokumentasi | Tidak ada ketergantungan pada edit DB manual; audit perubahan admin |
| F2-07 | Tinjau kebijakan rate limit login (mis. batas per akun selain per email+IP) tanpa membuka DoS | Test rate limit lama tetap lulus; keputusan terdokumentasi di DECISIONS |

**Dependensi:** F2-01/02 memerlukan akses server staging. F2-03 harus dikoordinasikan dengan CSP F2-02. **Risiko:** CSP dapat memblokir inline `onclick`/`onsubmit` yang banyak dipakai; lakukan bertahap.

## 5. Fase 3 (P0) — Database MySQL dan Integritas Transaksi

| ID | Pekerjaan | Kriteria penerimaan |
|---|---|---|
| F3-01 | Siapkan MySQL 8 staging; jalankan seluruh migration dari nol | Semua migration `Ran`; skema dan indeks sesuai [DATABASE.md](DATABASE.md) |
| F3-02 | Tambahkan test suite terhadap MySQL di CI/staging | Test domain lulus di MySQL tanpa perubahan perilaku |
| F3-03 | Uji konkurensi cuti, presensi, dan verifikasi `Tidak Hadir`; tambahkan penanganan error ramah/constraint bila perlu | Dua request paralel menghasilkan satu data dan pesan yang benar; tidak ada 500 |
| F3-04 | Migrasikan data lokal/production mengikuti [MIGRATION_PLAN.md](MIGRATION_PLAN.md) | Jumlah baris, relasi, checksum, dan smoke test terverifikasi; backup tersedia |

**Dependensi:** backup dan jendela maintenance; F2-01 sebaiknya sudah siap. **Risiko:** kehilangan data saat transfer; rollback harus teruji.

## 6. Fase 4 (P1) — Kualitas, Observability, dan Deployment

| ID | Pekerjaan | Kriteria penerimaan |
|---|---|---|
| F4-01 | Tambahkan test browser/E2E (Dusk atau Playwright) untuk login, presensi, cuti, verifikasi admin, modal | Skenario kritis lulus di CI/staging; mencakup mobile viewport |
| F4-02 | Tambahkan Pint check ke CI; pertimbangkan PHPStan/Larastan | CI gagal bila format/analisis gagal |
| F4-03 | Ukur coverage dan tetapkan ambang minimum yang realistis | Laporan coverage tersedia; ambang disepakati |
| F4-04 | Tambahkan logging/alert keamanan dan operasional (login gagal berulang, error 500, cron gagal) | Alert sampai ke kanal tim; tidak memuat data sensitif |
| F4-05 | Siapkan pipeline/runbook deployment, backup otomatis, dan uji restore | Rilis dan rollback dapat dilakukan konsisten; restore terbukti |
| F4-06 | Rapikan duplikat prefix migration untuk database baru (tanpa mengubah riwayat yang sudah berjalan) dan bersihkan scaffold tak terpakai setelah keputusan | Migration baru unik; tidak ada aset mati yang membingungkan |

## 7. Fase 5 (P2) — Backlog Pengembangan

Hanya diambil setelah kebutuhan bisnis dan desain disepakati:

- API publik/mobile dengan autentikasi token (Sanctum), rate limit, dan dokumentasi OpenAPI.
- Notifikasi email/WhatsApp untuk cuti, verifikasi, dan pengingat presensi.
- PWA/offline atau aplikasi mobile.
- Lampiran bukti cuti, pembatalan cuti, carry-over kuota, dan kalender libur nasional otomatis (kuota cuti tahunan dan libur manual per tanggal sudah tersedia).
- Multi-lokasi, lebih dari dua shift, rotasi, atau penugasan jadwal per karyawan (dua shift global `pagi`/`malam` sudah tersedia).
- Rentang hari libur sekaligus, hari libur berulang tahunan, dan kalender libur bersama.
- Koreksi presensi oleh karyawan dengan persetujuan admin; audit trail lebih rinci.
- Ekspor PDF/XLSX native, dashboard analitik lanjutan.
- 2FA untuk admin, SSO, dan manajemen peran lebih granular.
- Integrasi penggajian/HRIS.

## 8. Ringkasan Urutan Eksekusi yang Disarankan

```mermaid
flowchart LR
    F0[Fase 0<br/>Dokumentasi ✓] --> F1[Fase 1<br/>Konsistensi]
    F1 --> F2[Fase 2<br/>Keamanan & Ops]
    F2 --> F3[Fase 3<br/>MySQL & Integritas]
    F3 --> F4[Fase 4<br/>Kualitas & Rilis]
    F4 --> F5[Fase 5<br/>Backlog]
```

F1 dan F2 dapat berjalan paralel oleh orang berbeda. F3 sebaiknya selesai sebelum go-live multi-pengguna. F4-01/02 dapat dimulai lebih awal tanpa menunggu MySQL.

## 9. Definition of Done per Item

- Perilaku dan kriteria penerimaan terpenuhi, termasuk jalur error dan hak akses.
- Test baru relevan dan seluruh suite lulus; untuk perubahan DB, diuji di MySQL.
- Tidak ada regresi keamanan; tidak ada secret baru di repo.
- Dokumentasi terkait (`docs/`) diperbarui dan [KNOWN_ISSUES.md](KNOWN_ISSUES.md) ditinjau ulang.
- Perubahan dipecah dalam commit yang dapat ditinjau (bila diminta untuk commit).

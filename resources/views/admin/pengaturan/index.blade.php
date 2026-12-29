@extends('layouts.dashboard')

@section('title', 'Pengaturan Kantor - SIMPEKA')

@section('content')
    <link rel="stylesheet" href="{{ asset('css/admin-pengaturan.css') }}">
    <script src="{{ asset('js/admin-monitoring-presensi.js') }}" defer></script>
    @include('admin.partials.page-intro', [
        'title' => 'Pengaturan Kantor',
        'description' => 'Atur lokasi kantor, radius validasi GPS, jadwal shift, jatah cuti tahunan, dan hari libur karyawan.',
    ])

    @include('admin.partials.flash-alerts', [
        'successClass' => 'panel settings-alert settings-alert-success',
        'warningClass' => 'panel settings-alert settings-alert-warning',
        'errorClass' => 'panel settings-alert settings-alert-error',
        'errorHeading' => 'Periksa kembali data berikut:',
    ])

    @php
        $daftarHari = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
        $liburHariIni = $hariLibur->first(fn ($libur) => $libur->tanggal->toDateString() === $hariIni);
        $konfirmasiShift = $shiftSedangBerjalan
            ? 'Shift '.$daftarShift[$shiftDipilih].' sedang berjalan. Perubahan jadwal akan langsung berlaku untuk presensi berikutnya tanpa menghitung ulang data presensi yang sudah tercatat. Lanjutkan menyimpan?'
            : '';
    @endphp

    <section class="panel">
        <h2>Jadwal Shift</h2>
        <p class="muted">Presensi masuk dan pulang dipilih otomatis oleh sistem sesuai jam dan hari kerja. Klik kartu shift yang ingin diatur.</p>

        <div class="settings-shift-summary">
            @foreach ($ringkasanShift as $jenis => $shift)
                <a href="{{ route('admin.pengaturan.index', ['shift' => $jenis]) }}"
                   class="settings-shift-card {{ $jenis === $shiftDipilih ? 'is-selected' : '' }}"
                   @if ($jenis === $shiftDipilih) aria-current="true" @endif>
                    <span>
                        {{ $daftarShift[$jenis] }}
                        @if (!$shift->exists)
                            <small>Belum disimpan</small>
                        @endif
                    </span>
                    <strong>{{ substr($shift->jam_masuk, 0, 5) }}–{{ substr($shift->jam_pulang, 0, 5) }}</strong>
                    <small>
                        Masuk ditutup pukul {{ substr($shift->jam_pulang, 0, 5) }}, batas pulang pukul
                        {{ \Illuminate\Support\Carbon::parse('2000-01-01 '.$shift->jam_pulang)->addMinutes((int) $shift->batas_presensi_pulang_menit)->format('H:i') }}.
                        Hari kerja: {{ implode(', ', array_map(fn ($hari) => $daftarHari[$hari] ?? $hari, $shift->hari_kerja)) }}.
                    </small>
                </a>
            @endforeach
        </div>
    </section>

    <form method="POST" action="{{ route('admin.pengaturan.update') }}" data-confirm="{{ $konfirmasiShift }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="jenis_shift" value="{{ $shiftDipilih }}">

        <section class="panel">
            <h2>Lokasi Presensi</h2>
            <p class="muted">Koordinat kantor harus diisi sesuai lokasi sebenarnya. Karyawan hanya dapat presensi dalam radius yang ditentukan.</p>

            <label for="nama_lokasi">Nama lokasi</label>
            <input id="nama_lokasi" name="nama_lokasi" required maxlength="100"
                   value="{{ old('nama_lokasi', $lokasi?->nama_lokasi ?? 'Kantor Utama') }}"
                   class="settings-input">

            <div class="settings-grid">
                <div>
                    <label for="latitude">Latitude kantor</label>
                    <input id="latitude" name="latitude" type="number" step="any" min="-90" max="90" required
                           value="{{ old('latitude', $lokasi?->latitude) }}"
                           placeholder="-7.xxxxxxx"
                           class="settings-input">
                </div>
                <div>
                    <label for="longitude">Longitude kantor</label>
                    <input id="longitude" name="longitude" type="number" step="any" min="-180" max="180" required
                           value="{{ old('longitude', $lokasi?->longitude) }}"
                           placeholder="110.xxxxxxx"
                           class="settings-input">
                </div>
            </div>

            <label for="radius_meter">Radius presensi (meter)</label>
            <input id="radius_meter" name="radius_meter" type="number" min="10" max="1000" required
                   value="{{ old('radius_meter', $lokasi?->radius_meter ?? 100) }}"
                   placeholder="Masukkan batas radius presensi (maksimal 1000 Meter)"
                   class="settings-input">
            <p class="muted settings-helper">Nilai awal yang disarankan: 100 meter.</p>
        </section>

        <section class="panel">
            <h2>Jam Kerja {{ $daftarShift[$shiftDipilih] }}</h2>
            @if (!$jamKerja->exists)
                <p class="settings-notice">Jadwal {{ strtolower($daftarShift[$shiftDipilih]) }} belum pernah disimpan. Form ini menampilkan nilai awal yang disarankan.</p>
            @endif

            <label for="nama_pengaturan">Nama pengaturan</label>
            <input id="nama_pengaturan" name="nama_pengaturan" required maxlength="100"
                   value="{{ old('nama_pengaturan', $jamKerja->nama_pengaturan) }}"
                   class="settings-input">

            <div class="settings-grid">
                <div>
                    <label for="jam_masuk">Jam masuk</label>
                    <input id="jam_masuk" name="jam_masuk" type="time" required
                           value="{{ old('jam_masuk', substr($jamKerja->jam_masuk, 0, 5)) }}"
                           class="settings-input">
                </div>
                <div>
                    <label for="jam_pulang">Jam pulang</label>
                    <input id="jam_pulang" name="jam_pulang" type="time" required
                           value="{{ old('jam_pulang', substr($jamKerja->jam_pulang, 0, 5)) }}"
                           class="settings-input">
                </div>
            </div>

            <div class="settings-grid">
                <div>
                    <label for="batas_presensi_pulang_menit">Batas akhir presensi pulang (menit setelah jam pulang)</label>
                    <input id="batas_presensi_pulang_menit" name="batas_presensi_pulang_menit" type="number" min="1" max="360" required
                           value="{{ old('batas_presensi_pulang_menit', $jamKerja->batas_presensi_pulang_menit) }}"
                           class="settings-input">
                    <p class="muted settings-helper">Nilai awal 30 menit. Contoh: jam pulang 15:00 dengan batas 30 menit berarti presensi pulang tersedia sampai pukul 15:30.</p>
                </div>
                <div>
                    <label for="toleransi_menit">Toleransi keterlambatan (menit)</label>
                    <input id="toleransi_menit" name="toleransi_menit" type="number" min="0" max="180" required
                           value="{{ old('toleransi_menit', $jamKerja->toleransi_menit) }}"
                           class="settings-input">
                    <p class="muted settings-helper">Nilai awal 15 menit setelah jam masuk.</p>
                </div>
                <div>
                    <label for="zona_waktu">Zona waktu kantor</label>
                    <select id="zona_waktu" name="zona_waktu" required class="settings-input">
                        @foreach (['Asia/Jakarta' => 'WIB - Asia/Jakarta', 'Asia/Makassar' => 'WITA - Asia/Makassar', 'Asia/Jayapura' => 'WIT - Asia/Jayapura'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('zona_waktu', $jamKerja->zona_waktu ?? $zonaWaktu) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="muted settings-helper">Zona waktu berlaku untuk seluruh jadwal shift kantor.</p>
                </div>
            </div>

            @php
                $hariPilihan = old('hari_kerja', $jamKerja->hari_kerja ?? [1, 2, 3, 4, 5]);
            @endphp
            <div class="working-days-section">
                <label class="working-days-title">Hari kerja {{ $daftarShift[$shiftDipilih] }}</label>
                <p class="muted working-days-description">Pilih hari ketika karyawan dijadwalkan bekerja pada shift ini. Hari yang tidak dipilih tidak akan dihitung sebagai ketidakhadiran.</p>
                <div class="working-days-grid">
                    @foreach ($daftarHari as $nomorHari => $namaHari)
                        <label class="working-day-option">
                            <input type="checkbox" name="hari_kerja[]" value="{{ $nomorHari }}" @checked(in_array($nomorHari, array_map('intval', $hariPilihan), true))>
                            <span>{{ $namaHari }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <p class="muted settings-helper">Jam masuk ditutup saat jam pulang dan presensi pulang ditutup setelah batas presensi pulang. Jadwal Pagi dan Malam tidak boleh saling tumpang tindih pada hari kerja yang sama dan tidak boleh melewati tengah malam.</p>
        </section>

        <section class="panel">
            <h2>Jatah Cuti Tahunan</h2>
            <p class="muted">Jumlah hari kerja efektif cuti tahunan per karyawan dalam satu tahun kalender.</p>

            <label for="jatah_cuti_tahunan">Jatah cuti tahunan (hari)</label>
            <input id="jatah_cuti_tahunan" name="jatah_cuti_tahunan" type="number" min="0" max="365" required
                   value="{{ old('jatah_cuti_tahunan', $lokasi?->jatah_cuti_tahunan ?? 12) }}"
                   class="settings-input">
            <p class="muted settings-helper">Contoh: 12 hari. Pengajuan Cuti tahunan berstatus Menunggu dan Disetujui mengurangi jatah; pengajuan yang melebihi sisa ditolak. Izin, Sakit, dan Keperluan mendesak tidak mengurangi jatah.</p>
        </section>

        <button type="submit" class="logout-button settings-submit">
            Simpan Pengaturan
        </button>
    </form>

    <section class="panel" id="hari-libur">
        <h2>Hari Libur</h2>
        <p class="muted">Hari libur memblokir seluruh presensi masuk dan pulang pada tanggal tersebut. Hari kerja berikutnya kembali mengikuti jadwal shift otomatis.</p>

        @if ($liburHariIni)
            <div class="settings-today-holiday">
                <span>Hari ini presensi ditutup: <strong>{{ $liburHariIni->nama }}</strong>.</span>
                <form method="POST" action="{{ route('admin.presensi.buka-hari-ini') }}"
                      data-confirm="Buka kembali presensi hari ini?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="settings-holiday-delete">Buka Kembali Presensi Hari Ini</button>
                </form>
            </div>
        @endif

        <h3>Tambah Hari Libur Terjadwal</h3>
        <form method="POST" action="{{ route('admin.hari-libur.store') }}" class="settings-holiday-form">
            @csrf
            <div class="settings-grid">
                <div>
                    <label for="tanggal">Tanggal libur</label>
                    <input id="tanggal" name="tanggal" type="date" min="{{ $hariIni }}" required
                           value="{{ old('tanggal') }}" class="settings-input">
                    @error('tanggal')<p class="settings-helper" style="color:#b91c1c">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="nama_hari_libur">Nama hari libur</label>
                    <input id="nama_hari_libur" name="nama" maxlength="100" required
                           value="{{ old('nama') }}" placeholder="Contoh: Libur nasional" class="settings-input">
                    @error('nama')<p class="settings-helper" style="color:#b91c1c">{{ $message }}</p>@enderror
                </div>
            </div>
            <button type="submit" class="logout-button settings-submit">Tambah Hari Libur</button>
        </form>

        <div class="settings-holiday-list">
            @forelse ($hariLibur as $libur)
                <div class="settings-holiday-row">
                    <div>
                        <strong>{{ $libur->tanggal->format('d-m-Y') }}</strong>
                        <span>{{ $libur->nama }}</span>
                    </div>
                    <form method="POST" action="{{ route('admin.hari-libur.destroy', $libur) }}"
                          data-confirm="Hapus hari libur {{ $libur->nama }} tanggal {{ $libur->tanggal->format('d-m-Y') }}?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="settings-holiday-delete">Hapus</button>
                    </form>
                </div>
            @empty
                <p class="muted">Belum ada hari libur yang dijadwalkan.</p>
            @endforelse
        </div>
    </section>
@endsection

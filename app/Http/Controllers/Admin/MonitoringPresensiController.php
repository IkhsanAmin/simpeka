<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use App\Models\Presensi;
use App\Services\JadwalShiftService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonitoringPresensiController extends Controller
{
    public function __construct(private readonly JadwalShiftService $jadwalShift)
    {
    }

    public function index()
    {
        $zonaWaktu = $this->jadwalShift->zonaWaktu();
        $waktuSekarang = Carbon::now($zonaWaktu);
        $tanggal = $waktuSekarang->toDateString();
        $tanggalTampilan = $waktuSekarang->locale('id')->translatedFormat('d F Y');
        $hariLiburHariIni = $this->jadwalShift->hariLibur($tanggal);
        $shiftHariIni = $this->jadwalShift->shiftKerjaPada($tanggal);
        $hariKerja = $shiftHariIni->isNotEmpty();
        $batasAkhirHari = $this->jadwalShift->batasAkhirHari($tanggal);

        $presensi = Presensi::with(['pengguna', 'verifikator'])
            ->whereDate('tanggal', $tanggal)
            ->orderByRaw('CASE WHEN waktu_masuk IS NULL THEN 1 ELSE 0 END')
            ->orderBy('waktu_masuk')
            ->get();

        $totalPresensi = $presensi->count();
        $totalTerlambat = $presensi->where('menit_terlambat', '>', 0)->count();
        $belumPulang = $presensi->filter(fn ($item) => $item->waktu_masuk
            && ! $item->waktu_pulang
            && $item->status_kehadiran !== 'Lupa Presensi Pulang'
        )->count();

        $sudahLewatJamPulang = ! $hariLiburHariIni
            && $hariKerja
            && $batasAkhirHari !== null
            && $waktuSekarang->greaterThanOrEqualTo($batasAkhirHari);

        $perluVerifikasiPulang = collect();

        if (! $hariLiburHariIni) {
            $perluVerifikasiPulang = $presensi->filter(function ($item) use ($waktuSekarang, $tanggal) {
                if (! $item->waktu_masuk
                    || $item->waktu_pulang
                    || $item->status_kehadiran === 'Lupa Presensi Pulang') {
                    return false;
                }

                $shift = $this->jadwalShift->shiftUntukPresensi($item);

                return $shift !== null
                    && $waktuSekarang->greaterThanOrEqualTo($this->jadwalShift->batasPulang($tanggal, $shift));
            })->values();
        }

        $adaPresensiBelumPulang = $belumPulang > 0;
        $perluVerifikasi = collect();

        if ($sudahLewatJamPulang) {
            $perluVerifikasi = Pengguna::query()
                ->where('role', 'karyawan')
                ->where('status_akun', 'Aktif')
                ->where('status_kepegawaian', 'Aktif')
                ->whereDoesntHave('presensi', fn ($query) => $query->whereDate('tanggal', $tanggal))
                ->whereDoesntHave('cuti', function ($query) use ($tanggal) {
                    $query->where('status', 'Disetujui')
                        ->whereDate('tanggal_mulai', '<=', $tanggal)
                        ->whereDate('tanggal_selesai', '>=', $tanggal);
                })
                ->with(['cuti' => function ($query) use ($tanggal) {
                    $query->where('status', 'Menunggu')
                        ->whereDate('tanggal_mulai', '<=', $tanggal)
                        ->whereDate('tanggal_selesai', '>=', $tanggal);
                }])
                ->orderBy('nama')
                ->get();
        }

        return view('admin.monitoring-presensi.index', compact(
            'presensi',
            'totalPresensi',
            'totalTerlambat',
            'belumPulang',
            'hariKerja',
            'sudahLewatJamPulang',
            'perluVerifikasi',
            'perluVerifikasiPulang',
            'tanggalTampilan',
            'hariLiburHariIni',
            'shiftHariIni',
            'batasAkhirHari',
            'adaPresensiBelumPulang'
        ));
    }

    public function tandaiTidakHadir(Request $request, Pengguna $pengguna)
    {
        abort_unless($pengguna->role === 'karyawan', 404);
        abort_unless(
            $pengguna->status_akun === 'Aktif' && $pengguna->status_kepegawaian === 'Aktif',
            422,
            'Hanya karyawan aktif yang dapat diverifikasi.'
        );

        $validated = $request->validate([
            'catatan_verifikasi' => ['nullable', 'string', 'max:2000'],
        ]);

        $zonaWaktu = $this->jadwalShift->zonaWaktu();
        $waktuSekarang = Carbon::now($zonaWaktu);
        $tanggal = $waktuSekarang->toDateString();
        $hariLiburHariIni = $this->jadwalShift->hariLibur($tanggal);

        if ($hariLiburHariIni) {
            throw ValidationException::withMessages([
                'presensi' => 'Presensi ditutup hari ini karena '.$hariLiburHariIni->nama.'.',
            ]);
        }

        if ($this->jadwalShift->semuaJadwal()->isEmpty()) {
            throw ValidationException::withMessages([
                'presensi' => 'Pengaturan shift kerja belum tersedia.',
            ]);
        }

        $shiftTerakhir = $this->jadwalShift->shiftTerakhir($tanggal);
        $batasAkhirHari = $this->jadwalShift->batasAkhirHari($tanggal);

        if (! $shiftTerakhir || ! $batasAkhirHari) {
            throw ValidationException::withMessages([
                'presensi' => 'Tanggal ini bukan hari kerja sesuai pengaturan kantor.',
            ]);
        }

        if ($waktuSekarang->lt($batasAkhirHari)) {
            throw ValidationException::withMessages([
                'presensi' => 'Verifikasi ketidakhadiran hanya tersedia setelah shift terakhir selesai pada pukul '.$batasAkhirHari->format('H:i').'.',
            ]);
        }

        DB::transaction(function () use ($pengguna, $shiftTerakhir, $waktuSekarang, $tanggal, $validated) {
            Pengguna::query()->whereKey($pengguna->id)->lockForUpdate()->firstOrFail();

            if (Presensi::query()->where('pengguna_id', $pengguna->id)->whereDate('tanggal', $tanggal)->exists()) {
                throw ValidationException::withMessages([
                    'presensi' => 'Karyawan ini sudah memiliki catatan presensi hari ini.',
                ]);
            }

            $adaCutiDisetujui = $pengguna->cuti()
                ->where('status', 'Disetujui')
                ->whereDate('tanggal_mulai', '<=', $tanggal)
                ->whereDate('tanggal_selesai', '>=', $tanggal)
                ->exists();

            if ($adaCutiDisetujui) {
                throw ValidationException::withMessages([
                    'presensi' => 'Karyawan memiliki cuti atau izin yang sudah disetujui pada tanggal ini.',
                ]);
            }

            $adaCutiMenunggu = $pengguna->cuti()
                ->where('status', 'Menunggu')
                ->whereDate('tanggal_mulai', '<=', $tanggal)
                ->whereDate('tanggal_selesai', '>=', $tanggal)
                ->exists();

            if ($adaCutiMenunggu) {
                throw ValidationException::withMessages([
                    'presensi' => 'Selesaikan pengajuan cuti atau izin yang masih menunggu keputusan terlebih dahulu.',
                ]);
            }

            Presensi::query()->create([
                'pengguna_id' => $pengguna->id,
                'pengaturan_jam_kerja_id' => $shiftTerakhir->id,
                'jenis_shift' => null,
                'tanggal' => $tanggal,
                'waktu_masuk' => null,
                'waktu_pulang' => null,
                'latitude_masuk' => null,
                'longitude_masuk' => null,
                'latitude_pulang' => null,
                'longitude_pulang' => null,
                'status_kehadiran' => 'Tidak Hadir',
                'menit_terlambat' => 0,
                'diverifikasi_oleh' => auth()->id(),
                'diverifikasi_pada' => $waktuSekarang,
                'catatan_verifikasi' => $validated['catatan_verifikasi'] ?? null,
            ]);
        });

        return redirect()
            ->route('admin.monitoring-presensi')
            ->with('success', 'Status karyawan berhasil ditetapkan sebagai Tidak Hadir.');
    }

    public function verifikasiLupaPulang(Request $request, Presensi $presensi)
    {
        $validated = $request->validate([
            'catatan_verifikasi' => ['nullable', 'string', 'max:2000'],
        ]);

        $zonaWaktu = $this->jadwalShift->zonaWaktu();
        $waktuSekarang = Carbon::now($zonaWaktu);
        $tanggal = $waktuSekarang->toDateString();
        $hariLiburHariIni = $this->jadwalShift->hariLibur($tanggal);

        if ($hariLiburHariIni) {
            throw ValidationException::withMessages([
                'presensi' => 'Presensi ditutup hari ini karena '.$hariLiburHariIni->nama.'.',
            ]);
        }

        DB::transaction(function () use ($presensi, $tanggal, $waktuSekarang, $validated) {
            $presensiTerkunci = Presensi::query()
                ->whereKey($presensi->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! $presensiTerkunci->waktu_masuk
                || $presensiTerkunci->waktu_pulang
                || in_array($presensiTerkunci->status_kehadiran, ['Tidak Hadir', 'Lupa Presensi Pulang'], true)
                || $presensiTerkunci->tanggal->toDateString() !== $tanggal
            ) {
                throw ValidationException::withMessages([
                    'presensi' => 'Catatan presensi ini tidak memenuhi syarat verifikasi lupa presensi pulang.',
                ]);
            }

            $shift = $this->jadwalShift->shiftUntukPresensi($presensiTerkunci);
            if (! $shift) {
                throw ValidationException::withMessages([
                    'presensi' => 'Jadwal shift untuk presensi ini tidak ditemukan.',
                ]);
            }

            $batasPresensiPulang = $this->jadwalShift->batasPulang($tanggal, $shift);
            if ($waktuSekarang->lt($batasPresensiPulang)) {
                throw ValidationException::withMessages([
                    'presensi' => 'Verifikasi lupa presensi pulang hanya tersedia setelah batas presensi pulang berakhir pada pukul '.$batasPresensiPulang->format('H:i').'.',
                ]);
            }

            $presensiTerkunci->update([
                'status_kehadiran' => 'Lupa Presensi Pulang',
                'diverifikasi_oleh' => auth()->id(),
                'diverifikasi_pada' => $waktuSekarang,
                'catatan_verifikasi' => $validated['catatan_verifikasi'] ?? null,
            ]);
        });

        return redirect()
            ->route('admin.monitoring-presensi')
            ->with('success', 'Lupa presensi pulang berhasil diverifikasi.');
    }
}

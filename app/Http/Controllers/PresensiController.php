<?php

namespace App\Http\Controllers;

use App\Models\PengaturanLokasi;
use App\Models\Presensi;
use App\Services\JadwalShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class PresensiController extends Controller
{
    public function __construct(private readonly JadwalShiftService $jadwalShift)
    {
    }

    public function masuk(Request $request): JsonResponse
    {
        return $this->simpanPresensi($request, 'masuk');
    }

    public function pulang(Request $request): JsonResponse
    {
        return $this->simpanPresensi($request, 'pulang');
    }

    private function simpanPresensi(Request $request, string $aksi): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lokasi = PengaturanLokasi::kantor();
        if (! $lokasi || $lokasi->latitude === null || $lokasi->longitude === null) {
            throw ValidationException::withMessages([
                'lokasi' => 'Lokasi kantor belum diatur oleh admin.',
            ]);
        }

        $jarak = $this->hitungJarak(
            (float) $lokasi->latitude,
            (float) $lokasi->longitude,
            (float) $data['latitude'],
            (float) $data['longitude']
        );

        if ($jarak > $lokasi->radius_meter) {
            throw ValidationException::withMessages([
                'lokasi' => 'Kamu berada di luar radius presensi. Jarak dari kantor sekitar '.round($jarak).' meter, sedangkan radius yang diizinkan '.$lokasi->radius_meter.' meter.',
            ]);
        }

        $zonaWaktu = $this->jadwalShift->zonaWaktu();
        $waktuSekarang = Carbon::now($zonaWaktu);
        $tanggal = $waktuSekarang->toDateString();
        $penggunaId = $request->user()->id;

        $hariLibur = $this->jadwalShift->hariLibur($tanggal);
        if ($hariLibur) {
            throw ValidationException::withMessages([
                'presensi' => 'Presensi ditutup hari ini karena '.$hariLibur->nama.'.',
            ]);
        }

        if ($aksi === 'masuk') {
            if ($this->jadwalShift->semuaJadwal()->isEmpty()) {
                throw ValidationException::withMessages([
                    'jam_kerja' => 'Pengaturan shift kerja belum tersedia. Hubungi admin.',
                ]);
            }

            if (Presensi::query()->where('pengguna_id', $penggunaId)->whereDate('tanggal', $tanggal)->exists()) {
                throw ValidationException::withMessages([
                    'presensi' => 'Kamu sudah melakukan presensi masuk hari ini.',
                ]);
            }

            $shift = $this->jadwalShift->shiftUntukMasuk($waktuSekarang);
            if (! $shift) {
                $shiftBerikutnya = $this->jadwalShift->shiftBerikutnya($waktuSekarang);

                if (! $this->jadwalShift->hariKerja($tanggal)) {
                    $pesan = 'Hari ini bukan jadwal hari kerja kantor. Kamu tidak perlu melakukan presensi.';
                } elseif ($shiftBerikutnya) {
                    $jamBuka = $this->jadwalShift->jamMasuk($tanggal, $shiftBerikutnya)->format('H:i');
                    $pesan = 'Presensi masuk belum dibuka. Shift '.ucfirst($shiftBerikutnya->jenis_shift).' dimulai pukul '.$jamBuka.'.';
                } else {
                    $pesan = 'Presensi masuk hari ini sudah ditutup.';
                }

                throw ValidationException::withMessages(['presensi' => $pesan]);
            }

            $batasTerlambat = $this->jadwalShift->jamMasuk($tanggal, $shift)
                ->addMinutes((int) $shift->toleransi_menit);
            $menitTerlambat = $waktuSekarang->greaterThan($batasTerlambat)
                ? (int) $batasTerlambat->diffInMinutes($waktuSekarang)
                : 0;

            try {
                $presensi = Presensi::query()->create([
                    'pengguna_id' => $penggunaId,
                    'pengaturan_jam_kerja_id' => $shift->id,
                    'jenis_shift' => $shift->jenis_shift,
                    'tanggal' => $tanggal,
                    'waktu_masuk' => $waktuSekarang,
                    'latitude_masuk' => $data['latitude'],
                    'longitude_masuk' => $data['longitude'],
                    'status_kehadiran' => $menitTerlambat > 0 ? 'Terlambat' : 'Hadir',
                    'menit_terlambat' => $menitTerlambat,
                ]);
            } catch (Throwable $exception) {
                if (Presensi::query()->where('pengguna_id', $penggunaId)->whereDate('tanggal', $tanggal)->exists()) {
                    throw ValidationException::withMessages([
                        'presensi' => 'Kamu sudah melakukan presensi masuk hari ini.',
                    ]);
                }

                throw $exception;
            }

            return response()->json([
                'message' => 'Presensi masuk berhasil disimpan.',
                'waktu' => $presensi->waktu_masuk->format('H:i'),
                'status' => $presensi->status_kehadiran,
                'menit_terlambat' => $presensi->menit_terlambat,
                'shift' => ucfirst($shift->jenis_shift),
            ]);
        }

        $presensi = Presensi::query()
            ->where('pengguna_id', $penggunaId)
            ->whereDate('tanggal', $tanggal)
            ->first();

        if (! $presensi) {
            throw ValidationException::withMessages([
                'presensi' => 'Kamu belum melakukan presensi masuk hari ini.',
            ]);
        }

        $shift = $this->jadwalShift->shiftUntukPresensi($presensi);
        if (! $shift) {
            throw ValidationException::withMessages([
                'presensi' => 'Jadwal shift untuk presensi ini tidak ditemukan. Hubungi admin.',
            ]);
        }

        $jamPulangHariIni = $this->jadwalShift->jamPulang($tanggal, $shift);
        $batasPresensiPulang = $this->jadwalShift->batasPulang($tanggal, $shift);

        if ($waktuSekarang->lt($jamPulangHariIni)) {
            throw ValidationException::withMessages([
                'presensi' => 'Presensi pulang baru tersedia mulai pukul '.$jamPulangHariIni->format('H:i').'.',
            ]);
        }

        if ($waktuSekarang->greaterThanOrEqualTo($batasPresensiPulang)) {
            throw ValidationException::withMessages([
                'presensi' => 'Batas presensi pulang telah berakhir. Silakan hubungi admin untuk verifikasi lupa presensi pulang.',
            ]);
        }

        $berhasilPulang = Presensi::query()
            ->whereKey($presensi->id)
            ->whereNull('waktu_pulang')
            ->update([
                'waktu_pulang' => $waktuSekarang,
                'latitude_pulang' => $data['latitude'],
                'longitude_pulang' => $data['longitude'],
            ]);

        if ($berhasilPulang !== 1) {
            throw ValidationException::withMessages([
                'presensi' => 'Presensi pulang hari ini sudah tercatat.',
            ]);
        }

        $presensi->refresh();

        return response()->json([
            'message' => 'Presensi pulang berhasil disimpan.',
            'waktu' => $presensi->waktu_pulang->format('H:i'),
        ]);
    }

    private function hitungJarak(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $radiusBumi = 6371000;
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLon = deg2rad($lon2 - $lon1);

        $a = sin($deltaLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($deltaLon / 2) ** 2;

        return $radiusBumi * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}

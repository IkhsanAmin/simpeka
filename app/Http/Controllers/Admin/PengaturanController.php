<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HariLibur;
use App\Models\PengaturanJamKerja;
use App\Models\PengaturanLokasi;
use App\Services\JadwalShiftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PengaturanController extends Controller
{
    public function __construct(private readonly JadwalShiftService $jadwalShift)
    {
    }

    public function index(Request $request)
    {
        $lokasi = PengaturanLokasi::kantor();
        $daftarShift = JadwalShiftService::pilihanShift();
        $shiftDipilih = $request->old('jenis_shift', $request->query('shift', JadwalShiftService::SHIFT_PAGI));

        if (! array_key_exists($shiftDipilih, $daftarShift)) {
            $shiftDipilih = JadwalShiftService::SHIFT_PAGI;
        }

        $jamKerja = $this->jadwalShift->jadwalTampilan($shiftDipilih);
        $zonaWaktu = $this->jadwalShift->zonaWaktu();
        $shiftBeroperasi = $this->jadwalShift->shiftBeroperasi($this->jadwalShift->sekarang());
        $shiftSedangBerjalan = $shiftBeroperasi?->jenis_shift === $shiftDipilih;
        $ringkasanShift = collect($daftarShift)->map(
            fn (string $label, string $jenis) => $this->jadwalShift->jadwalTampilan($jenis)
        );
        $hariLibur = HariLibur::query()->orderBy('tanggal')->get();
        $hariIni = $this->jadwalShift->sekarang()->toDateString();

        return view('admin.pengaturan.index', compact(
            'lokasi',
            'jamKerja',
            'daftarShift',
            'shiftDipilih',
            'shiftSedangBerjalan',
            'ringkasanShift',
            'hariLibur',
            'hariIni',
            'zonaWaktu'
        ));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'jenis_shift' => ['required', 'in:'.JadwalShiftService::SHIFT_PAGI.','.JadwalShiftService::SHIFT_MALAM],
            'nama_lokasi' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meter' => ['required', 'integer', 'between:10,1000'],
            'jatah_cuti_tahunan' => ['required', 'integer', 'between:0,365'],
            'nama_pengaturan' => ['required', 'string', 'max:100'],
            'jam_masuk' => ['required', 'date_format:H:i'],
            'jam_pulang' => ['required', 'date_format:H:i', 'after:jam_masuk'],
            'batas_presensi_pulang_menit' => ['required', 'integer', 'between:1,360'],
            'toleransi_menit' => ['required', 'integer', 'between:0,180'],
            'zona_waktu' => ['required', 'timezone'],
            'hari_kerja' => ['required', 'array', 'min:1'],
            'hari_kerja.*' => ['required', 'integer', 'between:1,7', 'distinct'],
        ]);

        $jenisShift = $validated['jenis_shift'];
        $jenisLain = $jenisShift === JadwalShiftService::SHIFT_PAGI
            ? JadwalShiftService::SHIFT_MALAM
            : JadwalShiftService::SHIFT_PAGI;

        if ($this->jadwalShift->menit($validated['jam_pulang']) + (int) $validated['batas_presensi_pulang_menit'] > 1440) {
            throw ValidationException::withMessages([
                'batas_presensi_pulang_menit' => 'Batas presensi pulang tidak boleh melewati tengah malam.',
            ]);
        }

        $dataOperasional = [
            'jam_masuk' => $validated['jam_masuk'],
            'jam_pulang' => $validated['jam_pulang'],
            'batas_presensi_pulang_menit' => (int) $validated['batas_presensi_pulang_menit'],
            'hari_kerja' => array_map('intval', $validated['hari_kerja']),
        ];

        $shiftLain = $this->jadwalShift->jadwal($jenisLain);
        $dataShiftLain = $shiftLain
            ? [
                'jam_masuk' => $shiftLain->jam_masuk,
                'jam_pulang' => $shiftLain->jam_pulang,
                'batas_presensi_pulang_menit' => (int) $shiftLain->batas_presensi_pulang_menit,
                'hari_kerja' => $shiftLain->hari_kerja,
            ]
            : JadwalShiftService::defaultShift($jenisLain);

        if ($this->jadwalShift->rentangTumpangTindih($dataOperasional, $dataShiftLain)) {
            throw ValidationException::withMessages([
                'jam_masuk' => 'Jadwal '.JadwalShiftService::pilihanShift()[$jenisShift].' tidak boleh tumpang tindih dengan jadwal '.JadwalShiftService::pilihanShift()[$jenisLain].'.',
            ]);
        }

        DB::transaction(function () use ($validated, $jenisShift, $jenisLain) {
            PengaturanLokasi::query()->updateOrCreate(
                ['id' => 1],
                [
                    'nama_lokasi' => $validated['nama_lokasi'],
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'radius_meter' => $validated['radius_meter'],
                    'jatah_cuti_tahunan' => (int) $validated['jatah_cuti_tahunan'],
                ]
            );

            PengaturanJamKerja::query()->updateOrCreate(
                ['jenis_shift' => $jenisShift],
                [
                    'jenis_shift' => $jenisShift,
                    'nama_pengaturan' => $validated['nama_pengaturan'],
                    'jam_masuk' => $validated['jam_masuk'],
                    'jam_pulang' => $validated['jam_pulang'],
                    'batas_presensi_pulang_menit' => $validated['batas_presensi_pulang_menit'],
                    'toleransi_menit' => $validated['toleransi_menit'],
                    'zona_waktu' => $validated['zona_waktu'],
                    'hari_kerja' => array_map('intval', $validated['hari_kerja']),
                ]
            );

            $defaultLain = JadwalShiftService::defaultShift($jenisLain);
            $defaultLain['zona_waktu'] = $validated['zona_waktu'];

            PengaturanJamKerja::query()->firstOrCreate(
                ['jenis_shift' => $jenisLain],
                $defaultLain
            );

            PengaturanJamKerja::query()->update(['zona_waktu' => $validated['zona_waktu']]);
        });

        return redirect()
            ->route('admin.pengaturan.index', ['shift' => $jenisShift])
            ->with('success', 'Pengaturan kantor dan '.strtolower(JadwalShiftService::pilihanShift()[$jenisShift]).' berhasil disimpan.');
    }
}

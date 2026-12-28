<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HariLibur;
use App\Models\Presensi;
use App\Services\JadwalShiftService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class HariLiburController extends Controller
{
    public function __construct(private readonly JadwalShiftService $jadwalShift)
    {
    }

    public function store(Request $request)
    {
        $hariIni = Carbon::now($this->jadwalShift->zonaWaktu())->toDateString();

        $validated = $request->validate([
            'tanggal' => [
                'required',
                'date',
                'after_or_equal:'.$hariIni,
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (HariLibur::query()->whereDate('tanggal', $value)->exists()) {
                        $fail('Tanggal tersebut sudah terdaftar sebagai hari libur.');
                    }
                },
            ],
            'nama' => ['required', 'string', 'max:100'],
        ]);

        HariLibur::query()->create([
            'tanggal' => Carbon::parse($validated['tanggal'])->toDateString(),
            'nama' => $validated['nama'],
            'dibuat_oleh' => $request->user()->id,
        ]);

        return back()->with('success', 'Hari libur berhasil ditambahkan.');
    }

    public function destroy(HariLibur $hariLibur)
    {
        $tanggal = $hariLibur->tanggal->format('d-m-Y');
        $hariLibur->delete();

        return redirect()
            ->route('admin.pengaturan.index')
            ->with('success', 'Hari libur tanggal '.$tanggal.' berhasil dihapus.');
    }

    public function tutupHariIni(Request $request)
    {
        $tanggal = Carbon::now($this->jadwalShift->zonaWaktu())->toDateString();
        $hariLibur = HariLibur::query()->whereDate('tanggal', $tanggal)->first();

        if ($hariLibur) {
            return back()->with('success', 'Presensi hari ini sudah ditutup: '.$hariLibur->nama.'.');
        }

        $jumlahPresensi = Presensi::query()->whereDate('tanggal', $tanggal)->count();

        HariLibur::query()->create([
            'tanggal' => $tanggal,
            'nama' => 'Presensi ditutup hari ini',
            'dibuat_oleh' => $request->user()->id,
        ]);

        $response = back()->with('success', 'Presensi hari ini berhasil ditutup untuk seluruh karyawan.');

        if ($jumlahPresensi > 0) {
            $response->with(
                'warning',
                'Terdapat '.$jumlahPresensi.' catatan presensi yang sudah dibuat hari ini. Catatan lama tetap disimpan dan tidak dihapus otomatis.'
            );
        }

        return $response;
    }

    public function bukaHariIni(Request $request)
    {
        $tanggal = Carbon::now($this->jadwalShift->zonaWaktu())->toDateString();
        $hariLibur = HariLibur::query()->whereDate('tanggal', $tanggal)->first();

        if (! $hariLibur) {
            return back()->with('success', 'Presensi hari ini sudah dibuka.');
        }

        $hariLibur->delete();

        return back()->with('success', 'Presensi hari ini berhasil dibuka kembali.');
    }
}

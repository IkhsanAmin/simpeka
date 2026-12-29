<?php

namespace App\Http\Controllers;

use App\Models\Cuti;
use App\Models\PengaturanLokasi;
use App\Models\Pengguna;
use App\Models\Presensi;
use App\Services\JadwalShiftService;
use App\Services\JatahCutiService;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function __construct(
        private readonly JadwalShiftService $jadwalShift,
        private readonly JatahCutiService $jatahCutiService
    ) {
    }

    public function admin()
    {
        $waktuSekarang = $this->jadwalShift->sekarang();
        $hariIni = $waktuSekarang->toDateString();
        $hariLiburHariIni = $this->jadwalShift->hariLibur($hariIni);
        $shiftBeroperasi = $this->jadwalShift->shiftBeroperasi($waktuSekarang);
        $shiftBerikutnya = $this->jadwalShift->shiftBerikutnya($waktuSekarang);
        $jumlahPresensiHariIni = Presensi::whereDate('tanggal', $hariIni)->count();

        $jumlahKaryawan = Pengguna::where('role', 'karyawan')
            ->where('status_akun', 'Aktif')
            ->count();

        $jumlahAkunNonaktif = Pengguna::where('role', 'karyawan')
            ->where('status_akun', 'Nonaktif')
            ->count();

        $hadirHariIni = Presensi::whereDate('tanggal', $hariIni)
            ->whereNotNull('waktu_masuk')
            ->count();

        $terlambatHariIni = Presensi::whereDate('tanggal', $hariIni)
            ->where('menit_terlambat', '>', 0)
            ->count();

        $tidakHadirHariIni = Presensi::whereDate('tanggal', $hariIni)
            ->where('status_kehadiran', 'Tidak Hadir')
            ->count();

        $cutiMenunggu = Cuti::where('status', 'Menunggu')->count();

        $cutiTerbaru = Cuti::with('pengguna')
            ->latest('tanggal_diajukan')
            ->take(5)
            ->get();

        $karyawanTerbaru = Pengguna::where('role', 'karyawan')
            ->orderByDesc('created_at')
            ->take(5)
            ->get();

        $presensiTerbaru = Presensi::with('pengguna')
            ->whereDate('tanggal', $hariIni)
            ->latest('updated_at')
            ->take(8)
            ->get();

        $grafikPresensi = collect(range(6, 0))->map(function ($hari) use ($waktuSekarang) {
            $tanggalGrafik = $waktuSekarang->copy()->subDays($hari);
            $tanggal = $tanggalGrafik->toDateString();

            return [
                'label' => $tanggalGrafik->format('d/m'),
                'total' => Presensi::whereDate('tanggal', $tanggal)
                    ->whereNotNull('waktu_masuk')
                    ->count(),
            ];
        });

        return view('admin.dashboard', compact(
            'jumlahKaryawan',
            'jumlahAkunNonaktif',
            'hadirHariIni',
            'terlambatHariIni',
            'tidakHadirHariIni',
            'cutiMenunggu',
            'cutiTerbaru',
            'karyawanTerbaru',
            'presensiTerbaru',
            'grafikPresensi',
            'hariLiburHariIni',
            'shiftBeroperasi',
            'shiftBerikutnya',
            'jumlahPresensiHariIni'
        ));
    }

    public function karyawan()
    {
        $pengguna = auth()->user();
        $zonaWaktu = $this->jadwalShift->zonaWaktu();
        $waktuSekarang = Carbon::now($zonaWaktu);
        $hariIni = $waktuSekarang->toDateString();
        $hariLiburHariIni = $this->jadwalShift->hariLibur($hariIni);
        $hariKerjaHariIni = $this->jadwalShift->hariKerja($hariIni);
        $shiftMasukHariIni = $this->jadwalShift->shiftUntukMasuk($waktuSekarang);
        $shiftBerikutnyaHariIni = $this->jadwalShift->shiftBerikutnya($waktuSekarang);
        $shiftBeroperasiHariIni = $this->jadwalShift->shiftBeroperasi($waktuSekarang);

        $presensiHariIni = $pengguna->presensi()
            ->whereDate('tanggal', $hariIni)
            ->first();

        $shiftPresensiHariIni = $presensiHariIni
            ? $this->jadwalShift->shiftUntukPresensi($presensiHariIni)
            : null;
        $jamPulangHariIni = $shiftPresensiHariIni
            ? $this->jadwalShift->jamPulang($hariIni, $shiftPresensiHariIni)
            : null;
        $batasPresensiPulangHariIni = $shiftPresensiHariIni
            ? $this->jadwalShift->batasPulang($hariIni, $shiftPresensiHariIni)
            : null;
        $presensiPulangTersediaHariIni = ! $hariLiburHariIni
            && $shiftPresensiHariIni !== null
            && $jamPulangHariIni !== null
            && $batasPresensiPulangHariIni !== null
            && $waktuSekarang->greaterThanOrEqualTo($jamPulangHariIni)
            && $waktuSekarang->lt($batasPresensiPulangHariIni);
        $sudahLewatJamPulangHariIni = $shiftPresensiHariIni !== null
            && $batasPresensiPulangHariIni !== null
            && $waktuSekarang->greaterThanOrEqualTo($batasPresensiPulangHariIni);

        $riwayatPresensi = $pengguna->presensi()
            ->with('verifikator')
            ->orderByDesc('tanggal')
            ->take(5)
            ->get();

        $totalPresensi = $pengguna->presensi()->whereNotNull('waktu_masuk')->count();

        $cutiTerbaru = $pengguna->cuti()
            ->orderByDesc('tanggal_diajukan')
            ->take(3)
            ->get();

        $cutiSedangBerlangsung = $pengguna->cuti()
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', '<=', $hariIni)
            ->whereDate('tanggal_selesai', '>=', $hariIni)
            ->orderBy('tanggal_selesai')
            ->get();

        $jatahCuti = $this->jatahCutiService->ringkasanCuti($pengguna);

        $lokasiKantor = PengaturanLokasi::kantor();

        return view('karyawan.dashboard', compact(
            'pengguna',
            'jatahCuti',
            'presensiHariIni',
            'riwayatPresensi',
            'totalPresensi',
            'cutiTerbaru',
            'cutiSedangBerlangsung',
            'lokasiKantor',
            'zonaWaktu',
            'hariKerjaHariIni',
            'hariLiburHariIni',
            'shiftMasukHariIni',
            'shiftBerikutnyaHariIni',
            'shiftBeroperasiHariIni',
            'shiftPresensiHariIni',
            'sudahLewatJamPulangHariIni',
            'presensiPulangTersediaHariIni',
            'jamPulangHariIni',
            'batasPresensiPulangHariIni'
        ));
    }
}

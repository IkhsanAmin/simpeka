<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\Pengguna;
use App\Models\PengaturanLokasi;
use Illuminate\Support\Carbon;

class JatahCutiService
{
    public const DEFAULT_JATAH = 12;

    public function __construct(private readonly JadwalShiftService $jadwalShift)
    {
    }

    public function jatahTahunan(): int
    {
        return (int) (PengaturanLokasi::kantor()?->jatah_cuti_tahunan ?? self::DEFAULT_JATAH);
    }

    public function hariKerjaEfektif(Carbon|string $mulai, Carbon|string $selesai): int
    {
        return $this->hitungHariKerjaEfektif(
            $mulai,
            $selesai,
            $this->hariLiburPadaRentang($mulai, $selesai),
            $this->hariKerjaMingguan()
        );
    }

    public function hariKerjaPerTahun(Carbon|string $mulai, Carbon|string $selesai): array
    {
        $zona = $this->jadwalShift->zonaWaktu();
        $awal = Carbon::parse($this->tanggalString($mulai), $zona)->startOfDay();
        $akhir = Carbon::parse($this->tanggalString($selesai), $zona)->startOfDay();

        if ($akhir->lt($awal)) {
            return [];
        }

        $mingguan = $this->hariKerjaMingguan();
        $perTahun = [];

        for ($tahun = $awal->year; $tahun <= $akhir->year; $tahun++) {
            $awalTahun = max($awal->toDateString(), $tahun.'-01-01');
            $akhirTahun = min($akhir->toDateString(), $tahun.'-12-31');

            if ($awalTahun > $akhirTahun) {
                continue;
            }

            $perTahun[$tahun] = $this->hitungHariKerjaEfektif(
                $awalTahun,
                $akhirTahun,
                $this->hariLiburPadaTahun($tahun),
                $mingguan
            );
        }

        return $perTahun;
    }

    public function ringkasanCuti(Pengguna $pengguna, ?int $tahun = null): array
    {
        $tahun ??= (int) $this->jadwalShift->sekarang()->year;
        $jatah = $this->jatahTahunan();
        $libur = $this->hariLiburPadaTahun($tahun);
        $mingguan = $this->hariKerjaMingguan();
        $awalTahun = $tahun.'-01-01';
        $akhirTahun = $tahun.'-12-31';

        $daftarCuti = $pengguna->cuti()
            ->where('jenis_cuti', 'Cuti tahunan')
            ->whereIn('status', ['Menunggu', 'Disetujui'])
            ->whereDate('tanggal_mulai', '<=', $akhirTahun)
            ->whereDate('tanggal_selesai', '>=', $awalTahun)
            ->get(['tanggal_mulai', 'tanggal_selesai']);

        $terpakai = 0;

        foreach ($daftarCuti as $cuti) {
            $mulai = max(Carbon::parse($cuti->tanggal_mulai)->toDateString(), $awalTahun);
            $selesai = min(Carbon::parse($cuti->tanggal_selesai)->toDateString(), $akhirTahun);

            if ($mulai > $selesai) {
                continue;
            }

            $terpakai += $this->hitungHariKerjaEfektif($mulai, $selesai, $libur, $mingguan);
        }

        return [
            'tahun' => $tahun,
            'jatah' => $jatah,
            'terpakai' => $terpakai,
            'sisa' => max(0, $jatah - $terpakai),
        ];
    }

    private function hitungHariKerjaEfektif(
        Carbon|string $mulai,
        Carbon|string $selesai,
        array $hariLibur,
        array $hariKerjaMingguan
    ): int {
        $zona = $this->jadwalShift->zonaWaktu();
        $awal = Carbon::parse($this->tanggalString($mulai), $zona)->startOfDay();
        $akhir = Carbon::parse($this->tanggalString($selesai), $zona)->startOfDay();

        if ($akhir->lt($awal)) {
            return 0;
        }

        $jumlah = 0;

        for ($tanggal = $awal->copy(); $tanggal->lte($akhir); $tanggal->addDay()) {
            if (in_array($tanggal->toDateString(), $hariLibur, true)) {
                continue;
            }

            if (! in_array((int) $tanggal->format('N'), $hariKerjaMingguan, true)) {
                continue;
            }

            $jumlah++;
        }

        return $jumlah;
    }

    private function hariKerjaMingguan(): array
    {
        $jadwal = $this->jadwalShift->semuaJadwal();

        if ($jadwal->isEmpty()) {
            return [1, 2, 3, 4, 5];
        }

        $hari = $jadwal
            ->flatMap(fn ($item) => array_map('intval', $item->hari_kerja ?? []))
            ->filter(fn (int $nomor) => $nomor >= 1 && $nomor <= 7)
            ->unique()
            ->values()
            ->all();

        return $hari === [] ? [1, 2, 3, 4, 5] : $hari;
    }

    private function hariLiburPadaRentang(Carbon|string $mulai, Carbon|string $selesai): array
    {
        $zona = $this->jadwalShift->zonaWaktu();
        $awal = Carbon::parse($this->tanggalString($mulai), $zona)->toDateString();
        $akhir = Carbon::parse($this->tanggalString($selesai), $zona)->toDateString();

        if ($akhir < $awal) {
            return [];
        }

        return HariLibur::query()
            ->whereDate('tanggal', '>=', $awal)
            ->whereDate('tanggal', '<=', $akhir)
            ->pluck('tanggal')
            ->map(fn ($tanggal) => Carbon::parse($tanggal)->toDateString())
            ->all();
    }

    private function hariLiburPadaTahun(int $tahun): array
    {
        return $this->hariLiburPadaRentang($tahun.'-01-01', $tahun.'-12-31');
    }

    private function tanggalString(Carbon|string $tanggal): string
    {
        return $tanggal instanceof Carbon ? $tanggal->toDateString() : $tanggal;
    }
}

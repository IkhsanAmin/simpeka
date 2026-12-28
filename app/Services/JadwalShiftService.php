<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\PengaturanJamKerja;
use App\Models\Presensi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class JadwalShiftService
{
    public const SHIFT_PAGI = 'pagi';
    public const SHIFT_MALAM = 'malam';

    public static function pilihanShift(): array
    {
        return [
            self::SHIFT_PAGI => 'Shift Pagi',
            self::SHIFT_MALAM => 'Shift Malam',
        ];
    }

    public static function defaultShift(string $jenis): array
    {
        $defaults = [
            self::SHIFT_PAGI => [
                'nama_pengaturan' => 'Shift Pagi',
                'jam_masuk' => '08:00:00',
                'jam_pulang' => '15:00:00',
                'batas_presensi_pulang_menit' => 30,
                'toleransi_menit' => 15,
            ],
            self::SHIFT_MALAM => [
                'nama_pengaturan' => 'Shift Malam',
                'jam_masuk' => '16:00:00',
                'jam_pulang' => '22:00:00',
                'batas_presensi_pulang_menit' => 30,
                'toleransi_menit' => 15,
            ],
        ];

        return array_merge($defaults[$jenis], [
            'jenis_shift' => $jenis,
            'zona_waktu' => 'Asia/Jakarta',
            'hari_kerja' => [1, 2, 3, 4, 5],
        ]);
    }

    public function zonaWaktu(): string
    {
        $zona = PengaturanJamKerja::query()
            ->where('jenis_shift', self::SHIFT_PAGI)
            ->value('zona_waktu');

        $zona = $zona ?: PengaturanJamKerja::query()->value('zona_waktu');

        return $zona ?: config('app.timezone');
    }

    public function sekarang(): Carbon
    {
        return Carbon::now($this->zonaWaktu());
    }

    public function semuaJadwal(): Collection
    {
        $urutan = array_keys(self::pilihanShift());

        return PengaturanJamKerja::query()
            ->whereIn('jenis_shift', $urutan)
            ->get()
            ->sortBy(fn (PengaturanJamKerja $jadwal) => array_search($jadwal->jenis_shift, $urutan, true))
            ->values();
    }

    public function jadwal(string $jenis): ?PengaturanJamKerja
    {
        return PengaturanJamKerja::query()->where('jenis_shift', $jenis)->first();
    }

    public function jadwalTampilan(string $jenis): PengaturanJamKerja
    {
        return $this->jadwal($jenis) ?? new PengaturanJamKerja(self::defaultShift($jenis));
    }

    public function hariLibur(string|Carbon $tanggal): ?HariLibur
    {
        return HariLibur::query()
            ->whereDate('tanggal', $this->tanggalString($tanggal))
            ->first();
    }

    public function liburPada(string|Carbon $tanggal): bool
    {
        return $this->hariLibur($tanggal) !== null;
    }

    public function shiftKerjaPada(string|Carbon $tanggal): Collection
    {
        if ($this->liburPada($tanggal)) {
            return collect();
        }

        $hari = Carbon::parse($this->tanggalString($tanggal), $this->zonaWaktu());

        return $this->semuaJadwal()
            ->filter(fn (PengaturanJamKerja $jadwal) => $jadwal->bekerjaPada($hari))
            ->sortBy(fn (PengaturanJamKerja $jadwal) => $this->menit($jadwal->jam_masuk))
            ->values();
    }

    public function hariKerja(string|Carbon $tanggal): bool
    {
        return $this->shiftKerjaPada($tanggal)->isNotEmpty();
    }

    public function shiftTerakhir(string|Carbon $tanggal): ?PengaturanJamKerja
    {
        return $this->shiftKerjaPada($tanggal)
            ->sortBy(fn (PengaturanJamKerja $jadwal) => $this->menit($jadwal->jam_pulang) + (int) $jadwal->batas_presensi_pulang_menit)
            ->last();
    }

    public function jamMasuk(string|Carbon $tanggal, PengaturanJamKerja $shift): Carbon
    {
        return Carbon::parse($this->tanggalString($tanggal).' '.$shift->jam_masuk, $shift->zona_waktu ?: $this->zonaWaktu());
    }

    public function jamPulang(string|Carbon $tanggal, PengaturanJamKerja $shift): Carbon
    {
        return Carbon::parse($this->tanggalString($tanggal).' '.$shift->jam_pulang, $shift->zona_waktu ?: $this->zonaWaktu());
    }

    public function batasPulang(string|Carbon $tanggal, PengaturanJamKerja $shift): Carbon
    {
        return $this->jamPulang($tanggal, $shift)
            ->addMinutes((int) $shift->batas_presensi_pulang_menit);
    }

    public function batasAkhirHari(string|Carbon $tanggal): ?Carbon
    {
        $shiftTerakhir = $this->shiftTerakhir($tanggal);

        return $shiftTerakhir ? $this->batasPulang($tanggal, $shiftTerakhir) : null;
    }

    public function shiftUntukMasuk(Carbon $waktu): ?PengaturanJamKerja
    {
        foreach ($this->shiftKerjaPada($waktu) as $shift) {
            if ($waktu->greaterThanOrEqualTo($this->jamMasuk($waktu, $shift))
                && $waktu->lt($this->jamPulang($waktu, $shift))) {
                return $shift;
            }
        }

        return null;
    }

    public function shiftBerikutnya(Carbon $waktu): ?PengaturanJamKerja
    {
        return $this->shiftKerjaPada($waktu)
            ->first(fn (PengaturanJamKerja $shift) => $this->jamMasuk($waktu, $shift)->gt($waktu));
    }

    public function shiftBeroperasi(Carbon $waktu): ?PengaturanJamKerja
    {
        foreach ($this->shiftKerjaPada($waktu) as $shift) {
            if ($waktu->greaterThanOrEqualTo($this->jamMasuk($waktu, $shift))
                && $waktu->lt($this->batasPulang($waktu, $shift))) {
                return $shift;
            }
        }

        return null;
    }

    public function shiftUntukPresensi(Presensi $presensi): ?PengaturanJamKerja
    {
        $jenis = $presensi->jenis_shift;

        if ($jenis) {
            return $this->jadwal($jenis);
        }

        return $presensi->pengaturanJamKerja;
    }

    public function intervalOperasional(array $data): array
    {
        $mulai = $this->menit($data['jam_masuk']);
        $pulang = $this->menit($data['jam_pulang']);

        return [
            'mulai' => $mulai,
            'selesai' => $pulang + (int) $data['batas_presensi_pulang_menit'],
            'hari' => array_map('intval', $data['hari_kerja'] ?? []),
        ];
    }

    public function rentangTumpangTindih(array $dataA, array $dataB): bool
    {
        $a = $this->intervalOperasional($dataA);
        $b = $this->intervalOperasional($dataB);

        if (array_intersect($a['hari'], $b['hari']) === []) {
            return false;
        }

        return max($a['mulai'], $b['mulai']) < min($a['selesai'], $b['selesai']);
    }

    public function tanggalString(string|Carbon $tanggal): string
    {
        return $tanggal instanceof Carbon ? $tanggal->toDateString() : $tanggal;
    }

    public function menit(string $jam): int
    {
        [$jamBagian, $menitBagian] = array_map('intval', explode(':', $jam));

        return ($jamBagian * 60) + $menitBagian;
    }
}

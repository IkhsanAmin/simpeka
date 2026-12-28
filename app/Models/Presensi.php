<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Presensi extends Model
{
    use HasFactory;

    protected $table = 'presensi';

    protected $fillable = [
        'pengguna_id',
        'pengaturan_jam_kerja_id',
        'jenis_shift',
        'tanggal',
        'waktu_masuk',
        'waktu_pulang',
        'latitude_masuk',
        'longitude_masuk',
        'latitude_pulang',
        'longitude_pulang',
        'status_kehadiran',
        'menit_terlambat',
        'diverifikasi_oleh',
        'diverifikasi_pada',
        'catatan_verifikasi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'waktu_masuk' => 'datetime',
            'waktu_pulang' => 'datetime',
            'latitude_masuk' => 'decimal:7',
            'longitude_masuk' => 'decimal:7',
            'latitude_pulang' => 'decimal:7',
            'longitude_pulang' => 'decimal:7',
            'diverifikasi_pada' => 'datetime',
        ];
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'pengguna_id');
    }

    public function pengaturanJamKerja()
    {
        return $this->belongsTo(
            PengaturanJamKerja::class,
            'pengaturan_jam_kerja_id'
        );
    }

    public function verifikator()
    {
        return $this->belongsTo(Pengguna::class, 'diverifikasi_oleh');
    }

    public function getLabelShiftAttribute(): string
    {
        if ($this->status_kehadiran === 'Tidak Hadir' && ! $this->waktu_masuk) {
            return 'Tanpa shift';
        }

        return match ($this->jenis_shift) {
            'pagi' => 'Pagi',
            'malam' => 'Malam',
            default => 'Tanpa shift',
        };
    }
}

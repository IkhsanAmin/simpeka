<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengaturanLokasi extends Model
{
    protected $table = 'pengaturan_lokasi';

    protected $fillable = [
        'nama_lokasi',
        'latitude',
        'longitude',
        'radius_meter',
        'jatah_cuti_tahunan',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'radius_meter' => 'integer',
            'jatah_cuti_tahunan' => 'integer',
        ];
    }

    public static function kantor(): ?self
    {
        return static::query()->find(1);
    }
}

<?php

namespace Database\Seeders;

use App\Models\Cuti;
use App\Models\HariLibur;
use App\Models\PengaturanJamKerja;
use App\Models\PengaturanLokasi;
use App\Models\Pengguna;
use App\Models\Presensi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Pengguna::create([
            'nama' => 'Admin',
            'email' => 'admin@simpeka.id',
            'password' => Hash::make('password1234'),
            'role' => 'admin',
            'status_akun' => 'Aktif',
            'status_kepegawaian' => 'Tetap',
        ]);

        $namaKaryawan = ['Andi', 'Budi', 'Citra', 'Dewi', 'Eko', 'Fitri', 'Gilang', 'Hani', 'Indra', 'Joko', 'Kartika', 'Lina', 'Maya', 'Nina', 'Oka'];
        $karyawan = [];

        foreach ($namaKaryawan as $nama) {
            $karyawan[] = Pengguna::create([
                'nama' => $nama,
                'email' => strtolower($nama).'@simpeka.id',
                'password' => Hash::make('password1234'),
                'role' => 'karyawan',
                'status_akun' => 'Aktif',
                'status_kepegawaian' => 'Tetap',
            ]);
        }

        PengaturanLokasi::create([
            'nama_lokasi' => 'Kantor Pusat',
            'latitude' => -7.7578997,
            'longitude' => 110.4117116,
            'radius_meter' => 100,
            'jatah_cuti_tahunan' => 12,
        ]);

        $pagi = PengaturanJamKerja::create([
            'jenis_shift' => 'pagi',
            'nama_pengaturan' => 'Shift Pagi',
            'jam_masuk' => '08:00',
            'jam_pulang' => '15:00',
            'toleransi_menit' => 15,
            'batas_presensi_pulang_menit' => 60,
            'zona_waktu' => 'Asia/Jakarta',
            'hari_kerja' => [1, 2, 3, 4, 5],
        ]);

        $malam = PengaturanJamKerja::create([
            'jenis_shift' => 'malam',
            'nama_pengaturan' => 'Shift Malam',
            'jam_masuk' => '16:00',
            'jam_pulang' => '22:00',
            'toleransi_menit' => 15,
            'batas_presensi_pulang_menit' => 60,
            'zona_waktu' => 'Asia/Jakarta',
            'hari_kerja' => [1, 2, 3, 4, 5],
        ]);

        HariLibur::create([
            'tanggal' => '2026-12-25',
            'nama' => 'Natal',
            'dibuat_oleh' => $admin->id,
        ]);

        HariLibur::create([
            'tanggal' => '2027-01-01',
            'nama' => 'Tahun Baru',
            'dibuat_oleh' => $admin->id,
        ]);

        for ($i = 0; $i < 10; $i++) {
            $employee = $karyawan[array_rand($karyawan)];
            $shift = rand(0, 1) ? $pagi : $malam;
            $tanggal = Carbon::now()->subDays(rand(1, 30));

            Presensi::create([
                'pengguna_id' => $employee->id,
                'pengaturan_jam_kerja_id' => $shift->id,
                'jenis_shift' => $shift->jenis_shift,
                'tanggal' => $tanggal->toDateString(),
                'waktu_masuk' => $tanggal->copy()->setTimeFromTimeString($shift->jam_masuk)->addMinutes(rand(-10, 20)),
                'waktu_pulang' => $tanggal->copy()->setTimeFromTimeString($shift->jam_pulang)->addMinutes(rand(-15, 30)),
                'latitude_masuk' => -7.7578997,
                'longitude_masuk' => 110.4117116,
                'latitude_pulang' => -7.7578997,
                'longitude_pulang' => 110.4117116,
                'status_kehadiran' => 'Hadir',
                'menit_terlambat' => max(0, rand(-10, 20)),
            ]);
        }

        for ($i = 0; $i < 5; $i++) {
            $employee = $karyawan[array_rand($karyawan)];
            $mulai = Carbon::now()->addDays(rand(1, 15));
            $selesai = $mulai->copy()->addDays(rand(1, 5));

            Cuti::create([
                'pengguna_id' => $employee->id,
                'jenis_cuti' => ['Cuti tahunan', 'Izin', 'Sakit'][rand(0, 2)],
                'tanggal_mulai' => $mulai->toDateString(),
                'tanggal_selesai' => $selesai->toDateString(),
                'alasan' => 'Keperluan pribadi',
                'status' => ['Menunggu', 'Disetujui'][rand(0, 1)],
                'tanggal_diajukan' => Carbon::now(),
            ]);
        }
    }
}

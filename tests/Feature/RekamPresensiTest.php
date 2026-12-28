<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Presensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RekamPresensiTest extends TestCase
{
    use RefreshDatabase;

    private function buatPresensi(Pengguna $karyawan, string $tanggal, string $status, int $terlambat = 0, string $shift = 'pagi'): void
    {
        $pengaturanId = DB::table('pengaturan_jam_kerja')->where('jenis_shift', $shift)->value('id');
        if (! $pengaturanId) {
            $pengaturanId = DB::table('pengaturan_jam_kerja')->insertGetId([
                'jenis_shift' => $shift,
                'nama_pengaturan' => $shift === 'malam' ? 'Shift Malam' : 'Shift Pagi',
                'jam_masuk' => $shift === 'malam' ? '16:00:00' : '08:00:00',
                'jam_pulang' => $shift === 'malam' ? '22:00:00' : '15:00:00',
                'toleransi_menit' => 15,
                'batas_presensi_pulang_menit' => 30,
                'hari_kerja' => json_encode([1, 2, 3, 4, 5]),
                'zona_waktu' => 'Asia/Jakarta',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Presensi::create([
            'pengguna_id' => $karyawan->id,
            'pengaturan_jam_kerja_id' => $pengaturanId,
            'jenis_shift' => $status === 'Tidak Hadir' ? null : $shift,
            'tanggal' => $tanggal,
            'waktu_masuk' => $status === 'Tidak Hadir' ? null : $tanggal.($shift === 'malam' ? ' 16:00:00' : ' 08:00:00'),
            'waktu_pulang' => $status === 'Tidak Hadir' ? null : $tanggal.($shift === 'malam' ? ' 22:00:00' : ' 15:00:00'),
            'status_kehadiran' => $status,
            'menit_terlambat' => $terlambat,
        ]);
    }

    public function test_admin_can_view_employee_attendance_records_and_summary(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan Terpilih']);
        $this->buatPresensi($employee, '2026-12-03', 'Hadir');
        $this->buatPresensi($employee, '2026-12-04', 'Terlambat', 15);
        $this->buatPresensi($employee, '2026-12-05', 'Tidak Hadir');

        $this->actingAs($admin)
            ->get(route('admin.rekam-presensi', [
                'pengguna_id' => $employee->id,
                'tanggal_mulai' => '2026-12-01',
                'tanggal_selesai' => '2026-12-10',
            ]))
            ->assertOk()
            ->assertSee('Rekam Presensi Karyawan')
            ->assertSee('Karyawan Terpilih')
            ->assertSee('Total catatan')
            ->assertSee('Tidak Hadir')
            ->assertSee('15 menit');
    }

    public function test_attendance_records_can_be_filtered_by_employee(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $selected = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan A']);
        $other = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan B']);
        $this->buatPresensi($selected, '2026-12-03', 'Hadir');
        $this->buatPresensi($other, '2026-12-03', 'Hadir');

        $response = $this->actingAs($admin)->get(route('admin.rekam-presensi', [
            'pengguna_id' => $selected->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-10',
        ]));

        $response->assertOk();
        preg_match('/<tbody>(.*?)<\\/tbody>/s', $response->getContent(), $body);
        $this->assertStringContainsString('Karyawan A', $body[1] ?? '');
        $this->assertStringNotContainsString('Karyawan B', $body[1] ?? '');
    }

    public function test_attendance_records_show_shift_column_and_absent_without_shift(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);
        $this->buatPresensi($employee, '2026-12-03', 'Hadir', 0, 'pagi');
        $this->buatPresensi($employee, '2026-12-04', 'Hadir', 0, 'malam');
        $this->buatPresensi($employee, '2026-12-05', 'Tidak Hadir');

        $this->actingAs($admin)
            ->get(route('admin.rekam-presensi', [
                'pengguna_id' => $employee->id,
                'tanggal_mulai' => '2026-12-01',
                'tanggal_selesai' => '2026-12-10',
            ]))
            ->assertOk()
            ->assertSee('Shift')
            ->assertSee('Pagi')
            ->assertSee('Malam')
            ->assertSee('Tanpa shift');
    }

    public function test_employee_cannot_access_admin_attendance_records(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);

        $this->actingAs($employee)
            ->get(route('admin.rekam-presensi'))
            ->assertForbidden();
    }
}

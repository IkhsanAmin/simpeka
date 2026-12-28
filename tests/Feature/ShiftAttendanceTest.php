<?php

namespace Tests\Feature;

use App\Models\PengaturanJamKerja;
use App\Models\PengaturanLokasi;
use App\Models\Pengguna;
use App\Models\Presensi;
use App\Services\JadwalShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ShiftAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_clock_in_follows_automatic_day_and_night_shift_windows(): void
    {
        $this->siapkanJadwal();

        $pagi = $this->karyawan();
        $this->at('2026-12-21 07:59:00');
        $terlaluAwal = $this->masuk($pagi);
        $terlaluAwal->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertStringContainsString('Shift Pagi dimulai pukul 08:00', $terlaluAwal->json('errors.presensi.0'));

        $this->at('2026-12-21 08:00:00');
        $this->masuk($pagi)
            ->assertOk()
            ->assertJsonPath('shift', 'Pagi')
            ->assertJsonPath('status', 'Hadir');
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $pagi->id,
            'tanggal' => '2026-12-21 00:00:00',
            'jenis_shift' => 'pagi',
        ]);

        $masukMalam = $this->karyawan();
        $this->at('2026-12-21 15:00:00');
        $this->masuk($masukMalam)->assertStatus(422)->assertJsonValidationErrors('presensi');

        $this->at('2026-12-21 15:45:00');
        $this->masuk($masukMalam)->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertDatabaseMissing('presensi', ['pengguna_id' => $masukMalam->id]);

        $this->at('2026-12-21 16:00:00');
        $this->masuk($masukMalam)
            ->assertOk()
            ->assertJsonPath('shift', 'Malam');
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $masukMalam->id,
            'jenis_shift' => 'malam',
        ]);

        $terlambatMalam = $this->karyawan();
        $this->at('2026-12-21 22:00:00');
        $this->masuk($terlambatMalam)->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertDatabaseMissing('presensi', ['pengguna_id' => $terlambatMalam->id]);
    }

    public function test_night_shift_tracks_tolerance_and_next_working_day_returns_to_day_shift(): void
    {
        $this->siapkanJadwal();
        $employee = $this->karyawan();

        $this->at('2026-12-21 16:20:00');
        $this->masuk($employee)
            ->assertOk()
            ->assertJsonPath('shift', 'Malam')
            ->assertJsonPath('status', 'Terlambat')
            ->assertJsonPath('menit_terlambat', 5);

        $this->at('2026-12-21 22:10:00');
        $this->pulang($employee)->assertOk();

        $this->at('2026-12-22 08:00:00');
        $this->masuk($employee)
            ->assertOk()
            ->assertJsonPath('shift', 'Pagi')
            ->assertJsonPath('status', 'Hadir');

        $this->assertSame(2, Presensi::where('pengguna_id', $employee->id)->count());
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $employee->id,
            'tanggal' => '2026-12-22 00:00:00',
            'jenis_shift' => 'pagi',
        ]);

        $weekendEmployee = $this->karyawan();
        $this->at('2026-12-27 08:00:00');
        $this->masuk($weekendEmployee)
            ->assertStatus(422)
            ->assertJsonValidationErrors('presensi');
        $this->assertDatabaseMissing('presensi', ['pengguna_id' => $weekendEmployee->id]);
    }

    public function test_clock_out_is_available_at_shift_end_and_rejected_before_it(): void
    {
        $this->siapkanJadwal();

        $pagi = $this->karyawan();
        $this->at('2026-12-21 08:00:00');
        $this->masuk($pagi)->assertOk();

        $this->at('2026-12-21 14:59:00');
        $belumWaktunya = $this->pulang($pagi);
        $belumWaktunya->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertStringContainsString('mulai pukul 15:00', $belumWaktunya->json('errors.presensi.0'));

        $this->at('2026-12-21 15:00:00');
        $this->pulang($pagi)->assertOk();
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $pagi->id,
            'waktu_pulang' => '2026-12-21 15:00:00',
        ]);

        $malam = $this->karyawan();
        $this->at('2026-12-21 16:00:00');
        $this->masuk($malam)->assertOk();

        $this->at('2026-12-21 21:59:00');
        $this->pulang($malam)->assertStatus(422)->assertJsonValidationErrors('presensi');

        $this->at('2026-12-21 22:00:00');
        $this->pulang($malam)->assertOk();
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $malam->id,
            'waktu_pulang' => '2026-12-21 22:00:00',
        ]);
    }

    public function test_clock_out_is_rejected_at_the_exclusive_end_of_each_shift_grace_window(): void
    {
        $this->siapkanJadwal();

        $pagiTepat = $this->karyawan();
        $this->at('2026-12-21 08:00:00');
        $this->masuk($pagiTepat)->assertOk();
        $this->at('2026-12-21 15:29:00');
        $this->pulang($pagiTepat)->assertOk();

        $pagiLewat = $this->karyawan();
        $this->at('2026-12-21 08:00:00');
        $this->masuk($pagiLewat)->assertOk();
        $this->at('2026-12-21 15:30:00');
        $this->pulang($pagiLewat)->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $pagiLewat->id,
            'waktu_pulang' => null,
        ]);

        $malamTepat = $this->karyawan();
        $this->at('2026-12-21 16:00:00');
        $this->masuk($malamTepat)->assertOk();
        $this->at('2026-12-21 22:29:00');
        $this->pulang($malamTepat)->assertOk();

        $malamLewat = $this->karyawan();
        $this->at('2026-12-21 16:00:00');
        $this->masuk($malamLewat)->assertOk();
        $this->at('2026-12-21 22:30:00');
        $this->pulang($malamLewat)->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $malamLewat->id,
            'waktu_pulang' => null,
        ]);
    }

    public function test_employee_can_only_have_one_attendance_record_per_day_across_shifts(): void
    {
        $this->siapkanJadwal();
        $employee = $this->karyawan();

        $this->at('2026-12-21 08:00:00');
        $this->masuk($employee)->assertOk();

        $this->at('2026-12-21 16:00:00');
        $duplikat = $this->masuk($employee);
        $duplikat->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertStringContainsString('sudah melakukan presensi masuk hari ini', $duplikat->json('errors.presensi.0'));

        $this->assertSame(1, Presensi::where('pengguna_id', $employee->id)->count());
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $employee->id,
            'jenis_shift' => 'pagi',
        ]);
    }

    public function test_schedule_edits_apply_to_next_clock_out_without_recalculating_saved_clock_in(): void
    {
        $this->siapkanJadwal();
        $employee = $this->karyawan();

        $this->at('2026-12-21 08:25:00');
        $this->masuk($employee)
            ->assertOk()
            ->assertJsonPath('menit_terlambat', 10);

        $presensi = Presensi::where('pengguna_id', $employee->id)->firstOrFail();

        PengaturanJamKerja::where('jenis_shift', 'pagi')->update([
            'jam_masuk' => '08:30:00',
            'jam_pulang' => '15:30:00',
            'toleransi_menit' => 5,
            'batas_presensi_pulang_menit' => 30,
            'hari_kerja' => json_encode([2, 3, 4, 5, 6]),
        ]);

        $this->at('2026-12-21 15:35:00');
        $this->pulang($employee)->assertOk();

        $presensi->refresh();
        $this->assertSame('pagi', $presensi->jenis_shift);
        $this->assertSame('08:25', $presensi->waktu_masuk->format('H:i'));
        $this->assertSame('15:35', $presensi->waktu_pulang->format('H:i'));
        $this->assertSame(10, (int) $presensi->menit_terlambat);
        $this->assertSame('Terlambat', $presensi->status_kehadiran);
        $this->assertEquals([2, 3, 4, 5, 6], PengaturanJamKerja::where('jenis_shift', 'pagi')->firstOrFail()->hari_kerja);
    }

    private function siapkanJadwal(): void
    {
        foreach (['pagi', 'malam'] as $shift) {
            PengaturanJamKerja::create(JadwalShiftService::defaultShift($shift));
        }

        PengaturanLokasi::query()->updateOrCreate(
            ['id' => 1],
            [
                'nama_lokasi' => 'Kantor Utama',
                'latitude' => '-7.7700000',
                'longitude' => '110.3700000',
                'radius_meter' => 100,
            ]
        );
    }

    private function at(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse($waktu, 'Asia/Jakarta'));
    }

    private function karyawan(): Pengguna
    {
        return Pengguna::factory()->create([
            'role' => 'karyawan',
            'status_akun' => 'Aktif',
            'status_kepegawaian' => 'Aktif',
        ]);
    }

    private function masuk(Pengguna $employee): TestResponse
    {
        return $this->actingAs($employee)->postJson(route('karyawan.presensi.masuk'), [
            'latitude' => -7.77,
            'longitude' => 110.37,
        ]);
    }

    private function pulang(Pengguna $employee): TestResponse
    {
        return $this->actingAs($employee)->postJson(route('karyawan.presensi.pulang'), [
            'latitude' => -7.77,
            'longitude' => 110.37,
        ]);
    }
}

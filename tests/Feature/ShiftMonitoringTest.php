<?php

namespace Tests\Feature;

use App\Models\PengaturanJamKerja;
use App\Models\Pengguna;
use App\Models\Presensi;
use App\Services\JadwalShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ShiftMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_absence_verification_waits_for_the_last_shift_to_finish(): void
    {
        $this->siapkanJadwal();
        $admin = Pengguna::factory()->admin()->create();
        $absent = $this->karyawan();

        $this->at('2026-12-21 22:29:00');
        $this->actingAs($admin)
            ->get(route('admin.monitoring-presensi'))
            ->assertOk()
            ->assertSee('Daftar ini akan muncul setelah shift terakhir selesai')
            ->assertSee('22:30')
            ->assertDontSee($absent->nama)
            ->assertViewHas('sudahLewatJamPulang', false)
            ->assertViewHas('perluVerifikasi', fn ($items) => $items->isEmpty());

        $this->at('2026-12-21 22:30:00');
        $this->actingAs($admin)
            ->get(route('admin.monitoring-presensi'))
            ->assertOk()
            ->assertSee($absent->nama)
            ->assertViewHas('sudahLewatJamPulang', true)
            ->assertViewHas('perluVerifikasi', fn ($items) => $items->count() === 1
                && $items->first()->is($absent));

        $this->actingAs($admin)
            ->post(route('admin.monitoring-presensi.tidak-hadir', $absent), [
                'catatan_verifikasi' => 'Tidak hadir pada kedua shift.',
            ])
            ->assertRedirect(route('admin.monitoring-presensi'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $absent->id,
            'tanggal' => '2026-12-21 00:00:00',
            'jenis_shift' => null,
            'status_kehadiran' => 'Tidak Hadir',
            'diverifikasi_oleh' => $admin->id,
        ]);
        $this->assertNull(
            Presensi::where('pengguna_id', $absent->id)->firstOrFail()->jenis_shift
        );

        $this->actingAs($admin)
            ->get(route('admin.monitoring-presensi'))
            ->assertOk()
            ->assertSee('Tanpa shift')
            ->assertSee('Pagi')
            ->assertSee('Malam');
    }

    public function test_admin_can_verify_forgotten_clock_out_based_on_each_records_shift_deadline(): void
    {
        $this->siapkanJadwal();
        $admin = Pengguna::factory()->admin()->create();
        $pagiEmployee = $this->karyawan();
        $malamEmployee = $this->karyawan();
        $pagiRecord = $this->buatPresensi($pagiEmployee, 'pagi', '08:00');
        $malamRecord = $this->buatPresensi($malamEmployee, 'malam', '16:00');

        $this->at('2026-12-21 15:31:00');
        $this->actingAs($admin)
            ->get(route('admin.monitoring-presensi'))
            ->assertOk()
            ->assertViewHas('perluVerifikasiPulang', fn ($items) => $items->count() === 1
                && $items->first()->is($pagiRecord));

        $this->actingAs($admin)
            ->post(route('admin.monitoring-presensi.verifikasi-lupa-pulang', $pagiRecord), [
                'catatan_verifikasi' => 'Lupa pulang shift pagi.',
            ])
            ->assertRedirect(route('admin.monitoring-presensi'))
            ->assertSessionHas('success');
        $this->assertSame('Lupa Presensi Pulang', $pagiRecord->fresh()->status_kehadiran);
        $this->assertSame($admin->id, $pagiRecord->fresh()->diverifikasi_oleh);

        $this->at('2026-12-21 15:45:00');
        $terlaluAwal = $this->actingAs($admin)
            ->from(route('admin.monitoring-presensi'))
            ->post(route('admin.monitoring-presensi.verifikasi-lupa-pulang', $malamRecord), [
                'catatan_verifikasi' => 'Belum waktunya.',
            ]);
        $terlaluAwal->assertRedirect(route('admin.monitoring-presensi'))->assertSessionHasErrors('presensi');
        $this->assertSame('Hadir', $malamRecord->fresh()->status_kehadiran);
        $this->assertStringContainsString('22:30', session('errors')->getBag('default')->first('presensi'));

        $this->at('2026-12-21 22:30:00');
        $this->actingAs($admin)
            ->get(route('admin.monitoring-presensi'))
            ->assertOk()
            ->assertViewHas('perluVerifikasiPulang', fn ($items) => $items->count() === 1
                && $items->first()->is($malamRecord));
        $this->actingAs($admin)
            ->post(route('admin.monitoring-presensi.verifikasi-lupa-pulang', $malamRecord), [
                'catatan_verifikasi' => 'Lupa pulang shift malam.',
            ])
            ->assertRedirect(route('admin.monitoring-presensi'))
            ->assertSessionHas('success');
        $this->assertSame('Lupa Presensi Pulang', $malamRecord->fresh()->status_kehadiran);
    }

    public function test_forgotten_clock_out_verification_does_not_depend_on_current_working_days(): void
    {
        $this->siapkanJadwal();
        PengaturanJamKerja::query()->update(['hari_kerja' => json_encode([6])]);
        $admin = Pengguna::factory()->admin()->create();
        $employee = $this->karyawan();
        $record = $this->buatPresensi($employee, 'pagi', '08:00');

        $this->at('2026-12-21 15:31:00');
        $this->actingAs($admin)
            ->get(route('admin.monitoring-presensi'))
            ->assertOk()
            ->assertViewHas('hariKerja', false)
            ->assertViewHas('perluVerifikasiPulang', fn ($items) => $items->count() === 1
                && $items->first()->is($record));

        $this->actingAs($admin)
            ->post(route('admin.monitoring-presensi.verifikasi-lupa-pulang', $record), [
                'catatan_verifikasi' => 'Tetap diverifikasi sesuai batas shift record.',
            ])
            ->assertRedirect(route('admin.monitoring-presensi'))
            ->assertSessionHas('success');
        $this->assertSame('Lupa Presensi Pulang', $record->fresh()->status_kehadiran);
    }

    public function test_admin_and_employee_dashboards_show_running_and_upcoming_shift_information(): void
    {
        $this->siapkanJadwal();
        $admin = Pengguna::factory()->admin()->create();
        $employee = $this->karyawan();

        $this->at('2026-12-21 09:00:00');
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Kontrol Presensi Hari Ini')
            ->assertSee('Shift berjalan: Pagi')
            ->assertSee('Tutup Presensi Hari Ini');

        $this->actingAs($employee)
            ->get(route('karyawan.presensi'))
            ->assertOk()
            ->assertSee('Shift Pagi')
            ->assertSee('08:00 – 15:00')
            ->assertSee('Presensi masuk Shift Pagi tersedia pukul 08:00–15:00.');

        $this->at('2026-12-21 15:45:00');
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada shift berjalan. Shift berikutnya: Malam pukul 16:00.');

        $this->actingAs($employee)
            ->get(route('karyawan.presensi'))
            ->assertOk()
            ->assertSee('Shift Malam')
            ->assertSee('16:00 – 22:00')
            ->assertSee('Presensi masuk Shift Malam belum dibuka. Jadwal masuk pukul 16:00.');

        $this->at('2026-12-21 16:00:00');
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Shift berjalan: Malam');
    }

    private function siapkanJadwal(): void
    {
        foreach (['pagi', 'malam'] as $shift) {
            PengaturanJamKerja::create(JadwalShiftService::defaultShift($shift));
        }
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

    private function buatPresensi(Pengguna $employee, string $shift, string $jamMasuk): Presensi
    {
        $schedule = PengaturanJamKerja::where('jenis_shift', $shift)->firstOrFail();

        return Presensi::create([
            'pengguna_id' => $employee->id,
            'pengaturan_jam_kerja_id' => $schedule->id,
            'jenis_shift' => $shift,
            'tanggal' => '2026-12-21',
            'waktu_masuk' => '2026-12-21 '.$jamMasuk.':00',
            'latitude_masuk' => -7.77,
            'longitude_masuk' => 110.37,
            'status_kehadiran' => 'Hadir',
            'menit_terlambat' => 0,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\HariLibur;
use App\Models\PengaturanJamKerja;
use App\Models\PengaturanLokasi;
use App\Models\Pengguna;
use App\Models\Presensi;
use App\Services\JadwalShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HariLiburTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_manage_scheduled_holidays_and_invalid_dates_are_rejected(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $this->at('2026-12-21 10:00:00');

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->post(route('admin.hari-libur.store'), [
                'tanggal' => '2026-12-25',
                'nama' => 'Libur Natal',
            ])
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHas('success');

        $holiday = HariLibur::firstOrFail();
        $this->assertSame('Libur Natal', $holiday->nama);
        $this->assertSame($admin->id, $holiday->dibuat_oleh);

        $this->actingAs($admin)
            ->get(route('admin.pengaturan.index'))
            ->assertOk()
            ->assertSee('Libur Natal')
            ->assertSee('25-12-2026');

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->post(route('admin.hari-libur.store'), [
                'tanggal' => '2026-12-25',
                'nama' => 'Duplikat',
            ])
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHasErrors('tanggal');

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->post(route('admin.hari-libur.store'), [
                'tanggal' => '2026-12-20',
                'nama' => 'Libur Lampau',
            ])
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHasErrors('tanggal');

        $this->assertDatabaseCount('hari_libur', 1);

        $this->actingAs($admin)
            ->delete(route('admin.hari-libur.destroy', $holiday))
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseCount('hari_libur', 0);
    }

    public function test_admin_can_close_today_even_when_a_scheduled_holiday_was_added_for_today(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $this->at('2026-12-21 10:00:00');

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->post(route('admin.hari-libur.store'), [
                'tanggal' => '2026-12-21',
                'nama' => 'Libur Nasional',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('hari_libur', [
            'nama' => 'Libur Nasional',
            'tanggal' => '2026-12-21 00:00:00',
        ]);
    }

    public function test_holiday_blocks_clock_in_and_clock_out_and_remains_stored_after_reopen(): void
    {
        $this->siapkanJadwal();
        $admin = Pengguna::factory()->admin()->create();
        $this->at('2026-12-21 07:00:00');

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->post(route('admin.hari-libur.store'), [
                'tanggal' => '2026-12-21',
                'nama' => 'Libur Nasional',
            ])
            ->assertSessionHas('success');

        $belumMasuk = $this->karyawan();
        $this->at('2026-12-21 08:00:00');
        $masuk = $this->masuk($belumMasuk);
        $masuk->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertStringContainsString('Presensi ditutup hari ini karena Libur Nasional', $masuk->json('errors.presensi.0'));
        $this->assertDatabaseMissing('presensi', ['pengguna_id' => $belumMasuk->id]);

        $sudahMasuk = $this->karyawan();
        $kehadiran = Presensi::create([
            'pengguna_id' => $sudahMasuk->id,
            'pengaturan_jam_kerja_id' => PengaturanJamKerja::where('jenis_shift', 'pagi')->value('id'),
            'jenis_shift' => 'pagi',
            'tanggal' => '2026-12-21',
            'waktu_masuk' => '2026-12-21 08:00:00',
            'latitude_masuk' => -7.77,
            'longitude_masuk' => 110.37,
            'status_kehadiran' => 'Hadir',
            'menit_terlambat' => 0,
        ]);

        $this->at('2026-12-21 15:05:00');
        $pulang = $this->pulang($sudahMasuk);
        $pulang->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertStringContainsString('Libur Nasional', $pulang->json('errors.presensi.0'));
        $kehadiran->refresh();
        $this->assertNull($kehadiran->waktu_pulang);
        $this->assertDatabaseCount('presensi', 1);

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->delete(route('admin.presensi.buka-hari-ini'))
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseCount('hari_libur', 0);
        $this->assertDatabaseCount('presensi', 1);

        $this->at('2026-12-21 15:15:00');
        $this->pulang($sudahMasuk)->assertOk();
        $this->assertSame('15:15', $kehadiran->fresh()->waktu_pulang->format('H:i'));
        $this->assertDatabaseCount('presensi', 1);
    }

    public function test_holiday_only_closes_its_own_date_and_next_working_day_opens_automatically(): void
    {
        $this->siapkanJadwal();
        $admin = Pengguna::factory()->admin()->create();
        $this->at('2026-12-21 07:00:00');

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->post(route('admin.hari-libur.store'), [
                'tanggal' => '2026-12-21',
                'nama' => 'Libur Nasional',
            ])
            ->assertSessionHas('success');

        $employee = $this->karyawan();
        $this->at('2026-12-21 08:00:00');
        $this->masuk($employee)->assertStatus(422)->assertJsonValidationErrors('presensi');
        $this->assertDatabaseCount('presensi', 0);
        $this->assertDatabaseCount('hari_libur', 1);

        $this->at('2026-12-22 08:00:00');
        $this->masuk($employee)
            ->assertOk()
            ->assertJsonPath('shift', 'Pagi');
        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $employee->id,
            'jenis_shift' => 'pagi',
            'tanggal' => '2026-12-22 00:00:00',
        ]);
    }

    public function test_closing_today_warns_about_existing_records_and_hides_absence_workflow_on_holiday(): void
    {
        $this->siapkanJadwal();
        $admin = Pengguna::factory()->admin()->create();
        $hadir = $this->karyawan();
        $absen = $this->karyawan();
        $this->at('2026-12-21 08:00:00');
        $this->masuk($hadir)->assertOk();

        $this->at('2026-12-21 08:05:00');
        $this->actingAs($admin)
            ->from(route('admin.monitoring-presensi'))
            ->post(route('admin.presensi.tutup-hari-ini'))
            ->assertRedirect(route('admin.monitoring-presensi'))
            ->assertSessionHas('success')
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('hari_libur', [
            'tanggal' => '2026-12-21 00:00:00',
            'nama' => 'Presensi ditutup hari ini',
            'dibuat_oleh' => $admin->id,
        ]);
        $this->assertDatabaseCount('presensi', 1);

        $this->at('2026-12-21 22:31:00');

        $this->actingAs($admin)
            ->get(route('admin.monitoring-presensi'))
            ->assertOk()
            ->assertSee('Presensi ditutup hari ini')
            ->assertSee('Tidak ada daftar ketidakhadiran yang perlu diverifikasi')
            ->assertDontSee($absen->nama)
            ->assertDontSee('Tandai Tidak Hadir');

        $this->actingAs($admin)
            ->from(route('admin.monitoring-presensi'))
            ->post(route('admin.monitoring-presensi.tidak-hadir', $absen), [
                'catatan_verifikasi' => 'Tetap tidak boleh pada hari libur.',
            ])
            ->assertRedirect(route('admin.monitoring-presensi'))
            ->assertSessionHasErrors('presensi');
        $this->assertDatabaseMissing('presensi', ['pengguna_id' => $absen->id]);

        $this->actingAs($hadir)
            ->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertSee('Hari Libur')
            ->assertSee('Presensi ditutup hari ini')
            ->assertSee('Hari ini libur: Presensi ditutup hari ini. Presensi ditutup.');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Presensi ditutup hari ini')
            ->assertSee('Buka Kembali Presensi Hari Ini')
            ->assertDontSee('Tutup Presensi Hari Ini');

        $this->actingAs($admin)
            ->get(route('admin.pengaturan.index'))
            ->assertOk()
            ->assertSee('Hari ini presensi ditutup:')
            ->assertSee('Presensi ditutup hari ini');

        $this->assertDatabaseHas('presensi', [
            'pengguna_id' => $hadir->id,
            'waktu_pulang' => null,
        ]);
    }

    public function test_employee_cannot_manage_holidays_or_close_attendance(): void
    {
        $this->siapkanJadwal();
        $employee = $this->karyawan();
        $holiday = HariLibur::create([
            'tanggal' => '2026-12-25',
            'nama' => 'Libur Natal',
            'dibuat_oleh' => Pengguna::factory()->admin()->create()->id,
        ]);

        $this->actingAs($employee)
            ->post(route('admin.hari-libur.store'), [
                'tanggal' => '2026-12-26',
                'nama' => 'Libur',
            ])
            ->assertForbidden();

        $this->actingAs($employee)
            ->delete(route('admin.hari-libur.destroy', $holiday))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('admin.presensi.tutup-hari-ini'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->delete(route('admin.presensi.buka-hari-ini'))
            ->assertForbidden();

        $this->assertDatabaseCount('hari_libur', 1);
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

    private function masuk(Pengguna $employee): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($employee)->postJson(route('karyawan.presensi.masuk'), [
            'latitude' => -7.77,
            'longitude' => 110.37,
        ]);
    }

    private function pulang(Pengguna $employee): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($employee)->postJson(route('karyawan.presensi.pulang'), [
            'latitude' => -7.77,
            'longitude' => 110.37,
        ]);
    }
}

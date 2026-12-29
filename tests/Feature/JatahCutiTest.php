<?php

namespace Tests\Feature;

use App\Models\HariLibur;
use App\Models\PengaturanJamKerja;
use App\Models\PengaturanLokasi;
use App\Models\Pengguna;
use App\Services\JatahCutiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class JatahCutiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(Carbon::parse('2026-12-29 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_settings_page_uses_clickable_shift_cards_and_shows_annual_quota_field(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.pengaturan.index'))
            ->assertOk()
            ->assertDontSee('Pilih jadwal shift')
            ->assertDontSee('shiftSelector', false)
            ->assertSee('href="'.route('admin.pengaturan.index', ['shift' => 'malam']).'"', false)
            ->assertSee('aria-current="true"', false)
            ->assertSee('name="jatah_cuti_tahunan"', false)
            ->assertSee('value="12"', false)
            ->assertSee('Jatah Cuti Tahunan');
    }

    public function test_admin_can_save_annual_leave_quota(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.pengaturan.update'), $this->settingsPayload(['jatah_cuti_tahunan' => 15]))
            ->assertRedirect(route('admin.pengaturan.index', ['shift' => 'pagi']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pengaturan_lokasi', [
            'id' => 1,
            'jatah_cuti_tahunan' => 15,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.pengaturan.index'))
            ->assertOk()
            ->assertSee('value="15"', false);
    }

    public function test_admin_cannot_save_annual_quota_outside_allowed_range(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->put(route('admin.pengaturan.update'), $this->settingsPayload(['jatah_cuti_tahunan' => -1]))
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHasErrors('jatah_cuti_tahunan');

        $this->assertDatabaseHas('pengaturan_lokasi', ['id' => 1, 'jatah_cuti_tahunan' => 12]);
    }

    public function test_service_falls_back_to_weekdays_and_excludes_holidays(): void
    {
        HariLibur::query()->create(['tanggal' => '2026-12-23', 'nama' => 'Libur']);

        $service = app(JatahCutiService::class);

        $this->assertSame(4, $service->hariKerjaEfektif('2026-12-21', '2026-12-27'));
    }

    public function test_service_uses_union_of_configured_shift_working_days(): void
    {
        $this->createShift('pagi', [1, 2, 3]);
        $this->createShift('malam', [4, 5, 6]);

        $service = app(JatahCutiService::class);

        $this->assertSame(6, $service->hariKerjaEfektif('2026-12-21', '2026-12-27'));
    }

    public function test_summary_counts_pending_and_approved_annual_leave_only(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);

        $this->createLeave($employee, 'Cuti tahunan', '2026-12-01', '2026-12-02', 'Menunggu');
        $this->createLeave($employee, 'Cuti tahunan', '2026-12-03', '2026-12-04', 'Disetujui');
        $this->createLeave($employee, 'Cuti tahunan', '2026-12-07', '2026-12-09', 'Ditolak');
        $this->createLeave($employee, 'Izin', '2026-12-14', '2026-12-15', 'Disetujui');
        $this->createLeave($employee, 'Cuti tahunan', '2026-12-10', '2026-12-11', 'Disetujui');

        $summary = app(JatahCutiService::class)->ringkasanCuti($employee, 2026);

        $this->assertSame(12, $summary['jatah']);
        $this->assertSame(6, $summary['terpakai']);
        $this->assertSame(6, $summary['sisa']);
    }

    public function test_employee_cannot_submit_annual_leave_exceeding_quota(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);
        $this->setQuota(1);

        $this->actingAs($employee)->from(route('karyawan.cuti.index'))
            ->post(route('karyawan.cuti.store'), [
                'jenis_cuti' => 'Cuti tahunan',
                'tanggal_mulai' => '2026-12-30',
                'tanggal_selesai' => '2027-01-01',
                'alasan' => 'Liburan akhir tahun',
            ])->assertRedirect(route('karyawan.cuti.index'))
            ->assertSessionHasErrors('tanggal_mulai');

        $this->assertDatabaseCount('cuti', 0);
    }

    public function test_employee_can_submit_annual_leave_within_quota(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);
        $this->setQuota(2);

        $this->actingAs($employee)
            ->post(route('karyawan.cuti.store'), [
                'jenis_cuti' => 'Cuti tahunan',
                'tanggal_mulai' => '2026-12-30',
                'tanggal_selesai' => '2026-12-31',
                'alasan' => 'Liburan akhir tahun',
            ])->assertRedirect(route('karyawan.cuti.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('cuti', 1);
    }

    public function test_employee_cannot_submit_annual_leave_without_effective_working_days(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);

        $this->actingAs($employee)->from(route('karyawan.cuti.index'))
            ->post(route('karyawan.cuti.store'), [
                'jenis_cuti' => 'Cuti tahunan',
                'tanggal_mulai' => '2026-12-26',
                'tanggal_selesai' => '2026-12-27',
                'alasan' => 'Akhir pekan',
            ])->assertRedirect(route('karyawan.cuti.index'))
            ->assertSessionHasErrors('tanggal_mulai');

        $this->assertDatabaseCount('cuti', 0);
    }

    public function test_non_annual_leave_is_not_limited_by_annual_quota(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);
        $this->setQuota(0);

        $this->actingAs($employee)
            ->post(route('karyawan.cuti.store'), [
                'jenis_cuti' => 'Izin',
                'tanggal_mulai' => '2026-12-30',
                'tanggal_selesai' => '2027-01-01',
                'alasan' => 'Keperluan keluarga',
            ])->assertRedirect(route('karyawan.cuti.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('cuti', 1);
    }

    public function test_cross_year_leave_checks_each_calendar_year_quota(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);
        $this->setQuota(4);
        $this->createLeave($employee, 'Cuti tahunan', '2026-12-21', '2026-12-24', 'Disetujui');

        $this->actingAs($employee)->from(route('karyawan.cuti.index'))
            ->post(route('karyawan.cuti.store'), [
                'jenis_cuti' => 'Cuti tahunan',
                'tanggal_mulai' => '2026-12-31',
                'tanggal_selesai' => '2027-01-04',
                'alasan' => 'Liburan tahun baru',
            ])->assertRedirect(route('karyawan.cuti.index'))
            ->assertSessionHasErrors('tanggal_mulai');

        $this->assertDatabaseCount('cuti', 1);
    }

    public function test_cross_year_leave_is_accepted_when_each_year_has_enough_quota(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);
        $this->setQuota(4);
        $this->createLeave($employee, 'Cuti tahunan', '2026-12-21', '2026-12-23', 'Disetujui');

        $this->actingAs($employee)
            ->post(route('karyawan.cuti.store'), [
                'jenis_cuti' => 'Cuti tahunan',
                'tanggal_mulai' => '2026-12-31',
                'tanggal_selesai' => '2027-01-04',
                'alasan' => 'Liburan tahun baru',
            ])->assertRedirect(route('karyawan.cuti.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('cuti', 2);
        $summary2026 = app(JatahCutiService::class)->ringkasanCuti($employee, 2026);
        $summary2027 = app(JatahCutiService::class)->ringkasanCuti($employee, 2027);
        $this->assertSame(4, $summary2026['terpakai']);
        $this->assertSame(2, $summary2027['terpakai']);
    }

    public function test_employee_dashboard_and_leave_page_show_remaining_quota(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);
        $this->createLeave($employee, 'Cuti tahunan', '2026-12-21', '2026-12-22', 'Disetujui');

        $this->actingAs($employee)
            ->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertSee('Sisa jatah cuti')
            ->assertSee('dari 12 hari');

        $this->actingAs($employee)
            ->get(route('karyawan.cuti.index'))
            ->assertOk()
            ->assertSee('Sisa jatah cuti tahunan')
            ->assertSee('10 / 12 hari')
            ->assertSee('Hanya Cuti tahunan yang mengurangi jatah 12 hari.');
    }

    public function test_admin_employee_detail_and_leave_list_show_remaining_quota(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan', 'status_akun' => 'Aktif']);
        $this->createLeave($employee, 'Cuti tahunan', '2026-12-21', '2026-12-22', 'Menunggu');

        $this->actingAs($admin)
            ->get(route('admin.karyawan.show', $employee))
            ->assertOk()
            ->assertSee('Sisa Jatah Cuti')
            ->assertSee('10 / 12 hari');

        $this->actingAs($admin)
            ->get(route('admin.cuti.index'))
            ->assertOk()
            ->assertSee('Sisa jatah cuti: 10/12 hari (2026)');
    }

    private function createShift(string $jenis, array $hariKerja): void
    {
        PengaturanJamKerja::query()->create([
            'jenis_shift' => $jenis,
            'nama_pengaturan' => 'Shift '.$jenis,
            'jam_masuk' => $jenis === 'pagi' ? '08:00' : '16:00',
            'jam_pulang' => $jenis === 'pagi' ? '15:00' : '22:00',
            'batas_presensi_pulang_menit' => 30,
            'toleransi_menit' => 10,
            'zona_waktu' => 'Asia/Jakarta',
            'hari_kerja' => $hariKerja,
        ]);
    }

    private function createLeave(Pengguna $employee, string $jenis, string $mulai, string $selesai, string $status): void
    {
        $employee->cuti()->create([
            'jenis_cuti' => $jenis,
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $selesai,
            'alasan' => 'Pengujian',
            'status' => $status,
            'tanggal_diajukan' => now(),
        ]);
    }

    private function setQuota(int $quota): void
    {
        PengaturanLokasi::query()->updateOrCreate(['id' => 1], ['jatah_cuti_tahunan' => $quota]);
    }

    private function settingsPayload(array $overrides = []): array
    {
        return array_merge([
            'jenis_shift' => 'pagi',
            'nama_lokasi' => 'Kantor Utama',
            'latitude' => '-7.7700000',
            'longitude' => '110.3700000',
            'radius_meter' => 100,
            'jatah_cuti_tahunan' => 12,
            'nama_pengaturan' => 'Jam Kerja Reguler',
            'jam_masuk' => '08:00',
            'jam_pulang' => '15:00',
            'toleransi_menit' => 10,
            'batas_presensi_pulang_menit' => 30,
            'zona_waktu' => 'Asia/Jakarta',
            'hari_kerja' => ['1', '2', '3', '4', '5'],
        ], $overrides);
    }
}

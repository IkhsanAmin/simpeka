<?php

namespace Tests\Feature;

use App\Models\PengaturanJamKerja;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PengaturanJamKerjaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_save_selected_working_days_and_other_shift_is_created_with_defaults(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.pengaturan.update'), $this->validPayload([
                'hari_kerja' => ['1', '2', '3', '4', '5', '6'],
                'batas_presensi_pulang_menit' => 60,
            ]))
            ->assertRedirect(route('admin.pengaturan.index', ['shift' => 'pagi']))
            ->assertSessionHas('success');

        $pagi = PengaturanJamKerja::query()->where('jenis_shift', 'pagi')->firstOrFail();
        $malam = PengaturanJamKerja::query()->where('jenis_shift', 'malam')->firstOrFail();

        $this->assertEquals([1, 2, 3, 4, 5, 6], $pagi->hari_kerja);
        $this->assertSame(60, (int) $pagi->batas_presensi_pulang_menit);
        $this->assertSame('16:00:00', $malam->jam_masuk);
        $this->assertSame('22:00:00', $malam->jam_pulang);
        $this->assertEquals([1, 2, 3, 4, 5], $malam->hari_kerja);
        $this->assertSame('Asia/Jakarta', $malam->zona_waktu);
    }

    public function test_admin_must_select_at_least_one_working_day(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->put(route('admin.pengaturan.update'), $this->validPayload(['hari_kerja' => []]))
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHasErrors('hari_kerja');
    }

    public function test_employee_cannot_change_working_days(): void
    {
        $employee = Pengguna::factory()->create([
            'role' => 'karyawan',
            'status_akun' => 'Aktif',
        ]);

        $this->actingAs($employee)
            ->put(route('admin.pengaturan.update'), [
                'hari_kerja' => ['1', '2', '3', '4', '5'],
            ])
            ->assertForbidden();
    }

    public function test_admin_cannot_save_invalid_location_or_working_hours(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->put(route('admin.pengaturan.update'), $this->validPayload([
                'latitude' => '120',
                'jam_masuk' => '17:00',
                'jam_pulang' => '08:00',
            ]))
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHasErrors(['latitude', 'jam_pulang']);

        $this->assertDatabaseCount('pengaturan_jam_kerja', 0);
        $this->assertDatabaseMissing('pengaturan_lokasi', [
            'latitude' => 120,
        ]);
    }

    public function test_repeated_settings_updates_keep_canonical_records_per_shift(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.pengaturan.update'), $this->validPayload())
            ->assertRedirect(route('admin.pengaturan.index', ['shift' => 'pagi']));

        $this->put(route('admin.pengaturan.update'), $this->validPayload([
            'nama_lokasi' => 'Kantor Cabang',
            'jam_masuk' => '09:00',
        ]))->assertRedirect(route('admin.pengaturan.index', ['shift' => 'pagi']));

        $this->assertDatabaseCount('pengaturan_lokasi', 1);
        $this->assertDatabaseCount('pengaturan_jam_kerja', 2);
        $this->assertDatabaseHas('pengaturan_lokasi', [
            'id' => 1,
            'nama_lokasi' => 'Kantor Cabang',
        ]);
        $this->assertDatabaseHas('pengaturan_jam_kerja', [
            'jenis_shift' => 'pagi',
            'jam_masuk' => '09:00',
        ]);
    }

    public function test_admin_cannot_save_duplicate_working_days(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index'))
            ->put(route('admin.pengaturan.update'), $this->validPayload([
                'hari_kerja' => ['1', '2', '2', '3'],
            ]))
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHasErrors('hari_kerja.2');

        $this->assertDatabaseCount('pengaturan_jam_kerja', 0);
        $this->assertDatabaseCount('pengaturan_lokasi', 1);
    }

    public function test_admin_can_edit_night_shift_without_overwriting_day_shift(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $this->actingAs($admin)->put(route('admin.pengaturan.update'), $this->validPayload());

        $this->put(route('admin.pengaturan.update'), $this->validPayload([
            'jenis_shift' => 'malam',
            'nama_pengaturan' => 'Shift Malam',
            'jam_masuk' => '16:00',
            'jam_pulang' => '22:00',
            'toleransi_menit' => 15,
            'batas_presensi_pulang_menit' => 30,
            'hari_kerja' => ['1', '2', '3', '4', '5'],
        ]))
            ->assertRedirect(route('admin.pengaturan.index', ['shift' => 'malam']))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('pengaturan_jam_kerja', 2);
        $this->assertDatabaseHas('pengaturan_jam_kerja', [
            'jenis_shift' => 'pagi',
            'nama_pengaturan' => 'Jam Kerja Reguler',
            'jam_masuk' => '08:00',
            'jam_pulang' => '15:00',
            'batas_presensi_pulang_menit' => 30,
        ]);
        $this->assertDatabaseHas('pengaturan_jam_kerja', [
            'jenis_shift' => 'malam',
            'nama_pengaturan' => 'Shift Malam',
            'jam_masuk' => '16:00',
            'jam_pulang' => '22:00',
            'toleransi_menit' => 15,
            'batas_presensi_pulang_menit' => 30,
        ]);
    }

    public function test_admin_cannot_make_shifts_overlap_on_shared_working_days(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $this->actingAs($admin)->put(route('admin.pengaturan.update'), $this->validPayload([
            'jam_pulang' => '15:00',
            'batas_presensi_pulang_menit' => 30,
        ]));

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index', ['shift' => 'malam']))
            ->put(route('admin.pengaturan.update'), $this->validPayload([
                'jenis_shift' => 'malam',
                'nama_lokasi' => 'Kantor Tidak Tersimpan',
                'jam_masuk' => '15:15',
                'jam_pulang' => '22:00',
                'batas_presensi_pulang_menit' => 30,
            ]))
            ->assertRedirect(route('admin.pengaturan.index', ['shift' => 'malam']))
            ->assertSessionHasErrors('jam_masuk');

        $this->assertDatabaseHas('pengaturan_jam_kerja', [
            'jenis_shift' => 'malam',
            'jam_masuk' => '16:00:00',
            'jam_pulang' => '22:00:00',
        ]);
        $this->assertDatabaseHas('pengaturan_lokasi', ['nama_lokasi' => 'Kantor Utama']);
    }

    public function test_admin_cannot_create_a_shift_that_crosses_midnight(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.pengaturan.index', ['shift' => 'malam']))
            ->put(route('admin.pengaturan.update'), $this->validPayload([
                'jenis_shift' => 'malam',
                'jam_masuk' => '16:00',
                'jam_pulang' => '23:30',
                'batas_presensi_pulang_menit' => 60,
            ]))
            ->assertRedirect(route('admin.pengaturan.index', ['shift' => 'malam']))
            ->assertSessionHasErrors('batas_presensi_pulang_menit');

        $this->assertDatabaseCount('pengaturan_jam_kerja', 0);
    }

    public function test_settings_page_shows_both_shifts_and_running_shift_confirmation(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        $this->actingAs($admin)->put(route('admin.pengaturan.update'), $this->validPayload());

        $this->actingAs($admin)
            ->get(route('admin.pengaturan.index'))
            ->assertOk()
            ->assertSee('Pagi')
            ->assertSee('Malam')
            ->assertSee('08:00–15:00')
            ->assertSee('16:00–22:00')
            ->assertSee('sedang berjalan')
            ->assertSee('Hari Libur');
    }

    public function test_admin_can_open_settings_for_a_selected_shift(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.pengaturan.index', ['shift' => 'malam']))
            ->assertOk()
            ->assertSee('value="16:00"', false)
            ->assertSee('value="22:00"', false);
    }

    public function test_guest_cannot_open_or_update_settings(): void
    {
        $this->get(route('admin.pengaturan.index'))
            ->assertRedirect(route('login'));

        $this->put(route('admin.pengaturan.update'), [])
            ->assertRedirect(route('login'));
    }

    private function validPayload(array $overrides = []): array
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

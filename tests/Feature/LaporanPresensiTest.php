<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Presensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaporanPresensiTest extends TestCase
{
    use RefreshDatabase;

    private function createAttendance(Pengguna $employee, string $date, int $late = 0, string $shift = 'pagi'): void
    {
        $scheduleId = DB::table('pengaturan_jam_kerja')->where('jenis_shift', $shift)->value('id');
        if (! $scheduleId) {
            $scheduleId = DB::table('pengaturan_jam_kerja')->insertGetId([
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
            'pengguna_id' => $employee->id,
            'pengaturan_jam_kerja_id' => $scheduleId,
            'jenis_shift' => $shift,
            'tanggal' => $date,
            'waktu_masuk' => $date.($shift === 'malam' ? ' 16:00:00' : ' 08:00:00'),
            'waktu_pulang' => $date.($shift === 'malam' ? ' 22:00:00' : ' 15:00:00'),
            'latitude_masuk' => 0,
            'longitude_masuk' => 0,
            'latitude_pulang' => 0,
            'longitude_pulang' => 0,
            'status_kehadiran' => $late > 0 ? 'Terlambat' : 'Hadir',
            'menit_terlambat' => $late,
        ]);
    }

    public function test_admin_can_view_filtered_attendance_report(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);
        $other = Pengguna::factory()->create(['role' => 'karyawan']);
        $this->createAttendance($employee, '2026-12-18', 5);
        $this->createAttendance($other, '2026-12-19');

        $response = $this->actingAs($admin)
            ->get(route('admin.laporan.index', [
                'tanggal_mulai' => '2026-12-18',
                'tanggal_selesai' => '2026-12-18',
                'pengguna_id' => $employee->id,
            ]));

        $response->assertOk()
            ->assertSee($employee->nama)
            ->assertSee($other->nama)
            ->assertSee('Terlambat')
            ->assertSee('Total catatan')
            ->assertSee('Hadir')
            ->assertSee('Verifikator')
            ->assertSee('Catatan verifikasi')
            ->assertViewHas('ringkasan', function (array $ringkasan) {
                return $ringkasan['total'] === 1
                    && $ringkasan['hadir'] === 1
                    && $ringkasan['terlambat'] === 1;
            });

        preg_match('/<tbody>(.*?)<\/tbody>/s', $response->getContent(), $tableBody);
        $this->assertNotEmpty($tableBody[1] ?? null, 'Attendance report table body should be rendered.');
        $this->assertStringContainsString($employee->nama, $tableBody[1]);
        $this->assertStringNotContainsString($other->nama, $tableBody[1]);
    }

    public function test_admin_can_export_filtered_attendance_as_excel_compatible_csv(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);
        $other = Pengguna::factory()->create(['role' => 'karyawan']);
        $verifier = Pengguna::factory()->admin()->create();
        $this->createAttendance($employee, '2026-12-18', 5);
        $attendance = Presensi::where('pengguna_id', $employee->id)->firstOrFail();
        $attendance->update([
            'diverifikasi_oleh' => $verifier->id,
            'diverifikasi_pada' => now(),
            'catatan_verifikasi' => 'Dikonfirmasi admin',
        ]);
        $this->createAttendance($other, '2026-12-19');

        $response = $this->actingAs($admin)->get(route('admin.laporan.export', [
            'tanggal_mulai' => '2026-12-18',
            'tanggal_selesai' => '2026-12-18',
            'pengguna_id' => $employee->id,
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('Nama Karyawan', $content);
        $this->assertStringContainsString('Diverifikasi Oleh', $content);
        $this->assertStringContainsString('Dikonfirmasi admin', $content);
        $this->assertStringContainsString($verifier->nama, $content);
        $this->assertStringContainsString($employee->nama, $content);
        $this->assertStringNotContainsString($other->nama, $content);
    }

    public function test_admin_can_export_attendance_as_xlsx(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.laporan.export.xlsx'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_attendance_export_escapes_formula_like_verification_notes(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);
        $this->createAttendance($employee, '2026-12-18');

        $attendance = Presensi::where('pengguna_id', $employee->id)->firstOrFail();
        $attendance->update([
            'catatan_verifikasi' => '  =HYPERLINK("https://example.com")',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.laporan.export'));
        $response->assertOk();

        $content = $response->streamedContent();

        $this->assertStringContainsString("'  =HYPERLINK", $content);
    }

    public function test_attendance_export_escapes_formula_like_employee_name_and_email(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create([
            'role' => 'karyawan',
            'nama' => '=HYPERLINK("https://example.com")',
            'email' => '+SUM(1,1)@example.com',
        ]);
        $this->createAttendance($employee, '2026-12-18');

        $response = $this->actingAs($admin)->get(route('admin.laporan.export'));
        $response->assertOk();

        $content = $response->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString("'+SUM(1,1)@example.com", $content);
    }

    public function test_attendance_report_rejects_malformed_dates_and_unknown_employee(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.laporan.index'))
            ->get(route('admin.laporan.index', ['tanggal_mulai' => 'bukan-tanggal']))
            ->assertRedirect(route('admin.laporan.index'))
            ->assertSessionHasErrors('tanggal_mulai');

        $this->actingAs($admin)
            ->from(route('admin.laporan.index'))
            ->get(route('admin.laporan.export', ['pengguna_id' => 999999]))
            ->assertRedirect(route('admin.laporan.index'))
            ->assertSessionHasErrors('pengguna_id');
    }

    public function test_attendance_pagination_preserves_filters_and_full_report_summary(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);

        for ($day = 1; $day <= 16; $day++) {
            $this->createAttendance($employee, sprintf('2026-12-%02d', $day), $day % 2 === 0 ? 5 : 0);
        }

        $response = $this->actingAs($admin)->get(route('admin.laporan.index', [
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'pengguna_id' => $employee->id,
            'page' => 2,
        ]));

        $response->assertOk()
            ->assertViewHas('presensi', function ($paginator) {
                return $paginator->currentPage() === 2
                    && $paginator->total() === 16
                    && $paginator->count() === 1
                    && $paginator->first()->tanggal->toDateString() === '2026-12-01';
            })
            ->assertViewHas('ringkasan', function (array $ringkasan) {
                return $ringkasan['total'] === 16
                    && $ringkasan['hadir'] === 16
                    && $ringkasan['terlambat'] === 8;
            });

        $response->assertSee('tanggal_mulai=2026-12-01', false)
            ->assertSee('tanggal_selesai=2026-12-31', false)
            ->assertSee('pengguna_id='.$employee->id, false);
    }

    public function test_attendance_summary_distinguishes_present_late_and_absent_records(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);

        $this->createAttendance($employee, '2026-12-18');
        $this->createAttendance($employee, '2026-12-19', 5);
        $this->createAttendance($employee, '2026-12-20');

        $absent = Presensi::where('pengguna_id', $employee->id)
            ->whereDate('tanggal', '2026-12-20')
            ->firstOrFail();
        $absent->update([
            'jenis_shift' => null,
            'waktu_masuk' => null,
            'waktu_pulang' => null,
            'status_kehadiran' => 'Tidak Hadir',
            'menit_terlambat' => 0,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.laporan.index', [
            'tanggal_mulai' => '2026-12-18',
            'tanggal_selesai' => '2026-12-20',
            'pengguna_id' => $employee->id,
        ]));

        $response->assertOk()
            ->assertSee('Tidak Hadir')
            ->assertViewHas('ringkasan', function (array $ringkasan) {
                return $ringkasan['total'] === 3
                    && $ringkasan['hadir'] === 2
                    && $ringkasan['terlambat'] === 1;
            });
    }

    public function test_attendance_report_filters_by_shift_and_absence_is_only_in_all_shifts(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $pagiEmployee = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan Pagi']);
        $malamEmployee = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan Malam']);
        $absentEmployee = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan Absen']);

        $this->createAttendance($pagiEmployee, '2026-12-18', 0, 'pagi');
        $this->createAttendance($malamEmployee, '2026-12-18', 0, 'malam');
        $this->createAttendance($absentEmployee, '2026-12-18');
        Presensi::where('pengguna_id', $absentEmployee->id)->firstOrFail()->update([
            'jenis_shift' => null,
            'waktu_masuk' => null,
            'waktu_pulang' => null,
            'status_kehadiran' => 'Tidak Hadir',
        ]);

        $filters = [
            'tanggal_mulai' => '2026-12-18',
            'tanggal_selesai' => '2026-12-18',
        ];

        $all = $this->actingAs($admin)->get(route('admin.laporan.index', $filters));
        $all->assertOk()
            ->assertSee('Karyawan Pagi')
            ->assertSee('Karyawan Malam')
            ->assertSee('Karyawan Absen')
            ->assertSee('Tanpa shift')
            ->assertSee('value="semua" selected', false)
            ->assertViewHas('ringkasan', fn (array $ringkasan) => $ringkasan['total'] === 3);
        preg_match('/<tbody>(.*?)<\/tbody>/s', $all->getContent(), $allBody);
        $this->assertStringContainsString('Karyawan Pagi', $allBody[1]);
        $this->assertStringContainsString('Karyawan Malam', $allBody[1]);
        $this->assertStringContainsString('Karyawan Absen', $allBody[1]);
        $this->assertStringContainsString('Tanpa shift', $allBody[1]);

        $pagi = $this->actingAs($admin)->get(route('admin.laporan.index', $filters + ['shift' => 'pagi']));
        $pagi->assertOk()
            ->assertSee('value="pagi" selected', false)
            ->assertViewHas('ringkasan', fn (array $ringkasan) => $ringkasan['total'] === 1);
        preg_match('/<tbody>(.*?)<\/tbody>/s', $pagi->getContent(), $pagiBody);
        $this->assertStringContainsString('Karyawan Pagi', $pagiBody[1]);
        $this->assertStringNotContainsString('Karyawan Malam', $pagiBody[1]);
        $this->assertStringNotContainsString('Karyawan Absen', $pagiBody[1]);
        $this->assertStringContainsString('Pagi', $pagiBody[1]);
        $this->assertStringNotContainsString('Malam', $pagiBody[1]);

        $malam = $this->actingAs($admin)->get(route('admin.laporan.index', $filters + ['shift' => 'malam']));
        $malam->assertOk()
            ->assertSee('value="malam" selected', false)
            ->assertViewHas('ringkasan', fn (array $ringkasan) => $ringkasan['total'] === 1);
        preg_match('/<tbody>(.*?)<\/tbody>/s', $malam->getContent(), $malamBody);
        $this->assertStringContainsString('Karyawan Malam', $malamBody[1]);
        $this->assertStringNotContainsString('Karyawan Pagi', $malamBody[1]);
        $this->assertStringNotContainsString('Karyawan Absen', $malamBody[1]);
        $this->assertStringContainsString('Malam', $malamBody[1]);
        $this->assertStringNotContainsString('Pagi', $malamBody[1]);
    }

    public function test_attendance_csv_export_includes_shift_column_and_respects_shift_filter(): void
    {
        $admin = Pengguna::factory()->admin()->create();
        $pagiEmployee = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan Pagi']);
        $malamEmployee = Pengguna::factory()->create(['role' => 'karyawan', 'nama' => 'Karyawan Malam']);
        $this->createAttendance($pagiEmployee, '2026-12-18', 0, 'pagi');
        $this->createAttendance($malamEmployee, '2026-12-18', 0, 'malam');

        $all = $this->actingAs($admin)->get(route('admin.laporan.export', [
            'tanggal_mulai' => '2026-12-18',
            'tanggal_selesai' => '2026-12-18',
        ]));
        $all->assertOk();
        $allContent = $all->streamedContent();
        $this->assertStringContainsString('Tanggal;"Nama Karyawan";Email;Shift;"Jam Masuk"', $allContent);
        $this->assertStringContainsString('Karyawan Pagi', $allContent);
        $this->assertStringContainsString('Pagi;08:00:00', $allContent);
        $this->assertStringContainsString('Karyawan Malam', $allContent);
        $this->assertStringContainsString('Malam;16:00:00', $allContent);

        $night = $this->actingAs($admin)->get(route('admin.laporan.export', [
            'tanggal_mulai' => '2026-12-18',
            'tanggal_selesai' => '2026-12-18',
            'shift' => 'malam',
        ]));
        $night->assertOk();
        $nightContent = $night->streamedContent();
        $this->assertStringContainsString('Karyawan Malam', $nightContent);
        $this->assertStringContainsString('Malam;16:00:00', $nightContent);
        $this->assertStringNotContainsString('Karyawan Pagi', $nightContent);
        $this->assertStringNotContainsString('Pagi;08:00:00', $nightContent);
    }

    public function test_attendance_report_rejects_unknown_shift_filter(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.laporan.index'))
            ->get(route('admin.laporan.index', ['shift' => 'siang']))
            ->assertRedirect(route('admin.laporan.index'))
            ->assertSessionHasErrors('shift');

        $this->actingAs($admin)
            ->from(route('admin.laporan.index'))
            ->get(route('admin.laporan.export', ['shift' => 'siang']))
            ->assertRedirect(route('admin.laporan.index'))
            ->assertSessionHasErrors('shift');
    }

    public function test_employee_cannot_access_admin_attendance_report(): void
    {
        $employee = Pengguna::factory()->create(['role' => 'karyawan']);

        $this->actingAs($employee)
            ->get(route('admin.laporan.index'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->get(route('admin.laporan.export'))
            ->assertForbidden();
    }

    public function test_attendance_export_rejects_invalid_filter_values(): void
    {
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.laporan.index'))
            ->get(route('admin.laporan.index', [
                'tanggal_mulai' => '2026-12-20',
                'tanggal_selesai' => '2026-12-19',
            ]))
            ->assertRedirect(route('admin.laporan.index'))
            ->assertSessionHasErrors('tanggal_selesai');

        $this->actingAs($admin)
            ->from(route('admin.laporan.index'))
            ->get(route('admin.laporan.export', ['pengguna_id' => 'bukan-angka']))
            ->assertRedirect(route('admin.laporan.index'))
            ->assertSessionHasErrors('pengguna_id');
    }
}

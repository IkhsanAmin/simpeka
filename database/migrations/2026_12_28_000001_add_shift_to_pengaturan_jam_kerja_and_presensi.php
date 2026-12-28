<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_jam_kerja', function (Blueprint $table) {
            $table->string('jenis_shift', 20)->nullable()->after('nama_pengaturan');
        });

        $scheduleIds = DB::table('pengaturan_jam_kerja')->orderBy('id')->pluck('id');

        if ($scheduleIds->has(0)) {
            DB::table('pengaturan_jam_kerja')->where('id', $scheduleIds[0])->update(['jenis_shift' => 'pagi']);
        }

        if ($scheduleIds->has(1)) {
            DB::table('pengaturan_jam_kerja')->where('id', $scheduleIds[1])->update(['jenis_shift' => 'malam']);
        }

        Schema::table('pengaturan_jam_kerja', function (Blueprint $table) {
            $table->unique('jenis_shift');
        });

        Schema::table('presensi', function (Blueprint $table) {
            $table->string('jenis_shift', 20)->nullable()->after('pengaturan_jam_kerja_id');
        });

        DB::table('presensi')
            ->where('status_kehadiran', '!=', 'Tidak Hadir')
            ->update(['jenis_shift' => 'pagi']);
    }

    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn('jenis_shift');
        });

        Schema::table('pengaturan_jam_kerja', function (Blueprint $table) {
            $table->dropUnique(['jenis_shift']);
            $table->dropColumn('jenis_shift');
        });
    }
};

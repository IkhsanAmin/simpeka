<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengguna', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->unique()->after('nama');
            $table->string('jenis_kelamin', 20)->nullable()->after('nik');
            $table->text('alamat')->nullable()->after('jenis_kelamin');
        });
    }

    public function down(): void
    {
        Schema::table('pengguna', function (Blueprint $table) {
            $table->dropUnique(['nik']);
            $table->dropColumn(['nik', 'jenis_kelamin', 'alamat']);
        });
    }
};

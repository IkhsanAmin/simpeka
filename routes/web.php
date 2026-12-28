<?php

use App\Http\Controllers\Admin\CutiController;
use App\Http\Controllers\Admin\HariLiburController;
use App\Http\Controllers\Admin\KaryawanController;
use App\Http\Controllers\Admin\LaporanController;
use App\Http\Controllers\Admin\MonitoringPresensiController;
use App\Http\Controllers\Admin\PengaturanController;
use App\Http\Controllers\Admin\RekamPresensiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Karyawan\CutiController as KaryawanCutiController;
use App\Http\Controllers\PresensiController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    return match (auth()->user()->role) {
        'admin' => redirect()->route('admin.dashboard'),
        'karyawan' => redirect()->route('karyawan.dashboard'),
        default => abort(403),
    };
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::get('/captcha/{captchaId}', [AuthController::class, 'showCaptcha'])->name('captcha.show');
    Route::post('/login', [AuthController::class, 'login'])->name('login.process');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
    Route::get('/monitoring-presensi', [MonitoringPresensiController::class, 'index'])->name('monitoring-presensi');
    Route::get('/rekam-presensi', [RekamPresensiController::class, 'index'])->name('rekam-presensi');
    Route::post('/monitoring-presensi/{pengguna}/tidak-hadir', [MonitoringPresensiController::class, 'tandaiTidakHadir'])->name('monitoring-presensi.tidak-hadir');
    Route::post('/monitoring-presensi/{presensi}/verifikasi-lupa-pulang', [MonitoringPresensiController::class, 'verifikasiLupaPulang'])->name('monitoring-presensi.verifikasi-lupa-pulang');

    Route::get('/karyawan', [KaryawanController::class, 'index'])->name('karyawan.index');
    Route::get('/karyawan/create', [KaryawanController::class, 'create'])->name('karyawan.create');
    Route::post('/karyawan', [KaryawanController::class, 'store'])->name('karyawan.store');
    Route::get('/karyawan/{karyawan}', [KaryawanController::class, 'show'])->name('karyawan.show');
    Route::get('/karyawan/{karyawan}/edit', [KaryawanController::class, 'edit'])->name('karyawan.edit');
    Route::put('/karyawan/{karyawan}', [KaryawanController::class, 'update'])->name('karyawan.update');

    Route::get('/cuti', [CutiController::class, 'index'])->name('cuti.index');
    Route::put('/cuti/{cuti}/status', [CutiController::class, 'updateStatus'])->name('cuti.updateStatus');

    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/export', [LaporanController::class, 'export'])->name('laporan.export');
    Route::get('/laporan/export-xlsx', [LaporanController::class, 'exportXlsx'])->name('laporan.export.xlsx');
    Route::get('/laporan/cuti', [LaporanController::class, 'cuti'])->name('laporan.cuti');
    Route::get('/laporan/cuti/export', [LaporanController::class, 'exportCuti'])->name('laporan.cuti.export');
    Route::get('/laporan/cuti/export-xlsx', [LaporanController::class, 'exportCutiXlsx'])->name('laporan.cuti.export.xlsx');

    Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
    Route::put('/pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.update');
    Route::post('/hari-libur', [HariLiburController::class, 'store'])->name('hari-libur.store');
    Route::delete('/hari-libur/{hariLibur}', [HariLiburController::class, 'destroy'])->name('hari-libur.destroy');
    Route::post('/presensi/tutup-hari-ini', [HariLiburController::class, 'tutupHariIni'])->name('presensi.tutup-hari-ini');
    Route::delete('/presensi/buka-hari-ini', [HariLiburController::class, 'bukaHariIni'])->name('presensi.buka-hari-ini');
});

Route::middleware(['auth', 'role:karyawan'])->prefix('karyawan')->name('karyawan.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'karyawan'])->name('dashboard');
    Route::get('/presensi', [DashboardController::class, 'karyawan'])->name('presensi');
    Route::get('/riwayat', [DashboardController::class, 'karyawan'])->name('riwayat');
    Route::get('/cuti', [DashboardController::class, 'karyawan'])->name('cuti.index');
    Route::post('/cuti', [KaryawanCutiController::class, 'store'])->name('cuti.store');
    Route::post('/presensi/masuk', [PresensiController::class, 'masuk'])->middleware('throttle:10,1')->name('presensi.masuk');
    Route::post('/presensi/pulang', [PresensiController::class, 'pulang'])->middleware('throttle:10,1')->name('presensi.pulang');
});

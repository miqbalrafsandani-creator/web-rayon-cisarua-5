<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashTransactionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DutyExecutionController;
use App\Http\Controllers\DutyScheduleController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\StudentAttendanceController;
use App\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::view('/tentang', 'welcome')->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/register', [AuthController::class, 'createRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'storeRegister'])->middleware('throttle:register')->name('register.store');
    Route::get('/register/admin', [AuthController::class, 'createAdminRegister'])->name('register.admin');
    Route::post('/register/admin', [AuthController::class, 'storeAdminRegister'])->middleware('throttle:register')->name('register.admin.store');
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'mustChangePassword', 'resolveRayon'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/kehadiran-siswa', [StudentAttendanceController::class, 'index'])->name('attendances.index');
    Route::get('/password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/password', [AuthController::class, 'updatePassword'])->name('password.update');
    Route::get('/profil-saya', [StudentController::class, 'profile'])->name('profile.show');
    Route::get('/teman-rayon', [StudentController::class, 'friends'])->name('teman.index');

    Route::get('/students/search', [StudentController::class, 'search'])->name('students.search');
    Route::resource('students', StudentController::class)->only(['index']);
    Route::resource('schedules', ScheduleController::class)->only(['index']);
    Route::get('/schedules/{schedule}/download', [ScheduleController::class, 'download'])->name('schedules.download');
    Route::get('/schedules/{schedule}/preview', [ScheduleController::class, 'preview'])->name('schedules.preview');
    Route::get('/schedules/{schedule}/file', [ScheduleController::class, 'stream'])->name('schedules.file');
    Route::get('/uang-kas', [CashTransactionController::class, 'index'])->name('cash.index');
    Route::resource('duties', DutyScheduleController::class)->only(['index']);
    Route::get('/piket-rayon', [DutyScheduleController::class, 'rayon'])->name('duties.rayon');
    Route::get('/piket-toilet', [DutyScheduleController::class, 'toilet'])->name('duties.toilet');
    Route::get('/piket-rayon/riwayat', [DutyScheduleController::class, 'rayonHistory'])->name('duties.rayon.history');
    Route::get('/piket-toilet/riwayat', [DutyScheduleController::class, 'toiletHistory'])->name('duties.toilet.history');
    Route::get('/duties/{duty}/download', [DutyScheduleController::class, 'download'])->name('duties.download');
    Route::resource('events', EventController::class)->only(['index']);
    Route::get('/events/{event}/attachment', [EventController::class, 'downloadAttachment'])->name('events.attachment');
    Route::get('/events/{event}/banner', [EventController::class, 'banner'])->name('events.banner');
});

Route::middleware(['auth', 'admin', 'mustChangePassword', 'resolveRayon'])->group(function () {
    Route::post('/students/{student}/reset-password', [StudentController::class, 'resetPassword'])->name('students.resetPassword');
    Route::post('/students/{student}/account', [StudentController::class, 'storeAccount'])->name('students.accounts.store');
    Route::post('/students/{student}/account/toggle-status', [StudentController::class, 'toggleAccountStatus'])->name('students.accounts.toggle');
    Route::post('/students/accounts/generate', [StudentController::class, 'generateAccounts'])->name('students.accounts.generate');
    Route::resource('students', StudentController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
    Route::resource('schedules', ScheduleController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
    Route::post('/uang-kas', [CashTransactionController::class, 'store'])->name('cash.store');
    Route::get('/uang-kas/create', [CashTransactionController::class, 'create'])->name('cash.create');
    Route::get('/uang-kas/{cashTransaction}/edit', [CashTransactionController::class, 'edit'])->name('cash.edit');
    Route::put('/uang-kas/{cashTransaction}', [CashTransactionController::class, 'update'])->name('cash.update');
    Route::delete('/uang-kas/{cashTransaction}', [CashTransactionController::class, 'destroy'])->name('cash.destroy');

    Route::post('/duties/toilet/file', [DutyScheduleController::class, 'uploadToilet'])->name('duties.toilet.upload');
    Route::post('/duties/rayon/file', [DutyScheduleController::class, 'uploadRayon'])->name('duties.rayon.upload');
    Route::post('/piket-toilet/siswa', [DutyScheduleController::class, 'storeToiletStudent'])->name('duties.toilet.student');
    Route::post('/piket-rayon/siswa', [DutyScheduleController::class, 'storeRayonStudent'])->name('duties.rayon.student');
    Route::post('/duty-executions', [DutyExecutionController::class, 'store'])->name('duty-executions.store');
    Route::post('/duty-executions/by-student', [DutyExecutionController::class, 'storeByStudent'])->name('duty-executions.storeByStudent');
    Route::post('/duty-executions/mark-all', [DutyExecutionController::class, 'markAll'])->name('duty-executions.markAll');
    Route::get('/piket-rayon/riwayat/export', [DutyScheduleController::class, 'rayonHistoryExport'])->name('duties.rayon.historyExport');
    Route::get('/piket-toilet/riwayat/export', [DutyScheduleController::class, 'toiletHistoryExport'])->name('duties.toilet.historyExport');
    Route::put('/duty-executions/{execution}', [DutyExecutionController::class, 'update'])->name('duty-executions.update');
    Route::delete('/duty-executions/{execution}', [DutyExecutionController::class, 'destroy'])->name('duty-executions.destroy');
    Route::resource('duties', DutyScheduleController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);

    Route::resource('events', EventController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
    Route::get('/kehadiran-siswa/export', [StudentAttendanceController::class, 'export'])->name('attendances.export');
    Route::get('/kehadiran-siswa/input-massal', [StudentAttendanceController::class, 'bulkIndex'])->name('attendances.bulkCreate');
    Route::post('/attendances/bulk', [StudentAttendanceController::class, 'bulkStore'])->name('attendances.bulk');
    Route::resource('attendances', StudentAttendanceController::class)->only(['store', 'edit', 'update', 'destroy']);
});

Route::middleware(['auth', 'mustChangePassword', 'resolveRayon'])->group(function () {
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
});

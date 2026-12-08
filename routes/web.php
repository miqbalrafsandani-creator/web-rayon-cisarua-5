<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DutyExecutionController;
use App\Http\Controllers\DutyScheduleController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\RayonController;
use App\Http\Controllers\RayonSwitchController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\StudentAttendanceController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::view('/tentang', 'welcome')->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'mustChangePassword', 'superAdmin'])->group(function () {
    Route::resource('rayons', RayonController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('/users/{user}/assign-rayon', [UserController::class, 'assignRayon'])->name('users.assignRayon');
});

Route::middleware(['auth', 'mustChangePassword', 'globalOperator'])->group(function () {
    Route::post('/rayon/switch', RayonSwitchController::class)->name('rayon.switch');
});

Route::middleware(['auth', 'mustChangePassword', 'resolveRayon'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/kehadiran-siswa', [StudentAttendanceController::class, 'index'])->name('attendances.index');
    Route::get('/password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/password', [AuthController::class, 'updatePassword'])->name('password.update');
    Route::get('/profil-saya', [StudentController::class, 'profile'])->name('profile.show');

    Route::get('/students/search', [StudentController::class, 'search'])->name('students.search');
    Route::resource('students', StudentController::class)->only(['index']);
    Route::resource('schedules', ScheduleController::class)->only(['index']);
    Route::get('/schedules/{schedule}/download', [ScheduleController::class, 'download'])->name('schedules.download');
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
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/student-search', [UserController::class, 'studentSearch'])->name('users.studentSearch');
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/kelompok/{rayonGroup}', [UserController::class, 'group'])->name('users.group');
    Route::get('/users/rayon/{rayon}', [UserController::class, 'rayon'])->name('users.rayon');
    Route::post('/users/rayon/{rayon}/students', [UserController::class, 'storeRayonStudentAccount'])->name('users.rayon.storeStudent');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.resetPassword');
    Route::post('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggleStatus');

    Route::post('/students/{student}/reset-password', [StudentController::class, 'resetPassword'])->name('students.resetPassword');
    Route::post('/students/{student}/account', [StudentController::class, 'storeAccount'])->name('students.accounts.store');
    Route::post('/students/{student}/account/toggle-status', [StudentController::class, 'toggleAccountStatus'])->name('students.accounts.toggle');
    Route::post('/students/accounts/generate', [StudentController::class, 'generateAccounts'])->name('students.accounts.generate');
    Route::resource('students', StudentController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
    Route::resource('schedules', ScheduleController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);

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

// Route show tetap berada di grup auth terbawah agar route students.search di atas tidak tertangkap parameter {student}.
Route::middleware(['auth', 'mustChangePassword', 'resolveRayon'])->group(function () {
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
});

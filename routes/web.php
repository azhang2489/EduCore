<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Student\EnrollmentController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');

    // Rutas de prueba de roles (bórralas cuando existan las pantallas reales)
    Route::get('/admin', fn () => 'Consulta: admin y secretaría')->middleware('role:admin,secretary');
    Route::get('/admin/gestion', fn () => 'Gestión: solo admin')->middleware('role:admin');
    Route::get('/docente', fn () => 'Área docente')->middleware('role:teacher');

    Route::middleware('role:student')->prefix('estudiante')->name('student.')->group(function () {
        Route::get('/', fn () => redirect()->route('student.enrollment.index'))->name('home');
        Route::get('/matricula', [EnrollmentController::class, 'index'])->name('enrollment.index');
        Route::post('/matricula/{section}', [EnrollmentController::class, 'store'])->name('enrollment.store');
        Route::delete('/matricula/{enrollment}', [EnrollmentController::class, 'destroy'])->name('enrollment.destroy');
        Route::get('/horario', [EnrollmentController::class, 'schedule'])->name('schedule');
    });
});

<?php

use App\Http\Controllers\Admin\CatalogController;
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

    // Panel de administración y consultas (accesible para admin y secretary)
    Route::middleware(['role:admin,secretary', 'can:view-academic'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [CatalogController::class, 'index'])->name('index');
        Route::get('/carreras', [CatalogController::class, 'programs'])->name('programs');
        Route::get('/asignaturas', [CatalogController::class, 'courses'])->name('courses');
        Route::get('/secciones', [CatalogController::class, 'sections'])->name('sections');
        Route::get('/estudiantes', [CatalogController::class, 'students'])->name('students');
    });

    // Rutas exclusivas de gestión (solo admin)
    Route::middleware(['role:admin'])->prefix('admin/gestion')->name('admin.management.ger_')->group(function () {
        Route::get('/', fn () => 'Gestión avanzada: solo admin')->name('index');
        Route::get('/asignaturas', [CatalogController::class, 'courses'])->name('courses');
        Route::get('/asignaturas/crear', [CatalogController::class, 'createCourse'])->name('courses.create');
        Route::post('/asignaturas', [CatalogController::class, 'storeCourse'])->name('courses.store');
        Route::get('/asignaturas/{course}/editar', [CatalogController::class, 'editCourse'])->name('courses.edit');
        Route::put('/asignaturas/{course}', [CatalogController::class, 'updateCourse'])->name('courses.update');
        Route::delete('/asignaturas/{course}', [CatalogController::class, 'destroyCourse'])->name('courses.destroy');
    });

    Route::middleware('role:student')->prefix('estudiante')->name('student.')->group(function () {
        Route::get('/', fn () => redirect()->route('student.enrollment.index'))->name('home');
        Route::get('/matricula', [EnrollmentController::class, 'index'])->name('enrollment.index');
        Route::post('/matricula/{section}', [EnrollmentController::class, 'store'])->name('enrollment.store');
        Route::delete('/matricula/{enrollment}', [EnrollmentController::class, 'destroy'])->name('enrollment.destroy');
        Route::get('/horario', [EnrollmentController::class, 'schedule'])->name('schedule');
    });
});

<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WorkloadActivityController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\MobilizationRecommendationController;
use App\Http\Controllers\OperationalDashboardController;
use App\Http\Controllers\OperationalSnapshotController;
use App\Http\Controllers\OperationalStaffingStandardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Protect application workflows behind authentication and email verification.
Route::middleware(['auth', 'verified'])->group(function () {
    
    // The annual WISN planning dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Shift-level operational coverage, separate from annual WISN calculations
    Route::get('/operations', [OperationalDashboardController::class, 'index'])->name('operations.index');
    Route::post('/operations/snapshots', [OperationalSnapshotController::class, 'store'])->name('operations.snapshots.store');
    Route::middleware('admin')->group(function () {
        Route::get('/operations/standards', [OperationalStaffingStandardController::class, 'index'])->name('operations.standards.index');
        Route::post('/operations/standards', [OperationalStaffingStandardController::class, 'store'])->name('operations.standards.store');
        Route::patch('/operations/standards/{standard}/status', [OperationalStaffingStandardController::class, 'updateStatus'])->name('operations.standards.status');
    });
    Route::post('/operations/recommendations/{recommendation}/approve', [MobilizationRecommendationController::class, 'approve'])->name('operations.recommendations.approve');
    Route::post('/operations/recommendations/{recommendation}/decline', [MobilizationRecommendationController::class, 'decline'])->name('operations.recommendations.decline');
    
    // Department records are readable to signed-in users; only the Super Admin may mutate them.
    Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
    Route::get('/departments/create', [DepartmentController::class, 'create'])
        ->middleware('superadmin')
        ->name('departments.create');
    Route::post('/departments', [DepartmentController::class, 'store'])
        ->middleware('superadmin')
        ->name('departments.store');
    Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])
        ->middleware('superadmin')
        ->name('departments.edit');
    Route::match(['put', 'patch'], '/departments/{department}', [DepartmentController::class, 'update'])
        ->middleware('superadmin')
        ->name('departments.update');
    Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])
        ->middleware('superadmin')
        ->name('departments.destroy');
    Route::get('/departments/{department}', [DepartmentController::class, 'show'])->name('departments.show');

    // Workload profiles are readable to signed-in users; their CRUD is Super Admin-only.
    Route::get('departments/{department}/activities', [WorkloadActivityController::class, 'index'])->name('activities.index');
    Route::middleware('superadmin')->group(function () {
        Route::post('departments/{department}/activities', [WorkloadActivityController::class, 'store'])->name('activities.store');
        Route::get('departments/{department}/activities/{activity}/edit', [WorkloadActivityController::class, 'edit'])->name('activities.edit');
        Route::put('departments/{department}/activities/{activity}', [WorkloadActivityController::class, 'update'])->name('activities.update');
        Route::delete('departments/{department}/activities/{activity}', [WorkloadActivityController::class, 'destroy'])->name('activities.destroy');
    });
    
    // PDF Report Generation
    Route::get('/report', [ReportController::class, 'generate'])->name('report.generate');

    // WISN Methodology Help
    Route::get('/help', [HelpController::class, 'index'])->name('help');

    // Default Breeze Profile Routes
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
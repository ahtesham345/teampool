<?php

use App\Http\Controllers\Admin\AllocationRunController;
use App\Http\Controllers\MyContributionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/my/contributions', [MyContributionController::class, 'index'])->name('contributions.index');
    Route::get('/my/contributions/{reference}', [MyContributionController::class, 'show'])
        ->where('reference', '[A-Za-z0-9_\-]{1,64}')
        ->name('contributions.show');
});

Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/pools/{pool}/allocation-runs', [AllocationRunController::class, 'index'])->name('allocation-runs.index');
    Route::post('/pools/{pool}/allocation-runs', [AllocationRunController::class, 'store'])->name('allocation-runs.store');
});

require __DIR__.'/auth.php';

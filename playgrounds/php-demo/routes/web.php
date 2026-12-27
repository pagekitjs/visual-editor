<?php

use App\Http\Controllers\StudioPageController;
use Illuminate\Support\Facades\Route;

Route::inertia('/home', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

// Pagekit Studio Visual Theme Editor Demo
Route::get('/', [StudioPageController::class, 'index'])->name('studio.home');
Route::get('/studio', [StudioPageController::class, 'index'])->name('studio.index');
Route::get('/studio/{document}', [StudioPageController::class, 'show'])->name('studio.editor');
Route::get('/pages/{document:slug}', [StudioPageController::class, 'publicPreview'])->name('studio.public-page');

Route::studio(
    prefix: 'studio/api',
    middleware: ['web'],
    namePrefix: 'studio.api.',
);

require __DIR__.'/settings.php';

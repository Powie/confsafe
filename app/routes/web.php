<?php

use App\Http\Controllers\SecretShareController;
use Illuminate\Support\Facades\Route;

// The Filament panel (App\Providers\Filament\AdminPanelProvider) is mounted at "/"
// and registers its own routes.

// Public one-time secret links.
Route::middleware('throttle:secret-share')->group(function () {
    Route::get('share/{token}', [SecretShareController::class, 'show'])->name('share.show');
    Route::post('share/{token}', [SecretShareController::class, 'reveal'])->name('share.reveal');
});

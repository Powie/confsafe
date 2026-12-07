<?php

use App\Http\Controllers\Api\V1\ObjectController;
use App\Http\Middleware\AuthenticateApiToken;
use Illuminate\Support\Facades\Route;

/*
| Read-only API for the CLI. Only GET routes exist; tokens can never change data.
*/
Route::prefix('v1')
    ->middleware([AuthenticateApiToken::class, 'throttle:api-token'])
    ->group(function () {
        Route::get('token', [ObjectController::class, 'token']);
        Route::get('objects/{address}', [ObjectController::class, 'show'])->where('address', '[^/]+');
        Route::get('objects/{address}/versions', [ObjectController::class, 'versions'])->where('address', '[^/]+');
        Route::get('projects/{project}/values', [ObjectController::class, 'values']);
    });

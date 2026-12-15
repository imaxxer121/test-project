<?php

use App\Modules\Auth\Http\AuthController;
use App\Modules\Auth\Http\MonitorSession;
use Illuminate\Support\Facades\Route;

Route::post('/password/login', [AuthController::class, 'passwordLogin'])
    ->middleware(['throttle:auth.password', MonitorSession::class])->name('password.login');

Route::post('/challenges', [AuthController::class, 'start'])
    ->middleware('throttle:auth.start')->name('challenges.store');

Route::post('/challenges/{challenge}/verify', [AuthController::class, 'verify'])
    ->whereUuid('challenge')->middleware(['throttle:auth.tokens', MonitorSession::class])->name('challenges.verify');

Route::post('/challenges/{challenge}/cancel', [AuthController::class, 'cancel'])
    ->whereUuid('challenge')->middleware('throttle:auth.tokens')->name('challenges.cancel');

Route::post('/refresh', [AuthController::class, 'refresh'])
    ->middleware(['throttle:auth.tokens', MonitorSession::class])->name('refresh');

Route::middleware('auth:api')->group(function (): void {
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware(MonitorSession::class)->name('logout');
});

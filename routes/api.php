<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::name('api.v1.')->group(function (): void {
    Route::get('/health', static function (): JsonResponse {
        return response()->json(['status' => 'up']);
    })->name('health');

    Route::prefix('auth')->name('auth.')
        ->group(base_path('app/Modules/Auth/routes.php'));

    Route::prefix('webhooks')->name('webhooks.')
        ->group(base_path('app/Modules/Webhooks/routes.php'));
});

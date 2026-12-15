<?php

use App\Modules\Webhooks\Http\DemoDeliveryController;
use App\Modules\Webhooks\Http\DemoReceiverController;
use App\Modules\Webhooks\Http\ManageWebhookController;
use App\Modules\Webhooks\Http\VerifyDemoSignature;
use App\Modules\Webhooks\Http\WebhookSupportController;
use Illuminate\Support\Facades\Route;

Route::post('/demo/{account}/deliveries', DemoDeliveryController::class)
    ->where('account', '[a-z0-9-]{1,64}')
    ->middleware(VerifyDemoSignature::class)
    ->name('demo.deliveries.store');

Route::post('/demo/{account}/receiver', DemoReceiverController::class)
    ->where('account', '[a-z0-9-]{1,64}')
    ->middleware(VerifyDemoSignature::class.':receiver')
    ->name('demo.receiver');

Route::view('/monitor', 'webhooks.monitor')->name('monitor');

Route::prefix('support/{account}')->name('support.')
    ->where(['account' => '[a-z0-9-]{1,64}', 'event' => '[0-9]+'])
    ->middleware(['auth:api', 'can:monitor-webhooks,account', 'cache.headers:no_store'])
    ->group(function (): void {
        Route::get('/summary', [WebhookSupportController::class, 'summary'])->name('summary');
        Route::get('/events', [WebhookSupportController::class, 'index'])->name('events.index');
        Route::post('/events', [ManageWebhookController::class, 'store'])
            ->middleware('can:manage-webhooks,account')->name('events.store');
        Route::patch('/events/{event}/status', [ManageWebhookController::class, 'status'])
            ->middleware('can:manage-webhooks,account')->name('events.status');
        Route::get('/events/{event}', [WebhookSupportController::class, 'show'])->name('events.show');
        Route::post('/events/{event}/retry', [WebhookSupportController::class, 'retry'])
            ->middleware('can:retry-webhooks,account')->name('events.retry');
        Route::post('/events/{event}/redeliver', [WebhookSupportController::class, 'redeliver'])
            ->middleware('can:redeliver-webhooks,account')->name('events.redeliver');
        Route::post('/events/{event}/archive', [WebhookSupportController::class, 'archive'])
            ->middleware('can:archive-webhooks,account')->name('events.archive');
        Route::post('/events/{event}/restore', [WebhookSupportController::class, 'restore'])
            ->middleware('can:archive-webhooks,account')->name('events.restore');
    });

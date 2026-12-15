<?php

use App\Modules\Auth\AuthServiceProvider;
use App\Modules\Webhooks\WebhookServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AuthServiceProvider::class,
    WebhookServiceProvider::class,
    AppServiceProvider::class,
];

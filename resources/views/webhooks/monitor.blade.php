<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Webhook monitor · Test Company</title>
    @vite('resources/js/monitor.js')
</head>
<body>
@inject('telegram', 'App\Modules\Telegram\TelegramBot')
@php($telegramReady = $telegram->ready() && $telegram->canCreateStartLink())
<div id="app" data-telegram-ready="{{ $telegramReady ? '1' : '0' }}"></div>
<script type="application/json" id="monitor-routes">{!! json_encode([
    'challenge' => route('api.v1.auth.challenges.store', [], false),
    'verify' => route('api.v1.auth.challenges.verify', ['challenge' => '__challenge__'], false),
    'cancel' => route('api.v1.auth.challenges.cancel', ['challenge' => '__challenge__'], false),
    'login' => route('api.v1.auth.password.login', [], false),
    'refresh' => route('api.v1.auth.refresh', [], false),
    'logout' => route('api.v1.auth.logout', [], false),
    'summary' => route('api.v1.webhooks.support.summary', ['account' => '__account__'], false),
    'events' => route('api.v1.webhooks.support.events.index', ['account' => '__account__'], false),
    'changeStatus' => route('api.v1.webhooks.support.events.status', ['account' => '__account__', 'event' => '__event__'], false),
    'detail' => route('api.v1.webhooks.support.events.show', ['account' => '__account__', 'event' => '__event__'], false),
    'redeliver' => route('api.v1.webhooks.support.events.redeliver', ['account' => '__account__', 'event' => '__event__'], false),
    'archive' => route('api.v1.webhooks.support.events.archive', ['account' => '__account__', 'event' => '__event__'], false),
    'restore' => route('api.v1.webhooks.support.events.restore', ['account' => '__account__', 'event' => '__event__'], false),
    'retry' => route('api.v1.webhooks.support.events.retry', ['account' => '__account__', 'event' => '__event__'], false),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
</body>
</html>

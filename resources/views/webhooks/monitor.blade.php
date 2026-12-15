<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Webhook monitor · Test Company</title>
    <link rel="stylesheet" href="{{ asset('webhook-monitor.css') }}">
    <script type="module" src="{{ asset('webhook-monitor.js') }}"></script>
</head>
<body>
<header>
    <div class="nav wrap">
        <div class="brand">
            <svg viewBox="0 0 36 32" aria-hidden="true"><path d="M10 2H36L31 10H5Z" fill="#bcb6ff"/><path d="M5 13H27L22 21H0Z" fill="#8c82ff"/><path d="M5 24H15L11 31H1Z" fill="#6ee6c3"/></svg>
            Test Company
        </div>
        <span id="account-divider" class="divider" hidden></span>
        <button class="account" id="active-account" type="button" title="Switch support account" hidden>
            <span data-icon="box"></span><span id="account-name"></span>
        </button>
        <div class="actions">
            <button class="ico" id="presentation" type="button" aria-label="Presentation mode" title="Presentation mode" aria-pressed="false" data-icon="video" hidden></button>
            <button class="ico" id="theme" type="button" aria-label="Dark theme" title="Dark theme" aria-pressed="false" data-icon="moon"></button>
            <button class="sign-out" id="sign-out" type="button" hidden>Sign out</button>
        </div>
    </div>
</header>

@inject('telegram', 'App\Modules\Telegram\TelegramBot')
@php($telegramReady = $telegram->ready() && $telegram->canCreateStartLink())
<main class="wrap">
    <section class="panel auth" id="sign-in" aria-labelledby="sign-in-title">
        <h1 id="sign-in-title">Sign in to Test Company</h1>
        <form id="sign-in-form">
            <label>Support account
                <input name="account" value="demo-account" pattern="[a-z0-9\-]{1,64}" maxlength="64" autocomplete="off" required>
            </label>
            <label>Email
                <input name="email" type="email" maxlength="255" autocomplete="username" required>
            </label>
            <label>Password
                <input name="password" type="password" maxlength="1024" autocomplete="current-password" required>
            </label>
            <button class="mainact" id="sign-in-submit" type="submit">Sign in</button>
            <button class="control telegram-button" id="telegram-start" type="button" @disabled(!$telegramReady)>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 4 3 11l7 3 3 6 3-4 3 2 2-14Z M10 14l8-7-5 7 3 2"/></svg>
                Sign in with Telegram
            </button>
            @unless($telegramReady)
                <small class="soft">Telegram is not configured. Use email and password.</small>
            @endunless
        </form>
        <form id="telegram-form" hidden>
            <p>Open the linked bot, press Start and enter the six-digit code for your account.</p>
            <a class="control telegram-button" id="telegram-open" target="_blank" rel="noopener noreferrer">Open Telegram</a>
            <label>Sign-in code
                <input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            </label>
            <span id="telegram-time" class="soft"></span>
            <button class="mainact" type="submit" id="telegram-verify">Verify code</button>
            <div class="between">
                <button class="control" type="button" id="telegram-new">Request new code</button>
                <button class="control" type="button" id="telegram-cancel">Cancel</button>
            </div>
        </form>
        <p class="form-error" id="sign-in-error" role="alert" hidden></p>
    </section>

    <section id="monitor" aria-labelledby="monitor-title" hidden>
        <div class="between intro">
            <h1 id="monitor-title" tabindex="-1">Webhook monitor</h1>
            <div class="flex sync">
                <span id="updated" class="updated">Awaiting first update</span>
                <button id="live" type="button" role="switch" aria-checked="true" class="control"><span class="track"></span>Live</button>
                <button class="control" id="refresh" type="button" aria-label="Refresh" title="Refresh">
                    <span data-icon="refresh"></span><span class="caption">Refresh</span>
                </button>
                <button class="mainact" id="new-event" type="button" aria-label="New event" title="New event" hidden>
                    <span data-icon="plus"></span><span class="caption">New event</span>
                </button>
            </div>
        </div>
        <p id="feedback" class="feedback" role="status" aria-live="polite" hidden></p>
        <div class="grid">
            <div class="stack">
                <section class="panel overview" aria-label="All account events">
                    <button type="button" class="stat all" data-status="" aria-pressed="true">
                        <span class="ring" id="ring" aria-hidden="true"></span><span class="stat-label"><span>All events</span><strong id="count-all">—</strong></span>
                    </button>
                    @foreach (['processed', 'pending', 'failed'] as $status)
                        <button type="button" class="stat {{ $status }}" data-status="{{ $status }}" aria-pressed="false">
                            <span><i aria-hidden="true"></i>{{ ucfirst($status) }}</span><strong id="count-{{ $status }}">—</strong>
                        </button>
                    @endforeach
                </section>
                <section class="panel" id="list" aria-labelledby="events-title">
                    <div class="between tools">
                        <h2 id="events-title">Events</h2>
                        <form class="filters" id="filters">
                            <div class="search">
                                <span data-icon="search"></span>
                                <input id="query" type="search" maxlength="80" aria-label="Exact event ID" placeholder="Exact event ID" autocomplete="off">
                                <button type="submit" aria-label="Search" title="Search" data-icon="enter"></button>
                            </div>
                            <select id="status" aria-label="Processing status">
                                <option value="">All statuses</option>
                                <option value="processed">Processed</option>
                                <option value="pending">Pending</option>
                                <option value="failed">Failed</option>
                                <option value="archived">Archived</option>
                            </select>
                            <button id="clear" class="control" type="button" aria-label="Clear filters" title="Clear filters" data-icon="cross" hidden></button>
                        </form>
                    </div>
                    <table aria-label="Events">
                        <thead><tr><th scope="col">Event ID</th><th scope="col" class="evtype">Type</th><th scope="col" class="received">Received · UTC</th><th scope="col">Status</th><th scope="col" aria-label="Open"></th></tr></thead>
                        <tbody id="rows"></tbody>
                    </table>
                    <div id="empty" class="empty" hidden><h2 id="empty-heading">No matching events</h2><p id="empty-message"></p></div>
                    <div class="between foot">
                        <span id="total"></span>
                        <div class="pagination">
                            <button class="ico previous" id="previous" type="button" aria-label="Previous events page" data-icon="arrow" disabled></button>
                            <span id="page" aria-live="polite">Page 1</span>
                            <button class="ico" id="next" type="button" aria-label="Next events page" data-icon="arrow" disabled></button>
                        </div>
                    </div>
                </section>
            </div>
            <section class="panel detail" id="detail" aria-label="Selected event" tabindex="-1">
                <div class="between">
                    <h2 class="kicker">Event details</h2>
                    <button class="control" id="back" type="button" hidden>Back to events</button>
                </div>
                <div class="empty detail-empty" id="selection">
                    <span class="iconbox neutral" data-icon="inbox"></span>
                    <h2 id="selection-heading">Select an event</h2><p id="selection-message">Its delivery and processing history will appear here.</p>
                </div>
                <div id="selected" hidden>
                    <div class="between head">
                        <div class="flex title"><h2 class="name mono" id="identifier"></h2>
                            <button class="ico" title="Copy event ID" aria-label="Copy event ID" id="copy" type="button" data-icon="copy"></button>
                        </div>
                        <button class="mainact" id="retry" type="button" hidden><span data-icon="reset"></span>Retry processing</button>
                    </div>
                    <div class="flex subtitle"><span id="badge" class="pill"></span><span id="event-type" class="mono"></span></div>
                    <div id="notice" class="notice">
                        <span id="notice-icon"></span>
                        <div><strong id="notice-title"></strong><p id="notice-message"></p><code id="notice-code" hidden></code></div>
                    </div>
                    <div class="delivery-actions">
                        <span id="delivery-status" role="status" class="soft"></span>
                        <button class="control" type="button" id="change-status" hidden>Change status</button>
                        <button class="control" type="button" id="redeliver" hidden>Redeliver</button>
                        <button class="control" type="button" id="archive" hidden>Archive</button>
                        <button class="control" type="button" id="restore" hidden>Restore</button>
                    </div>
                    <div class="tabs" aria-label="Event data">
                        <button type="button" data-tab="activity" aria-pressed="true" aria-controls="activity"><span data-icon="history"></span>Activity</button>
                        <button type="button" data-tab="http" aria-pressed="false" aria-controls="http">HTTP log</button>
                        <button type="button" data-tab="json" aria-pressed="false" aria-controls="raw"><span data-icon="code"></span>Event JSON</button>
                    </div>
                    <div id="activity">
                        <ol class="history" id="history" aria-label="Most recent activity first"></ol>
                        <div class="pagination activity-pages" id="activity-pages" hidden>
                            <button class="ico previous" id="activity-previous" type="button" aria-label="Previous activity page" data-icon="arrow"></button>
                            <span id="activity-page" aria-live="polite"></span>
                            <button class="ico" id="activity-next" type="button" aria-label="Next activity page" data-icon="arrow"></button>
                        </div>
                    </div>
                    <div id="http" hidden>
                        <ol id="http-log" aria-label="Most recent HTTP attempts first"></ol>
                        <div class="pagination activity-pages" id="http-pages" hidden>
                            <button class="ico previous" id="http-previous" type="button" aria-label="Previous HTTP page" data-icon="arrow"></button>
                            <span id="http-page" aria-live="polite"></span>
                            <button class="ico" id="http-next" type="button" aria-label="Next HTTP page" data-icon="arrow"></button>
                        </div>
                    </div>
                    <div id="raw" hidden><p class="soft">Support API fields only</p><pre id="json" tabindex="0"></pre></div>
                </div>
            </section>
        </div>
    </section>
</main>

<dialog id="event-editor" aria-labelledby="editor-title">
    <form id="event-form">
        <h2 id="editor-title">New event</h2>
        <p class="soft" id="editor-context"></p>
        <fieldset id="payment-fields">
            <label>Event ID
                <input name="event_id" required maxlength="76" pattern="demo_[a-z0-9_\-]+" autocomplete="off" spellcheck="false" aria-describedby="event-format">
                <small class="soft" id="event-format">Start with demo_ and use lowercase letters, digits, _ or -.</small>
            </label>
            <div class="amount-fields">
                <label>Amount in cents
                    <input type="number" name="amount_cents" required value="1200" min="1" max="100000000" step="1" inputmode="numeric">
                </label>
                <label>Currency
                    <select name="currency"><option>USD</option><option>EUR</option><option>GBP</option></select>
                </label>
            </div>
        </fieldset>
        <label><span id="status-label">Initial status</span>
            <select name="status" aria-describedby="status-note" required></select>
        </label>
        <p id="status-note" class="soft" aria-live="polite"></p>
        <p class="form-error" id="editor-error" role="alert" hidden></p>
        <div class="actions">
            <button type="button" class="control" id="cancel-editor">Cancel</button>
            <button type="submit" class="mainact" id="save-event">Create event</button>
        </div>
    </form>
</dialog>

<dialog id="confirm" aria-labelledby="retry-title">
    <form method="dialog">
        <h2 id="retry-title">Retry processing?</h2>
        <p><code id="confirm-id"></code></p>
        <p id="confirm-description"></p>
        <div class="actions">
            <button value="cancel" class="control" autofocus>Cancel</button>
            <button id="confirm-action" value="retry" class="mainact">Retry processing</button>
        </div>
    </form>
</dialog>

<dialog id="choose-account" aria-labelledby="choose-account-title">
    <form id="account-form">
        <h2 id="choose-account-title">Switch support account</h2>
        <label>Support account
            <input name="account" pattern="[a-z0-9\-]{1,64}" maxlength="64" autocomplete="off" required autofocus>
        </label>
        <p class="form-error" id="account-error" role="alert" hidden></p>
        <div class="actions">
            <button type="button" id="cancel-account" class="control">Cancel</button>
            <button type="submit" id="apply-account" class="mainact">Open account</button>
        </div>
    </form>
</dialog>
<div role="status" id="toast" aria-live="polite" class="toast"></div>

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

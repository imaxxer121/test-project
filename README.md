# Test Company · Webhook Monitor

A support engineer gets a ticket about a missing payment notification. This demo traces the original delivery, the processing job and each outgoing HTTP attempt. It lets the operator recover the failed step without recording a second payment.

Laravel 13 · PHP 8.5.7 · Vue 3 · Vite · SQLite or PostgreSQL

The sample uses synthetic payments and a local HTTP receiver. The default walkthrough runs on loopback and requires no payment provider, Telegram account or Docker daemon.

## Quick start on Windows

Use PowerShell 7, PHP **8.5.7** on PATH, Composer 2 and Node.js 24 with npm. PHP needs the usual Laravel extensions plus PDO SQLite. The helper enables the required extensions from the Windows PHP distribution for the current shell.

```powershell
git clone https://github.com/imaxxer121/test-project.git
cd test-project
. .\php-env.ps1
composer install --no-interaction --prefer-dist
npm ci
npm run build
.\webhook-demo.ps1
```

Open [the monitor](http://127.0.0.1:8095/api/v1/webhooks/monitor) once the launcher prints the sign-in details. Use account `demo-account`, email `monitor.operator@example.test` and the temporary password printed in that terminal. Use `-Port 8097` if port 8095 is busy.

The launcher creates a separate SQLite file and fresh keys, migrates it, grants the demo operator access, sends the sample and starts a worker. Keep the terminal open. Ctrl+C stops the processes and removes the temporary database. Each launch starts a new demo.

## Investigate a missing notification

1. **Find the event.** The sample sends 12 signed requests for 8 distinct events. Four are duplicates. Once the queue settles, seven events are processed and one needs attention. Search for `demo_sample_8` or select **Failed**.
2. **Read Activity.** The event was accepted. Its processing job exhausted three attempts. Compare it with `demo_sample_7`, which recovered automatically.
3. **Retry processing.** Confirm the action. HTTP 202 means the job is queued. The detail panel stays open when the event leaves the Failed list. Use **Refresh** or wait for **Live** to show **Processed**. The ledger now contains eight simulated payments.
4. **Check HTTP log.** Find the outbound response. Select **Redeliver** and confirm. The next attempt has a new attempt ID and the original idempotency key. The local receiver reports a duplicate.
5. **Archive and restore.** Archive moves a settled event out of the active list. Select **Archived** to restore it. The original ID, activity and payment are preserved.

**New event** creates a synthetic `payment.succeeded` event. Choose **Failed** to hold it for review. **Change status** can queue it as Pending or complete it as Processed. Completion is final. The server checks permissions, the expected state and the processing generation before updating the record.

## How the application fits together

| Boundary | Behavior |
| --- | --- |
| [Intake](app/Modules/Webhooks/WebhookInbox.php) | The endpoint checks the timestamp and signature over the original request bytes. One transaction stores the event, the attempt and the database queue job. A matching repeat returns 200, conflicting data for the same key returns 409, and a failed write returns 503. |
| [Processing](app/Modules/Webhooks/WebhookProcessing.php) | Workers check the event generation. A unique key on source, account and external ID identifies the event. The handler commits the demo payment and schedules its notification. |
| [Delivery](app/Modules/Webhooks/WebhookTransmission.php) | The worker reserves an attempt, performs HTTP outside the lock and reconciles the result. A separate local receiver deduplicates requests. The log retains selected fields, outcomes, timings and correlation IDs. |
| [Access](app/Modules/Auth) | Email and password or a Telegram challenge establish a session. The monitor keeps its access token in memory and resumes through an HttpOnly Laravel session cookie on reload. Account grants control each operation. |
| [Interface](resources/js/components/WebhookMonitor.vue) | Blade supplies named API routes. Vue renders the dashboard, shares pagination and UTC formatting, and cancels stale requests when filters change. |

The [webhook routes](app/Modules/Webhooks/routes.php) live under `/api/v1/webhooks`. This is one modular Laravel application. Its local receiver and simulated ledger make the whole path observable on one machine.

## Manual setup for a persistent local demo

In a fresh checkout with PHP 8.5.7 and PDO SQLite, run `composer install`, `npm ci` and `npm run build`. The following commands use a POSIX shell. They create local settings for this checkout. Use a new empty SQLite file.

```sh
cp .env.example .env
touch database/database.sqlite
php artisan key:generate --no-interaction
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Set `AUTH_JWT_KEY` to the first generated value and `WEBHOOK_DEMO_SECRET` to the second in your local `.env`. Set both `APP_URL` and `WEBHOOK_DEMO_ORIGIN` to `http://127.0.0.1:8095`. Keep `DB_CONNECTION=sqlite` and `WEBHOOK_DELIVERY_ENABLED=true`. Keep all keys local.

```sh
php artisan migrate --no-interaction
php artisan auth:password:set monitor.operator@example.test --name="Demo operator"
php artisan webhooks:grant-support monitor.operator@example.test demo-account --retry --archive --redeliver --manage --no-interaction
php artisan serve --host=127.0.0.1 --port=8095 --no-interaction
```

The password command prompts twice. Use at least 15 characters and at most 72 bytes. In another terminal, run the worker from the project root.

```sh
php artisan queue:work webhooks --sleep=1 --no-interaction
```

Send the sample in a third terminal. Running the same command again should produce **0 accepted and 12 duplicates**.

```sh
php artisan webhooks:demo --run=sample --no-interaction
```

For optional Telegram sign-in, configure `TELEGRAM_BOT_USERNAME` and `TELEGRAM_BOT_TOKEN` in the local environment for a dedicated test bot. On Windows pass `-TelegramId` with your numeric Telegram user ID to the launcher. In a persistent setup, use `auth:telegram:link` and `telegram:listen`. This opt-in flow contacts Telegram. Leave the bot settings empty for the local walkthrough.

The optional [Compose configuration](compose.yaml) uses nginx, PHP-FPM, PostgreSQL 18, a worker and S3-compatible local storage. Build the frontend on the host first. The example service credentials are disposable local defaults.

## Checks

Run these from the project root after installing dependencies. The Laravel suite uses in-memory SQLite by default and generates a temporary key for browser session tests. It runs independently of the frontend build.

```sh
npm test
npm run build
php vendor/bin/phpunit
php vendor/bin/pint --dirty --format agent
```

The tests cover signed intake, account isolation, duplicate and conflicting requests, failed writes, retry limits, the local receiver, operator actions, browser sessions and client behavior. For UI development run `npm run dev` alongside the Laravel server.

## History

This repository starts with an existing working Laravel demo and its native JavaScript UI. No earlier Git history was available in the working copies. Subsequent commits record the Vue migration and changes made since that snapshot.

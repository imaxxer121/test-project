<?php

namespace App\Modules\Telegram;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class ListenForTelegramUpdates extends Command
{
    protected $signature = 'telegram:listen {--once : Fetch a batch without waiting for new updates}';

    protected $aliases = ['auth:telegram:listen'];

    protected $description = 'Receive and dispatch Telegram bot updates';

    /**
     * Poll one bot and advance its cursor only after subscribers process an update.
     */
    public function handle(TelegramBot $bot): int
    {
        if (!$bot->ready() || $bot->username() === '') {
            $this->error('Configure TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_USERNAME.');

            return self::FAILURE;
        }

        $once = (bool) $this->option('once');
        $cursor = $this->cursorKey($bot);

        do {
            try {
                $polled = Cache::lock($cursor.':poll', 60)->get(function () use ($bot, $cursor, $once): void {
                    $offset = (int) Cache::get($cursor, 0);

                    foreach ($bot->updates($offset, $once ? 0 : 20) as $update) {
                        event(new TelegramUpdateReceived($update));
                        Cache::put($cursor, $update['update_id'] + 1, now()->addDays(2));
                    }
                });

                if ($polled === false) {
                    $this->error('A Telegram listener is already polling this bot.');

                    return self::FAILURE;
                }
            } catch (TelegramException $exception) {
                $this->error($exception->getMessage());

                if ($once) {
                    return self::FAILURE;
                }

                sleep(3);
            }
        } while (!$once);

        return self::SUCCESS;
    }

    /**
     * Retain the cursor and lock keys used by the original listener.
     */
    private function cursorKey(TelegramBot $bot): string
    {
        return 'auth:telegram:cursor:'.strtolower($bot->username());
    }
}

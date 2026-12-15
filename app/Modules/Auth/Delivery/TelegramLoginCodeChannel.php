<?php

namespace App\Modules\Auth\Delivery;

use App\Modules\Telegram\TelegramBot;
use App\Modules\Telegram\TelegramException;
use SensitiveParameter;

/**
 * Format sign-in codes for the shared Telegram client.
 */
final class TelegramLoginCodeChannel implements LoginCodeChannel
{
    public function __construct(private readonly TelegramBot $bot) {}

    /**
     * @throws TelegramException
     */
    public function sendCode(string $recipient, #[SensitiveParameter] string $code): void
    {
        $name = config('auth.display_name');
        $this->bot->sendMessage($recipient, "Код входа в {$name}: {$code}.\nВведите его в приложении, где начали вход. Никому не сообщайте код.");
    }
}

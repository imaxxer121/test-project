<?php

namespace App\Modules\Auth\Telegram;

use App\Modules\Auth\LoginChallenges;
use App\Modules\Telegram\TelegramBot;
use App\Modules\Telegram\TelegramException;
use App\Modules\Telegram\TelegramUpdateReceived;
use Illuminate\Support\Str;

final class HandleTelegramUpdate
{
    public function __construct(
        private readonly TelegramBot $bot,
        private readonly LoginChallenges $challenges,
    ) {}

    /**
     * Process sign-in commands from a private chat with the sender.
     *
     * @throws TelegramException
     */
    public function handle(TelegramUpdateReceived $event): void
    {
        $message = $event->update['message'] ?? [];
        $sender = $message['from']['id'] ?? null;
        $text = $message['text'] ?? null;

        if (($message['chat']['type'] ?? null) !== 'private' || !is_int($sender) || $sender <= 0
            || ($message['chat']['id'] ?? null) !== $sender
            || ($message['from']['is_bot'] ?? false) || !is_string($text)) {
            return;
        }

        if ($text === '/id' || $text === '/start') {
            $this->bot->sendMessage((string) $sender, 'Ваш Telegram ID: '.$sender.'. Передайте его администратору '.config('auth.display_name').' для привязки.');

            return;
        }

        if (str_starts_with($text, '/start ') && Str::isUuid($id = substr($text, 7))) {
            $this->challenges->sendTelegramCode(strtolower($id), (string) $sender);
        }
    }
}

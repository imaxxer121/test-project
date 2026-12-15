<?php

namespace App\Modules\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * Client for a configured Telegram bot.
 */
final class TelegramBot
{
    public function username(): string
    {
        return (string) config('services.telegram.username');
    }

    public function ready(): bool
    {
        return $this->isHttpsUrl((string) config('services.telegram.api_url'))
            && (bool) preg_match('/\A[0-9]+:[A-Za-z0-9_-]+\z/', (string) config('services.telegram.token'));
    }

    public function canCreateStartLink(): bool
    {
        return $this->isHttpsUrl((string) config('services.telegram.link_url'))
            && (bool) preg_match('/\A[A-Za-z][A-Za-z0-9_]{1,28}bot\z/i', $this->username());
    }

    /**
     * Build a deep link for an opaque Telegram start payload.
     *
     * @throws TelegramException
     */
    public function startUrl(string $payload): string
    {
        if (!$this->canCreateStartLink()) {
            throw new TelegramException('Configure TELEGRAM_BOT_USERNAME and TELEGRAM_LINK_URL.');
        }

        return rtrim((string) config('services.telegram.link_url'), '/')
            .'/'.$this->username().'?start='.rawurlencode($payload);
    }

    /**
     * Send a plain-text message to a Telegram chat.
     *
     * @throws TelegramException
     */
    public function sendMessage(string $recipient, #[SensitiveParameter] string $message): void
    {
        $this->call('sendMessage', ['chat_id' => $recipient, 'text' => $message], 10);
    }

    /**
     * Fetch the next update after the stored cursor.
     *
     * @return list<array{update_id: int, ...<string, mixed>}>
     *
     * @throws TelegramException
     */
    public function updates(int $offset, int $wait): array
    {
        $updates = $this->call('getUpdates', [
            'offset' => $offset,
            'limit' => 1,
            'timeout' => $wait,
            'allowed_updates' => [],
        ], $wait + 5);

        if (!is_array($updates) || !array_is_list($updates)) {
            throw new TelegramException('Telegram returned an invalid updates response.');
        }

        foreach ($updates as $update) {
            if (!is_array($update) || !is_int($update['update_id'] ?? null)) {
                throw new TelegramException('Telegram returned an update without a numeric ID.');
            }
        }

        return $updates;
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws TelegramException
     */
    private function call(string $method, #[SensitiveParameter] array $payload, int $timeout): mixed
    {
        if (!$this->ready()) {
            throw new TelegramException('Configure TELEGRAM_BOT_TOKEN and TELEGRAM_API_URL.');
        }

        $endpoint = rtrim((string) config('services.telegram.api_url'), '/')
            .'/bot'.config('services.telegram.token').'/'.$method;

        try {
            $response = Http::asJson()->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout($timeout)
                ->post($endpoint, $payload);
        } catch (ConnectionException) {
            throw new TelegramException('Could not connect to the Telegram Bot API.');
        }

        $body = $response->json();

        if (!$response->successful() || !is_array($body) || ($body['ok'] ?? null) !== true) {
            throw new TelegramException('The Telegram Bot API rejected the request (HTTP '.$response->status().').');
        }

        return $body['result'] ?? null;
    }

    private function isHttpsUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && !strpbrk($url, '?#');
    }
}

<?php

namespace App\Modules\Telegram;

use RuntimeException;

/**
 * A Telegram operation failed without exposing the bot token or payload.
 */
final class TelegramException extends RuntimeException {}

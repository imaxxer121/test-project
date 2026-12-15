<?php

namespace App\Modules\Auth;

/**
 * The channel of a verified external identity or login challenge.
 */
enum AuthChannel: string
{
    case Telegram = 'telegram';
}

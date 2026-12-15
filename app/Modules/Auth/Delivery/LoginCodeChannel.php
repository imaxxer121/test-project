<?php

namespace App\Modules\Auth\Delivery;

interface LoginCodeChannel
{
    /**
     * Deliver a sign-in code to an identity verified for this channel.
     */
    public function sendCode(string $recipient, string $code): void;
}

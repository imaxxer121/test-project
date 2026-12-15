<?php

namespace App\Modules\Auth\Delivery;

use SensitiveParameter;

/**
 * Requests synchronous delivery of an ephemeral sign-in code.
 */
final readonly class LoginCodeRequested
{
    public function __construct(public string $recipient, #[SensitiveParameter] public string $code) {}
}

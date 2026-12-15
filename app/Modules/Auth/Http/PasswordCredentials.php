<?php

namespace App\Modules\Auth\Http;

use Illuminate\Http\Request;

/**
 * Read the account credentials for a password login.
 */
final class PasswordCredentials
{
    /**
     * @var int
     */
    private const int MAX_AUTHORIZATION_BYTES = 8192;

    /**
     * Read UTF-8 credentials from a Basic or Base authorization header.
     * Read the request input when the header is absent.
     *
     * @return array{email?: mixed, password?: mixed}
     */
    public static function from(Request $request): array
    {
        $authorization = $request->header('Authorization');

        if ($authorization === null) {
            return $request->only(['email', 'password']);
        }

        if (strlen($authorization) > self::MAX_AUTHORIZATION_BYTES
            || preg_match('/\A(?:Basic|Base)[ \t]+([A-Za-z0-9+\/]+={0,2})\z/i', $authorization, $match) !== 1) {
            return [];
        }

        $decoded = base64_decode($match[1], true);

        if ($decoded === false || !mb_check_encoding($decoded, 'UTF-8') || !str_contains($decoded, ':')) {
            return [];
        }

        [$email, $password] = explode(':', $decoded, 2);

        return ['email' => trim($email), 'password' => $password];
    }
}

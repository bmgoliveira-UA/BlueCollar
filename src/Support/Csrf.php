<?php
declare(strict_types=1);

namespace App\Support;

final class Csrf
{
    // One token per session. Every form includes it in a hidden field.
    public static function token(): string
    {
        return $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
    }

    // Every POST from a form must send the same token back
    public static function valid(mixed $token): bool
    {
        return is_string($token)
            && isset($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $token);
    }
}
<?php

declare(strict_types=1);

namespace App\Support;

final class Session
{
    // Call once, in index.php, before any output
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // Own cookie name: on the UA server every group uses the same host,
        // and the default name (PHPSESSID) would collide with the other groups' sites.
        session_name('BLUECOLLARSID');

        session_set_cookie_params([
            'lifetime' => 0,                         // expires when the browser closes
            'path'     => '/',
            'secure'   => !empty($_SERVER['HTTPS']), // HTTPS only, when available
            'httponly' => true,                      // JavaScript cannot read the cookie
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');

        session_start();
    }

    // Called after a correct password. The new id prevents session fixation.
    public static function login(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
    }

        // Set by index.php when the request carries a valid Bearer token (mobile app)
    private static ?int $apiUserId = null;

    public static function actAs(int $userId): void
    {
        self::$apiUserId = $userId;
    }

    public static function userId(): ?int
    {
        if (self::$apiUserId !== null) {
            return self::$apiUserId;
        }

        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        setcookie(session_name(), '', time() - 7200, '/');
        session_destroy();
    }
}
<?php
declare(strict_types=1);

namespace App\Support;

final class Url
{
    private static string $base = '';

    public static function setBase(string $base): void
    {
        self::$base = $base;
    }

    public static function to(string $path = '/'): string
    {
        return self::$base . '/' . ltrim($path, '/');
    }
}
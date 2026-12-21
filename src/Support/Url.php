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

    // Ficheiros de public/ (CSS, JS, imagens).
    // Se o script está dentro de /public/ (servidor da UA), o URL leva /public.
    // Se a raiz do servidor já é public/ (local), o URL não leva.
    public static function asset(string $path): string
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $prefix = str_contains($script, '/public/') ? '/public' : '';

        return self::to($prefix . '/' . ltrim($path, '/'));
    }
}
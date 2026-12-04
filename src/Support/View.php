<?php
declare(strict_types=1);

namespace App\Support;

final class View
{
    // Loads resources/views/{$view}.php with the given variables
    public static function render(string $view, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../../resources/views/' . $view . '.php';
    }
}
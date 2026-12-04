<?php
declare(strict_types=1);

namespace App\Support;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable $action): void
    {
        $this->routes['GET'][$path] = $action;
    }

    public function post(string $path, callable $action): void
    {
        $this->routes['POST'][$path] = $action;
    }

    // Returns false when no fixed route matches, so index.php can fall back to Dispatch
    public function handle(string $method, string $path): bool
    {
        $action = $this->routes[$method][$path] ?? null;

        if ($action === null) {
            return false;
        }

        $action();
        return true;
    }
}
<?php

declare(strict_types=1);

namespace App\Support;

use Dotenv\Dotenv;
use RuntimeException;

final class ENV {
    private static bool $loaded = false;

    public static function load(string $conf_dir, $file_type = ".env"): void {
        
        if(self::$loaded){
            return;
        }

        Dotenv::createImmutable($conf_dir, $file_type) -> load();
        self::$loaded = true;
    }

    public static function get(string $env_key, ?string $default = null): ?string {
        return $_ENV[$env_key] ?? $default;
    }

    public static function require(string $env_key):string { 
        $value = self::get($env_key);

        if($value == null || $value == '') {
            throw new RuntimeException("Variável não existe ou está vazia");
        }

        return $value;
        
    }
}
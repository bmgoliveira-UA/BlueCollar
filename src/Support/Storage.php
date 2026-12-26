<?php
declare(strict_types=1);

namespace App\Support;

use RuntimeException;

// Ficheiros enviados pelos utilizadores (avatares e certificados).
// Ficam em storage/uploads/, fora de public/: ninguém lhes chega por um endereço direto,
// só através da API, que verifica quem pede.
final class Storage
{
    // Pasta de um tipo de ficheiros, criada se ainda não existir
    public static function dir(string $kind): string
    {
        $dir = self::base($kind);

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log('Storage: não foi possível criar ' . $dir);
            throw new RuntimeException('Não foi possível guardar o ficheiro neste servidor.');
        }

        return $dir;
    }

    // Caminho de um ficheiro que existe, ou null. Só aceita nomes simples, sem pastas.
    public static function find(string $kind, string $file): ?string
    {
        if (!self::isPlainName($file)) {
            return null;
        }

        $path = self::base($kind) . '/' . $file;

        return is_file($path) ? $path : null;
    }

    // Apaga um ficheiro, se existir
    public static function remove(string $kind, string $file): void
    {
        $path = self::find($kind, $file);

        if ($path !== null) {
            @unlink($path);
        }
    }

    // Escreve o conteúdo de forma segura: num ficheiro temporário e só depois no nome final
    public static function write(string $kind, string $file, string $bytes): void
    {
        if (!self::isPlainName($file)) {
            throw new RuntimeException('Nome de ficheiro inválido.');
        }

        $target = self::dir($kind) . '/' . $file;
        $temp   = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($temp, $bytes) === false) {
            error_log('Storage: não foi possível escrever ' . $temp);
            throw new RuntimeException('Não foi possível guardar o ficheiro neste servidor.');
        }

        if (!@rename($temp, $target)) {
            @unlink($temp);
            error_log('Storage: não foi possível mover para ' . $target);
            throw new RuntimeException('Não foi possível guardar o ficheiro neste servidor.');
        }
    }

    private static function base(string $kind): string
    {
        return dirname(__DIR__, 2) . '/storage/uploads/' . $kind;
    }

    // Letras, números, ponto, hífen e sublinhado. Nada de barras nem "..".
    private static function isPlainName(string $file): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $file) === 1 && !str_contains($file, '..');
    }
}
<?php
declare(strict_types=1);

namespace App\Support;

use JsonException;

final class Request
{
    // Cached, because php://input can only be read reliably once per request
    private static ?array $json = null;

    // Returns the JSON body as an array. An empty body gives [].
    // Invalid JSON, or JSON that is not an object, throws JsonException.
    public static function json(): array
    {
        if (self::$json !== null) {
            return self::$json;
        }

        $raw = file_get_contents('php://input');

        if ($raw === false || trim($raw) === '') {
            return self::$json = [];
        }

        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($data)) {
            throw new JsonException('O corpo tem de ser um objeto JSON.');
        }

        return self::$json = $data;
    }
}
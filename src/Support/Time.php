<?php
declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

// The API speaks Europe/Lisbon, the database stores UTC (see DECISOES_v1)
final class Time
{
    // Accepts 2026-12-01T09:00, 2026-12-01 09:00 and 2026-12-01 09:00:00
    public static function toUtc(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $value)) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($value, new DateTimeZone('Europe/Lisbon'));
        } catch (Exception) {
            return null;
        }

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    // Shows a UTC database value as an ISO 8601 date in Lisbon time
    public static function toLocal(string $utc): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Europe/Lisbon'))
            ->format(DATE_ATOM);
    }
}
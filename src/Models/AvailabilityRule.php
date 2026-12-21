<?php
declare(strict_types=1);

namespace App\Models;

final class AvailabilityRule
{
    public function __construct(
        public readonly int $id,
        public readonly int $professionalId,
        public readonly int $weekday,      // 1 = segunda ... 7 = domingo (ISO-8601)
        public readonly string $startTime, // HH:MM:SS, hora local de Lisboa
        public readonly string $endTime,
    ) {}
}
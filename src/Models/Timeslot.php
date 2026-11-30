<?php
declare(strict_types=1);

namespace App\Models;

final class Timeslot
{
    public function __construct(
        public readonly int $id,
        public readonly int $professionalId,
        public readonly string $startsAt,
        public readonly string $endsAt,
        public readonly string $type,
    ) {}
}
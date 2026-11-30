<?php
declare(strict_types=1);

namespace App\Models;

final class Booking
{
    public function __construct(
        public readonly int $id,
        public readonly int $clientId,
        public readonly int $professionalId,
        public readonly ?int $timeslotId,
        public readonly string $status,
        public readonly string $description,
        public readonly ?string $startsAt,
        public readonly ?string $endsAt,
        public readonly ?string $cancelledAt,
        public readonly ?int $cancelledBy,
        public readonly ?string $cancelReason,
        public readonly string $createdAt,
    ) {}
}
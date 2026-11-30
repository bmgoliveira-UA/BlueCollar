<?php
declare(strict_types=1);

namespace App\Models;

final class Quote
{
    public function __construct(
        public readonly int $id,
        public readonly int $professionalId,
        public readonly int $clientId,
        public readonly ?int $bookingId,
        public readonly string $description,
        public readonly string $amount,
        public readonly string $status,
        public readonly ?string $validUntil,
        public readonly string $createdAt,
        public readonly ?string $respondedAt,
    ) {}
}
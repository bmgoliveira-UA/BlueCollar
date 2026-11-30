<?php
declare(strict_types=1);

namespace App\Models;

final class Review
{
    public function __construct(
        public readonly int $id,
        public readonly int $bookingId,
        public readonly int $clientId,
        public readonly int $professionalId,
        public readonly int $rating,
        public readonly ?string $comment,
        public readonly string $createdAt,
    ) {}
}
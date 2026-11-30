<?php
declare(strict_types=1);

namespace App\Models;

final class Partnership
{
    public function __construct(
        public readonly int $id,
        public readonly int $requesterId,
        public readonly int $helperId,
        public readonly ?int $bookingId,
        public readonly ?string $message,
        public readonly string $status,
        public readonly string $createdAt,
        public readonly ?string $respondedAt,
    ) {}
}
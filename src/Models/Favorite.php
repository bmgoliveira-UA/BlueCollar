<?php
declare(strict_types=1);

namespace App\Models;

final class Favorite
{
    public function __construct(
        public readonly int $clientId,
        public readonly int $professionalId,
        public readonly string $createdAt,
    ) {}
}
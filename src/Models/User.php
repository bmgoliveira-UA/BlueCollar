<?php
declare(strict_types=1);

namespace App\Models;

final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $email,
        public readonly string $role,
        public readonly bool $isActive,
        public readonly ?string $nif,
        public readonly ?string $legalName,
        public readonly ?string $address,
        public readonly ?string $postalCode,
        public readonly ?string $city,
        public readonly string $country,
        public readonly string $createdAt,
        public readonly ?string $updatedAt,
    ) {}
}
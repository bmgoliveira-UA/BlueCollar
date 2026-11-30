<?php
declare(strict_types=1);

namespace App\Models;

final class Template
{
    public function __construct(
        public readonly int $id,
        public readonly string $nome,
        public readonly string $email,
        public readonly ?int $idade,
        public readonly int $ativo,
        public readonly string $created_at
    ) {}
}
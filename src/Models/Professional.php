<?php
declare(strict_types=1);

namespace App\Models;

final class Professional
{
    public function __construct(
        public readonly int $userId,
        public readonly int $tradeId,
        public readonly string $city,
        public readonly ?string $certificateFile,
        public readonly string $verificationStatus,
        public readonly ?string $verifiedAt,
        public readonly ?int $verifiedBy,
        public readonly bool $vatExempt,
        // Indicação do profissional: disponível para urgências
        public readonly bool $emergencyAvailable = false,
    ) {}
}
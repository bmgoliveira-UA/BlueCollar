<?php
declare(strict_types=1);

namespace App\Models;

final class CompletedJob
{
    public function __construct(
        public readonly int $id,
        public readonly int $bookingId,
        public readonly ?int $quoteId,
        public readonly int $professionalId,
        public readonly int $clientId,
        public readonly string $trade,
        public readonly string $description,
        public readonly string $netAmount,
        public readonly string $vatRate,
        public readonly string $vatAmount,
        public readonly string $totalAmount,
        public readonly string $professionalNif,
        public readonly string $professionalName,
        public readonly string $professionalAddress,
        public readonly ?string $clientNif,
        public readonly string $clientName,
        public readonly ?string $clientAddress,
        public readonly ?string $startedAt,
        public readonly string $completedAt,
        public readonly ?string $invoiceReference,
        public readonly string $createdAt,
    ) {}
}
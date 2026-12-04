<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\CompletedJob;
use PDO;

final class CompletedJobGateway
{
    private const COLUMNS = 'id, booking_id, quote_id, professional_id, client_id, trade, description,
        net_amount, vat_rate, vat_amount, total_amount, professional_nif, professional_name,
        professional_address, client_nif, client_name, client_address, started_at,
        completed_at, invoice_reference, created_at';

    public function __construct(private PDO $pdo) {}

    public function find(int $id): ?CompletedJob
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM completed_jobs WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @return CompletedJob[] */
    public function findForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM completed_jobs
             WHERE professional_id = :professional_id OR client_id = :client_id
             ORDER BY completed_at DESC'
        );
        $stmt->execute(['professional_id' => $userId, 'client_id' => $userId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    // Only fills an empty reference: an issued invoice reference never changes
    public function setInvoiceReference(int $id, string $reference): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE completed_jobs SET invoice_reference = :ref
             WHERE id = :id AND invoice_reference IS NULL'
        );
        $stmt->execute(['ref' => $reference, 'id' => $id]);

        return $stmt->rowCount();
    }

    private function hydrate(array $row): CompletedJob
    {
        return new CompletedJob(
            (int) $row['id'],
            (int) $row['booking_id'],
            $row['quote_id'] === null ? null : (int) $row['quote_id'],
            (int) $row['professional_id'],
            (int) $row['client_id'],
            $row['trade'],
            $row['description'],
            $row['net_amount'],
            $row['vat_rate'],
            $row['vat_amount'],
            $row['total_amount'],
            $row['professional_nif'],
            $row['professional_name'],
            $row['professional_address'],
            $row['client_nif'],
            $row['client_name'],
            $row['client_address'],
            $row['started_at'],
            $row['completed_at'],
            $row['invoice_reference'],
            $row['created_at'],
        );
    }
}
<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Professional;
use PDO;

final class ProfessionalGateway
{
    private const COLUMNS = 'user_id, trade_id, city, certificate_file, verification_status,
                             verified_at, verified_by, vat_exempt';

    public function __construct(private PDO $pdo) {}

    /** @return Professional[] */
    public function getApproved(): array
    {
        $stmt = $this->pdo->query(
            'SELECT ' . self::COLUMNS . " FROM professionals
             WHERE verification_status = 'aprovado' ORDER BY user_id"
        );

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    public function find(int $userId): ?Professional
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM professionals WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function create(int $userId, int $tradeId, string $city): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO professionals (user_id, trade_id, city)
             VALUES (:user_id, :trade_id, :city)'
        );
        $stmt->execute([
            'user_id'  => $userId,
            'trade_id' => $tradeId,
            'city'     => $city,
        ]);
    }

    public function update(int $userId, int $tradeId, string $city, bool $vatExempt): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE professionals
             SET trade_id = :trade_id, city = :city, vat_exempt = :vat_exempt
             WHERE user_id = :user_id'
        );
        $stmt->execute([
            'user_id'    => $userId,
            'trade_id'   => $tradeId,
            'city'       => $city,
            'vat_exempt' => (int) $vatExempt,
        ]);

        return $stmt->rowCount();
    }

    private function hydrate(array $row): Professional
    {
        return new Professional(
            (int) $row['user_id'],
            (int) $row['trade_id'],
            $row['city'],
            $row['certificate_file'],
            $row['verification_status'],
            $row['verified_at'],
            $row['verified_by'] === null ? null : (int) $row['verified_by'],
            (bool) $row['vat_exempt'],
        );
    }
}
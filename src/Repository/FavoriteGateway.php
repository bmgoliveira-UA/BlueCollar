<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Favorite;
use PDO;

final class FavoriteGateway
{
    public function __construct(private PDO $pdo) {}

    /** @return Favorite[] */
    public function findForClient(int $clientId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT client_id, professional_id, created_at FROM favorites
             WHERE client_id = :client_id ORDER BY created_at DESC'
        );
        $stmt->execute(['client_id' => $clientId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    public function find(int $clientId, int $professionalId): ?Favorite
    {
        $stmt = $this->pdo->prepare(
            'SELECT client_id, professional_id, created_at FROM favorites
             WHERE client_id = :client_id AND professional_id = :professional_id'
        );
        $stmt->execute(['client_id' => $clientId, 'professional_id' => $professionalId]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function isApprovedProfessional(int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM professionals
             WHERE user_id = :id AND verification_status = 'aprovado'"
        );
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function add(int $clientId, int $professionalId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO favorites (client_id, professional_id)
             VALUES (:client_id, :professional_id)'
        );
        $stmt->execute(['client_id' => $clientId, 'professional_id' => $professionalId]);
    }

    public function remove(int $clientId, int $professionalId): int
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM favorites WHERE client_id = :client_id AND professional_id = :professional_id'
        );
        $stmt->execute(['client_id' => $clientId, 'professional_id' => $professionalId]);

        return $stmt->rowCount();
    }

    private function hydrate(array $row): Favorite
    {
        return new Favorite(
            (int) $row['client_id'],
            (int) $row['professional_id'],
            $row['created_at'],
        );
    }
}
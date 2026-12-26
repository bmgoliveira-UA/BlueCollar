<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Trade;
use PDO;

final class TradeGateway
{
    public function __construct(private PDO $pdo) {}

    /** @return Trade[] */
    public function getAll(): array
    {
        $stmt = $this->pdo->query('SELECT id, name FROM trades ORDER BY name');

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    public function find(int $id): ?Trade
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM trades WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function findIdByName(string $name): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM trades WHERE name = :name');
        $stmt->execute(['name' => $name]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    // Role of an active user, or null if the user does not exist or is inactive (same query as ProfessionalGateway)
    public function userRole(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT role FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);
        $role = $stmt->fetchColumn();

        return $role === false ? null : (string) $role;
    }

    public function create(string $name): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO trades (name) VALUES (:name)');
        $stmt->execute(['name' => $name]);

        return (int) $this->pdo->lastInsertId();
    }

    public function rename(int $id, string $name): int
    {
        $stmt = $this->pdo->prepare('UPDATE trades SET name = :name WHERE id = :id');
        $stmt->execute(['id' => $id, 'name' => $name]);

        return $stmt->rowCount();
    }

    public function delete(int $id): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM trades WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount();
    }

    // Passa todos os profissionais de $from para $to e apaga $from. Ou faz tudo, ou não faz nada.
    // Devolve quantos profissionais mudaram de especialidade.
    public function deleteMigrating(int $from, int $to): int
    {
        $this->pdo->beginTransaction();

        try {
            $move = $this->pdo->prepare('UPDATE professionals SET trade_id = :to WHERE trade_id = :from');
            $move->execute(['to' => $to, 'from' => $from]);
            $moved = $move->rowCount();

            $delete = $this->pdo->prepare('DELETE FROM trades WHERE id = :id');
            $delete->execute(['id' => $from]);

            $this->pdo->commit();

            return $moved;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    private function hydrate(array $row): Trade
    {
        return new Trade((int) $row['id'], $row['name']);
    }
}
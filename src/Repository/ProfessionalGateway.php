<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Professional;
use PDO;

final class ProfessionalGateway
{
    private const COLUMNS = 'user_id, trade_id, city, certificate_file, verification_status,
                             verified_at, verified_by, vat_exempt, emergency_available';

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

    // Só muda a indicação de urgências do próprio profissional
    public function setEmergency(int $userId, bool $available): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE professionals SET emergency_available = :value WHERE user_id = :user_id'
        );
        $stmt->execute([
            'value'   => (int) $available,
            'user_id' => $userId,
        ]);

        return $stmt->rowCount();
    }

    /** @return Professional[] */
    public function getByStatus(string $status): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM professionals
             WHERE verification_status = :status ORDER BY user_id'
        );
        $stmt->execute(['status' => $status]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    // Apaga o perfil só se ainda estiver pendente: um perfil já decidido não se cancela
    public function deletePending(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM professionals WHERE user_id = :user_id AND verification_status = 'pendente'"
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->rowCount();
    }

    // The role of an active user, or null if the user does not exist or is inactive
    public function userRole(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT role FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);
        $role = $stmt->fetchColumn();

        return $role === false ? null : (string) $role;
    }

    // Changes the status only if it is still $from, so two admins cannot overwrite each other
    public function setVerification(int $userId, string $from, string $to, int $adminId, string $at): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE professionals
             SET verification_status = :to, verified_at = :at, verified_by = :admin_id
             WHERE user_id = :user_id AND verification_status = :from'
        );
        $stmt->execute([
            'to'       => $to,
            'at'       => $at,
            'admin_id' => $adminId,
            'user_id'  => $userId,
            'from'     => $from,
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
            (bool) $row['emergency_available'],
        );
    }
}
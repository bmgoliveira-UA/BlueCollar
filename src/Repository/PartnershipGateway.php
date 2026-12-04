<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Partnership;
use PDO;

final class PartnershipGateway
{
    private const COLUMNS = 'id, requester_id, helper_id, booking_id, message, status, created_at, responded_at';

    public function __construct(private PDO $pdo) {}

    public function find(int $id): ?Partnership
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM partnerships WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @return Partnership[] requests sent or received by this user */
    public function findForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM partnerships
             WHERE requester_id = :requester_id OR helper_id = :helper_id
             ORDER BY created_at DESC'
        );
        $stmt->execute(['requester_id' => $userId, 'helper_id' => $userId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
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

    // A booking of this professional that is still alive
    public function hasLiveBooking(int $bookingId, int $professionalId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE id = :id AND professional_id = :pid AND status IN ('pendente', 'aceite')"
        );
        $stmt->execute(['id' => $bookingId, 'pid' => $professionalId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    // <=> is the NULL-safe comparison: NULL <=> NULL is true
    public function hasOpenRequest(int $requesterId, int $helperId, ?int $bookingId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM partnerships
             WHERE requester_id = :requester_id AND helper_id = :helper_id
               AND booking_id <=> :booking_id AND status IN ('pendente', 'aceite')"
        );
        $stmt->execute([
            'requester_id' => $requesterId,
            'helper_id'    => $helperId,
            'booking_id'   => $bookingId,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(int $requesterId, int $helperId, ?int $bookingId, ?string $message): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO partnerships (requester_id, helper_id, booking_id, message)
             VALUES (:requester_id, :helper_id, :booking_id, :message)'
        );
        $stmt->execute([
            'requester_id' => $requesterId,
            'helper_id'    => $helperId,
            'booking_id'   => $bookingId,
            'message'      => $message,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    // The helper's answer. Returns 1 only if the status was still $from.
    public function respond(int $id, string $from, string $to): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE partnerships SET status = :to, responded_at = UTC_TIMESTAMP()
             WHERE id = :id AND status = :from'
        );
        $stmt->execute(['to' => $to, 'id' => $id, 'from' => $from]);

        return $stmt->rowCount();
    }

    public function complete(int $id): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE partnerships SET status = 'concluida' WHERE id = :id AND status = 'aceite'"
        );
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount();
    }

    private function hydrate(array $row): Partnership
    {
        return new Partnership(
            (int) $row['id'],
            (int) $row['requester_id'],
            (int) $row['helper_id'],
            $row['booking_id'] === null ? null : (int) $row['booking_id'],
            $row['message'],
            $row['status'],
            $row['created_at'],
            $row['responded_at'],
        );
    }
}
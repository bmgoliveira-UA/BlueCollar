<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Quote;
use PDO;
use Throwable;

final class QuoteGateway
{
    private const COLUMNS = 'id, professional_id, client_id, booking_id, description, amount,
                             status, valid_until, created_at, responded_at';

    public function __construct(private PDO $pdo) {}

    // The service has no PDO, so the transaction is opened here
    public function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function find(int $id): ?Quote
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM quotes WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @return Quote[] quotes the user sent (professional) or received (client) */
    public function findForUser(int $userId): array
    {
        // Two names, because a placeholder cannot be repeated when emulated prepares are off
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM quotes
             WHERE professional_id = :professional_id OR client_id = :client_id
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute(['professional_id' => $userId, 'client_id' => $userId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    // The verification status of a professional, or null if the user is not one
    public function professionalStatus(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT verification_status FROM professionals WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
        $status = $stmt->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    public function activeUserExists(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);

        return $stmt->fetch() !== false;
    }

    // Locks the booking until the transaction ends, so two quotes for the same booking wait here
    public function lockBooking(int $bookingId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT professional_id, client_id, status FROM bookings WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $bookingId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    // A quote is live while it is accepted, or sent and not yet past valid_until
    public function hasLiveQuote(int $bookingId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT id FROM quotes
             WHERE booking_id = :id
               AND (status = 'aceite'
                    OR (status = 'enviado' AND (valid_until IS NULL OR valid_until > UTC_TIMESTAMP())))
             LIMIT 1 FOR UPDATE"
        );
        $stmt->execute(['id' => $bookingId]);

        return $stmt->fetch() !== false;
    }

    public function create(
        int $professionalId,
        int $clientId,
        ?int $bookingId,
        string $description,
        string $amount,
        ?string $validUntil,
    ): int {
        // status starts as 'enviado' and created_at as now by default in the table
        $stmt = $this->pdo->prepare(
            'INSERT INTO quotes (professional_id, client_id, booking_id, description, amount, valid_until)
             VALUES (:professional_id, :client_id, :booking_id, :description, :amount, :valid_until)'
        );
        $stmt->execute([
            'professional_id' => $professionalId,
            'client_id'       => $clientId,
            'booking_id'      => $bookingId,
            'description'     => $description,
            'amount'          => $amount,
            'valid_until'     => $validUntil,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    // Returns 1 only if the quote is still 'enviado' and not past valid_until; otherwise 0
    public function respond(int $id, string $to, string $at): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE quotes SET status = :to, responded_at = :at
             WHERE id = :id AND status = 'enviado'
               AND (valid_until IS NULL OR valid_until > UTC_TIMESTAMP())"
        );
        $stmt->execute(['to' => $to, 'at' => $at, 'id' => $id]);

        return $stmt->rowCount();
    }

    private function hydrate(array $row): Quote
    {
        return new Quote(
            (int) $row['id'],
            (int) $row['professional_id'],
            (int) $row['client_id'],
            $row['booking_id'] === null ? null : (int) $row['booking_id'],
            $row['description'],
            (string) $row['amount'],
            $row['status'],
            $row['valid_until'],
            $row['created_at'],
            $row['responded_at'],
        );
    }
}
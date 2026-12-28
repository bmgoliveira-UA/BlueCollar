<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Booking;
use PDO;
use Throwable;

final class BookingGateway
{
    use AgendaLock;

    private const COLUMNS = 'id, client_id, professional_id, timeslot_id, status, description,
                             starts_at, ends_at, cancelled_at, cancelled_by, cancel_reason, created_at';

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

    public function find(int $id): ?Booking
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM bookings WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @return Booking[] bookings where the user is the client or the professional */
    public function findForUser(int $userId): array
    {
        // Two names, because a placeholder cannot be repeated when emulated prepares are off
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM bookings
             WHERE client_id = :client_id OR professional_id = :professional_id
             ORDER BY created_at DESC'
        );
        $stmt->execute(['client_id' => $userId, 'professional_id' => $userId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    // Whose agenda the slot belongs to (a slot never changes professional), to know which lock to take
    public function slotOwner(int $timeslotId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT professional_id FROM timeslots WHERE id = :id');
        $stmt->execute(['id' => $timeslotId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    // Read inside withAgendaLock. The JOIN also returns the professional's verification status.
    public function lockSlot(int $timeslotId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.professional_id, t.starts_at, t.ends_at, t.type, p.verification_status
             FROM timeslots t
             JOIN professionals p ON p.user_id = t.professional_id
             WHERE t.id = :id
             FOR UPDATE'
        );
        $stmt->execute(['id' => $timeslotId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    // No FOR UPDATE here: inside withAgendaLock this already sees the latest bookings, and locking an
    // empty range made bookings for different professionals deadlock each other
    public function hasLiveBooking(int $timeslotId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT id FROM bookings
             WHERE timeslot_id = :id AND status NOT IN ('cancelada', 'recusada')
             LIMIT 1"
        );
        $stmt->execute(['id' => $timeslotId]);

        return $stmt->fetch() !== false;
    }

    public function create(
        int $clientId,
        int $professionalId,
        int $timeslotId,
        string $description,
        string $startsAt,
        string $endsAt,
    ): int {
        // status starts as 'pendente' by default in the table
        $stmt = $this->pdo->prepare(
            'INSERT INTO bookings (client_id, professional_id, timeslot_id, description, starts_at, ends_at)
             VALUES (:client_id, :professional_id, :timeslot_id, :description, :starts_at, :ends_at)'
        );
        $stmt->execute([
            'client_id'       => $clientId,
            'professional_id' => $professionalId,
            'timeslot_id'     => $timeslotId,
            'description'     => $description,
            'starts_at'       => $startsAt,
            'ends_at'         => $endsAt,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    // Returns 1 only if the status was still $from; otherwise 0
    public function setStatus(int $id, string $from, string $to): int
    {
        $stmt = $this->pdo->prepare('UPDATE bookings SET status = :to WHERE id = :id AND status = :from');
        $stmt->execute(['to' => $to, 'id' => $id, 'from' => $from]);

        return $stmt->rowCount();
    }

    public function cancel(int $id, string $from, int $cancelledBy, ?string $reason): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE bookings
             SET status = 'cancelada', cancelled_at = UTC_TIMESTAMP(),
                 cancelled_by = :by, cancel_reason = :reason
             WHERE id = :id AND status = :from"
        );
        $stmt->execute(['by' => $cancelledBy, 'reason' => $reason, 'id' => $id, 'from' => $from]);

        return $stmt->rowCount();
    }

    private function hydrate(array $row): Booking
    {
        return new Booking(
            (int) $row['id'],
            (int) $row['client_id'],
            (int) $row['professional_id'],
            $row['timeslot_id'] === null ? null : (int) $row['timeslot_id'],
            $row['status'],
            $row['description'],
            $row['starts_at'],
            $row['ends_at'],
            $row['cancelled_at'],
            $row['cancelled_by'] === null ? null : (int) $row['cancelled_by'],
            $row['cancel_reason'],
            $row['created_at'],
        );
    }

    // Everything the fiscal snapshot needs, in one query
    public function snapshotSource(int $bookingId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.description, b.starts_at, t.name AS trade, p.vat_exempt,
                    pu.nif AS p_nif, pu.legal_name AS p_legal, pu.name AS p_name,
                    pu.address AS p_addr, pu.postal_code AS p_pc, pu.city AS p_city,
                    cu.nif AS c_nif, cu.legal_name AS c_legal, cu.name AS c_name,
                    cu.address AS c_addr, cu.postal_code AS c_pc, cu.city AS c_city
            FROM bookings b
            JOIN professionals p ON p.user_id = b.professional_id
            JOIN trades t        ON t.id = p.trade_id
            JOIN users pu        ON pu.id = b.professional_id
            JOIN users cu        ON cu.id = b.client_id
            WHERE b.id = :id'
        );
        $stmt->execute(['id' => $bookingId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    // The accepted quote for this booking, if any
    public function acceptedQuote(int $bookingId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, amount FROM quotes
            WHERE booking_id = :id AND status = 'aceite'
            ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['id' => $bookingId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function createCompletedJob(array $j): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO completed_jobs
                (booking_id, quote_id, professional_id, client_id, trade, description,
                net_amount, vat_rate, vat_amount, total_amount,
                professional_nif, professional_name, professional_address,
                client_nif, client_name, client_address, started_at, completed_at)
            VALUES
                (:booking_id, :quote_id, :professional_id, :client_id, :trade, :description,
                :net_amount, :vat_rate, :vat_amount, :total_amount,
                :professional_nif, :professional_name, :professional_address,
                :client_nif, :client_name, :client_address, :started_at, :completed_at)'
        );
        $stmt->execute($j);

        return (int) $this->pdo->lastInsertId();
    }
}
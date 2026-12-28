<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Timeslot;
use PDO;

final class TimeslotGateway
{
    use AgendaLock;

    private const COLUMNS = 'id, professional_id, starts_at, ends_at, type, availability_rule_id';

    public function __construct(private PDO $pdo) {}

    // O horário semanal escreve na tabela dos horários: quem procura vagas precisa primeiro de as repor
    public function weeklyRules(): AvailabilityGateway
    {
        return new AvailabilityGateway($this->pdo);
    }

    /** @return Timeslot[] */
    public function getAll(): array
    {
        $stmt = $this->pdo->query('SELECT ' . self::COLUMNS . ' FROM timeslots ORDER BY starts_at');

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    /** @return Timeslot[] */
    public function getByProfessional(int $professionalId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM timeslots
             WHERE professional_id = :pid ORDER BY starts_at'
        );
        $stmt->execute(['pid' => $professionalId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    public function find(int $id): ?Timeslot
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM timeslots WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function create(int $professionalId, string $startsAt, string $endsAt, string $type): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO timeslots (professional_id, starts_at, ends_at, type)
             VALUES (:pid, :starts, :ends, :type)'
        );
        $stmt->execute([
            'pid'    => $professionalId,
            'starts' => $startsAt,
            'ends'   => $endsAt,
            'type'   => $type,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $startsAt, string $endsAt, string $type): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE timeslots SET starts_at = :starts, ends_at = :ends, type = :type
             WHERE id = :id'
        );
        $stmt->execute([
            'id'     => $id,
            'starts' => $startsAt,
            'ends'   => $endsAt,
            'type'   => $type,
        ]);

        return $stmt->rowCount();
    }

    public function delete(int $id): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM timeslots WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount();
    }

    // True when a booking that is not cancelled or refused still uses this slot
    public function hasActiveBooking(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE timeslot_id = :id AND status NOT IN ('cancelada', 'recusada')"
        );
        $stmt->execute(['id' => $id]);

        return (int) $stmt->fetchColumn() > 0;
    }

    // True when another slot of the same professional overlaps the interval
    public function overlaps(int $professionalId, string $startsAt, string $endsAt, ?int $ignoreId): bool
    {
        $sql = 'SELECT COUNT(*) FROM timeslots
                WHERE professional_id = :pid AND starts_at < :ends AND ends_at > :starts';
        $params = ['pid' => $professionalId, 'ends' => $endsAt, 'starts' => $startsAt];

        // Added only when needed: a placeholder used twice fails with HY093
        if ($ignoreId !== null) {
            $sql .= ' AND id <> :ignore';
            $params['ignore'] = $ignoreId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    // True when the user has a professional profile that the admin has approved
    public function isApprovedProfessional(int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM professionals
             WHERE user_id = :id AND verification_status = 'aprovado'"
        );
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function hydrate(array $row): Timeslot
    {
        return new Timeslot(
            (int) $row['id'],
            (int) $row['professional_id'],
            $row['starts_at'],
            $row['ends_at'],
            $row['type'],
            $row['availability_rule_id'] === null ? null : (int) $row['availability_rule_id'],
        );
    }
}
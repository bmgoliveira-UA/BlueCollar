<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\AvailabilityRule;
use PDO;

// Regras do horário semanal. Também escreve os horários que as regras geram (tabela timeslots).
final class AvailabilityGateway
{
    use AgendaLock;

    private const COLUMNS = 'id, professional_id, weekday, start_time, end_time';

    public function __construct(private PDO $pdo) {}

    /** @return AvailabilityRule[] */
    public function getByProfessional(int $professionalId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM availability_rules
             WHERE professional_id = :pid ORDER BY weekday, start_time'
        );
        $stmt->execute(['pid' => $professionalId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    public function find(int $id): ?AvailabilityRule
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM availability_rules WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function create(int $professionalId, int $weekday, string $startTime, string $endTime): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO availability_rules (professional_id, weekday, start_time, end_time)
             VALUES (:pid, :weekday, :starts, :ends)'
        );
        $stmt->execute([
            'pid'     => $professionalId,
            'weekday' => $weekday,
            'starts'  => $startTime,
            'ends'    => $endTime,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, int $weekday, string $startTime, string $endTime): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE availability_rules
             SET weekday = :weekday, start_time = :starts, end_time = :ends
             WHERE id = :id'
        );
        $stmt->execute([
            'id'      => $id,
            'weekday' => $weekday,
            'starts'  => $startTime,
            'ends'    => $endTime,
        ]);

        return $stmt->rowCount();
    }

    // Quando a regra sai, o servidor põe a ligação dos horários a NULL (ON DELETE SET NULL)
    public function delete(int $id): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM availability_rules WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount();
    }

    // Apaga os horários livres e futuros que esta regra criou.
    // Os que já têm marcação (não cancelada nem recusada) ficam.
    public function deleteFreeSlotsOfRule(int $ruleId, string $now): int
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM timeslots
             WHERE availability_rule_id = :rule
               AND type = 'disponivel'
               AND starts_at > :now
               AND id NOT IN (
                   SELECT timeslot_id FROM bookings
                   WHERE timeslot_id IS NOT NULL
                     AND status NOT IN ('cancelada', 'recusada')
               )"
        );
        $stmt->execute(['rule' => $ruleId, 'now' => $now]);

        return $stmt->rowCount();
    }

    // True when any slot of the professional overlaps the interval (free, blocked or booked)
    public function overlaps(int $professionalId, string $startsAt, string $endsAt): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM timeslots
             WHERE professional_id = :pid AND starts_at < :ends AND ends_at > :starts'
        );
        $stmt->execute(['pid' => $professionalId, 'ends' => $endsAt, 'starts' => $startsAt]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function createSlot(int $professionalId, string $startsAt, string $endsAt, int $ruleId): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO timeslots (professional_id, starts_at, ends_at, type, availability_rule_id)
             VALUES (:pid, :starts, :ends, 'disponivel', :rule)"
        );
        $stmt->execute([
            'pid'    => $professionalId,
            'starts' => $startsAt,
            'ends'   => $endsAt,
            'rule'   => $ruleId,
        ]);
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

    private function hydrate(array $row): AvailabilityRule
    {
        return new AvailabilityRule(
            (int) $row['id'],
            (int) $row['professional_id'],
            (int) $row['weekday'],
            $row['start_time'],
            $row['end_time'],
        );
    }
}
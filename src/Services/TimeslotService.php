<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Timeslot;
use App\Repository\TimeslotGateway;
use DomainException;
use PDOException;
use Throwable;

final class TimeslotService
{
    private const TYPES = ['disponivel', 'bloqueado'];

    public function __construct(private TimeslotGateway $slots) {}

    /** @return Timeslot[] */
    public function listAll(): array
    {
        return $this->slots->getAll();
    }

    /** @return Timeslot[] */
    public function listForProfessional(int $professionalId): array
    {
        return $this->slots->getByProfessional($professionalId);
    }

    public function find(int $id): ?Timeslot
    {
        return $this->slots->find($id);
    }

    // Times are UTC strings, already converted by the controller
    public function create(int $professionalId, string $startsAt, string $endsAt, string $type): Timeslot
    {
        $this->assertValid($startsAt, $endsAt, $type);
        $this->assertNoOverlap($professionalId, $startsAt, $endsAt, null);

        try {
            $id = $this->slots->create($professionalId, $startsAt, $endsAt, $type);
        } catch (PDOException $e) {
            throw $this->translate($e);
        }

        return $this->get($id);
    }

    public function update(int $id, array $changes): Timeslot
    {
        $current = $this->get($id);
        $this->assertNotBooked($id);

        $startsAt = $changes['starts_at'] ?? $current->startsAt;
        $endsAt   = $changes['ends_at'] ?? $current->endsAt;
        $type     = $changes['type'] ?? $current->type;

        $this->assertValid($startsAt, $endsAt, $type);
        $this->assertNoOverlap($current->professionalId, $startsAt, $endsAt, $id);

        try {
            $this->slots->update($id, $startsAt, $endsAt, $type);
        } catch (PDOException $e) {
            throw $this->translate($e);
        }

        return $this->get($id);
    }

    public function delete(int $id): void
    {
        $this->get($id);
        $this->assertNotBooked($id);

        $this->slots->delete($id);
    }

    private function get(int $id): Timeslot
    {
        return $this->slots->find($id)
            ?? throw new DomainException('Horário não encontrado.');
    }

    // UTC strings in the same format compare correctly as text
    private function assertValid(string $startsAt, string $endsAt, string $type): void
    {
        if ($endsAt <= $startsAt) {
            throw new DomainException('O fim tem de ser depois do início.');
        }

        if (!in_array($type, self::TYPES, true)) {
            throw new DomainException('Tipo de horário inválido.');
        }
    }

    private function assertNoOverlap(int $professionalId, string $startsAt, string $endsAt, ?int $ignoreId): void
    {
        if ($this->slots->overlaps($professionalId, $startsAt, $endsAt, $ignoreId)) {
            throw new DomainException('Este horário sobrepõe-se a outro do mesmo profissional.');
        }
    }

    private function assertNotBooked(int $id): void
    {
        if ($this->slots->hasActiveBooking($id)) {
            throw new DomainException('Este horário tem marcações associadas.');
        }
    }

    // 1062 = duplicate key (same start for the same professional)
    // 1452 = professional does not exist
    private function translate(PDOException $e): Throwable
    {
        return match ((int) ($e->errorInfo[1] ?? 0)) {
            1062    => new DomainException('Já existe um horário com este início.'),
            1452    => new DomainException('Profissional inexistente.'),
            default => $e,
        };
    }
}
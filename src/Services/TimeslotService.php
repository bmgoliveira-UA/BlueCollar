<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Timeslot;
use App\Repository\TimeslotGateway;
use DomainException;
use PDOException;
use Throwable;

// Regras dos horários. $actorId é quem pede; só o dono da agenda altera os seus horários.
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
        (new AvailabilityService($this->slots->weeklyRules()))->refill($professionalId);

        return $this->slots->getByProfessional($professionalId);
    }

    public function find(int $id): ?Timeslot
    {
        return $this->slots->find($id);
    }

    // Times are UTC strings, already converted by the controller
    public function create(int $actorId, int $professionalId, string $startsAt, string $endsAt, string $type): Timeslot
    {
        $this->assertOwner($actorId, $professionalId);

        if (!$this->slots->isApprovedProfessional($professionalId)) {
            throw new ForbiddenException('Só profissionais aprovados podem ter horários.');
        }

        $this->assertValid($startsAt, $endsAt, $type);

        try {
            $id = $this->slots->withAgendaLock($professionalId, function () use ($professionalId, $startsAt, $endsAt, $type): int {
                $this->assertNoOverlap($professionalId, $startsAt, $endsAt, null);

                return $this->slots->create($professionalId, $startsAt, $endsAt, $type);
            });
        } catch (PDOException $e) {
            throw $this->translate($e);
        }

        return $this->get($id);
    }

    public function update(int $actorId, int $id, array $changes): Timeslot
    {
        $owner = $this->get($id)->professionalId;
        $this->assertOwner($actorId, $owner);

        try {
            $this->slots->withAgendaLock($owner, function () use ($id, $changes): void {
                // Read again under the lock: this is the slot as it is now, and nobody can book it meanwhile
                $current = $this->get($id);
                $this->assertNotBooked($id);

                $startsAt = $changes['starts_at'] ?? $current->startsAt;
                $endsAt   = $changes['ends_at'] ?? $current->endsAt;
                $type     = $changes['type'] ?? $current->type;

                // Um horário gerado por regra só se bloqueia ou desbloqueia.
                // Para mudar as horas, muda-se a regra semanal.
                if ($current->ruleId !== null && ($startsAt !== $current->startsAt || $endsAt !== $current->endsAt)) {
                    throw new DomainException(
                        'Um horário semanal só pode ser bloqueado ou desbloqueado. Para mudar as horas, altere a regra semanal.'
                    );
                }

                $this->assertValid($startsAt, $endsAt, $type);
                $this->assertNoOverlap($current->professionalId, $startsAt, $endsAt, $id);

                $this->slots->update($id, $startsAt, $endsAt, $type);
            });
        } catch (PDOException $e) {
            throw $this->translate($e);
        }

        return $this->get($id);
    }

    public function delete(int $actorId, int $id): void
    {
        $owner = $this->get($id)->professionalId;
        $this->assertOwner($actorId, $owner);

        $this->slots->withAgendaLock($owner, function () use ($id): void {
            $current = $this->get($id);
            $this->assertNotBooked($id);

            // Um horário gerado voltaria a ser criado na próxima leitura da agenda. Bloqueia-se em vez disso.
            if ($current->ruleId !== null) {
                throw new DomainException('Este horário vem da regra semanal. Bloqueie-o, ou altere a regra semanal.');
            }

            $this->slots->delete($id);
        });
    }

    private function get(int $id): Timeslot
    {
        return $this->slots->find($id)
            ?? throw new DomainException('Horário não encontrado.');
    }

    private function assertOwner(int $actorId, int $professionalId): void
    {
        if ($actorId !== $professionalId) {
            throw new ForbiddenException('Só pode gerir a sua própria agenda.');
        }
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
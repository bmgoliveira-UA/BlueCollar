<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AvailabilityRule;
use App\Repository\AvailabilityGateway;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDOException;

// Horário semanal: uma regra (por exemplo, segunda 09:00–13:00) cria horários livres
// para as próximas semanas. Esses horários são iguais aos pontuais, por isso a reserva
// (BookingService) não precisa de saber da regra.
final class AvailabilityService
{
    // Quantas semanas à frente ficam criadas
    private const WEEKS_AHEAD = 8;

    private DateTimeZone $lisbon;
    private DateTimeZone $utc;

    public function __construct(private AvailabilityGateway $rules)
    {
        $this->lisbon = new DateTimeZone('Europe/Lisbon');
        $this->utc    = new DateTimeZone('UTC');
    }

    public function find(int $id): ?AvailabilityRule
    {
        return $this->rules->find($id);
    }

    // Lê as regras e repõe as semanas em falta
    /** @return AvailabilityRule[] */
    public function listFor(int $actorId, int $professionalId): array
    {
        $this->assertOwner($actorId, $professionalId);

        $list = $this->rules->getByProfessional($professionalId);

        foreach ($list as $rule) {
            $this->fillWindow($rule);
        }

        return $list;
    }

    public function create(int $actorId, int $professionalId, int $weekday, string $startTime, string $endTime): AvailabilityRule
    {
        $this->assertOwner($actorId, $professionalId);
        $this->assertApproved($professionalId);
        $this->assertTimes($weekday, $startTime, $endTime);

        $id   = $this->rules->create($professionalId, $weekday, $startTime . ':00', $endTime . ':00');
        $rule = $this->get($id);

        $this->fillWindow($rule);

        return $rule;
    }

    public function update(int $actorId, int $ruleId, array $changes): AvailabilityRule
    {
        $current = $this->get($ruleId);
        $this->assertOwner($actorId, $current->professionalId);

        $weekday   = (int) ($changes['weekday'] ?? $current->weekday);
        $startTime = $changes['start_time'] ?? substr($current->startTime, 0, 5);
        $endTime   = $changes['end_time'] ?? substr($current->endTime, 0, 5);

        $this->assertTimes($weekday, $startTime, $endTime);

        // Saem os horários livres futuros desta regra. Os marcados ficam. Depois cria-se de novo.
        $this->rules->deleteFreeSlotsOfRule($ruleId, $this->nowUtc());
        $this->rules->update($ruleId, $weekday, $startTime . ':00', $endTime . ':00');

        $rule = $this->get($ruleId);
        $this->fillWindow($rule);

        return $rule;
    }

    public function delete(int $actorId, int $ruleId): void
    {
        $current = $this->get($ruleId);
        $this->assertOwner($actorId, $current->professionalId);

        $this->rules->deleteFreeSlotsOfRule($ruleId, $this->nowUtc());
        $this->rules->delete($ruleId);
    }

    private function get(int $id): AvailabilityRule
    {
        return $this->rules->find($id)
            ?? throw new DomainException('Regra não encontrada.');
    }

    // Cria as semanas em falta desta regra, de hoje até WEEKS_AHEAD semanas à frente.
    // Uma ocorrência que se sobreponha a qualquer horário do profissional (livre, bloqueado ou marcado)
    // é saltada. Assim, um bloqueio feito à mão nunca é desfeito pela regra.
    private function fillWindow(AvailabilityRule $rule): void
    {
        $nowUtc  = new DateTimeImmutable('now', $this->utc);
        $nowText = $nowUtc->format('Y-m-d H:i:s');
        $today   = $nowUtc->setTimezone($this->lisbon)->setTime(0, 0);
        $lastDay = $today->modify('+' . (self::WEEKS_AHEAD * 7) . ' days');

        [$startH, $startM] = array_map('intval', explode(':', $rule->startTime));
        [$endH, $endM]     = array_map('intval', explode(':', $rule->endTime));

        for ($day = $today; $day <= $lastDay; $day = $day->modify('+1 day')) {
            // 'N' devolve 1 (segunda) a 7 (domingo), igual ao dia da regra
            if ((int) $day->format('N') !== $rule->weekday) {
                continue;
            }

            // A hora é de Lisboa; a base de dados guarda UTC
            $startsAt = $day->setTime($startH, $startM)->setTimezone($this->utc)->format('Y-m-d H:i:s');
            $endsAt   = $day->setTime($endH, $endM)->setTimezone($this->utc)->format('Y-m-d H:i:s');

            if ($startsAt <= $nowText) {
                continue;
            }

            if ($this->rules->overlaps($rule->professionalId, $startsAt, $endsAt)) {
                continue;
            }

            try {
                $this->rules->createSlot($rule->professionalId, $startsAt, $endsAt, $rule->id);
            } catch (PDOException $e) {
                // 1062: outro pedido criou este horário entretanto. Não é erro.
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
            }
        }
    }

    private function assertOwner(int $actorId, int $professionalId): void
    {
        if ($actorId !== $professionalId) {
            throw new ForbiddenException('Só pode gerir a sua própria agenda.');
        }
    }

    private function assertApproved(int $professionalId): void
    {
        if (!$this->rules->isApprovedProfessional($professionalId)) {
            throw new ForbiddenException('Só profissionais aprovados têm horário semanal.');
        }
    }

    // Strings HH:MM compare correctly as text
    private function assertTimes(int $weekday, string $startTime, string $endTime): void
    {
        if ($weekday < 1 || $weekday > 7) {
            throw new DomainException('O dia da semana tem de ser entre 1 (segunda) e 7 (domingo).');
        }

        if ($endTime <= $startTime) {
            throw new DomainException('A hora de fim tem de ser depois da hora de início.');
        }
    }

    private function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
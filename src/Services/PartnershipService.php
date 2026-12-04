<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Partnership;
use App\Repository\PartnershipGateway;
use DomainException;
use PDOException;
use Throwable;

final class PartnershipService
{
    public function __construct(private PartnershipGateway $partnerships) {}

    /** @return Partnership[] */
    public function listFor(int $userId): array
    {
        return $this->partnerships->findForUser($userId);
    }

    // Null for strangers, so the controller answers 404
    public function findFor(int $id, int $userId): ?Partnership
    {
        $p = $this->partnerships->find($id);

        if ($p === null || ($p->requesterId !== $userId && $p->helperId !== $userId)) {
            return null;
        }

        return $p;
    }

    // $requesterId is always the logged-in user
    public function create(int $requesterId, int $helperId, ?int $bookingId, ?string $message): Partnership
    {
        if ($requesterId === $helperId) {
            throw new DomainException('Não pode pedir ajuda a si próprio.');
        }
        if (!$this->partnerships->isApprovedProfessional($requesterId)) {
            throw new DomainException('Só profissionais validados podem pedir ajuda.');
        }
        if (!$this->partnerships->isApprovedProfessional($helperId)) {
            throw new DomainException('O profissional pedido não existe ou ainda não foi validado.');
        }
        if ($bookingId !== null && !$this->partnerships->hasLiveBooking($bookingId, $requesterId)) {
            throw new DomainException('A marcação não é sua ou já não está ativa.');
        }
        if ($this->partnerships->hasOpenRequest($requesterId, $helperId, $bookingId)) {
            throw new DomainException('Já existe um pedido em aberto a este profissional.');
        }

        try {
            $id = $this->partnerships->create($requesterId, $helperId, $bookingId, $message);
        } catch (PDOException $e) {
            throw $this->translate($e);
        }

        return $this->get($id);
    }

    public function accept(int $id, int $actorId): Partnership
    {
        return $this->helperAnswer($id, $actorId, 'aceite');
    }

    public function refuse(int $id, int $actorId): Partnership
    {
        return $this->helperAnswer($id, $actorId, 'recusada');
    }

    public function complete(int $id, int $actorId): Partnership
    {
        $p = $this->get($id);

        if ($p->requesterId !== $actorId) {
            throw new ForbiddenException('Só quem pediu a ajuda a pode concluir.');
        }
        if ($p->status !== 'aceite') {
            throw new DomainException('Só uma parceria aceite pode ser concluída.');
        }
        if ($this->partnerships->complete($id) !== 1) {
            throw new DomainException('O pedido foi alterado entretanto. Tente novamente.');
        }

        return $this->get($id);
    }

    private function helperAnswer(int $id, int $actorId, string $to): Partnership
    {
        $p = $this->get($id);

        if ($p->helperId !== $actorId) {
            throw new ForbiddenException('Só o profissional pedido pode responder.');
        }
        if ($p->status !== 'pendente') {
            throw new DomainException('Este pedido já não está pendente.');
        }
        if ($this->partnerships->respond($id, 'pendente', $to) !== 1) {
            throw new DomainException('O pedido foi alterado entretanto. Tente novamente.');
        }

        return $this->get($id);
    }

    private function get(int $id): Partnership
    {
        return $this->partnerships->find($id)
            ?? throw new DomainException('Pedido não encontrado.');
    }

    // 1062 = duplicate request, 1452 = professional or booking does not exist
    private function translate(PDOException $e): Throwable
    {
        return match ((int) ($e->errorInfo[1] ?? 0)) {
            1062    => new DomainException('Já existe um pedido igual.'),
            1452    => new DomainException('Profissional ou marcação inexistente.'),
            default => $e,
        };
    }
}
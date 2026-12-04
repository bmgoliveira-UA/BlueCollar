<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\CompletedJob;
use App\Repository\CompletedJobGateway;
use DomainException;

final class CompletedJobService
{
    public function __construct(private CompletedJobGateway $jobs) {}

    /** @return CompletedJob[] */
    public function listFor(int $userId): array
    {
        return $this->jobs->findForUser($userId);
    }

    // Null for strangers, so the controller answers 404
    public function findFor(int $id, int $userId): ?CompletedJob
    {
        $job = $this->jobs->find($id);

        if ($job === null || ($job->clientId !== $userId && $job->professionalId !== $userId)) {
            return null;
        }

        return $job;
    }

    public function setInvoiceReference(int $id, int $actorId, string $reference): CompletedJob
    {
        $job = $this->jobs->find($id)
            ?? throw new DomainException('Trabalho não encontrado.');

        if ($job->professionalId !== $actorId) {
            throw new ForbiddenException('Só o profissional pode registar a referência da fatura.');
        }
        if ($job->invoiceReference !== null) {
            throw new DomainException('A referência da fatura já foi registada.');
        }

        if ($this->jobs->setInvoiceReference($id, $reference) !== 1) {
            throw new DomainException('O registo foi alterado entretanto. Tente novamente.');
        }

        return $this->jobs->find($id);
    }
}
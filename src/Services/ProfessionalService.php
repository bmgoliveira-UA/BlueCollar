<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Professional;
use App\Repository\ProfessionalGateway;
use DomainException;
use PDOException;
use Throwable;

final class ProfessionalService
{
    public function __construct(private ProfessionalGateway $professionals) {}

    /** @return Professional[] */
    public function listApproved(): array
    {
        // Pending professionals never appear in public listings
        return $this->professionals->getApproved();
    }

    /** @return Professional[] */
    public function listByStatus(int $actorId, string $status): array
    {
        $this->requireAdmin($actorId);

        return $this->professionals->getByStatus($status);
    }

    public function find(int $userId): ?Professional
    {
        return $this->professionals->find($userId);
    }

    // Pending and rejected profiles are only visible to their owner and to administrators
    public function findVisibleTo(int $userId, ?int $actorId): ?Professional
    {
        $professional = $this->professionals->find($userId);

        if ($professional === null || $professional->verificationStatus === 'aprovado') {
            return $professional;
        }

        return ($actorId !== null && ($actorId === $userId || $this->isAdmin($actorId)))
            ? $professional
            : null;
    }

    public function isAdmin(int $userId): bool
    {
        return $this->professionals->userRole($userId) === 'administrador';
    }

    public function create(int $userId, int $tradeId, string $city): Professional
    {
        try {
            $this->professionals->create($userId, $tradeId, trim($city));
        } catch (PDOException $e) {
            throw $this->translate($e);
        }

        return $this->get($userId);
    }

    // The user_id in $changes is ignored: a profile cannot change owner
    public function update(int $userId, int $actorId, array $changes): Professional
    {
        if ($actorId !== $userId && !$this->isAdmin($actorId)) {
            throw new ForbiddenException('Só o próprio profissional ou um administrador pode alterar este perfil.');
        }

        $current = $this->get($userId);

        $tradeId   = (int) ($changes['trade_id'] ?? $current->tradeId);
        $city      = isset($changes['city']) ? trim($changes['city']) : $current->city;
        $vatExempt = array_key_exists('vat_exempt', $changes) ? $changes['vat_exempt'] : $current->vatExempt;

        try {
            $this->professionals->update($userId, $tradeId, $city, $vatExempt);
        } catch (PDOException $e) {
            throw $this->translate($e);
        }

        return $this->get($userId);
    }

    // Só o próprio profissional aprovado muda a indicação de urgências
    public function setEmergency(int $userId, int $actorId, bool $available): Professional
    {
        if ($actorId !== $userId) {
            throw new ForbiddenException('Só o próprio profissional pode alterar a disponibilidade para urgências.');
        }

        $current = $this->get($userId);

        if ($current->verificationStatus !== 'aprovado') {
            throw new DomainException('Só profissionais aprovados podem indicar disponibilidade para urgências.');
        }

        $this->professionals->setEmergency($userId, $available);

        return $this->get($userId);
    }

    public function approve(int $userId, int $actorId): Professional
    {
        return $this->decide($userId, $actorId, 'aprovado');
    }

    public function reject(int $userId, int $actorId): Professional
    {
        return $this->decide($userId, $actorId, 'rejeitado');
    }

    // A decision is only taken once, while the profile is pending
    private function decide(int $userId, int $actorId, string $to): Professional
    {
        $this->requireAdmin($actorId);

        if ($userId === $actorId) {
            throw new ForbiddenException('Não pode validar o seu próprio perfil.');
        }

        $current = $this->get($userId);

        if ($current->verificationStatus !== 'pendente') {
            throw new DomainException('Este perfil já foi avaliado.');
        }

        $rows = $this->professionals->setVerification($userId, 'pendente', $to, $actorId, gmdate('Y-m-d H:i:s'));

        if ($rows !== 1) {
            throw new DomainException('O perfil foi alterado entretanto. Tente novamente.');
        }

        return $this->get($userId);
    }

    // O próprio utilizador cancela o seu pedido enquanto estiver pendente. O perfil é apagado e
    // o utilizador volta a ser só cliente, podendo pedir outra vez. Devolve o ficheiro do certificado
    // que o pedido tinha (ou null), para quem chama o poder apagar do disco.
    public function cancel(int $userId, int $actorId): ?string
    {
        if ($actorId !== $userId) {
            throw new ForbiddenException('Só o próprio utilizador pode cancelar o seu pedido.');
        }

        $current = $this->get($userId);

        if ($current->verificationStatus !== 'pendente') {
            throw new DomainException('Só se pode cancelar um pedido que ainda está pendente.');
        }

        if ($this->professionals->deletePending($userId) !== 1) {
            throw new DomainException('O pedido foi alterado entretanto. Tente novamente.');
        }

        return $current->certificateFile;
    }

    private function requireAdmin(int $actorId): void
    {
        if (!$this->isAdmin($actorId)) {
            throw new ForbiddenException('Só um administrador pode fazer isto.');
        }
    }

    private function get(int $userId): Professional
    {
        return $this->professionals->find($userId)
            ?? throw new DomainException('Profissional não encontrado.');
    }

    // errorInfo[1] is the driver code that says why the query failed:
    // 1062 = duplicate key (already a professional), 1452 = user or trade does not exist
    private function translate(PDOException $e): Throwable
    {
        return match ((int) ($e->errorInfo[1] ?? 0)) {
            1062    => new DomainException('Este utilizador já é profissional.'),
            1452    => new DomainException('Utilizador ou especialidade inexistente.'),
            default => $e,
        };
    }
}
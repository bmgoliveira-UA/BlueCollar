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

    public function find(int $userId): ?Professional
    {
        return $this->professionals->find($userId);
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
    public function update(int $userId, array $changes): Professional
    {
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
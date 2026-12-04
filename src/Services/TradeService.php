<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Trade;
use App\Repository\TradeGateway;
use DomainException;
use PDOException;

final class TradeService
{
    public function __construct(private TradeGateway $trades) {}

    /** @return Trade[] */
    public function listAll(): array
    {
        // TODO: restrict to administrators once the session identifies the caller
        return $this->trades->getAll();
    }

    public function find(int $id): ?Trade
    {
        return $this->trades->find($id);
    }

    public function create(string $name): Trade
    {
        $this->assertNameFree($name);

        return $this->get($this->trades->create($name));
    }

    public function rename(int $id, string $name): Trade
    {
        $this->get($id);
        $this->assertNameFree($name, $id);

        $this->trades->rename($id, $name);

        return $this->get($id);
    }

    public function delete(int $id): void
    {
        $this->get($id);

        try {
            $this->trades->delete($id);
        } catch (PDOException $e) {
            // SQLSTATE 23000 = foreign key: a professional still uses this trade.
            // The database refuses, and the service turns that into a business rule.
            if ($e->getCode() === '23000') {
                throw new DomainException('Esta especialidade está em uso por profissionais.');
            }

            throw $e;
        }
    }

    private function get(int $id): Trade
    {
        return $this->trades->find($id)
            ?? throw new DomainException('Especialidade não encontrada.');
    }

    private function assertNameFree(string $name, ?int $ignoreId = null): void
    {
        $owner = $this->trades->findIdByName($name);

        if ($owner !== null && $owner !== $ignoreId) {
            throw new DomainException('Esta especialidade já existe.');
        }
    }
}
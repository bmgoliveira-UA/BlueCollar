<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Trade;
use App\Repository\TradeGateway;
use DomainException;
use PDOException;

final class TradeService
{
    // users.role of an administrator (same value ProfessionalService and UserController use)
    private const ADMIN_ROLE = 'administrador';

    public function __construct(private TradeGateway $trades) {}

    // Public list: Explorar and the professional sign-up need it
    /** @return Trade[] */
    public function listAll(): array
    {
        return $this->trades->getAll();
    }

    public function find(int $id): ?Trade
    {
        return $this->trades->find($id);
    }

    public function create(int $actorId, string $name): Trade
    {
        $this->requireAdmin($actorId);
        $this->assertNameFree($name);

        return $this->get($this->trades->create($name));
    }

    public function rename(int $actorId, int $id, string $name): Trade
    {
        $this->requireAdmin($actorId);
        $this->get($id);
        $this->assertNameFree($name, $id);

        $this->trades->rename($id, $name);

        return $this->get($id);
    }

    // Sem $migrateTo, só apaga uma especialidade que ninguém usa.
    // Com $migrateTo, os profissionais da especialidade passam para essa e só depois é apagada.
    // Devolve quantos profissionais foram migrados.
    public function delete(int $actorId, int $id, ?int $migrateTo = null): int
    {
        $this->requireAdmin($actorId);
        $this->get($id);

        if ($migrateTo !== null) {
            if ($migrateTo === $id) {
                throw new DomainException('Escolha outra especialidade para receber os profissionais.', 422);
            }

            if ($this->trades->find($migrateTo) === null) {
                throw new DomainException('A especialidade de destino não existe.', 422);
            }

            try {
                return $this->trades->deleteMigrating($id, $migrateTo);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    throw new DomainException('Esta especialidade está em uso por profissionais.');
                }

                throw $e;
            }
        }

        try {
            $this->trades->delete($id);

            return 0;
        } catch (PDOException $e) {
            // SQLSTATE 23000 = foreign key: a professional still uses this trade.
            // The database refuses, and the service turns that into a business rule.
            if ($e->getCode() === '23000') {
                throw new DomainException('Esta especialidade está em uso por profissionais.');
            }

            throw $e;
        }
    }

    // Only an active administrator changes the list of trades
    private function requireAdmin(int $actorId): void
    {
        if ($this->trades->userRole($actorId) !== self::ADMIN_ROLE) {
            throw new ForbiddenException('Só um administrador pode gerir especialidades.');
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
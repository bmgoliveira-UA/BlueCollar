<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Favorite;
use App\Repository\FavoriteGateway;
use DomainException;
use PDOException;

final class FavoriteService
{
    public function __construct(private FavoriteGateway $favorites) {}

    /** @return Favorite[] */
    public function listFor(int $clientId): array
    {
        return $this->favorites->findForClient($clientId);
    }

    public function find(int $clientId, int $professionalId): ?Favorite
    {
        return $this->favorites->find($clientId, $professionalId);
    }

    // $clientId is always the logged-in user
    public function add(int $clientId, int $professionalId): Favorite
    {
        if ($clientId === $professionalId) {
            throw new DomainException('Não pode adicionar-se a si próprio aos favoritos.');
        }
        if (!$this->favorites->isApprovedProfessional($professionalId)) {
            throw new DomainException('Profissional inexistente ou ainda não validado.');
        }

        try {
            $this->favorites->add($clientId, $professionalId);
        } catch (PDOException $e) {
            // 1062 = the pair already exists
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Este profissional já está nos favoritos.');
            }

            throw $e;
        }

        return $this->favorites->find($clientId, $professionalId)
            ?? throw new DomainException('Favorito não encontrado.');
    }

    public function remove(int $clientId, int $professionalId): void
    {
        if ($this->favorites->remove($clientId, $professionalId) !== 1) {
            throw new DomainException('Este profissional não está nos favoritos.');
        }
    }
}
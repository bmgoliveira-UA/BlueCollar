<?php
declare(strict_types=1);

namespace App\Services;

use App\Repository\CertificateGateway;
use DomainException;

final class CertificateService
{
    private const ADMIN_ROLE = 'administrador';

    public function __construct(private CertificateGateway $certificates) {}

    // Só quem já pediu para ser profissional envia o certificado, e só o seu
    /** @param array{tmp:string,mime:string,ext:string,size:int} $upload */
    public function upload(int $actorId, array $upload): void
    {
        if (!$this->certificates->hasProfile($actorId)) {
            throw new DomainException('Primeiro peça para ser profissional.');
        }

        $this->certificates->save($actorId, (string) file_get_contents($upload['tmp']), $upload['ext']);
    }

    // O dono e os administradores veem o certificado. Para os outros, não existe.
    public function pathFor(int $actorId, int $professionalId): ?string
    {
        if ($actorId !== $professionalId && $this->certificates->userRole($actorId) !== self::ADMIN_ROLE) {
            return null;
        }

        return $this->certificates->find($professionalId);
    }
}
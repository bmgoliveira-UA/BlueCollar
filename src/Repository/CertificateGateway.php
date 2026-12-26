<?php
declare(strict_types=1);

namespace App\Repository;

use App\Support\Storage;
use PDO;

// Certificado profissional. O ficheiro fica em storage/uploads/certificates com o nome {id}.pdf
// (ou .jpg/.png) e o nome é guardado em professionals.certificate_file.
final class CertificateGateway
{
    private const EXTENSIONS = ['pdf', 'jpg', 'png'];

    public function __construct(private PDO $pdo) {}

    // The role of an active user, or null if the user does not exist or is inactive
    public function userRole(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT role FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);
        $role = $stmt->fetchColumn();

        return $role === false ? null : (string) $role;
    }

    // Tem perfil de profissional, em qualquer estado
    public function hasProfile(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM professionals WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    // Caminho do certificado que existe no disco, ou null
    public function find(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT certificate_file FROM professionals WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
        $file = $stmt->fetchColumn();

        return is_string($file) && $file !== '' ? Storage::find('certificates', $file) : null;
    }

    // Guarda o ficheiro, regista o nome e apaga o certificado anterior, mesmo que fosse de outro tipo
    public function save(int $userId, string $bytes, string $ext): void
    {
        $name = $userId . '.' . $ext;

        Storage::write('certificates', $name, $bytes);

        $stmt = $this->pdo->prepare('UPDATE professionals SET certificate_file = :file WHERE user_id = :id');
        $stmt->execute(['file' => $name, 'id' => $userId]);

        foreach (self::EXTENSIONS as $other) {
            if ($other !== $ext) {
                Storage::remove('certificates', $userId . '.' . $other);
            }
        }
    }
}
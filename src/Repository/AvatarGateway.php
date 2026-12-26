<?php
declare(strict_types=1);

namespace App\Repository;

use App\Support\Storage;
use PDO;

// Fotografias de perfil. Cada utilizador tem no máximo uma, guardada em storage/uploads/avatars
// com o nome {id}.jpg (ou .png/.webp, se o servidor não conseguir converter a imagem).
// Não há coluna na base de dados: o ficheiro existir é que diz se há fotografia.
final class AvatarGateway
{
    private const EXTENSIONS = ['jpg', 'png', 'webp'];

    public function __construct(private PDO $pdo) {}

    // Só utilizadores ativos mudam a fotografia
    public function userIsActive(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    // Caminho do ficheiro da fotografia, ou null se o utilizador não tem
    public function find(int $userId): ?string
    {
        foreach (self::EXTENSIONS as $ext) {
            $path = Storage::find('avatars', $userId . '.' . $ext);

            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    // Guarda a fotografia nova e apaga a anterior, mesmo que tivesse outra extensão
    public function save(int $userId, string $bytes, string $ext): void
    {
        Storage::write('avatars', $userId . '.' . $ext, $bytes);

        foreach (self::EXTENSIONS as $other) {
            if ($other !== $ext) {
                Storage::remove('avatars', $userId . '.' . $other);
            }
        }
    }

    public function remove(int $userId): void
    {
        foreach (self::EXTENSIONS as $ext) {
            Storage::remove('avatars', $userId . '.' . $ext);
        }
    }
}
<?php
declare(strict_types=1);

namespace App\Repository;

use PDO;

// Banner do perfil de um profissional (RF11), em storage/uploads/banners
final class BannerGateway
{
    use ImageFiles;

    private const FOLDER = 'banners';

    public function __construct(private PDO $pdo) {}

    // O banner só existe para quem tem perfil de profissional e conta ativa
    public function isProfessional(int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM professionals p
             JOIN users u ON u.id = p.user_id
             WHERE p.user_id = :id AND u.is_active = 1'
        );
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
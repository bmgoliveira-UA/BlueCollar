<?php
declare(strict_types=1);

namespace App\Repository;

use PDO;

// Fotografia do problema de uma marcação (RF11), em storage/uploads/problems
final class ProblemPhotoGateway
{
    use ImageFiles;

    private const FOLDER = 'problems';

    public function __construct(private PDO $pdo) {}

    /** @return array{client_id:int,professional_id:int,status:string}|null */
    public function booking(int $bookingId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT client_id, professional_id, status FROM bookings WHERE id = :id');
        $stmt->execute(['id' => $bookingId]);
        $row = $stmt->fetch();

        return $row === false ? null : [
            'client_id'       => (int) $row['client_id'],
            'professional_id' => (int) $row['professional_id'],
            'status'          => (string) $row['status'],
        ];
    }
}
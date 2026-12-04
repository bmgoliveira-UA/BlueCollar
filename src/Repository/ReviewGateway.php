<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\Review;
use PDO;

final class ReviewGateway
{
    private const COLUMNS = 'id, booking_id, client_id, professional_id, rating, comment, created_at';

    public function __construct(private PDO $pdo) {}

    public function find(int $id): ?Review
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM reviews WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @return Review[] */
    public function findByProfessional(int $professionalId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM reviews
             WHERE professional_id = :pid ORDER BY created_at DESC'
        );
        $stmt->execute(['pid' => $professionalId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    /** @return Review[] reviews written by this client */
    public function findByClient(int $clientId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM reviews
             WHERE client_id = :cid ORDER BY created_at DESC'
        );
        $stmt->execute(['cid' => $clientId]);

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    // Average and count, computed by the database
    public function summary(int $professionalId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, ROUND(AVG(rating), 2) AS average
             FROM reviews WHERE professional_id = :pid'
        );
        $stmt->execute(['pid' => $professionalId]);

        return $stmt->fetch();
    }

    // The booking this review would be about
    public function bookingInfo(int $bookingId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT client_id, professional_id, status FROM bookings WHERE id = :id'
        );
        $stmt->execute(['id' => $bookingId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function create(int $bookingId, int $clientId, int $professionalId, int $rating, ?string $comment): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reviews (booking_id, client_id, professional_id, rating, comment)
             VALUES (:booking_id, :client_id, :professional_id, :rating, :comment)'
        );
        $stmt->execute([
            'booking_id'      => $bookingId,
            'client_id'       => $clientId,
            'professional_id' => $professionalId,
            'rating'          => $rating,
            'comment'         => $comment,
        ]);

        return (int) $this->pdo->lastInsertId();
    }
    
        public function isProfessional(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM professionals WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function hydrate(array $row): Review
    {
        return new Review(
            (int) $row['id'],
            (int) $row['booking_id'],
            (int) $row['client_id'],
            (int) $row['professional_id'],
            (int) $row['rating'],
            $row['comment'],
            $row['created_at'],
        );
    }
}
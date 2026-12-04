<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Review;
use App\Repository\ReviewGateway;
use DomainException;
use PDOException;

final class ReviewService
{
    public function __construct(private ReviewGateway $reviews) {}

    public function find(int $id): ?Review
    {
        return $this->reviews->find($id);
    }

    /** @return Review[] */
    public function listForProfessional(int $professionalId): array
    {
        return $this->reviews->findByProfessional($professionalId);
    }

    /** @return Review[] */
    public function listForClient(int $clientId): array
    {
        return $this->reviews->findByClient($clientId);
    }

    public function isProfessional(int $userId): bool
    {
        return $this->reviews->isProfessional($userId);
    }

    public function summary(int $professionalId): array
    {
        $s = $this->reviews->summary($professionalId);

        return [
            'total'   => (int) $s['total'],
            'average' => $s['average'] === null ? null : (float) $s['average'],
        ];
    }

    // $clientId is always the logged-in user
    public function create(int $clientId, int $bookingId, int $rating, ?string $comment): Review
    {
        $booking = $this->reviews->bookingInfo($bookingId);
        
        if($booking['professional_id'] === $clientId) {
            throw new DomainException('Um profissional não pode availiar o seu próprio serviço');
        }

        // Same message for "does not exist" and "not yours": no information leaks
        if ($booking === null || (int) $booking['client_id'] !== $clientId) {
            throw new DomainException('Marcação não encontrada.');
        }
        
        if ($booking['status'] !== 'concluida') {
            throw new DomainException('Só pode avaliar um serviço concluído.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new DomainException('A avaliação tem de ser de 1 a 5.');
        }

        try {
            $id = $this->reviews->create(
                $bookingId,
                $clientId,
                (int) $booking['professional_id'],
                $rating,
                $comment,
            );
        } catch (PDOException $e) {
            // 1062 = UNIQUE (booking_id): this booking was already reviewed
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Esta marcação já foi avaliada.');
            }

            throw $e;
        }

        return $this->reviews->find($id)
            ?? throw new DomainException('Avaliação não encontrada.');
    }
}
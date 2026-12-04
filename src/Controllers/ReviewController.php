<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Review;
use App\Repository\ReviewGateway;
use App\Services\ReviewService;
use App\Support\Request;
use App\Support\Session;
use App\Support\Time;
use DomainException;

final class ReviewController
{
    private ReviewService $reviews;

    public function __construct(ReviewGateway $gateway)
    {
        $this->reviews = new ReviewService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        if ($id === null) {
            $this->processCollectionRequest($method, $actor);
            return;
        }

        if (!ctype_digit($id)) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        // /review/{id}: read only, reviews never change
        if ($method !== 'GET') {
            header('Allow: GET');
            $this->send(405, ['error' => 'METHOD_NOT_ALLOWED']);
            return;
        }

        $review = $this->reviews->find((int) $id);

        if ($review === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        $this->send(200, $this->toArray($review));
    }

    // /review  or  /review?professional_id=23  or  /review?mine=1
    private function processCollectionRequest(string $method, int $actor): void
    {
        switch ($method) {
            case 'GET':
                if (isset($_GET['professional_id'])) {
                    if (!$this->isId($_GET['professional_id'])) {
                        $this->send(422, ['errors' => ['professional_id must be a positive integer']]);
                        return;
                    }

                    $this->sendReceived((int) $_GET['professional_id']);
                    return;
                }

                // Professionals see the reviews they received; clients see the ones they wrote
                if ($this->reviews->isProfessional($actor)) {
                    $this->sendReceived($actor);
                    return;
                }

                $this->send(200, array_map(
                    fn(Review $r) => $this->toArray($r),
                    $this->reviews->listForClient($actor)
                ));
                return;

            case 'POST':
                $data   = Request::json();
                $errors = $this->validateCreate($data);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                try {
                    $review = $this->reviews->create(
                        $actor,
                        (int) $data['booking_id'],
                        (int) $data['rating'],
                        isset($data['comment']) ? trim($data['comment']) : null,
                    );
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($review));
                return;

            default:
                header('Allow: GET, POST');
                $this->send(405, ['error' => 'METHOD_NOT_ALLOWED']);
        }
    }

    private function validateCreate(array $data): array
    {
        $errors = [];

        if (!$this->isId($data['booking_id'] ?? null)) {
            $errors[] = 'booking_id must be a positive integer';
        }

        $rating = $data['rating'] ?? null;

        if (!is_int($rating) || $rating < 1 || $rating > 5) {
            $errors[] = 'rating must be an integer from 1 to 5';
        }

        if (
            isset($data['comment'])
            && (!is_string($data['comment']) || mb_strlen(trim($data['comment'])) > 1000)
        ) {
            $errors[] = 'comment must be text with at most 1000 characters';
        }

        return $errors;
    }

    // Accepts 2 or "2", rejects 0, negatives and text
    private function isId(mixed $value): bool
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= 1;
    }

    private function toArray(Review $r): array
    {
        return [
            'id'              => $r->id,
            'booking_id'      => $r->bookingId,
            'professional_id' => $r->professionalId,
            'rating'          => $r->rating,
            'comment'         => $r->comment,
            'created_at'      => Time::toLocal($r->createdAt),
        ];
    }

    private function send(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function sendReceived(int $professionalId): void
    {
        $this->send(200, [
            'summary' => $this->reviews->summary($professionalId),
            'reviews' => array_map(
                fn(Review $r) => $this->toArray($r),
                $this->reviews->listForProfessional($professionalId)
            ),
        ]);
    }
}

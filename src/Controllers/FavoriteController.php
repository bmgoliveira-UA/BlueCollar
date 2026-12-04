<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Favorite;
use App\Repository\FavoriteGateway;
use App\Services\FavoriteService;
use App\Support\Request;
use App\Support\Session;
use App\Support\Time;
use DomainException;

final class FavoriteController
{
    private FavoriteService $favorites;

    public function __construct(FavoriteGateway $gateway)
    {
        $this->favorites = new FavoriteService($gateway);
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

        $this->processUnitRequest($method, (int) $id, $actor);
    }

    // /favorite
    private function processCollectionRequest(string $method, int $actor): void
    {
        switch ($method) {
            case 'GET':
                $this->send(200, array_map(
                    fn(Favorite $f) => $this->toArray($f),
                    $this->favorites->listFor($actor)
                ));
                return;

            case 'POST':
                $data = Request::json();

                if (!$this->isId($data['professional_id'] ?? null)) {
                    $this->send(422, ['errors' => ['professional_id must be a positive integer']]);
                    return;
                }

                try {
                    $favorite = $this->favorites->add($actor, (int) $data['professional_id']);
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($favorite));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /favorite/{professional_id}
    private function processUnitRequest(string $method, int $professionalId, int $actor): void
    {
        switch ($method) {
            case 'GET':
                $favorite = $this->favorites->find($actor, $professionalId);

                if ($favorite === null) {
                    $this->send(404, ['error' => 'NOT_FOUND']);
                    return;
                }

                $this->send(200, $this->toArray($favorite));
                return;

            case 'POST':
                $body = Request::json(); // Dispatch already checked that 'action' exists

                if ($body['action'] !== 'remove') {
                    $this->send(422, ['error' => 'INVALID_ACTION']);
                    return;
                }

                try {
                    $this->favorites->remove($actor, $professionalId);
                } catch (DomainException $e) {
                    $this->send(404, ['error' => 'NOT_FOUND', 'message' => $e->getMessage()]);
                    return;
                }

                $this->send(200, ['ok' => true]);
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // Accepts 2 or "2", rejects 0, negatives and text
    private function isId(mixed $value): bool
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= 1;
    }

    private function toArray(Favorite $f): array
    {
        return [
            'professional_id' => $f->professionalId,
            'created_at'      => Time::toLocal($f->createdAt),
        ];
    }

    private function notAllowed(string $allow): void
    {
        header('Allow: ' . $allow);
        $this->send(405, ['error' => 'METHOD_NOT_ALLOWED']);
    }

    private function send(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
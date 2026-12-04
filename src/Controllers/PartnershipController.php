<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Partnership;
use App\Repository\PartnershipGateway;
use App\Services\ForbiddenException;
use App\Services\PartnershipService;
use App\Support\Request;
use App\Support\Session;
use App\Support\Time;
use DomainException;

final class PartnershipController
{
    private const ACTIONS = ['accept', 'refuse', 'complete'];

    private PartnershipService $partnerships;

    public function __construct(PartnershipGateway $gateway)
    {
        $this->partnerships = new PartnershipService($gateway);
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

    // /partnership
    private function processCollectionRequest(string $method, int $actor): void
    {
        switch ($method) {
            case 'GET':
                $this->send(200, array_map(
                    fn(Partnership $p) => $this->toArray($p),
                    $this->partnerships->listFor($actor)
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
                    $partnership = $this->partnerships->create(
                        $actor,
                        (int) $data['helper_id'],
                        isset($data['booking_id']) ? (int) $data['booking_id'] : null,
                        isset($data['message']) ? trim($data['message']) : null,
                    );
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($partnership));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /partnership/{id}
    private function processUnitRequest(string $method, int $id, int $actor): void
    {
        // Strangers get 404, so the existence of a request is not revealed
        $partnership = $this->partnerships->findFor($id, $actor);

        if ($partnership === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($partnership));
                return;

            case 'POST':
                $body   = Request::json(); // Dispatch already checked that 'action' exists
                $action = $body['action'];

                if (!in_array($action, self::ACTIONS, true)) {
                    $this->send(422, ['error' => 'INVALID_ACTION']);
                    return;
                }

                try {
                    $updated = match ($action) {
                        'accept'   => $this->partnerships->accept($id, $actor),
                        'refuse'   => $this->partnerships->refuse($id, $actor),
                        'complete' => $this->partnerships->complete($id, $actor),
                    };
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => 'FORBIDDEN', 'message' => $e->getMessage()]);
                    return;
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(200, $this->toArray($updated));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    private function validateCreate(array $data): array
    {
        $errors = [];

        if (!$this->isId($data['helper_id'] ?? null)) {
            $errors[] = 'helper_id must be a positive integer';
        }

        if (isset($data['booking_id']) && !$this->isId($data['booking_id'])) {
            $errors[] = 'booking_id must be a positive integer';
        }

        if (isset($data['message'])
            && (!is_string($data['message']) || mb_strlen(trim($data['message'])) > 1000)
        ) {
            $errors[] = 'message must be text with at most 1000 characters';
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

    private function toArray(Partnership $p): array
    {
        return [
            'id'           => $p->id,
            'requester_id' => $p->requesterId,
            'helper_id'    => $p->helperId,
            'booking_id'   => $p->bookingId,
            'message'      => $p->message,
            'status'       => $p->status,
            'created_at'   => Time::toLocal($p->createdAt),
            'responded_at' => $p->respondedAt === null ? null : Time::toLocal($p->respondedAt),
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
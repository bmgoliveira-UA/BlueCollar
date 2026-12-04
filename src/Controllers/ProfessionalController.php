<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Professional;
use App\Repository\ProfessionalGateway;
use App\Services\ProfessionalService;
use App\Support\Request;
use DomainException;

final class ProfessionalController
{
    private ProfessionalService $professionals;

    // Dispatch builds this with the gateway only, as with the other controllers
    public function __construct(ProfessionalGateway $gateway)
    {
        $this->professionals = new ProfessionalService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        if ($id === null) {
            $this->processCollectionRequest($method);
            return;
        }

        if (!ctype_digit($id)) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        $this->processUnitRequest($method, (int) $id);
    }

    // /professional
    private function processCollectionRequest(string $method): void
    {
        switch ($method) {
            case 'GET':
                $this->send(200, array_map(
                    fn(Professional $p) => $this->toArray($p),
                    $this->professionals->listApproved()
                ));
                return;

            case 'POST':
                $data   = Request::json();
                $errors = $this->validate($data, true);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                try {
                    $professional = $this->professionals->create(
                        (int) $data['user_id'],
                        (int) $data['trade_id'],
                        $data['city'],
                    );
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($professional));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /professional/{user_id}
    private function processUnitRequest(string $method, int $userId): void
    {
        $professional = $this->professionals->find($userId);

        if ($professional === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($professional));
                return;

            case 'POST':
                $body   = Request::json(); // Dispatch already checked that 'action' exists
                $action = $body['action'];

                if ($action === 'update') {
                    $errors = $this->validate($body, false);

                    if ($errors !== []) {
                        $this->send(422, ['errors' => $errors]);
                        return;
                    }

                    try {
                        $updated = $this->professionals->update($userId, $body);
                    } catch (DomainException $e) {
                        $this->send(422, ['error' => $e->getMessage()]);
                        return;
                    }

                    $this->send(200, $this->toArray($updated));
                    return;
                }

                $this->send(422, ['error' => 'INVALID_ACTION']);
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    private function validate(array $data, bool $isNew): array
    {
        $errors = [];

        if ($isNew) {
            foreach (['user_id', 'trade_id', 'city'] as $field) {
                if (!isset($data[$field])) {
                    $errors[] = "$field is required";
                }
            }
        }

        if (array_key_exists('user_id', $data) && !$this->isId($data['user_id'])) {
            $errors[] = 'user_id must be a positive integer';
        }

        if (array_key_exists('trade_id', $data) && !$this->isId($data['trade_id'])) {
            $errors[] = 'trade_id must be a positive integer';
        }

        if (array_key_exists('city', $data)
            && (!is_string($data['city']) || trim($data['city']) === '' || mb_strlen(trim($data['city'])) > 100)
        ) {
            $errors[] = 'city must be a non-empty string with at most 100 characters';
        }

        if (array_key_exists('vat_exempt', $data) && !is_bool($data['vat_exempt'])) {
            $errors[] = 'vat_exempt must be true or false';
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

    private function toArray(Professional $p): array
    {
        // certificate_file is private, so it is never returned by the API
        return [
            'user_id'             => $p->userId,
            'trade_id'            => $p->tradeId,
            'city'                => $p->city,
            'verification_status' => $p->verificationStatus,
            'vat_exempt'          => $p->vatExempt,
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
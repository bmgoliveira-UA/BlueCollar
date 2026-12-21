<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\AvailabilityRule;
use App\Repository\AvailabilityGateway;
use App\Services\AvailabilityService;
use App\Services\ForbiddenException;
use App\Support\Request;
use App\Support\Session;
use DomainException;

// /availability (horário semanal). Só o próprio profissional aprovado lê e altera as suas regras.
final class AvailabilityController
{
    private AvailabilityService $availability;

    public function __construct(AvailabilityGateway $gateway)
    {
        $this->availability = new AvailabilityService($gateway);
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

    // /availability?professional_id=2   (GET lista as regras, POST cria uma)
    private function processCollectionRequest(string $method): void
    {
        switch ($method) {
            case 'GET':
                $actor = Session::userId();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
                    return;
                }

                if (!isset($_GET['professional_id']) || !$this->isId($_GET['professional_id'])) {
                    $this->send(422, ['error' => 'professional_id must be a positive integer']);
                    return;
                }

                try {
                    $rules = $this->availability->listFor($actor, (int) $_GET['professional_id']);
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(200, array_map(fn(AvailabilityRule $r) => $this->toArray($r), $rules));
                return;

            case 'POST':
                $actor = Session::userId();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
                    return;
                }

                $data   = Request::json();
                $errors = $this->validate($data, true);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                try {
                    $rule = $this->availability->create(
                        $actor,
                        (int) $data['professional_id'],
                        (int) $data['weekday'],
                        $data['start_time'],
                        $data['end_time'],
                    );
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => $e->getMessage()]);
                    return;
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($rule));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /availability/{id}  (POST com action: update ou delete)
    private function processUnitRequest(string $method, int $id): void
    {
        if ($method !== 'POST') {
            $this->notAllowed('POST');
            return;
        }

        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        if ($this->availability->find($id) === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        $body   = Request::json(); // Dispatch already checked that 'action' exists
        $action = $body['action'];

        if ($action === 'update') {
            $errors = $this->validate($body, false);

            if ($errors !== []) {
                $this->send(422, ['errors' => $errors]);
                return;
            }

            $changes = [];
            if (array_key_exists('weekday', $body)) {
                $changes['weekday'] = (int) $body['weekday'];
            }
            if (array_key_exists('start_time', $body)) {
                $changes['start_time'] = $body['start_time'];
            }
            if (array_key_exists('end_time', $body)) {
                $changes['end_time'] = $body['end_time'];
            }

            try {
                $rule = $this->availability->update($actor, $id, $changes);
            } catch (ForbiddenException $e) {
                $this->send(403, ['error' => $e->getMessage()]);
                return;
            } catch (DomainException $e) {
                $this->send(422, ['error' => $e->getMessage()]);
                return;
            }

            $this->send(200, $this->toArray($rule));
            return;
        }

        if ($action === 'delete') {
            try {
                $this->availability->delete($actor, $id);
            } catch (ForbiddenException $e) {
                $this->send(403, ['error' => $e->getMessage()]);
                return;
            } catch (DomainException $e) {
                $this->send(422, ['error' => $e->getMessage()]);
                return;
            }

            $this->send(200, ['ok' => true]);
            return;
        }

        $this->send(422, ['error' => 'INVALID_ACTION']);
    }

    private function validate(array $data, bool $isNew): array
    {
        $errors = [];

        if ($isNew) {
            foreach (['professional_id', 'weekday', 'start_time', 'end_time'] as $field) {
                if (!isset($data[$field])) {
                    $errors[] = "$field is required";
                }
            }
        }

        if (array_key_exists('professional_id', $data) && !$this->isId($data['professional_id'])) {
            $errors[] = 'professional_id must be a positive integer';
        }

        if (array_key_exists('weekday', $data) && !$this->isWeekday($data['weekday'])) {
            $errors[] = 'weekday must be a number from 1 (segunda) to 7 (domingo)';
        }

        foreach (['start_time', 'end_time'] as $field) {
            if (array_key_exists($field, $data) && !$this->isTime($data[$field])) {
                $errors[] = "$field must be HH:MM, for example 09:00";
            }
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

    private function isWeekday(mixed $value): bool
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= 1 && $value <= 7;
    }

    private function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    private function toArray(AvailabilityRule $r): array
    {
        return [
            'id'              => $r->id,
            'professional_id' => $r->professionalId,
            'weekday'         => $r->weekday,
            'start_time'      => substr($r->startTime, 0, 5),
            'end_time'        => substr($r->endTime, 0, 5),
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
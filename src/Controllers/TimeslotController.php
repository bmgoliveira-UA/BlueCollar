<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Timeslot;
use App\Repository\TimeslotGateway;
use App\Services\ForbiddenException;
use App\Services\TimeslotService;
use App\Support\Request;
use App\Support\Session;
use App\Support\Time;
use DomainException;

// /timeslot. Ler é público (os clientes precisam dos horários livres).
// Criar, alterar e apagar exige sessão, e só o dono da agenda (profissional aprovado) pode fazê-lo.
final class TimeslotController
{
    private TimeslotService $slots;

    public function __construct(TimeslotGateway $gateway)
    {
        $this->slots = new TimeslotService($gateway);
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

    // /timeslot  or  /timeslot?professional_id=2
    private function processCollectionRequest(string $method): void
    {
        switch ($method) {
            case 'GET':
                if (!isset($_GET['professional_id'])) {
                    $slots = $this->slots->listAll();
                } elseif ($this->isId($_GET['professional_id'])) {
                    $slots = $this->slots->listForProfessional((int) $_GET['professional_id']);
                } else {
                    $this->send(422, ['error' => 'professional_id must be a positive integer']);
                    return;
                }

                $this->send(200, array_map(fn(Timeslot $t) => $this->toArray($t), $slots));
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
                    $slot = $this->slots->create(
                        $actor,
                        (int) $data['professional_id'],
                        Time::toUtc($data['starts_at']),
                        Time::toUtc($data['ends_at']),
                        $data['type'] ?? 'disponivel',
                    );
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => $e->getMessage()]);
                    return;
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($slot));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /timeslot/{id}
    private function processUnitRequest(string $method, int $id): void
    {
        $slot = $this->slots->find($id);

        if ($slot === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($slot));
                return;

            case 'POST':
                $actor = Session::userId();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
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

                    // Only the fields that were sent change. The professional never changes.
                    $changes = [];
                    if (array_key_exists('starts_at', $body)) {
                        $changes['starts_at'] = Time::toUtc($body['starts_at']);
                    }
                    if (array_key_exists('ends_at', $body)) {
                        $changes['ends_at'] = Time::toUtc($body['ends_at']);
                    }
                    if (array_key_exists('type', $body)) {
                        $changes['type'] = $body['type'];
                    }

                    try {
                        $updated = $this->slots->update($actor, $id, $changes);
                    } catch (ForbiddenException $e) {
                        $this->send(403, ['error' => $e->getMessage()]);
                        return;
                    } catch (DomainException $e) {
                        $this->send(422, ['error' => $e->getMessage()]);
                        return;
                    }

                    $this->send(200, $this->toArray($updated));
                    return;
                }

                if ($action === 'delete') {
                    try {
                        $this->slots->delete($actor, $id);
                    } catch (ForbiddenException $e) {
                        $this->send(403, ['error' => $e->getMessage()]);
                        return;
                    } catch (DomainException $e) {
                        $this->send(422, ['error' => $e->getMessage()]);
                        return;
                    }

                    $this->send(200, ['ok' => true, 'message' => "horário $id apagado"]);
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
            foreach (['professional_id', 'starts_at', 'ends_at'] as $field) {
                if (!isset($data[$field])) {
                    $errors[] = "$field is required";
                }
            }
        }

        if (array_key_exists('professional_id', $data) && !$this->isId($data['professional_id'])) {
            $errors[] = 'professional_id must be a positive integer';
        }

        foreach (['starts_at', 'ends_at'] as $field) {
            if (array_key_exists($field, $data) && Time::toUtc($data[$field]) === null) {
                $errors[] = "$field must be a date and time, for example 2026-12-01T09:00";
            }
        }

        if (array_key_exists('type', $data) && !is_string($data['type'])) {
            $errors[] = 'type must be a string';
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

    private function toArray(Timeslot $t): array
    {
        return [
            'id'              => $t->id,
            'professional_id' => $t->professionalId,
            'starts_at'       => Time::toLocal($t->startsAt),
            'ends_at'         => Time::toLocal($t->endsAt),
            'type'            => $t->type,
            // null = horário pontual; número = criado pela regra semanal com este id
            'rule_id'         => $t->ruleId,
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
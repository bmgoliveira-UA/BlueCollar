<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Trade;
use App\Repository\TradeGateway;
use App\Services\ForbiddenException;
use App\Services\TradeService;
use App\Support\Request;
use App\Support\Session;
use DomainException;

// GET is public (Explorar and the professional sign-up list the trades).
// POST (create, update, delete) needs a login (401) and an administrator (403).
final class TradeController
{
    private TradeService $trades;

    // Dispatch builds this with the gateway only, as with UserController
    public function __construct(TradeGateway $gateway)
    {
        $this->trades = new TradeService($gateway);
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

    // /trade
    private function processCollectionRequest(string $method): void
    {
        switch ($method) {
            case 'GET':
                $this->send(200, array_map(fn(Trade $t) => $this->toArray($t), $this->trades->listAll()));
                return;

            case 'POST':
                $actor = Session::userId();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
                    return;
                }

                $data   = Request::json();
                $errors = $this->validate($data);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                try {
                    $trade = $this->trades->create($actor, trim($data['name']));
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => $e->getMessage()]);
                    return;
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($trade));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /trade/{id}
    private function processUnitRequest(string $method, int $id): void
    {
        $trade = $this->trades->find($id);

        if ($trade === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($trade));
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
                    $errors = $this->validate($body);

                    if ($errors !== []) {
                        $this->send(422, ['errors' => $errors]);
                        return;
                    }

                    try {
                        $updated = $this->trades->rename($actor, $id, trim($body['name']));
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
                    // migrate_to (opcional): a especialidade que recebe os profissionais da apagada
                    $migrateTo = null;

                    if (isset($body['migrate_to'])) {
                        $value = $body['migrate_to'];

                        if (is_string($value) && ctype_digit($value)) {
                            $value = (int) $value;
                        }

                        if (!is_int($value) || $value < 1) {
                            $this->send(422, ['errors' => ['migrate_to must be a positive integer']]);
                            return;
                        }

                        $migrateTo = $value;
                    }

                    try {
                        $migrated = $this->trades->delete($actor, $id, $migrateTo);
                    } catch (ForbiddenException $e) {
                        // ForbiddenException extends DomainException, so it has to be caught first
                        $this->send(403, ['error' => $e->getMessage()]);
                        return;
                    } catch (DomainException $e) {
                        // 422: o destino pedido não serve. Sem código: a especialidade está em uso.
                        if ($e->getCode() === 422) {
                            $this->send(422, ['error' => $e->getMessage()]);
                            return;
                        }

                        $this->send(409, ['error' => 'IN_USE', 'message' => $e->getMessage()]);
                        return;
                    }

                    $this->send(200, [
                        'ok'       => true,
                        'message'  => "especialidade $id apagada",
                        'migrated' => $migrated,
                    ]);
                    return;
                }

                $this->send(422, ['error' => 'INVALID_ACTION']);
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    private function validate(array $data): array
    {
        $errors = [];

        if (!is_string($data['name'] ?? null) || trim($data['name']) === '') {
            $errors[] = 'name is required';
        } elseif (mb_strlen(trim($data['name'])) > 60) {
            $errors[] = 'name must have at most 60 characters';
        }

        return $errors;
    }

    private function toArray(Trade $t): array
    {
        return ['id' => $t->id, 'name' => $t->name];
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
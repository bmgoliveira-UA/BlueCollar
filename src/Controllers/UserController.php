<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Repository\UserGateway;
use App\Services\UserService;
use DomainException;
use App\Support\Request;

final class UserController
{
    private UserService $users;

    // Dispatch builds every controller the same way: one gateway, nothing else
    public function __construct(UserGateway $gateway)
    {
        $this->users = new UserService($gateway);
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

    // /user
    private function processCollectionRequest(string $method): void
    {
        switch ($method) {
            case 'GET':
                $this->send(200, array_map(fn(User $u) => $this->toArray($u), $this->users->listAll()));
                return;

            case 'POST':
                $data   = Request::json();
                $errors = $this->validate($data, true);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                try {
                    $user = $this->users->register(trim($data['name']), $data['email'], $data['password']);
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($user));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /user/{id}
    private function processUnitRequest(string $method, int $id): void
    {
        $user = $this->users->find($id);

        if ($user === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($user));
                return;

            case 'POST':
                $body   = Request::json();
                $action = $body['action'] ?? '';

                if ($action === 'update') {
                    $errors = $this->validate($body, false);

                    if ($errors !== []) {
                        $this->send(422, ['errors' => $errors]);
                        return;
                    }

                    try {
                        $updated = $this->users->update($id, $body);
                    } catch (DomainException $e) {
                        $this->send(422, ['error' => $e->getMessage()]);
                        return;
                    }

                    $this->send(200, $this->toArray($updated));
                    return;
                }

                if ($action === 'deactivate') {
                    $this->users->deactivate($id);
                    $this->send(200, ['ok' => true, 'message' => "utilizador $id desativado"]);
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
            foreach (['name', 'email', 'password'] as $field) {
                if (!isset($data[$field]) || !is_string($data[$field]) || trim($data[$field]) === '') {
                    $errors[] = "$field is required";
                }
            }
        }

        if (array_key_exists('name', $data) && (!is_string($data['name']) || trim($data['name']) === '')) {
            $errors[] = 'name must be a non-empty string';
        }

        if (array_key_exists('email', $data)
            && (!is_string($data['email']) || filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false)
        ) {
            $errors[] = 'email must be a valid email address';
        }

        if (isset($data['nif']) && !preg_match('/^\d{9}$/', (string) $data['nif'])) {
            $errors[] = 'nif must have 9 digits';
        }

        if (isset($data['postal_code']) && !preg_match('/^\d{4}-\d{3}$/', (string) $data['postal_code'])) {
            $errors[] = 'postal_code must have the format 0000-000';
        }

        return $errors;
    }


    // The JSON shape is decided here. Billing data stays out until auth decides who may see it.
    private function toArray(User $u): array
    {
        return [
            'id'     => $u->id,
            'name'   => $u->name,
            'email'  => $u->email,
            'role'   => $u->role,
            'active' => $u->isActive,
            'city'   => $u->city,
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
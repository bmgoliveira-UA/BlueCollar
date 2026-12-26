<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Repository\UserGateway;
use App\Services\UserService;
use DomainException;
use App\Support\Nif;
use App\Support\Request;
use App\Support\Session;

final class UserController
{
    // users.role of an administrator (same value ProfessionalService uses)
    private const ADMIN_ROLE = 'administrador';

    // Optional text fields: empty text clears the value (it is stored as NULL)
    private const CLEARABLE = ['legal_name', 'nif', 'address', 'postal_code', 'city'];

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
                $actor = $this->actor();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
                    return;
                }

                // The list shows every account: administrators only
                if (!$this->isAdmin($actor)) {
                    $this->send(403, ['error' => 'FORBIDDEN']);
                    return;
                }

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
        $actor = $this->actor();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        $user = $this->users->find($id);

        if ($user === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                // Billing data is only sent to its owner
                $this->send(200, $this->toArray($user, $actor === $id));
                return;

            case 'POST':
                $body   = $this->clearEmpty(Request::json());
                $action = $body['action'] ?? '';

                if ($action === 'update') {
                    // Only the owner edits an account: to everyone else it does not exist
                    if ($actor !== $id) {
                        $this->send(404, ['error' => 'NOT_FOUND']);
                        return;
                    }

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

                    $this->send(200, $this->toArray($updated, true));
                    return;
                }

                if ($action === 'deactivate') {
                    // The owner or an administrator
                    if ($actor !== $id && !$this->isAdmin($actor)) {
                        $this->send(404, ['error' => 'NOT_FOUND']);
                        return;
                    }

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

        foreach (self::CLEARABLE as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                $errors[] = "$field must be text";
            }
        }

        if (isset($data['nif'])) {
            $nif = (string) $data['nif'];

            if (!preg_match('/^\d{9}$/', $nif)) {
                $errors[] = 'nif must have 9 digits';
            } elseif (!Nif::isValid($nif)) {
                $errors[] = 'nif is not a valid Portuguese NIF';
            }
        }

        if (isset($data['postal_code']) && !preg_match('/^\d{4}-\d{3}$/', (string) $data['postal_code'])) {
            $errors[] = 'postal_code must have the format 0000-000';
        }

        return $errors;
    }


    // Empty text in the optional fields means "clear it": it becomes null.
    // If nif is UNIQUE, two empty strings would clash, while any number of nulls is fine.
    private function clearEmpty(array $data): array
    {
        foreach (self::CLEARABLE as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $text         = trim($data[$field]);
                $data[$field] = $text === '' ? null : $text;
            }
        }

        return $data;
    }

    // The id of the logged-in user, or null when there is no valid session or token
    private function actor(): ?int
    {
        $id = Session::userId();

        return $id === null ? null : (int) $id;
    }

    private function isAdmin(int $actor): bool
    {
        return $this->users->find($actor)?->role === self::ADMIN_ROLE;
    }

    // The JSON shape is decided here. Billing data goes only to its owner ($withBilling).
    private function toArray(User $u, bool $withBilling = false): array
    {
        $data = [
            'id'     => $u->id,
            'name'   => $u->name,
            'email'  => $u->email,
            'role'   => $u->role,
            'active' => $u->isActive,
            'city'   => $u->city,
        ];

        if ($withBilling) {
            $data['legal_name']  = $u->legalName;
            $data['nif']         = $u->nif;
            $data['address']     = $u->address;
            $data['postal_code'] = $u->postalCode;
        }

        return $data;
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
<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repository\TokenGateway;
use App\Services\TokenService;
use App\Support\Bearer;
use App\Support\Request;
use App\Support\Session;
use DomainException;

final class TokenController
{
    private TokenService $tokens;

    public function __construct(TokenGateway $gateway)
    {
        $this->tokens = new TokenService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        if ($id !== null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                // Who am I? The app can use this to check a stored token
                $actor = Session::userId();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
                    return;
                }

                $this->send(200, ['user_id' => $actor]);
                return;

            case 'POST':
                $data = Request::json();

                if (($data['action'] ?? null) === 'revoke') {
                    $this->revoke();
                    return;
                }

                $this->login($data);
                return;

            default:
                header('Allow: GET, POST');
                $this->send(405, ['error' => 'METHOD_NOT_ALLOWED']);
        }
    }

    private function login(array $data): void
    {
        $email    = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '') {
            $this->send(422, ['errors' => ['a valid email and a password are required']]);
            return;
        }

        try {
            $this->send(201, $this->tokens->login($email, $password));
        } catch (DomainException) {
            $this->send(401, ['error' => 'INVALID_CREDENTIALS']);
        }
    }

    // Logout: invalidates the token that was sent in this request
    private function revoke(): void
    {
        $token = Bearer::fromRequest();

        if ($token === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        $this->tokens->revoke($token);
        $this->send(200, ['revoked' => true]);
    }

    private function send(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
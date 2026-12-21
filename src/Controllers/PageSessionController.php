<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Support\PageAccess;
use App\Support\Request;
use PDO;

// Cookie da página. O app.js envia o token numa página da aplicação;
// o servidor confirma-o e guarda-o no cookie que só as páginas leem.
final class PageSessionController
{
    private PageAccess $access;

    public function __construct(PDO $pdo)
    {
        $this->access = new PageAccess($pdo);
    }

    // POST /session  {"token": "..."}
    public function store(): void
    {
        $token = Request::json()['token'] ?? null;

        if (!is_string($token) || !PageAccess::isToken($token)) {
            $this->send(422, ['error' => 'INVALID_TOKEN']);
            return;
        }

        if ($this->access->userIdFor($token) === null) {
            $this->send(401, ['error' => 'INVALID_TOKEN']);
            return;
        }

        $this->access->start($token);
        $this->send(200, ['ok' => true]);
    }

    // POST /session/end  (usado no logout)
    public function destroy(): void
    {
        $this->access->end();
        $this->send(200, ['ok' => true]);
    }

    private function send(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repository\AvatarGateway;
use App\Services\AvatarService;
use App\Services\ForbiddenException;
use App\Support\Request;
use App\Support\Session;
use App\Support\Upload;
use DomainException;
use RuntimeException;

// Fotografia de perfil.
// GET  /avatar/{id}              a imagem (público: o <img> do browser não envia o token). Sem fotografia, um desenho neutro.
// GET  /avatar/{id}?info=1       {"has_avatar": true|false}
// POST /avatar                   envia a própria fotografia (multipart, campo "file")
// POST /avatar/{id}              action "remove": apaga a própria fotografia
final class AvatarController
{
    private const MAX_BYTES = 2097152; // 2 MB

    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const PLACEHOLDER = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96">'
        . '<rect width="96" height="96" fill="#334155"/>'
        . '<circle cx="48" cy="38" r="16" fill="#94A3B8"/>'
        . '<path d="M16 90c3-19 17-30 32-30s29 11 32 30z" fill="#94A3B8"/></svg>';

    private AvatarService $avatars;

    public function __construct(AvatarGateway $gateway)
    {
        $this->avatars = new AvatarService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        if ($id === null) {
            if ($method !== 'POST') {
                $this->notAllowed('POST');
                return;
            }

            $this->upload();
            return;
        }

        if (!ctype_digit($id)) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->show((int) $id);
                return;

            case 'POST':
                $this->remove((int) $id);
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    private function show(int $userId): void
    {
        $path = $this->avatars->path($userId);

        if (($_GET['info'] ?? null) === '1') {
            $this->send(200, ['has_avatar' => $path !== null]);
            return;
        }

        if ($path === null) {
            $this->sendImage(self::PLACEHOLDER, 'image/svg+xml', '"placeholder"');
            return;
        }

        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream';
        $etag = '"' . md5($path . filemtime($path) . filesize($path)) . '"';

        $this->sendImage((string) file_get_contents($path), $mime, $etag);
    }

    private function upload(): void
    {
        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        try {
            $file = Upload::receive('file', self::MAX_BYTES, self::MIMES);
            $this->avatars->save($actor, $file);
        } catch (ForbiddenException $e) {
            $this->send(403, ['error' => $e->getMessage()]);
            return;
        } catch (DomainException $e) {
            $this->send(422, ['error' => $e->getMessage()]);
            return;
        } catch (RuntimeException $e) {
            $this->send(500, ['error' => $e->getMessage()]);
            return;
        }

        $this->send(200, ['ok' => true, 'has_avatar' => true]);
    }

    private function remove(int $userId): void
    {
        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        $body = Request::json(); // Dispatch já confirmou que há action

        if ($body['action'] !== 'remove') {
            $this->send(422, ['error' => 'INVALID_ACTION']);
            return;
        }

        if ($actor !== $userId) {
            $this->send(403, ['error' => 'Só pode apagar a sua própria fotografia.']);
            return;
        }

        $this->avatars->remove($userId);
        $this->send(200, ['ok' => true, 'has_avatar' => false]);
    }

    // O browser pergunta sempre se mudou (ETag) e só recebe a imagem de novo se tiver mudado
    private function sendImage(string $bytes, string $mime, string $etag): void
    {
        header('Cache-Control: no-cache');
        header('ETag: ' . $etag);
        header('X-Content-Type-Options: nosniff');

        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return;
        }

        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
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
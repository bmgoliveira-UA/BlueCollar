<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repository\BannerGateway;
use App\Services\BannerService;
use App\Services\ForbiddenException;
use App\Support\Request;
use App\Support\Session;
use App\Support\Upload;
use DomainException;
use RuntimeException;

// Banner do profissional (RF11).
// GET  /banner/{userId}          a imagem (pública, como a fotografia de perfil). 404 se não houver.
// GET  /banner/{userId}?info=1   {"has_banner": true|false}
// POST /banner                   envia o próprio banner (multipart, campo "file"). Só profissionais.
// POST /banner/{userId}          action "remove": apaga o próprio banner
final class BannerController
{
    private const MAX_BYTES = 2097152; // 2 MB

    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private BannerService $banners;

    public function __construct(BannerGateway $gateway)
    {
        $this->banners = new BannerService($gateway);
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
        $path = $this->banners->path($userId);

        if (($_GET['info'] ?? null) === '1') {
            $this->send(200, ['has_banner' => $path !== null]);
            return;
        }

        if ($path === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        $etag = '"' . md5($path . filemtime($path) . filesize($path)) . '"';
        header('Cache-Control: no-cache');
        header('ETag: ' . $etag);
        header('X-Content-Type-Options: nosniff');

        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return;
        }

        http_response_code(200);
        header('Content-Type: ' . (str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg'));
        header('Content-Length: ' . filesize($path));
        readfile($path);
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
            $this->banners->save($actor, $file);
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

        $this->send(200, ['ok' => true, 'has_banner' => true]);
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
            $this->send(403, ['error' => 'Só pode apagar o seu próprio banner.']);
            return;
        }

        $this->banners->remove($userId);
        $this->send(200, ['ok' => true, 'has_banner' => false]);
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
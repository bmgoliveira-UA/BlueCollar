<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repository\ProblemPhotoGateway;
use App\Services\ForbiddenException;
use App\Services\ProblemPhotoService;
use App\Support\Request;
use App\Support\Session;
use App\Support\Upload;
use DomainException;
use RuntimeException;

// Fotografia do problema de uma marcação (RF11). Exige sessão em todos os pedidos.
// GET  /problem-photo/{bookingId}            a imagem, só para o cliente e o profissional da marcação
// GET  /problem-photo/{bookingId}?info=1     {"has_photo": true|false}
// POST /problem-photo?booking_id={id}        o cliente envia a fotografia (multipart, campo "file")
// POST /problem-photo/{bookingId}            action "remove": o cliente apaga-a
final class ProblemPhotoController
{
    private const MAX_BYTES = 2097152; // 2 MB

    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private ProblemPhotoService $photos;

    public function __construct(ProblemPhotoGateway $gateway)
    {
        $this->photos = new ProblemPhotoService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        if ($id === null) {
            if ($method !== 'POST') {
                $this->notAllowed('POST');
                return;
            }

            $this->upload($actor);
            return;
        }

        if (!ctype_digit($id)) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        // Quem não faz parte da marcação recebe 404, para não revelar que ela existe
        $booking = $this->photos->bookingFor((int) $id, $actor);

        if ($booking === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->show((int) $id);
                return;

            case 'POST':
                $this->remove((int) $id, $booking, $actor);
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    private function show(int $bookingId): void
    {
        $path = $this->photos->path($bookingId);

        if (($_GET['info'] ?? null) === '1') {
            $this->send(200, ['has_photo' => $path !== null]);
            return;
        }

        if ($path === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        http_response_code(200);
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . (str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg'));
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }

    private function upload(int $actor): void
    {
        $bookingId = $_GET['booking_id'] ?? '';

        if (!is_string($bookingId) || !ctype_digit($bookingId)) {
            $this->send(422, ['errors' => ['booking_id must be a positive integer']]);
            return;
        }

        $booking = $this->photos->bookingFor((int) $bookingId, $actor);

        if ($booking === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        try {
            $file = Upload::receive('file', self::MAX_BYTES, self::MIMES);
            $this->photos->save((int) $bookingId, $booking, $actor, $file);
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

        $this->send(200, ['ok' => true, 'has_photo' => true]);
    }

    private function remove(int $bookingId, array $booking, int $actor): void
    {
        $body = Request::json(); // Dispatch já confirmou que há action

        if ($body['action'] !== 'remove') {
            $this->send(422, ['error' => 'INVALID_ACTION']);
            return;
        }

        try {
            $this->photos->remove($bookingId, $booking, $actor);
        } catch (ForbiddenException $e) {
            $this->send(403, ['error' => $e->getMessage()]);
            return;
        } catch (DomainException $e) {
            $this->send(422, ['error' => $e->getMessage()]);
            return;
        }

        $this->send(200, ['ok' => true, 'has_photo' => false]);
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
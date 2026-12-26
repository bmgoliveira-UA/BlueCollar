<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repository\CertificateGateway;
use App\Services\CertificateService;
use App\Support\Session;
use App\Support\Upload;
use DomainException;
use RuntimeException;

// Certificado profissional. Sempre com sessão: é um documento pessoal.
// POST /certificate             envia o próprio certificado (multipart, campo "file": PDF, JPEG ou PNG)
// GET  /certificate/{id}        o ficheiro, para o dono e para os administradores
// GET  /certificate/{id}?info=1 {"exists": true} ou 404, sem descarregar o ficheiro
final class CertificateController
{
    private const MAX_BYTES = 2097152; // 2 MB

    private const MIMES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    private CertificateService $certificates;

    public function __construct(CertificateGateway $gateway)
    {
        $this->certificates = new CertificateService($gateway);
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

        if ($method !== 'GET') {
            $this->notAllowed('GET');
            return;
        }

        $this->show($actor, (int) $id);
    }

    private function upload(int $actor): void
    {
        try {
            $file = Upload::receive('file', self::MAX_BYTES, self::MIMES);
            $this->certificates->upload($actor, $file);
        } catch (DomainException $e) {
            $this->send(422, ['error' => $e->getMessage()]);
            return;
        } catch (RuntimeException $e) {
            $this->send(500, ['error' => $e->getMessage()]);
            return;
        }

        $this->send(200, ['ok' => true, 'exists' => true]);
    }

    private function show(int $actor, int $professionalId): void
    {
        $path = $this->certificates->pathFor($actor, $professionalId);

        if ($path === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        if (($_GET['info'] ?? null) === '1') {
            $this->send(200, ['exists' => true]);
            return;
        }

        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream';

        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="certificado.' . $ext . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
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
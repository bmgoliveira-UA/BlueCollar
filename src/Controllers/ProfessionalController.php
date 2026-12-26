<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Professional;
use App\Repository\BannerGateway;
use App\Repository\ProfessionalGateway;
use App\Services\ForbiddenException;
use App\Services\ProfessionalService;
use App\Support\Request;
use App\Support\Session;
use App\Support\Storage;
use DomainException;

final class ProfessionalController
{
    private const STATUSES = ['pendente', 'aprovado', 'rejeitado'];

    private ProfessionalService $professionals;

    // Dispatch builds this with the gateway only, as with the other controllers
    public function __construct(ProfessionalGateway $gateway)
    {
        $this->professionals = new ProfessionalService($gateway);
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

    // /professional
    private function processCollectionRequest(string $method): void
    {
        switch ($method) {
            case 'GET':
                $status = $_GET['status'] ?? null;

                if ($status === null) {
                    $this->send(200, array_map(
                        fn(Professional $p) => $this->toArray($p),
                        $this->professionals->listApproved()
                    ));
                    return;
                }

                // Listing by status (to review pending profiles) is for administrators
                $actor = Session::userId();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
                    return;
                }

                if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
                    $this->send(422, ['errors' => ['status must be pendente, aprovado or rejeitado']]);
                    return;
                }

                try {
                    $list = $this->professionals->listByStatus($actor, $status);
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(200, array_map(fn(Professional $p) => $this->toArray($p), $list));
                return;

            case 'POST':
                $actor = Session::userId();

                if ($actor === null) {
                    $this->send(401, ['error' => 'UNAUTHENTICATED']);
                    return;
                }

                $data            = Request::json();
                $data['user_id'] ??= $actor; // by default the profile is for the logged-in user
                $errors          = $this->validate($data, true);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                if ((int) $data['user_id'] !== $actor && !$this->professionals->isAdmin($actor)) {
                    $this->send(403, ['error' => 'Só um administrador pode criar o perfil de outro utilizador.']);
                    return;
                }

                try {
                    $professional = $this->professionals->create(
                        (int) $data['user_id'],
                        (int) $data['trade_id'],
                        $data['city'],
                    );
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($professional));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /professional/{user_id}
    private function processUnitRequest(string $method, int $userId): void
    {
        $actor        = Session::userId();
        $professional = $this->professionals->findVisibleTo($userId, $actor);

        if ($professional === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($professional));
                return;

            case 'POST':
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

                    try {
                        $updated = $this->professionals->update($userId, $actor, $body);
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

                if ($action === 'emergency') {
                    if (!is_bool($body['emergency_available'] ?? null)) {
                        $this->send(422, ['errors' => ['emergency_available must be true or false']]);
                        return;
                    }

                    try {
                        $updated = $this->professionals->setEmergency($userId, $actor, $body['emergency_available']);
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

                if ($action === 'cancel') {
                    try {
                        $certificate = $this->professionals->cancel($userId, $actor);
                    } catch (ForbiddenException $e) {
                        $this->send(403, ['error' => $e->getMessage()]);
                        return;
                    } catch (DomainException $e) {
                        $this->send(422, ['error' => $e->getMessage()]);
                        return;
                    }

                    // O pedido já não existe: apaga-se também o certificado que tinha enviado
                    if ($certificate !== null) {
                        Storage::remove('certificates', $certificate);
                    }

                    $this->send(200, ['ok' => true, 'message' => 'pedido cancelado']);
                    return;
                }

                if ($action === 'approve' || $action === 'reject') {
                    try {
                        $decided = $action === 'approve'
                            ? $this->professionals->approve($userId, $actor)
                            : $this->professionals->reject($userId, $actor);
                    } catch (ForbiddenException $e) {
                        $this->send(403, ['error' => $e->getMessage()]);
                        return;
                    } catch (DomainException $e) {
                        $this->send(422, ['error' => $e->getMessage()]);
                        return;
                    }

                    $this->send(200, $this->toArray($decided));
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
            foreach (['user_id', 'trade_id', 'city'] as $field) {
                if (!isset($data[$field])) {
                    $errors[] = "$field is required";
                }
            }
        }

        if (array_key_exists('user_id', $data) && !$this->isId($data['user_id'])) {
            $errors[] = 'user_id must be a positive integer';
        }

        if (array_key_exists('trade_id', $data) && !$this->isId($data['trade_id'])) {
            $errors[] = 'trade_id must be a positive integer';
        }

        if (array_key_exists('city', $data)
            && (!is_string($data['city']) || trim($data['city']) === '' || mb_strlen(trim($data['city'])) > 100)
        ) {
            $errors[] = 'city must be a non-empty string with at most 100 characters';
        }

        if (array_key_exists('vat_exempt', $data) && !is_bool($data['vat_exempt'])) {
            $errors[] = 'vat_exempt must be true or false';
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

    private function toArray(Professional $p): array
    {
        // certificate_file is private, so it is never returned by the API
        return [
            'user_id'             => $p->userId,
            'trade_id'            => $p->tradeId,
            'city'                => $p->city,
            'verification_status' => $p->verificationStatus,
            'vat_exempt'          => $p->vatExempt,
            'emergency_available' => $p->emergencyAvailable,
            'has_banner'          => BannerGateway::locate($p->userId) !== null,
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
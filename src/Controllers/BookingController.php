<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Booking;
use App\Repository\BookingGateway;
use App\Repository\ProblemPhotoGateway;
use App\Services\BookingService;
use App\Services\ForbiddenException;
use App\Support\Request;
use App\Support\Session;
use App\Support\Time;
use DomainException;

final class BookingController
{
    private const ACTIONS = ['cancel', 'accept', 'refuse', 'complete'];

    private BookingService $bookings;

    public function __construct(BookingGateway $gateway)
    {
        $this->bookings = new BookingService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        // Every booking endpoint needs a logged-in user. Tokens will replace this for the APK.
        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        if ($id === null) {
            $this->processCollectionRequest($method, $actor);
            return;
        }

        if (!ctype_digit($id)) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        $this->processUnitRequest($method, (int) $id, $actor);
    }

    // /booking
    private function processCollectionRequest(string $method, int $actor): void
    {
        switch ($method) {
            case 'GET':
                $this->send(200, array_map(
                    fn(Booking $b) => $this->toArray($b),
                    $this->bookings->listFor($actor)
                ));
                return;

            case 'POST':
                $data   = Request::json();
                $errors = $this->validateCreate($data);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                try {
                    $booking = $this->bookings->create(
                        $actor,
                        (int) $data['timeslot_id'],
                        trim($data['description']),
                    );
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($booking));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /booking/{id}
    private function processUnitRequest(string $method, int $id, int $actor): void
    {
        // Strangers get 404, so the existence of a booking is not revealed
        if ($this->bookings->findFor($id, $actor) === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($this->bookings->findFor($id, $actor)));
                return;

            case 'POST':
                $body   = Request::json(); // Dispatch already checked that 'action' exists
                $action = $body['action'];

                if (!in_array($action, self::ACTIONS, true)) {
                    $this->send(422, ['error' => 'INVALID_ACTION']);
                    return;
                }

                if (isset($body['reason']) && (!is_string($body['reason']) || mb_strlen($body['reason']) > 255)) {
                    $this->send(422, ['errors' => ['reason must be text with at most 255 characters']]);
                    return;
                }

                if (isset($body['net_amount']) && !$this->isAmount($body['net_amount'])) {
                    $this->send(422, ['errors' => ['net_amount must be a positive number with at most 2 decimals']]);
                    return;
                }

                try {
                    $updated = match ($action) {
                        'cancel'   => $this->bookings->cancel($id, $actor, $body['reason'] ?? null),
                        'accept'   => $this->bookings->accept($id, $actor),
                        'refuse'   => $this->bookings->refuse($id, $actor),
                        'complete' => $this->bookings->complete(
                            $id,
                            $actor,
                            isset($body['net_amount']) ? number_format((float) $body['net_amount'], 2, '.', '') : null
                        ),
                    };
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => 'FORBIDDEN', 'message' => $e->getMessage()]);
                    return;
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(200, $this->toArray($updated));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    private function validateCreate(array $data): array
    {
        $errors = [];

        if (!$this->isId($data['timeslot_id'] ?? null)) {
            $errors[] = 'timeslot_id must be a positive integer';
        }

        if (!is_string($data['description'] ?? null) || trim($data['description']) === '') {
            $errors[] = 'description is required';
        } elseif (mb_strlen(trim($data['description'])) > 1000) {
            $errors[] = 'description must have at most 1000 characters';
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

    private function toArray(Booking $b): array
    {
        return [
            'id'              => $b->id,
            'client_id'       => $b->clientId,
            'professional_id' => $b->professionalId,
            'timeslot_id'     => $b->timeslotId,
            'status'          => $b->status,
            'description'     => $b->description,
            'starts_at'       => $this->local($b->startsAt),
            'ends_at'         => $this->local($b->endsAt),
            'cancelled_at'    => $this->local($b->cancelledAt),
            'cancel_reason'   => $b->cancelReason,
            'has_photo'       => ProblemPhotoGateway::locate($b->id) !== null,
        ];
    }

    private function local(?string $utc): ?string
    {
        return $utc === null ? null : Time::toLocal($utc);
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

        private function isAmount(mixed $value): bool
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            return false;
        }

        return preg_match('/^\d{1,8}(\.\d{1,2})?$/', (string) $value) === 1 && (float) $value > 0;
    }
}
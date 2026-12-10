<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Quote;
use App\Repository\QuoteGateway;
use App\Services\ForbiddenException;
use App\Services\QuoteService;
use App\Support\Request;
use App\Support\Session;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Exception;

final class QuoteController
{
    private QuoteService $quotes;

    // Dispatch builds this with the gateway only, as with the other controllers
    public function __construct(QuoteGateway $gateway)
    {
        $this->quotes = new QuoteService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        // Every quote route needs a login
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

    // /quote
    private function processCollectionRequest(string $method, int $actor): void
    {
        switch ($method) {
            case 'GET':
                $this->send(200, array_map(
                    fn(Quote $q) => $this->toArray($q),
                    $this->quotes->listFor($actor)
                ));
                return;

            case 'POST':
                $data   = Request::json();
                $errors = $this->validateNew($data);

                if ($errors !== []) {
                    $this->send(422, ['errors' => $errors]);
                    return;
                }

                try {
                    $quote = $this->quotes->create(
                        $actor,
                        (int) $data['client_id'],
                        trim($data['description']),
                        $this->amountOrNull($data['amount']),
                        (int) $data['booking_id'],
                        isset($data['valid_until']) ? $this->utcOrNull($data['valid_until']) : null,
                    );
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => $e->getMessage()]);
                    return;
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(201, $this->toArray($quote));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    // /quote/{id}
    private function processUnitRequest(string $method, int $quoteId, int $actor): void
    {
        // A stranger gets 404, as if the quote did not exist
        $quote = $this->quotes->findVisibleTo($quoteId, $actor);

        if ($quote === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($quote));
                return;

            case 'POST':
                $body   = Request::json(); // Dispatch already checked that 'action' exists
                $action = $body['action'] ?? null;

                if ($action !== 'accept' && $action !== 'reject') {
                    $this->send(422, ['error' => 'INVALID_ACTION']);
                    return;
                }

                try {
                    $answered = $action === 'accept'
                        ? $this->quotes->accept($quoteId, $actor)
                        : $this->quotes->reject($quoteId, $actor);
                } catch (ForbiddenException $e) {
                    $this->send(403, ['error' => $e->getMessage()]);
                    return;
                } catch (DomainException $e) {
                    $this->send(422, ['error' => $e->getMessage()]);
                    return;
                }

                $this->send(200, $this->toArray($answered));
                return;

            default:
                $this->notAllowed('GET, POST');
        }
    }

    private function validateNew(array $data): array
    {
        $errors = [];

        foreach (['client_id', 'description', 'amount', 'booking_id'] as $field) {
            if (!isset($data[$field])) {
                $errors[] = "$field is required";
            }
        }

        if (isset($data['client_id']) && !$this->isId($data['client_id'])) {
            $errors[] = 'client_id must be a positive integer';
        }

        if (isset($data['description'])
            && (!is_string($data['description']) || trim($data['description']) === ''
                || mb_strlen(trim($data['description'])) > 1000)
        ) {
            $errors[] = 'description must be a non-empty string with at most 1000 characters';
        }

        if (isset($data['amount']) && $this->amountOrNull($data['amount']) === null) {
            $errors[] = 'amount must be a positive number with at most 2 decimals';
        }

        if (isset($data['booking_id']) && !$this->isId($data['booking_id'])) {
            $errors[] = 'booking_id must be a positive integer';
        }

        if (isset($data['valid_until']) && $this->utcOrNull($data['valid_until']) === null) {
            $errors[] = 'valid_until must be a date and time like 2026-12-31T18:00:00Z';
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

    // "45.5", 45.5 or 45 become "45.50"; zero, negatives, text and 3 decimals become null
    private function amountOrNull(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $text = (string) $value;
        } elseif (is_string($value)) {
            $text = trim($value);
        } else {
            return null;
        }

        if (preg_match('/^\d{1,8}(\.\d{1,2})?$/', $text) !== 1) {
            return null;
        }

        $cents = (int) round(((float) $text) * 100);

        return $cents < 1 ? null : sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    // "2026-12-31T18:00:00Z" or with an offset becomes UTC "2026-12-31 18:00:00"; no zone means UTC
    private function utcOrNull(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $text = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:?\d{2})?$/', $text) !== 1) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($text, new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    // Dates are stored in UTC and leave the API as ISO 8601
    private function iso(?string $utc): ?string
    {
        return $utc === null
            ? null
            : (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->format('c');
    }

    private function toArray(Quote $q): array
    {
        return [
            'id'              => $q->id,
            'professional_id' => $q->professionalId,
            'client_id'       => $q->clientId,
            'booking_id'      => $q->bookingId,
            'description'     => $q->description,
            'amount'          => $q->amount,
            'status'          => $q->status,
            'valid_until'     => $this->iso($q->validUntil),
            'created_at'      => $this->iso($q->createdAt),
            'responded_at'    => $this->iso($q->respondedAt),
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
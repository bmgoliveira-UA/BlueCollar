<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\CompletedJob;
use App\Repository\CompletedJobGateway;
use App\Services\CompletedJobService;
use App\Services\ForbiddenException;
use App\Support\Request;
use App\Support\Session;
use App\Support\Time;
use DomainException;

final class CompletedJobController
{
    private CompletedJobService $jobs;

    public function __construct(CompletedJobGateway $gateway)
    {
        $this->jobs = new CompletedJobService($gateway);
    }

    public function processRequest(string $method, ?string $id): void
    {
        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        if ($id === null) {
            if ($method !== 'GET') {
                $this->notAllowed('GET');
                return;
            }

            $this->send(200, array_map(
                fn(CompletedJob $j) => $this->toArray($j),
                $this->jobs->listFor($actor)
            ));
            return;
        }

        if (!ctype_digit($id)) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        $job = $this->jobs->findFor((int) $id, $actor);

        if ($job === null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->toArray($job));
                return;

            case 'POST':
                $body = Request::json(); // Dispatch already checked that 'action' exists

                if ($body['action'] !== 'set_invoice') {
                    $this->send(422, ['error' => 'INVALID_ACTION']);
                    return;
                }

                $ref = $body['invoice_reference'] ?? null;

                if (!is_string($ref) || trim($ref) === '' || mb_strlen(trim($ref)) > 50) {
                    $this->send(422, ['errors' => ['invoice_reference must be text with at most 50 characters']]);
                    return;
                }

                try {
                    $updated = $this->jobs->setInvoiceReference($job->id, $actor, trim($ref));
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

    // Both parties to the transaction see the full fiscal record
    private function toArray(CompletedJob $j): array
    {
        return [
            'id'                   => $j->id,
            'booking_id'           => $j->bookingId,
            'quote_id'             => $j->quoteId,
            'professional_id'      => $j->professionalId,
            'client_id'            => $j->clientId,
            'trade'                => $j->trade,
            'description'          => $j->description,
            'net_amount'           => $j->netAmount,
            'vat_rate'             => $j->vatRate,
            'vat_amount'           => $j->vatAmount,
            'total_amount'         => $j->totalAmount,
            'professional_nif'     => $j->professionalNif,
            'professional_name'    => $j->professionalName,
            'professional_address' => $j->professionalAddress,
            'client_nif'           => $j->clientNif,
            'client_name'          => $j->clientName,
            'client_address'       => $j->clientAddress,
            'started_at'           => $j->startedAt === null ? null : Time::toLocal($j->startedAt),
            'completed_at'         => Time::toLocal($j->completedAt),
            'invoice_reference'    => $j->invoiceReference,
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
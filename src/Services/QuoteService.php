<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Quote;
use App\Repository\QuoteGateway;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class QuoteService
{
    // A quote is sent for a booking the professional already accepted, and only answered while it stays so
    private const BOOKING_STATUS = 'aceite';

    public function __construct(private QuoteGateway $quotes) {}

    /** @return Quote[] */
    public function listFor(int $userId): array
    {
        return array_map(
            fn(Quote $q) => $this->withEffectiveStatus($q),
            $this->quotes->findForUser($userId)
        );
    }

    // Only the professional who sent it and the client who received it can see a quote
    public function findVisibleTo(int $quoteId, int $userId): ?Quote
    {
        $quote = $this->quotes->find($quoteId);

        if ($quote === null || ($quote->clientId !== $userId && $quote->professionalId !== $userId)) {
            return null;
        }

        return $this->withEffectiveStatus($quote);
    }

    // $amount is already normalised ("45.50") and $validUntil is UTC ("Y-m-d H:i:s") or null
    public function create(
        int $actorId,
        int $clientId,
        string $description,
        string $amount,
        int $bookingId,
        ?string $validUntil,
    ): Quote {
        if ($this->quotes->professionalStatus($actorId) !== 'aprovado') {
            throw new ForbiddenException('Só um profissional aprovado pode enviar orçamentos.');
        }

        if ($clientId === $actorId) {
            throw new DomainException('Não pode enviar um orçamento a si próprio.');
        }

        if (!$this->quotes->activeUserExists($clientId)) {
            throw new DomainException('Cliente inexistente.');
        }

        if ($validUntil !== null && $validUntil <= gmdate('Y-m-d H:i:s')) {
            throw new DomainException('A validade do orçamento tem de estar no futuro.');
        }

        $id = $this->quotes->transaction(function () use ($actorId, $clientId, $description, $amount, $bookingId, $validUntil): int {
            $booking = $this->quotes->lockBooking($bookingId);

            // One message for "does not exist" and "is not yours", so ids cannot be probed
            if ($booking === null
                || (int) $booking['professional_id'] !== $actorId
                || (int) $booking['client_id'] !== $clientId
            ) {
                throw new DomainException('Marcação inexistente ou que não é deste profissional e cliente.');
            }

            if ($booking['status'] !== self::BOOKING_STATUS) {
                throw new DomainException('Só pode enviar um orçamento para uma marcação já aceite.');
            }

            if ($this->quotes->hasLiveQuote($bookingId)) {
                throw new DomainException('Esta marcação já tem um orçamento ativo.');
            }

            return $this->quotes->create($actorId, $clientId, $bookingId, $description, $amount, $validUntil);
        });

        return $this->get($id);
    }

    public function accept(int $quoteId, int $actorId): Quote
    {
        return $this->respond($quoteId, $actorId, 'aceite');
    }

    public function reject(int $quoteId, int $actorId): Quote
    {
        return $this->respond($quoteId, $actorId, 'recusado');
    }

    // Only the client answers, only once, and only while the quote is still valid
    private function respond(int $quoteId, int $actorId, string $to): Quote
    {
        $quote = $this->get($quoteId);

        if ($quote->clientId !== $actorId) {
            throw new ForbiddenException('Só o cliente pode responder a este orçamento.');
        }

        if ($quote->status === 'expirado') {
            throw new DomainException('Este orçamento expirou.');
        }

        if ($quote->status !== 'enviado') {
            throw new DomainException('Este orçamento já foi respondido.');
        }

        $this->quotes->transaction(function () use ($quote, $to): void {
            // Accepting a quote for a booking that was cancelled or completed makes no sense
            if ($to === 'aceite' && $quote->bookingId !== null) {
                $booking = $this->quotes->lockBooking($quote->bookingId);

                if ($booking === null || $booking['status'] !== self::BOOKING_STATUS) {
                    throw new DomainException('A marcação deste orçamento já não está ativa.');
                }
            }

            // The UPDATE checks the status and the validity again, so a late answer changes nothing
            if ($this->quotes->respond($quote->id, $to, gmdate('Y-m-d H:i:s')) !== 1) {
                throw new DomainException('Este orçamento já não está disponível.');
            }
        });

        return $this->get($quoteId);
    }

    private function get(int $quoteId): Quote
    {
        $quote = $this->quotes->find($quoteId)
            ?? throw new DomainException('Orçamento não encontrado.');

        return $this->withEffectiveStatus($quote);
    }

    // Nothing stores 'expirado': a sent quote past valid_until is shown as expired
    private function withEffectiveStatus(Quote $q): Quote
    {
        if ($q->status !== 'enviado' || $q->validUntil === null) {
            return $q;
        }

        $utc      = new DateTimeZone('UTC');
        $deadline = new DateTimeImmutable($q->validUntil, $utc);

        if ($deadline > new DateTimeImmutable('now', $utc)) {
            return $q;
        }

        return new Quote(
            $q->id,
            $q->professionalId,
            $q->clientId,
            $q->bookingId,
            $q->description,
            $q->amount,
            'expirado',
            $q->validUntil,
            $q->createdAt,
            $q->respondedAt,
        );
    }
}
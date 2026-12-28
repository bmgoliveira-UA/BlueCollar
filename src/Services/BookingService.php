<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Booking;
use App\Repository\BookingGateway;
use DomainException;

final class BookingService
{
    public function __construct(private BookingGateway $bookings) {}

    /** @return Booking[] */
    public function listFor(int $userId): array
    {
        return $this->bookings->findForUser($userId);
    }

    // Null if the user is neither the client nor the professional, so the controller answers 404
    public function findFor(int $id, int $userId): ?Booking
    {
        $booking = $this->bookings->find($id);

        if ($booking === null || ($booking->clientId !== $userId && $booking->professionalId !== $userId)) {
            return null;
        }

        return $booking;
    }

    // $clientId is always the logged-in user, passed in by the controller, never read from the body
    public function create(int $clientId, int $timeslotId, string $description): Booking
    {
        $professionalId = $this->bookings->slotOwner($timeslotId)
            ?? throw new DomainException('Horário não encontrado.');

        // Under the agenda lock the slot cannot be booked, blocked, moved or deleted by another request
        $id = $this->bookings->withAgendaLock($professionalId, function () use ($clientId, $timeslotId, $description): int {
            $slot = $this->bookings->lockSlot($timeslotId)
                ?? throw new DomainException('Horário não encontrado.');

            if ($slot['verification_status'] !== 'aprovado') {
                throw new DomainException('Este profissional ainda não foi validado.');
            }
            if ($slot['type'] !== 'disponivel') {
                throw new DomainException('Este horário não está disponível.');
            }
            // Both values are UTC strings in the same format, so they compare as text
            if ($slot['starts_at'] <= gmdate('Y-m-d H:i:s')) {
                throw new DomainException('Este horário já passou.');
            }
            if ((int) $slot['professional_id'] === $clientId) {
                throw new DomainException('Não pode marcar um serviço seu.');
            }
            if ($this->bookings->hasLiveBooking($timeslotId)) {
                throw new DomainException('Este horário já tem uma marcação.');
            }

            return $this->bookings->create(
                $clientId,
                (int) $slot['professional_id'],
                $timeslotId,
                $description,
                $slot['starts_at'],
                $slot['ends_at'],
            );
        });

        return $this->get($id);
    }

    public function cancel(int $id, int $actorId, ?string $reason): Booking
    {
        $booking = $this->get($id);

        if ($booking->clientId !== $actorId) {
            throw new ForbiddenException('Só o cliente pode cancelar esta marcação.');
        }
        if (!in_array($booking->status, ['pendente', 'aceite'], true)) {
            throw new DomainException('Esta marcação já não pode ser cancelada.');
        }

        $this->guardChange($this->bookings->cancel($id, $booking->status, $actorId, $reason));

        return $this->get($id);
    }

    public function accept(int $id, int $actorId): Booking
    {
        return $this->professionalMove($id, $actorId, 'pendente', 'aceite');
    }

    public function refuse(int $id, int $actorId): Booking
    {
        return $this->professionalMove($id, $actorId, 'pendente', 'recusada');
    }

    private const VAT_RATE = 23; // taxa normal de IVA no continente

public function complete(int $id, int $actorId, ?string $netAmount): Booking
{
    $booking = $this->get($id);

    if ($booking->professionalId !== $actorId) {
        throw new ForbiddenException('Só o profissional pode alterar esta marcação.');
    }
    if ($booking->status !== 'aceite') {
        throw new DomainException('Esta marcação não pode passar de aceite a concluida.');
    }
    // Um serviço só se conclui depois de começar. As duas datas estão em UTC, no mesmo formato.
    if ($booking->startsAt !== null && $booking->startsAt > gmdate('Y-m-d H:i:s')) {
        throw new DomainException('Só pode concluir o serviço depois da hora marcada.');
    }

    // Status change and fiscal record succeed together or not at all
    $this->bookings->transaction(function () use ($id, $netAmount): void {
        $this->guardChange($this->bookings->setStatus($id, 'aceite', 'concluida'));

        $src = $this->bookings->snapshotSource($id)
            ?? throw new DomainException('Marcação não encontrada.');

        $pNif  = trim((string) $src['p_nif']);
        $pAddr = $this->address($src['p_addr'], $src['p_pc'], $src['p_city']);

        if ($pNif === '' || $pAddr === '') {
            throw new DomainException('Preencha o NIF e a morada de faturação antes de concluir.');
        }

        // An accepted quote decides the amount; otherwise the professional states it
        $quote = $this->bookings->acceptedQuote($id);
        $net   = $quote['amount'] ?? $netAmount
            ?? throw new DomainException('Indique o valor do serviço (net_amount) ou aceite um orçamento.');

        $netCents = $this->toCents($net);
        $rate     = ((bool) $src['vat_exempt']) ? 0 : self::VAT_RATE;
        $vatCents = intdiv($netCents * $rate + 50, 100);

        $this->bookings->createCompletedJob([
            'booking_id'           => $id,
            'quote_id'             => $quote['id'] ?? null,
            'professional_id'      => $this->bookings->find($id)->professionalId,
            'client_id'            => $this->bookings->find($id)->clientId,
            'trade'                => $src['trade'],
            'description'          => $src['description'],
            'net_amount'           => $this->fromCents($netCents),
            'vat_rate'             => sprintf('%d.00', $rate),
            'vat_amount'           => $this->fromCents($vatCents),
            'total_amount'         => $this->fromCents($netCents + $vatCents),
            'professional_nif'     => $pNif,
            'professional_name'    => $src['p_legal'] ?: $src['p_name'],
            'professional_address' => $pAddr,
            'client_nif'           => $src['c_nif'] ?: null,
            'client_name'          => $src['c_legal'] ?: $src['c_name'],
            'client_address'       => $this->address($src['c_addr'], $src['c_pc'], $src['c_city']) ?: null,
            'started_at'           => $src['starts_at'],
            'completed_at'         => gmdate('Y-m-d H:i:s'),
        ]);
    });

    return $this->get($id);
}

private function address(?string $street, ?string $postalCode, ?string $city): string
{
    $place = trim(($postalCode ?? '') . ' ' . ($city ?? ''));

    return implode(', ', array_filter([trim((string) $street), $place], fn($p) => $p !== ''));
}

// "45.50" -> 4550. Money never goes through float.
private function toCents(string $amount): int
{
    [$int, $dec] = array_pad(explode('.', $amount, 2), 2, '');

    return (int) $int * 100 + (int) str_pad(substr($dec, 0, 2), 2, '0');
}

private function fromCents(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

    private function professionalMove(int $id, int $actorId, string $from, string $to): Booking
    {
        $booking = $this->get($id);

        if ($booking->professionalId !== $actorId) {
            throw new ForbiddenException('Só o profissional pode alterar esta marcação.');
        }
        if ($booking->status !== $from) {
            throw new DomainException("Esta marcação não pode passar de $from a $to.");
        }

        $this->guardChange($this->bookings->setStatus($id, $from, $to));

        return $this->get($id);
    }

    // 0 rows means the status changed between our read and our write
    private function guardChange(int $rows): void
    {
        if ($rows !== 1) {
            throw new DomainException('A marcação foi alterada entretanto. Tente novamente.');
        }
    }

    private function get(int $id): Booking
    {
        return $this->bookings->find($id)
            ?? throw new DomainException('Marcação não encontrada.');
    }
}
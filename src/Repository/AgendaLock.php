<?php
declare(strict_types=1);

namespace App\Repository;

use Throwable;

// One lock per agenda. Whatever writes to a professional's time slots, or books one, goes through here,
// so a "check, then write" cannot be interrupted by another request for the same professional.
// Used by the three gateways that write to the agenda; each one has its own $this->pdo.
trait AgendaLock
{
    public function withAgendaLock(int $professionalId, callable $work): mixed
    {
        $this->pdo->beginTransaction();

        try {
            // Must be the first statement: what $work reads afterwards already includes
            // everything the previous holder of the lock saved
            $stmt = $this->pdo->prepare('SELECT user_id FROM professionals WHERE user_id = :id FOR UPDATE');
            $stmt->execute(['id' => $professionalId]);
            $stmt->closeCursor();

            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
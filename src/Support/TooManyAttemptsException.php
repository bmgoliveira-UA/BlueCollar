<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

// Too many failed logins for one account. The controller answers 429 and tells how long to wait.
final class TooManyAttemptsException extends DomainException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Demasiadas tentativas de início de sessão.');
    }
}
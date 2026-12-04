<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

// A permission error, not a data error. The controller answers 403 for it.
final class ForbiddenException extends DomainException {}
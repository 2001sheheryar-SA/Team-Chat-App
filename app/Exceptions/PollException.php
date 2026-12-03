<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class PollException extends RuntimeException
{
    public static function notEditable(string $status): self
    {
        return new self("Poll cannot be modified while in '{$status}' status.", 409);
    }

    public static function notConfigured(): self
    {
        return new self('Poll must be configured before it can be scheduled.', 409);
    }

    public static function invalidTransition(string $from, string $to): self
    {
        return new self("Cannot move poll from '{$from}' to '{$to}'.", 409);
    }
}

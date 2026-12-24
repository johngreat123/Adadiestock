<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business rule was broken (insufficient stock, goods line quantities,
 * category has products …). Rendered as the standard error envelope with a
 * machine-readable code the frontend can switch on.
 */
class BusinessRuleException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 409,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }
}

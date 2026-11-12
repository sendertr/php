<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 409 with error code `idempotency_key_reused`: the Idempotency-Key was already
 * used within the last 24 hours with a different request body.
 */
class IdempotencyKeyReusedException extends ConflictException
{
    public const string ERROR_CODE = 'idempotency_key_reused';
}

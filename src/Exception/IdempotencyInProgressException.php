<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 409 with error code `idempotency_in_progress`: a request with the same
 * Idempotency-Key is still being processed. With retries enabled the SDK
 * retries it (same key, so no duplicate is created); otherwise repeat the call
 * a few seconds later with the same key.
 */
class IdempotencyInProgressException extends ConflictException
{
    public const string ERROR_CODE = 'idempotency_in_progress';
}

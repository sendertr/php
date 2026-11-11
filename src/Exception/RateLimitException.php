<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 429 Too Many Requests.
 */
class RateLimitException extends SenderTRException
{
    /**
     * @param int|null $retryAfter seconds to wait: the `retry_after` field of the error body, or the Retry-After header
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        public readonly ?int $retryAfter = null,
        ?string $errorCode = null,
        ?int $httpStatus = 429,
        ?string $requestId = null,
        array $details = [],
    ) {
        parent::__construct($message, $errorCode, $httpStatus, $requestId, null, $details);
    }
}

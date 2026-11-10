<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 429 Too Many Requests.
 */
class RateLimitException extends SenderTRException
{
    /**
     * @param int|null $retryAfter seconds to wait, from the `retry_after` field of the error envelope
     */
    public function __construct(
        string $message,
        public readonly ?int $retryAfter = null,
        ?string $errorCode = null,
        ?int $httpStatus = 429,
        ?string $requestId = null,
    ) {
        parent::__construct($message, $errorCode, $httpStatus, $requestId);
    }
}

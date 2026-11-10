<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * Base class of every SenderTR API and client-side error.
 *
 * It is also thrown as-is for HTTP error statuses that have no dedicated
 * subclass (for example 400 or 405).
 *
 * Exceptions never carry request headers, request objects or API keys, and
 * their stack traces carry no function arguments.
 */
class SenderTRException extends \RuntimeException implements ExceptionInterface
{
    use RemovesTraceArguments;

    /**
     * @param string|null $errorCode  the machine-readable `error` field of the API error envelope
     * @param int|null    $httpStatus the HTTP status code, or null for client-side errors
     * @param string|null $requestId  the X-Request-Id response header
     */
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $requestId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
        $this->removeTraceArguments();
    }
}

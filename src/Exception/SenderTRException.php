<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * Base class of every SenderTR API and client-side error.
 *
 * It is also thrown as-is for HTTP error statuses that have no dedicated
 * subclass (for example 400 or 405).
 *
 * `details` holds the error body's code-specific fields (everything except
 * `error`, `message`, `errors` and `retry_after`), as the API returns them.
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
     * @param string|null          $requestId  the X-Request-Id response header
     * @param array<string, mixed> $details    the other fields of the API error body, for example
     *                                         `required_ability`, `allowed_domains`, `balance`, `limit`
     */
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $requestId = null,
        ?\Throwable $previous = null,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
        $this->removeTraceArguments();
    }
}

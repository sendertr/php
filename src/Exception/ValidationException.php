<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 422 Unprocessable Entity, with the per-field errors of the API error envelope.
 */
class ValidationException extends SenderTRException
{
    /**
     * @param array<string, list<string>> $errors field name => messages
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        ?string $errorCode = null,
        ?int $httpStatus = 422,
        ?string $requestId = null,
        array $details = [],
    ) {
        parent::__construct($message, $errorCode, $httpStatus, $requestId, null, $details);
    }

    /**
     * @return list<string>
     */
    public function errorsFor(string $field): array
    {
        return $this->errors[$field] ?? [];
    }
}

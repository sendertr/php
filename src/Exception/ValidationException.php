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
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        ?string $errorCode = null,
        ?int $httpStatus = 422,
        ?string $requestId = null,
    ) {
        parent::__construct($message, $errorCode, $httpStatus, $requestId);
    }

    /**
     * @return list<string>
     */
    public function errorsFor(string $field): array
    {
        return $this->errors[$field] ?? [];
    }
}

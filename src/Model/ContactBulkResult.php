<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The response of POST /contacts/bulk (the `ContactBulkResult` schema).
 */
final readonly class ContactBulkResult
{
    /**
     * @param list<ContactBulkError> $errors
     * @param array<string, mixed>   $raw    the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $created = null,
        public ?int $updated = null,
        public ?int $failed = null,
        public array $errors = [],
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            created: Data::int($data, 'created'),
            updated: Data::int($data, 'updated'),
            failed: Data::int($data, 'failed'),
            errors: Data::objects($data, 'errors', ContactBulkError::fromArray(...)),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

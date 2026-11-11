<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A contact rejected by POST /contacts/bulk (`ContactBulkResult.errors[]`).
 */
final readonly class ContactBulkError
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $index = null,
        public ?string $email = null,
        public ?string $error = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            index: Data::int($data, 'index'),
            email: Data::string($data, 'email'),
            error: Data::string($data, 'error'),
            raw: Data::stringKeys($data),
        );
    }
}

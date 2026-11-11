<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A list a contact belongs to (the `ListRef` schema).
 */
final readonly class ListRef
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $id = null,
        public ?string $name = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::int($data, 'id'),
            name: Data::string($data, 'name'),
            raw: Data::stringKeys($data),
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A segment (the `Segment` schema). $rules is returned only by GET /segments/{id}.
 */
final readonly class Segment
{
    /**
     * @param array<mixed>|null    $rules
     * @param array<string, mixed> $raw   the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $id = null,
        public ?string $name = null,
        public ?int $estimatedCount = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
        public ?array $rules = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            id: Data::int($data, 'id'),
            name: Data::string($data, 'name'),
            estimatedCount: Data::int($data, 'estimated_count'),
            createdAt: Data::dateTime($data, 'created_at'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            rules: Data::array($data, 'rules'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

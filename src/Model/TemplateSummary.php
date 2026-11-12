<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * An item of GET /templates (the `TemplateSummary` schema).
 */
final readonly class TemplateSummary
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $key = null,
        public ?string $name = null,
        public ?int $activeVersion = null,
        public ?\DateTimeImmutable $updatedAt = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: Data::string($data, 'key'),
            name: Data::string($data, 'name'),
            activeVersion: Data::int($data, 'active_version'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            raw: Data::stringKeys($data),
        );
    }
}

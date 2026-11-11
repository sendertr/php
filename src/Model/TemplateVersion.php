<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * One version of a template (`Template.versions[]`).
 */
final readonly class TemplateVersion
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $version = null,
        public ?string $subject = null,
        public ?\DateTimeImmutable $createdAt = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            version: Data::int($data, 'version'),
            subject: Data::string($data, 'subject'),
            createdAt: Data::dateTime($data, 'created_at'),
            raw: Data::stringKeys($data),
        );
    }
}

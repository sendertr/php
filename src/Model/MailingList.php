<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A contact list (the `MailingList` schema).
 */
final readonly class MailingList
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $id = null,
        public ?string $name = null,
        public ?string $description = null,
        public ?bool $isTacirList = null,
        public ?int $memberCount = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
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
            description: Data::string($data, 'description'),
            isTacirList: Data::bool($data, 'is_tacir_list'),
            memberCount: Data::int($data, 'member_count'),
            createdAt: Data::dateTime($data, 'created_at'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

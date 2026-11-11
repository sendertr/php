<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * An address on the account's suppression list (the `Suppression` schema). $reason
 * is one of the SenderTR\Enum\SuppressionReason values.
 */
final readonly class Suppression
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $email = null,
        public ?string $reason = null,
        public ?string $reasonLabel = null,
        public ?bool $blocksTransactional = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $expiresAt = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            email: Data::string($data, 'email'),
            reason: Data::string($data, 'reason'),
            reasonLabel: Data::string($data, 'reason_label'),
            blocksTransactional: Data::bool($data, 'blocks_transactional'),
            createdAt: Data::dateTime($data, 'created_at'),
            expiresAt: Data::dateTime($data, 'expires_at'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

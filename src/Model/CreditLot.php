<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * One credit package of the account (`Account.credits.lots[]`). $grantedAt is a
 * d.m.Y string, as the API returns it.
 */
final readonly class CreditLot
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $source = null,
        public ?int $credits = null,
        public ?int $remaining = null,
        public ?string $grantedAt = null,
        public ?\DateTimeImmutable $expiresAt = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            source: Data::string($data, 'source'),
            credits: Data::int($data, 'credits'),
            remaining: Data::int($data, 'remaining'),
            grantedAt: Data::string($data, 'granted_at'),
            expiresAt: Data::dateTime($data, 'expires_at'),
            raw: Data::stringKeys($data),
        );
    }
}

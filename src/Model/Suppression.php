<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * An address on the account's suppression list (the `Suppression` schema).
 * $reason is one of the SenderTR\Enum\SuppressionReason values, $source one
 * of SenderTR\Enum\SuppressionSource; $sourceStream is `marketing` or
 * `transactional` (the message type a complaint came from).
 */
final readonly class Suppression
{
    /**
     * @param bool|null            $created for POST /suppressions: true when the address was suppressed now (201), false when
     *                                      it was already suppressed and the existing entry was returned (200)
     * @param array<string, mixed> $raw     the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $email = null,
        public ?string $reason = null,
        public ?string $reasonLabel = null,
        public ?bool $blocksTransactional = null,
        public ?string $source = null,
        public ?string $sourceLabel = null,
        public ?string $sourceStream = null,
        public ?int $sourceCampaignId = null,
        public ?string $note = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $expiresAt = null,
        public ?bool $created = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null, ?bool $created = null): self
    {
        return new self(
            email: Data::string($data, 'email'),
            reason: Data::string($data, 'reason'),
            reasonLabel: Data::string($data, 'reason_label'),
            blocksTransactional: Data::bool($data, 'blocks_transactional'),
            source: Data::string($data, 'source'),
            sourceLabel: Data::string($data, 'source_label'),
            sourceStream: Data::string($data, 'source_stream'),
            sourceCampaignId: Data::int($data, 'source_campaign_id'),
            note: Data::string($data, 'note'),
            createdAt: Data::dateTime($data, 'created_at'),
            expiresAt: Data::dateTime($data, 'expires_at'),
            created: $created,
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A request to remove an address from the suppression list (the `RemovalRequest`
 * schema). $status is one of the SenderTR\Enum\RemovalRequestStatus values.
 */
final readonly class RemovalRequest
{
    /**
     * @param bool|null            $created           for POST /suppressions/removal-requests: true when a new request was created
     *                                                (201), false when the pending request for the address was returned (200)
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $id = null,
        public ?string $email = null,
        public ?string $status = null,
        public ?string $suppressionReason = null,
        public ?string $note = null,
        public ?string $decisionNote = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $decidedAt = null,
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
            id: Data::int($data, 'id'),
            email: Data::string($data, 'email'),
            status: Data::string($data, 'status'),
            suppressionReason: Data::string($data, 'suppression_reason'),
            note: Data::string($data, 'note'),
            decisionNote: Data::string($data, 'decision_note'),
            createdAt: Data::dateTime($data, 'created_at'),
            decidedAt: Data::dateTime($data, 'decided_at'),
            created: $created,
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

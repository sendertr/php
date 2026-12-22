<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Internal\Data;

/**
 * One recipient of a POST /send request (the `SendRecipient` schema).
 */
final readonly class SendRecipient
{
    /**
     * @param string|null          $role   `to`, `cc` or `bcc`
     * @param string|null          $status `queued`, `skipped` or `failed`
     * @param string|null          $reason why the recipient was skipped, or `queue_unavailable` when it failed
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public ?string $email,
        public ?string $role,
        public ?string $id,
        public ?string $messageId,
        public ?string $status,
        public ?string $reason = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            email: Data::string($data, 'email'),
            role: Data::string($data, 'role'),
            id: Data::string($data, 'id'),
            messageId: Data::string($data, 'message_id'),
            status: Data::string($data, 'status'),
            reason: Data::string($data, 'reason'),
            raw: Data::stringKeys($data),
        );
    }

    public function isSkipped(): bool
    {
        return $this->status === 'skipped';
    }

    /**
     * True when this copy could not be queued and was not sent.
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Internal\Data;
use SenderTR\Response\Warning;

/**
 * The response of POST /send (the `SendAccepted` schema).
 *
 * Every recipient (to, each cc, each bcc) becomes a separate message; their
 * ids are in $recipients. $id and $messageId belong to the To message.
 */
final readonly class SendResponse
{
    /**
     * @param list<SendRecipient> $recipients
     * @param array<string, mixed> $raw        the decoded response payload
     * @param bool                 $replayed   true when the API replayed an earlier response for the same Idempotency-Key
     * @param list<Warning>        $warnings   ignored fields and unapplied options; they do not stop the message
     */
    public function __construct(
        public ?bool $success,
        public ?string $id,
        public ?string $messageId,
        public ?string $status,
        public ?string $priority,
        public ?\DateTimeImmutable $expiresAt,
        public ?string $requestId = null,
        public array $raw = [],
        public ?\DateTimeImmutable $sendAt = null,
        public array $recipients = [],
        public bool $replayed = false,
        public array $warnings = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            success: Data::bool($data, 'success'),
            id: Data::string($data, 'id'),
            messageId: Data::string($data, 'message_id'),
            status: Data::string($data, 'status'),
            priority: Data::string($data, 'priority'),
            expiresAt: Data::dateTime($data, 'expires_at'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
            sendAt: Data::dateTime($data, 'send_at'),
            recipients: Data::objects($data, 'recipients', SendRecipient::fromArray(...)),
            replayed: $replayed,
            warnings: Warning::listFrom($data),
        );
    }

    /**
     * The cc/bcc copies that could not be queued and were not sent
     * (`status: failed`, `reason: queue_unavailable`). Retry them only for
     * those addresses, with a new Idempotency-Key: the key of this request
     * replays this response.
     *
     * @return list<SendRecipient>
     */
    public function failedRecipients(): array
    {
        return array_values(array_filter($this->recipients, static fn(SendRecipient $recipient): bool => $recipient->isFailed()));
    }
}

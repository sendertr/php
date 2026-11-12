<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Enum\MessageStatus;
use SenderTR\Internal\Data;

/**
 * A sent message and its event timeline (the `Message` schema). `events` is
 * filled by GET /messages/{id}; list items have no events.
 */
final readonly class Message
{
    /**
     * @param MessageStatus|null   $status    null when the API returns a value unknown to this SDK version (see $rawStatus)
     * @param list<string>         $tags
     * @param array<string, mixed> $metadata
     * @param list<MessageEvent>   $events
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public ?string $id,
        public ?string $messageId,
        public ?string $to,
        public ?string $subject,
        public ?MessageStatus $status,
        public ?string $rawStatus,
        public ?string $priority,
        public ?int $smtpCode,
        public ?string $smtpResponse,
        public ?string $bounceSide,
        public ?string $bounceReason,
        public ?string $bounceLabel,
        public array $tags,
        public array $metadata,
        public ?\DateTimeImmutable $sentAt,
        public ?\DateTimeImmutable $openedAt,
        public ?\DateTimeImmutable $clickedAt,
        public ?\DateTimeImmutable $expiresAt,
        public ?\DateTimeImmutable $createdAt,
        public array $events,
        public array $raw = [],
        public ?string $from = null,
        public ?string $error = null,
        public ?\DateTimeImmutable $sendAt = null,
        public ?string $requestId = null,
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        $status = Data::string($data, 'status');

        return new self(
            id: Data::string($data, 'id'),
            messageId: Data::string($data, 'message_id'),
            to: Data::string($data, 'to'),
            subject: Data::string($data, 'subject'),
            status: $status === null ? null : MessageStatus::tryFrom($status),
            rawStatus: $status,
            priority: Data::string($data, 'priority'),
            smtpCode: Data::int($data, 'smtp_code'),
            smtpResponse: Data::string($data, 'smtp_response'),
            bounceSide: Data::string($data, 'bounce_side'),
            bounceReason: Data::string($data, 'bounce_reason'),
            bounceLabel: Data::string($data, 'bounce_label'),
            tags: Data::stringList($data, 'tags') ?? [],
            metadata: Data::map($data, 'metadata') ?? [],
            sentAt: Data::dateTime($data, 'sent_at'),
            openedAt: Data::dateTime($data, 'opened_at'),
            clickedAt: Data::dateTime($data, 'clicked_at'),
            expiresAt: Data::dateTime($data, 'expires_at'),
            createdAt: Data::dateTime($data, 'created_at'),
            events: Data::objects($data, 'events', MessageEvent::fromArray(...)),
            raw: Data::stringKeys($data),
            from: Data::string($data, 'from'),
            error: Data::string($data, 'error'),
            sendAt: Data::dateTime($data, 'send_at'),
            requestId: $requestId,
        );
    }
}

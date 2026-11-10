<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Enum\MessageStatus;
use SenderTR\Internal\Data;

/**
 * A sent message and its event timeline (the `Message` schema).
 *
 * Timestamps the spec types as plain strings are kept as strings.
 */
final readonly class Message
{
    /**
     * @param MessageStatus|null   $status   null when the API returns a value unknown to this SDK version (see $rawStatus)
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
        public ?string $smtpCode,
        public ?string $smtpResponse,
        public ?string $bounceSide,
        public ?string $bounceReason,
        public ?string $bounceLabel,
        public array $tags,
        public array $metadata,
        public ?string $sentAt,
        public ?string $openedAt,
        public ?string $clickedAt,
        public ?string $expiresAt,
        public ?string $createdAt,
        public array $events,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $status = Data::string($data, 'status');

        $events = [];
        $rawEvents = $data['events'] ?? null;
        if (\is_array($rawEvents)) {
            foreach ($rawEvents as $event) {
                if (\is_array($event)) {
                    $events[] = MessageEvent::fromArray($event);
                }
            }
        }

        return new self(
            id: Data::string($data, 'id'),
            messageId: Data::string($data, 'message_id'),
            to: Data::string($data, 'to'),
            subject: Data::string($data, 'subject'),
            status: $status === null ? null : MessageStatus::tryFrom($status),
            rawStatus: $status,
            priority: Data::string($data, 'priority'),
            smtpCode: Data::string($data, 'smtp_code'),
            smtpResponse: Data::string($data, 'smtp_response'),
            bounceSide: Data::string($data, 'bounce_side'),
            bounceReason: Data::string($data, 'bounce_reason'),
            bounceLabel: Data::string($data, 'bounce_label'),
            tags: Data::stringList($data, 'tags') ?? [],
            metadata: Data::map($data, 'metadata') ?? [],
            sentAt: Data::string($data, 'sent_at'),
            openedAt: Data::string($data, 'opened_at'),
            clickedAt: Data::string($data, 'clicked_at'),
            expiresAt: Data::string($data, 'expires_at'),
            createdAt: Data::string($data, 'created_at'),
            events: $events,
            raw: Data::stringKeys($data),
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Enum\MessageEventType;
use SenderTR\Internal\Data;

/**
 * One entry of a message's event timeline (the `MessageEvent` schema).
 */
final readonly class MessageEvent
{
    /**
     * @param MessageEventType|null $event    null when the API returns a value unknown to this SDK version (see $rawEvent)
     * @param array<string, mixed>  $raw
     */
    public function __construct(
        public ?MessageEventType $event,
        public ?string $rawEvent,
        public ?\DateTimeImmutable $at,
        public ?string $detail,
        public ?string $dsnCode,
        public ?string $server,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $event = Data::string($data, 'event');

        return new self(
            event: $event === null ? null : MessageEventType::tryFrom($event),
            rawEvent: $event,
            at: Data::dateTime($data, 'at'),
            detail: Data::string($data, 'detail'),
            dsnCode: Data::string($data, 'dsn_code'),
            server: Data::string($data, 'server'),
            raw: Data::stringKeys($data),
        );
    }
}

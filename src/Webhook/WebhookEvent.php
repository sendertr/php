<?php

declare(strict_types=1);

namespace SenderTR\Webhook;

use SenderTR\Internal\Data;

/**
 * An e-mail event delivered to your webhook endpoint, or returned by
 * GET /webhooks/sample (the `WebhookEvent` schema). $event is one of the
 * SenderTR\Enum\WebhookEventType values.
 */
final readonly class WebhookEvent
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $event = null,
        public ?string $id = null,
        public ?\DateTimeImmutable $timestamp = null,
        public ?WebhookEventData $data = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            event: Data::string($data, 'event'),
            id: Data::string($data, 'id'),
            timestamp: Data::dateTime($data, 'timestamp'),
            data: Data::object($data, 'data', WebhookEventData::fromArray(...)),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;
use SenderTR\Response\Warning;

/**
 * A webhook subscription (the `WebhookSubscription` schema). $events holds
 * SenderTR\Enum\WebhookEventType values. $failCount counts consecutive final
 * delivery failures, $lastTriggeredAt is the last successful delivery and
 * $createdVia is `api`, `panel` or null.
 *
 * $secret, the signing secret, is set only when POST /webhooks creates a
 * subscription (`WebhookSubscriptionCreated`), which is the one time the API
 * returns it.
 * Store it (for example as the profile's `webhook_secret`) to verify
 * deliveries with SenderTR\Webhook\WebhookSignature. It is redacted in
 * var_dump(), print_r() and json_encode(); read it from $secret.
 */
final readonly class WebhookSubscription implements \JsonSerializable
{
    /**
     * @param list<string>         $events
     * @param array<string, mixed> $raw      the decoded payload, as the API returned it (secret included)
     * @param list<Warning>        $warnings
     * @param bool|null            $created  for POST /webhooks: true when the subscription was created (201), false
     *                                       when an active one with the same URL and events was returned (200,
     *                                       without a secret); null otherwise
     */
    public function __construct(
        public ?int $id = null,
        public ?string $url = null,
        public array $events = [],
        public ?bool $isActive = null,
        public ?\DateTimeImmutable $createdAt = null,
        #[\SensitiveParameter]
        public ?string $secret = null,
        public ?string $requestId = null,
        #[\SensitiveParameter]
        public array $raw = [],
        public ?int $failCount = null,
        public ?\DateTimeImmutable $lastTriggeredAt = null,
        public ?string $createdVia = null,
        public array $warnings = [],
        public ?bool $created = null,
    ) {}

    /**
     * @param array<mixed>  $data
     * @param list<Warning> $warnings the response's top-level warnings
     */
    public static function fromArray(
        #[\SensitiveParameter]
        array $data,
        ?string $requestId = null,
        array $warnings = [],
        ?bool $created = null,
    ): self {
        return new self(
            id: Data::int($data, 'id'),
            url: Data::string($data, 'url'),
            events: Data::stringList($data, 'events') ?? [],
            isActive: Data::bool($data, 'is_active'),
            createdAt: Data::dateTime($data, 'created_at'),
            secret: Data::string($data, 'secret'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
            failCount: Data::int($data, 'fail_count'),
            lastTriggeredAt: Data::dateTime($data, 'last_triggered_at'),
            createdVia: Data::string($data, 'created_via'),
            warnings: $warnings,
            created: $created,
        );
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $raw = $this->raw;
        if (\array_key_exists('secret', $raw)) {
            $raw['secret'] = '[redacted]';
        }

        return [
            'id' => $this->id,
            'url' => $this->url,
            'events' => $this->events,
            'isActive' => $this->isActive,
            'createdAt' => $this->createdAt,
            'secret' => $this->secret === null ? null : '[redacted]',
            'requestId' => $this->requestId,
            'raw' => $raw,
            'failCount' => $this->failCount,
            'lastTriggeredAt' => $this->lastTriggeredAt,
            'createdVia' => $this->createdVia,
            'warnings' => $this->warnings,
            'created' => $this->created,
        ];
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Webhook;

use SenderTR\Internal\Data;

/**
 * The `data` object of a webhook event (the `WebhookEventData`,
 * `WebhookCampaignEventData` and `WebhookDomainEventData` schemas). Which
 * fields are set depends on the event type and on $source (`transactional`,
 * `campaign` or `automation`; absent on `domain.verified`). $domainId, $domain
 * and $verifiedAt belong to `domain.verified`; $reporter, and the deprecated
 * $type and $transactionalId, to transactional `complained` events. $error,
 * $route and
 * $smtpMessageId are set on `failed` events for a pre-send rejection by the
 * SMTP relay ($error: machine code such as `insufficient_credit`,
 * `recipient_suppressed`, `domain_not_allowed`, or `rejected`; $route: `smtp`;
 * $smtpMessageId: the message's own `Message-ID` header, if any).
 */
final readonly class WebhookEventData
{
    /**
     * @param list<string>         $tags
     * @param array<string, mixed> $metadata
     * @param array<string, mixed> $raw      the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $source = null,
        public ?int $campaignId = null,
        public ?string $messageId = null,
        public ?string $email = null,
        public ?string $subject = null,
        public array $tags = [],
        public array $metadata = [],
        public ?string $dsnCode = null,
        public ?string $smtpCode = null,
        public ?string $bounceType = null,
        public ?string $bounceSide = null,
        public ?string $bounceReason = null,
        public ?string $bounceLabel = null,
        public ?string $errorMessage = null,
        public ?string $feedbackType = null,
        public ?string $url = null,
        public ?string $reason = null,
        public ?string $error = null,
        public ?string $route = null,
        public ?string $smtpMessageId = null,
        public ?string $timestamp = null,
        public array $raw = [],
        public ?string $reporter = null,
        public ?string $type = null,
        public ?string $transactionalId = null,
        public ?int $domainId = null,
        public ?string $domain = null,
        public ?\DateTimeImmutable $verifiedAt = null,
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            source: Data::string($data, 'source'),
            campaignId: Data::int($data, 'campaign_id'),
            messageId: Data::string($data, 'message_id'),
            email: Data::string($data, 'email'),
            subject: Data::string($data, 'subject'),
            tags: Data::stringList($data, 'tags') ?? [],
            metadata: Data::map($data, 'metadata') ?? [],
            dsnCode: Data::string($data, 'dsn_code'),
            smtpCode: Data::string($data, 'smtp_code'),
            bounceType: Data::string($data, 'bounce_type'),
            bounceSide: Data::string($data, 'bounce_side'),
            bounceReason: Data::string($data, 'bounce_reason'),
            bounceLabel: Data::string($data, 'bounce_label'),
            errorMessage: Data::string($data, 'error_message'),
            feedbackType: Data::string($data, 'feedback_type'),
            url: Data::string($data, 'url'),
            reason: Data::string($data, 'reason'),
            error: Data::string($data, 'error'),
            route: Data::string($data, 'route'),
            smtpMessageId: Data::string($data, 'smtp_message_id'),
            timestamp: Data::string($data, 'timestamp'),
            raw: Data::stringKeys($data),
            reporter: Data::string($data, 'reporter'),
            type: Data::string($data, 'type'),
            transactionalId: Data::string($data, 'transactional_id'),
            domainId: Data::int($data, 'domain_id'),
            domain: Data::string($data, 'domain'),
            verifiedAt: Data::dateTime($data, 'verified_at'),
        );
    }
}

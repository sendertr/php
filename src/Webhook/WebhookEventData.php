<?php

declare(strict_types=1);

namespace SenderTR\Webhook;

use SenderTR\Internal\Data;

/**
 * The `data` object of a webhook event (the `WebhookEventData` schema). Which
 * fields are set depends on the event type.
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
        public ?string $timestamp = null,
        public array $raw = [],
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
            timestamp: Data::string($data, 'timestamp'),
            raw: Data::stringKeys($data),
        );
    }
}

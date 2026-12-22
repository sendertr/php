<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A campaign (the `Campaign` schema). $status is one of the
 * SenderTR\Enum\CampaignStatus values, $messageType one of SenderTR\Enum\MessageType.
 * $stats and $settings are returned only by GET /campaigns/{id}. When
 * $templateId is set, the content is taken from that panel template when the
 * campaign is submitted for approval.
 */
final readonly class Campaign
{
    /**
     * @param array<mixed>|null    $settings
     * @param array<string, mixed> $raw      the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $id = null,
        public ?string $name = null,
        public ?string $subject = null,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $messageType = null,
        public ?string $status = null,
        public ?string $statusLabel = null,
        public ?int $totalRecipients = null,
        public ?int $sentCount = null,
        public ?\DateTimeImmutable $scheduledAt = null,
        public ?\DateTimeImmutable $startedAt = null,
        public ?\DateTimeImmutable $completedAt = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
        public ?CampaignStats $stats = null,
        public ?array $settings = null,
        public ?string $requestId = null,
        public array $raw = [],
        public ?string $previewText = null,
        public ?int $templateId = null,
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            id: Data::int($data, 'id'),
            name: Data::string($data, 'name'),
            subject: Data::string($data, 'subject'),
            fromEmail: Data::string($data, 'from_email'),
            fromName: Data::string($data, 'from_name'),
            messageType: Data::string($data, 'message_type'),
            status: Data::string($data, 'status'),
            statusLabel: Data::string($data, 'status_label'),
            totalRecipients: Data::int($data, 'total_recipients'),
            sentCount: Data::int($data, 'sent_count'),
            scheduledAt: Data::dateTime($data, 'scheduled_at'),
            startedAt: Data::dateTime($data, 'started_at'),
            completedAt: Data::dateTime($data, 'completed_at'),
            createdAt: Data::dateTime($data, 'created_at'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            stats: Data::object($data, 'stats', CampaignStats::fromArray(...)),
            settings: Data::array($data, 'settings'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
            previewText: Data::string($data, 'preview_text'),
            templateId: Data::int($data, 'template_id'),
        );
    }
}

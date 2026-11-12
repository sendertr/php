<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * Delivery and engagement counters of a campaign (the `CampaignStats` schema).
 */
final readonly class CampaignStats
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $sent = null,
        public ?int $delivered = null,
        public ?int $opens = null,
        public ?int $uniqueOpens = null,
        public ?int $clicks = null,
        public ?int $uniqueClicks = null,
        public ?int $bouncesHard = null,
        public ?int $bouncesSoft = null,
        public ?int $complaints = null,
        public ?int $unsubscribes = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            sent: Data::int($data, 'sent'),
            delivered: Data::int($data, 'delivered'),
            opens: Data::int($data, 'opens'),
            uniqueOpens: Data::int($data, 'unique_opens'),
            clicks: Data::int($data, 'clicks'),
            uniqueClicks: Data::int($data, 'unique_clicks'),
            bouncesHard: Data::int($data, 'bounces_hard'),
            bouncesSoft: Data::int($data, 'bounces_soft'),
            complaints: Data::int($data, 'complaints'),
            unsubscribes: Data::int($data, 'unsubscribes'),
            raw: Data::stringKeys($data),
        );
    }
}

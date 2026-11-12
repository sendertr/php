<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The order recorded by an e-commerce event (`EcommerceResult.order`).
 */
final readonly class EcommerceOrder
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $id = null,
        public ?float $total = null,
        public ?string $currency = null,
        public ?bool $countsAsRevenue = null,
        public ?int $attributedCampaignId = null,
        public ?string $attribution = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            total: Data::float($data, 'total'),
            currency: Data::string($data, 'currency'),
            countsAsRevenue: Data::bool($data, 'counts_as_revenue'),
            attributedCampaignId: Data::int($data, 'attributed_campaign_id'),
            attribution: Data::string($data, 'attribution'),
            raw: Data::stringKeys($data),
        );
    }
}

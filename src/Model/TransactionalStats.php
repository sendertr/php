<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * Transactional (API and SMTP) counts and rates (`Stats.transactional`). $sent
 * counts messages whose delivery was attempted; $delivered includes those later
 * reported as spam; $failed counts messages rejected before sending or expired.
 */
final readonly class TransactionalStats
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $sent = null,
        public ?int $delivered = null,
        public ?int $bounced = null,
        public ?int $complained = null,
        public ?int $deferred = null,
        public ?int $failed = null,
        public ?int $opened = null,
        public ?int $clicked = null,
        public ?StatsRates $rates = null,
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
            bounced: Data::int($data, 'bounced'),
            complained: Data::int($data, 'complained'),
            deferred: Data::int($data, 'deferred'),
            failed: Data::int($data, 'failed'),
            opened: Data::int($data, 'opened'),
            clicked: Data::int($data, 'clicked'),
            rates: Data::object($data, 'rates', StatsRates::fromArray(...)),
            raw: Data::stringKeys($data),
        );
    }
}

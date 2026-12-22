<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * Rates in percent (`Stats.transactional.rates`); a rate is null when its
 * denominator is zero.
 */
final readonly class StatsRates
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?float $delivery = null,
        public ?float $bounce = null,
        public ?float $complaint = null,
        public ?float $open = null,
        public ?float $click = null,
        public ?float $ctor = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            delivery: Data::float($data, 'delivery'),
            bounce: Data::float($data, 'bounce'),
            complaint: Data::float($data, 'complaint'),
            open: Data::float($data, 'open'),
            click: Data::float($data, 'click'),
            ctor: Data::float($data, 'ctor'),
            raw: Data::stringKeys($data),
        );
    }
}

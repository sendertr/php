<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The transactional sending summary of GET /stats (the `Stats` schema), for the
 * last $days days including today. It may lag by up to a minute.
 */
final readonly class Stats
{
    /**
     * @param \DateTimeImmutable|null $from the first day of the period (later than asked when the plan's window is shorter)
     * @param array<string, mixed>    $raw  the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $days = null,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public ?TransactionalStats $transactional = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data the `data` object
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            days: Data::int($data, 'days'),
            from: Data::dateTime($data, 'from'),
            to: Data::dateTime($data, 'to'),
            transactional: Data::object($data, 'transactional', TransactionalStats::fromArray(...)),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * Young-domain state of a sending domain (`Domain.young`): a domain
 * registered less than 30 days ago has a daily cap on transactional messages
 * until $until.
 */
final readonly class DomainYoung
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?bool $isYoung = null,
        public ?\DateTimeImmutable $until = null,
        public ?int $dailyCap = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            isYoung: Data::bool($data, 'is_young'),
            until: Data::dateTime($data, 'until'),
            dailyCap: Data::int($data, 'daily_cap'),
            raw: Data::stringKeys($data),
        );
    }
}

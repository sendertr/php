<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * Transactional usage counted against the limits (`Account.usage`); it may lag
 * by up to a minute. The month is the calendar month.
 */
final readonly class AccountUsage
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $transactionalToday = null,
        public ?int $transactionalThisMonth = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            transactionalToday: Data::int($data, 'transactional_today'),
            transactionalThisMonth: Data::int($data, 'transactional_this_month'),
            raw: Data::stringKeys($data),
        );
    }
}

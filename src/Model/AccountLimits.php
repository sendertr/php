<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * Transactional sending limits (`Account.limits`); null means unlimited.
 */
final readonly class AccountLimits
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $transactionalDaily = null,
        public ?int $transactionalMonthly = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            transactionalDaily: Data::int($data, 'transactional_daily'),
            transactionalMonthly: Data::int($data, 'transactional_monthly'),
            raw: Data::stringKeys($data),
        );
    }
}

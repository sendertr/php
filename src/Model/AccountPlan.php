<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The account's plan (`Account.plan`).
 */
final readonly class AccountPlan
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $code = null,
        public ?string $name = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: Data::string($data, 'code'),
            name: Data::string($data, 'name'),
            raw: Data::stringKeys($data),
        );
    }
}

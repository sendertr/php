<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The response of DELETE /suppressions/{email} (the `SuppressionRemoved` schema).
 */
final readonly class SuppressionRemoval
{
    /**
     * @param array<string, mixed> $raw                  the decoded payload, as the API returned it
     * @param Suppression|null     $remainingSuppression a suppression that still applies after the removal (for
     *                                                   example an earlier unsubscribe); null when none does
     */
    public function __construct(
        public ?string $email = null,
        public bool $removed = false,
        public ?string $requestId = null,
        public array $raw = [],
        public ?Suppression $remainingSuppression = null,
    ) {}

    /**
     * @param array<mixed> $data the `data` object
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            email: Data::string($data, 'email'),
            removed: Data::bool($data, 'removed') ?? false,
            requestId: $requestId,
            raw: Data::stringKeys($data),
            remainingSuppression: Data::object($data, 'remaining_suppression', Suppression::fromArray(...)),
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The account behind the API key (the `Account` schema of GET /me), with the
 * nested `account` and `credits` objects flattened.
 */
final readonly class Account
{
    /**
     * @param list<CreditLot>      $creditLots
     * @param list<string>         $sendingDomains verified sending domains
     * @param list<string>|null    $abilities      the key's abilities; null when the key is not restricted
     * @param array<string, mixed> $raw            the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $id = null,
        public ?string $name = null,
        public ?string $status = null,
        public ?int $creditBalance = null,
        public ?\DateTimeImmutable $creditsExpireAt = null,
        public array $creditLots = [],
        public array $sendingDomains = [],
        public ?array $abilities = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        $account = Data::map($data, 'account') ?? [];
        $credits = Data::map($data, 'credits') ?? [];

        return new self(
            id: Data::int($account, 'id'),
            name: Data::string($account, 'name'),
            status: Data::string($account, 'status'),
            creditBalance: Data::int($credits, 'balance'),
            creditsExpireAt: Data::dateTime($credits, 'expires_at'),
            creditLots: Data::objects($credits, 'lots', CreditLot::fromArray(...)),
            sendingDomains: Data::stringList($data, 'sending_domains') ?? [],
            abilities: Data::stringList($data, 'abilities'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }

    /**
     * True when the key has the ability, or is not restricted to abilities.
     */
    public function can(string $ability): bool
    {
        return $this->abilities === null || \in_array($ability, $this->abilities, true);
    }
}

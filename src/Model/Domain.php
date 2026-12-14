<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A sending domain (the `Domain` schema, GET /domains items). $verified is
 * true when the domain is open for sending: DKIM and DMARC passed and, when
 * the account requires it ($returnPathRequired), the Return-Path CNAME too.
 * The DNS records to publish are on DomainWithRecords.
 */
final readonly class Domain
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $id = null,
        public ?string $domain = null,
        public ?bool $verified = null,
        public ?\DateTimeImmutable $verifiedAt = null,
        public ?\DateTimeImmutable $lastCheckedAt = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?DomainChecks $checks = null,
        public ?bool $returnPathRequired = null,
        public ?DomainYoung $young = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            id: Data::int($data, 'id'),
            domain: Data::string($data, 'domain'),
            verified: Data::bool($data, 'verified'),
            verifiedAt: Data::dateTime($data, 'verified_at'),
            lastCheckedAt: Data::dateTime($data, 'last_checked_at'),
            createdAt: Data::dateTime($data, 'created_at'),
            checks: Data::object($data, 'checks', DomainChecks::fromArray(...)),
            returnPathRequired: Data::bool($data, 'return_path_required'),
            young: Data::object($data, 'young', DomainYoung::fromArray(...)),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

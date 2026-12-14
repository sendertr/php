<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A sending domain with the DNS records to publish (the `DomainWithRecords`
 * schema): the response of POST /domains, GET /domains/{id} and
 * POST /domains/{id}/verify. It has every field of Domain plus $records; the
 * `action` of SPF and DMARC records is computed against the domain's
 * existing records.
 */
final readonly class DomainWithRecords
{
    /**
     * @param list<DomainRecord>   $records
     * @param array<string, mixed> $raw     the decoded payload, as the API returned it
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
        public array $records = [],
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
            records: Data::objects($data, 'records', DomainRecord::fromArray(...)),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

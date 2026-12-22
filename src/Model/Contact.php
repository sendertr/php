<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;
use SenderTR\Response\Warning;

/**
 * A contact (the `Contact` schema). $status is one of the
 * SenderTR\Enum\ContactStatus values, $consentStatus one of
 * SenderTR\Enum\ConsentStatus.
 */
final readonly class Contact
{
    /**
     * @param array<string, mixed> $customFields
     * @param list<ListRef>        $lists
     * @param bool|null            $created      for POST /contacts: true when the contact was created (201), false when an
     *                                           existing contact was updated (200); null otherwise
     * @param array<string, mixed> $raw          the decoded payload, as the API returned it
     * @param list<Warning>        $warnings     what POST /contacts or PUT /contacts/{id} ignored or did not apply
     *                                           (for example consent after an opt-out)
     */
    public function __construct(
        public ?int $id = null,
        public ?string $email = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
        public ?string $city = null,
        public ?string $status = null,
        public ?string $source = null,
        public array $customFields = [],
        public ?int $engagementScore = null,
        public ?string $verificationStatus = null,
        public ?string $optInStatus = null,
        public ?string $consentStatus = null,
        public ?string $consentSource = null,
        public ?\DateTimeImmutable $consentAt = null,
        public ?string $consentRef = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
        public array $lists = [],
        public ?bool $created = null,
        public ?string $requestId = null,
        public array $raw = [],
        public array $warnings = [],
    ) {}

    /**
     * @param array<mixed>  $data
     * @param list<Warning> $warnings the response's top-level warnings
     */
    public static function fromArray(array $data, ?string $requestId = null, ?bool $created = null, array $warnings = []): self
    {
        return new self(
            id: Data::int($data, 'id'),
            email: Data::string($data, 'email'),
            firstName: Data::string($data, 'first_name'),
            lastName: Data::string($data, 'last_name'),
            phone: Data::string($data, 'phone'),
            city: Data::string($data, 'city'),
            status: Data::string($data, 'status'),
            source: Data::string($data, 'source'),
            customFields: Data::map($data, 'custom_fields') ?? [],
            engagementScore: Data::int($data, 'engagement_score'),
            verificationStatus: Data::string($data, 'verification_status'),
            optInStatus: Data::string($data, 'opt_in_status'),
            consentStatus: Data::string($data, 'consent_status'),
            consentSource: Data::string($data, 'consent_source'),
            consentAt: Data::dateTime($data, 'consent_at'),
            consentRef: Data::string($data, 'consent_ref'),
            createdAt: Data::dateTime($data, 'created_at'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            lists: Data::objects($data, 'lists', ListRef::fromArray(...)),
            created: $created,
            requestId: $requestId,
            raw: Data::stringKeys($data),
            warnings: $warnings,
        );
    }
}

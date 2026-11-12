<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Enum\ConsentSource;
use SenderTR\Enum\ConsentStatus;
use SenderTR\Enum\ContactStatus;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Json;
use SenderTR\Internal\Validate;

/**
 * Request body of POST /contacts and of each item of POST /contacts/bulk (the
 * `ContactUpsert` schema: email required, no status) and of PUT /contacts/{id}
 * (the `ContactUpdate` schema: every field optional, status allowed).
 */
final readonly class ContactRequest
{
    /** @var array<string, mixed>|null */
    public ?array $customFields;
    /** @var list<int>|null */
    public ?array $listIds;

    /**
     * @param array<string, mixed>|null $customFields
     * @param list<int>|null            $listIds
     * @param ContactStatus|null        $status       PUT /contacts/{id} only
     */
    public function __construct(
        public ?string $email = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
        public ?string $city = null,
        ?array $customFields = null,
        ?array $listIds = null,
        public ?ConsentStatus $consentStatus = null,
        public ?ConsentSource $consentSource = null,
        public ?\DateTimeInterface $consentAt = null,
        public ?string $consentRef = null,
        public ?ContactStatus $status = null,
    ) {
        $this->customFields = $customFields === null ? null : Validate::map($customFields, 'custom_fields');
        $this->listIds = $listIds === null ? null : Validate::intList($listIds, 'list_ids');
    }

    /**
     * The `ContactUpsert` body. Throws when email is missing or status is set.
     *
     * @return array<string, mixed>
     */
    public function toUpsertArray(): array
    {
        if ($this->email === null || $this->email === '') {
            throw new InvalidArgumentException('Creating or updating a contact by e-mail needs "email".');
        }
        if ($this->status !== null) {
            throw new InvalidArgumentException('"status" can only be changed with contacts()->update().');
        }

        return $this->toUpdateArray();
    }

    /**
     * The `ContactUpdate` body, omitting unset fields.
     *
     * @return array<string, mixed>
     */
    public function toUpdateArray(): array
    {
        return Validate::withoutNulls([
            'email' => $this->email,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'phone' => $this->phone,
            'city' => $this->city,
            'custom_fields' => $this->customFields === null ? null : Json::object($this->customFields),
            'consent_status' => $this->consentStatus?->value,
            'consent_source' => $this->consentSource?->value,
            'consent_at' => $this->consentAt?->format(\DATE_ATOM),
            'consent_ref' => $this->consentRef,
            'list_ids' => $this->listIds,
            'status' => $this->status?->value,
        ]);
    }
}

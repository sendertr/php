<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Enum\ConsentStatus;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Json;
use SenderTR\Internal\Validate;

/**
 * Request body for contact operations (the `Contact` schema). Contact
 * responses are returned as SenderTR\Response\Result, because the spec
 * documents no response schema for them.
 */
final readonly class Contact
{
    /** @var array<string, mixed>|null */
    public ?array $customFields;
    /** @var list<int>|null */
    public ?array $listIds;

    /**
     * @param array<string, mixed>|null $customFields
     * @param list<int>|null            $listIds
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
        public ?string $consentSource = null,
        public ?string $consentAt = null,
        public ?string $consentRef = null,
    ) {
        $this->customFields = $customFields === null ? null : Validate::map($customFields, 'custom_fields');

        if ($listIds !== null) {
            if (!array_is_list($listIds)) {
                throw new InvalidArgumentException('list_ids must be a list of integers.');
            }
            foreach ($listIds as $id) {
                if (!\is_int($id)) {
                    throw new InvalidArgumentException('list_ids must be a list of integers.');
                }
            }
        }
        $this->listIds = $listIds;
    }

    /**
     * The wire-format (snake_case) body, omitting unset fields.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'email' => $this->email,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'phone' => $this->phone,
            'city' => $this->city,
            'custom_fields' => $this->customFields === null ? null : Json::object($this->customFields),
            'list_ids' => $this->listIds,
            'consent_status' => $this->consentStatus?->value,
            'consent_source' => $this->consentSource,
            'consent_at' => $this->consentAt,
            'consent_ref' => $this->consentRef,
        ], static fn(mixed $value): bool => $value !== null);
    }
}

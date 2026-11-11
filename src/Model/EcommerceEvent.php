<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Enum\EcommerceEventType;
use SenderTR\Internal\Json;
use SenderTR\Internal\Validate;

/**
 * Request body of POST /webhooks/ecommerce (the `EcommerceEvent` schema).
 *
 * $data carries the order fields of the spec: order_id, total, currency
 * (default TRY), status and ordered_at.
 */
final readonly class EcommerceEvent
{
    /** @var array<string, mixed>|null */
    public ?array $data;

    /**
     * @param array<string, mixed>|null $data
     */
    public function __construct(
        public EcommerceEventType $event,
        public string $email,
        public ?string $firstName = null,
        public ?string $lastName = null,
        ?array $data = null,
    ) {
        Validate::nonEmpty($email, 'The e-mail address');
        $this->data = $data === null ? null : Validate::map($data, 'data');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return Validate::withoutNulls([
            'event' => $this->event->value,
            'email' => $this->email,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'data' => $this->data === null ? null : Json::object($this->data),
        ]);
    }
}

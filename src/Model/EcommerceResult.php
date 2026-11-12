<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The response of POST /webhooks/ecommerce (the `EcommerceResult` schema).
 *
 * The API answers some failures with 202 and `ok: false` (for example
 * `error: contact_limit_reached`), because store platforms retry 4xx/5xx;
 * check $ok and $error.
 */
final readonly class EcommerceResult
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?bool $ok = null,
        public ?int $contactId = null,
        public ?string $event = null,
        public ?string $platform = null,
        public ?int $enrolled = null,
        public ?EcommerceOrder $order = null,
        public ?bool $ping = null,
        public ?bool $duplicate = null,
        public ?string $skipped = null,
        public ?string $tracked = null,
        public ?string $error = null,
        public ?string $message = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            ok: Data::bool($data, 'ok'),
            contactId: Data::int($data, 'contact_id'),
            event: Data::string($data, 'event'),
            platform: Data::string($data, 'platform'),
            enrolled: Data::int($data, 'enrolled'),
            order: Data::object($data, 'order', EcommerceOrder::fromArray(...)),
            ping: Data::bool($data, 'ping'),
            duplicate: Data::bool($data, 'duplicate'),
            skipped: Data::string($data, 'skipped'),
            tracked: Data::string($data, 'tracked'),
            error: Data::string($data, 'error'),
            message: Data::string($data, 'message'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

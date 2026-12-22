<?php

declare(strict_types=1);

namespace SenderTR\Response;

use SenderTR\Internal\Data;

/**
 * A warning of a successful response: a field or query parameter that was
 * ignored or not applied (the `SendWarning`, `QueryWarning`, `VerifyWarning`,
 * `VerifyBulkWarning`, `WebhookWarning`, `ContactWarning` and
 * `ContactBulkWarning` schemas). A warning never means the request failed.
 */
final readonly class Warning
{
    /**
     * @param int|null             $index position in the request array, for bulk operations
     * @param array<string, mixed> $raw   the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $field = null,
        public ?string $message = null,
        public ?int $index = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            field: Data::string($data, 'field'),
            message: Data::string($data, 'message'),
            index: Data::int($data, 'index'),
            raw: Data::stringKeys($data),
        );
    }

    /**
     * The `warnings` list of a response payload (empty when the field is absent).
     *
     * @internal
     *
     * @param array<mixed> $payload
     *
     * @return list<self>
     */
    public static function listFrom(array $payload): array
    {
        return Data::objects($payload, 'warnings', self::fromArray(...));
    }
}

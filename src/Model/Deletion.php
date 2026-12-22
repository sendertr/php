<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The result of a delete operation: DELETE /templates/{key} (the
 * `TemplateDeleted` schema, $key set), DELETE /contacts/{id},
 * DELETE /lists/{id} and DELETE /campaigns/{id} (the `Deleted` schema, $id
 * set), and DELETE /webhooks/{id} and /domains/{id} (204 without a body, $id
 * set from the request).
 */
final readonly class Deletion
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public bool $deleted,
        public ?int $id = null,
        public ?string $key = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * Reads `{data: {deleted, id}}` or `{success, deleted: "<key>"}`.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        $inner = Data::map($data, 'data');
        if ($inner !== null) {
            return new self(Data::bool($inner, 'deleted') ?? false, Data::int($inner, 'id'), null, $requestId, Data::stringKeys($data));
        }

        return new self(Data::bool($data, 'success') ?? false, null, Data::string($data, 'deleted'), $requestId, Data::stringKeys($data));
    }
}

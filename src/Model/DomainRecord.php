<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A DNS record to publish for a sending domain (the `DomainRecord` schema).
 *
 * $type is `TXT` or `CNAME`; $purpose is `SPF`, `DKIM`, `DMARC` or
 * `Return-Path`; $action is `add`, `update` (replace the single existing
 * record), `merge` (delete all existing records and write this one) or `ok`
 * (already correct). $required tells whether verification needs the record
 * (SPF is optional).
 */
final readonly class DomainRecord
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $type = null,
        public ?string $host = null,
        public ?string $value = null,
        public ?string $purpose = null,
        public ?bool $required = null,
        public ?string $action = null,
        public ?string $note = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            type: Data::string($data, 'type'),
            host: Data::string($data, 'host'),
            value: Data::string($data, 'value'),
            purpose: Data::string($data, 'purpose'),
            required: Data::bool($data, 'required'),
            action: Data::string($data, 'action'),
            note: Data::string($data, 'note'),
            raw: Data::stringKeys($data),
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A variable used by a template (`Template.variables[]`).
 */
final readonly class TemplateVariable
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $name = null,
        public ?string $defaultValue = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: Data::string($data, 'name'),
            defaultValue: Data::string($data, 'default'),
            raw: Data::stringKeys($data),
        );
    }
}

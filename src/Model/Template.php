<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Exception\InvalidArgumentException;

/**
 * Request body for template operations (the `Template` schema). Template
 * responses are returned as SenderTR\Response\Result, because the spec
 * documents no response schema for them.
 */
final readonly class Template
{
    /**
     * @param list<array<string, mixed>>|null $versions
     */
    public function __construct(
        public ?string $key = null,
        public ?string $name = null,
        public ?string $subject = null,
        public ?string $html = null,
        public ?string $text = null,
        public ?int $activeVersion = null,
        public ?array $versions = null,
    ) {
        if ($versions !== null && !array_is_list($versions)) {
            throw new InvalidArgumentException('Template versions must be a list.');
        }
    }

    /**
     * The wire-format (snake_case) body, omitting unset fields.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'name' => $this->name,
            'active_version' => $this->activeVersion,
            'subject' => $this->subject,
            'html' => $this->html,
            'text' => $this->text,
            'versions' => $this->versions,
        ], static fn(mixed $value): bool => $value !== null);
    }
}

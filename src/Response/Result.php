<?php

declare(strict_types=1);

namespace SenderTR\Response;

/**
 * The raw decoded payload of a response, with its status and request id.
 * Page::result() returns it for each page of a list, for fields that the
 * typed items do not carry (for example `meta.retention_months` of
 * GET /messages).
 */
final readonly class Result
{
    public function __construct(
        public mixed $payload,
        public int $statusCode,
        public ?string $requestId = null,
    ) {}

    /**
     * Reads a top-level field of an object payload.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return \is_array($this->payload) && \array_key_exists($key, $this->payload)
            ? $this->payload[$key]
            : $default;
    }

    public function has(string $key): bool
    {
        return \is_array($this->payload) && \array_key_exists($key, $this->payload);
    }

    /**
     * The payload as an array; an empty array when it is not an array.
     *
     * @return array<mixed>
     */
    public function toArray(): array
    {
        return \is_array($this->payload) ? $this->payload : [];
    }
}

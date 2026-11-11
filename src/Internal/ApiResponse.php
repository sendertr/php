<?php

declare(strict_types=1);

namespace SenderTR\Internal;

use SenderTR\Exception\SenderTRException;

/**
 * A successful API response, already decoded. Never exposed publicly.
 *
 * @internal
 */
final readonly class ApiResponse
{
    public function __construct(
        public int $status,
        public mixed $payload,
        public ?string $requestId,
        public bool $replayed = false,
    ) {}

    /**
     * The payload as an object.
     *
     * @return array<string, mixed>
     */
    public function object(string $operation): array
    {
        if (!\is_array($this->payload) || ($this->payload !== [] && array_is_list($this->payload))) {
            throw $this->unexpected($operation);
        }

        return Data::stringKeys($this->payload);
    }

    /**
     * The `data` object of a `{data: {...}}` response.
     *
     * @return array<string, mixed>
     */
    public function data(string $operation): array
    {
        $data = Data::map($this->object($operation), 'data');
        if ($data === null) {
            throw $this->unexpected($operation);
        }

        return $data;
    }

    private function unexpected(string $operation): SenderTRException
    {
        return new SenderTRException(
            \sprintf('The SenderTR API returned an unexpected response for %s.', $operation),
            null,
            $this->status,
            $this->requestId,
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Internal\Data;

/**
 * The response of DELETE /messages/{id} (the `MessageCancelled` schema).
 */
final readonly class MessageCancellation
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public ?bool $success,
        public ?string $id,
        public ?string $messageId,
        public ?string $status,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            success: Data::bool($data, 'success'),
            id: Data::string($data, 'id'),
            messageId: Data::string($data, 'message_id'),
            status: Data::string($data, 'status'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}

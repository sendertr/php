<?php

declare(strict_types=1);

namespace SenderTR\Internal;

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
    ) {}
}

<?php

declare(strict_types=1);

namespace SenderTR\Response;

use SenderTR\Internal\Data;

/**
 * The `meta` object of the spec's Paginated schema.
 */
final readonly class PageMeta
{
    public function __construct(
        public ?int $currentPage = null,
        public ?int $perPage = null,
        public ?int $total = null,
        public ?int $lastPage = null,
    ) {}

    /**
     * @param array<mixed> $meta
     */
    public static function fromArray(array $meta): self
    {
        return new self(
            currentPage: Data::int($meta, 'current_page'),
            perPage: Data::int($meta, 'per_page'),
            total: Data::int($meta, 'total'),
            lastPage: Data::int($meta, 'last_page'),
        );
    }

    public function hasNextPage(): bool
    {
        return $this->currentPage !== null && $this->lastPage !== null && $this->currentPage < $this->lastPage;
    }
}

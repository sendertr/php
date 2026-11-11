<?php

declare(strict_types=1);

namespace SenderTR\Response;

use SenderTR\Internal\Data;

/**
 * The `meta` object of paginated lists (the `PageMeta` schema). $from and $to
 * are the 1-based positions of the first and last item of the page.
 */
final readonly class PageMeta
{
    public function __construct(
        public ?int $currentPage = null,
        public ?int $perPage = null,
        public ?int $total = null,
        public ?int $lastPage = null,
        public ?int $from = null,
        public ?int $to = null,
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
            from: Data::int($meta, 'from'),
            to: Data::int($meta, 'to'),
        );
    }

    public function hasNextPage(): bool
    {
        return $this->currentPage !== null && $this->lastPage !== null && $this->currentPage < $this->lastPage;
    }
}

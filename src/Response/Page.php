<?php

declare(strict_types=1);

namespace SenderTR\Response;

/**
 * One page of a list operation, plus lazy iteration across every following
 * page: iterating a Page requests the next page only when the iteration
 * reaches it.
 *
 * @template T
 *
 * @implements \IteratorAggregate<int, T>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T>                          $items
     * @param (\Closure(int): Page<T>)|null    $fetchPage fetches the given page number
     */
    public function __construct(
        private readonly array $items,
        private readonly ?PageMeta $meta,
        private readonly Result $result,
        private readonly ?\Closure $fetchPage = null,
    ) {}

    /**
     * The items of this page only.
     *
     * @return list<T>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * The pagination meta, or null when the payload had none (a single page).
     */
    public function meta(): ?PageMeta
    {
        return $this->meta;
    }

    /**
     * The raw decoded payload of this page.
     */
    public function result(): Result
    {
        return $this->result;
    }

    /**
     * The `warnings` of this page's response, for example ignored query
     * parameters of GET /messages (empty when there are none).
     *
     * @return list<Warning>
     */
    public function warnings(): array
    {
        return Warning::listFrom($this->result->toArray());
    }

    public function hasNextPage(): bool
    {
        return $this->fetchPage !== null && $this->meta !== null && $this->meta->hasNextPage();
    }

    /**
     * Requests the next page, or returns null on the last page.
     *
     * @return Page<T>|null
     */
    public function nextPage(): ?self
    {
        if (!$this->hasNextPage() || $this->fetchPage === null || $this->meta === null || $this->meta->currentPage === null) {
            return null;
        }

        return ($this->fetchPage)($this->meta->currentPage + 1);
    }

    /**
     * Iterates the items of this page and of every following page.
     *
     * @return \Generator<int, T>
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        $page = $this;
        $index = 0;

        while ($page !== null) {
            foreach ($page->items as $item) {
                yield $index++ => $item;
            }
            $page = $page->nextPage();
        }
    }

    /**
     * Collects the items of this page and of every following page.
     *
     * @return list<T>
     */
    public function all(): array
    {
        return array_values(iterator_to_array($this->getIterator(), false));
    }

    /**
     * The number of items on this page.
     */
    #[\Override]
    public function count(): int
    {
        return \count($this->items);
    }
}

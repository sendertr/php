<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Segment;
use SenderTR\Response\Page;

/**
 * Segments (ability `segments:read`): GET /segments, GET /segments/{id}.
 */
final class Segments
{
    public const int PER_PAGE_MAX = 100;

    /**
     * @internal use Client::segments()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /segments.
     *
     * @param int|null $perPage 1 to 100 (API default 25)
     * @param int|null $page    the first page to fetch (default 1)
     *
     * @return Page<Segment>
     */
    public function list(?string $search = null, ?int $perPage = null, ?int $page = null): Page
    {
        $query = Validate::withoutNulls([
            'search' => $search,
            'per_page' => Validate::perPage($perPage, self::PER_PAGE_MAX),
        ]);

        return Paginator::fetch($this->transport, '/segments', $query, static fn(array $item): Segment => Segment::fromArray($item), Validate::page($page));
    }

    /**
     * GET /segments/{id}, with its rules.
     */
    public function get(int $id): Segment
    {
        $response = $this->transport->get('/segments/' . $id);

        return Segment::fromArray($response->data('GET /segments/{id}'), $response->requestId);
    }
}

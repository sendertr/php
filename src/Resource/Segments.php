<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Response\Page;

/**
 * Segments: GET /segments.
 */
final class Segments
{
    /**
     * @internal use Client::segments()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /segments.
     *
     * @return Page<array<string, mixed>>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/segments', [], Paginator::identity());
    }
}

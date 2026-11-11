<?php

declare(strict_types=1);

namespace SenderTR\Internal;

use SenderTR\Exception\SenderTRException;
use SenderTR\Response\Page;
use SenderTR\Response\PageMeta;
use SenderTR\Response\Result;

/**
 * Builds Page objects for list operations.
 *
 * Following pages are requested with the `page` query parameter (spec v1.3.0
 * `components.parameters.Page`) while `meta.current_page < meta.last_page`.
 * A response without a pagination `meta` (GET /templates, GET /webhooks) is a
 * single page.
 *
 * @internal
 */
final class Paginator
{
    public const string PAGE_PARAMETER = 'page';

    /**
     * @template T
     *
     * @param array<string, scalar>              $query
     * @param \Closure(array<string, mixed>): T  $mapItem
     *
     * @return Page<T>
     */
    public static function fetch(Transport $transport, string $path, array $query, \Closure $mapItem, ?int $page = null): Page
    {
        if ($page !== null) {
            $query[self::PAGE_PARAMETER] = $page;
        }

        $response = $transport->get($path, $query);
        $result = new Result($response->payload, $response->status, $response->requestId);
        $payload = $response->payload;

        $meta = null;
        $rawItems = [];
        if (\is_array($payload) && array_is_list($payload)) {
            $rawItems = $payload;
        } elseif (\is_array($payload) && isset($payload['data']) && \is_array($payload['data'])) {
            $rawItems = $payload['data'];
            $meta = isset($payload['meta']) && \is_array($payload['meta']) && \array_key_exists('current_page', $payload['meta'])
                ? PageMeta::fromArray($payload['meta'])
                : null;
        }

        $items = [];
        foreach ($rawItems as $item) {
            if (!\is_array($item)) {
                throw new SenderTRException(
                    \sprintf('The SenderTR API returned a list item that is not an object (GET %s).', $path),
                    null,
                    $response->status,
                    $response->requestId,
                );
            }
            $items[] = $mapItem(Data::stringKeys($item));
        }

        return new Page(
            $items,
            $meta,
            $result,
            static fn(int $next): Page => self::fetch($transport, $path, $query, $mapItem, $next),
        );
    }

    /**
     * @return \Closure(array<string, mixed>): array<string, mixed>
     */
    public static function identity(): \Closure
    {
        return static fn(array $item): array => $item;
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\RemovalRequestStatus;
use SenderTR\Enum\SuppressionReason;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\RemovalRequest;
use SenderTR\Model\Suppression;
use SenderTR\Response\Page;

/**
 * The suppression list and removal requests (ability `send`):
 * GET /suppressions, GET /suppressions/{email},
 * GET/POST /suppressions/removal-requests, GET /suppressions/removal-requests/{id}.
 */
final class Suppressions
{
    public const int PER_PAGE_MAX = 500;
    public const int REMOVAL_REQUESTS_PER_PAGE_MAX = 200;

    /**
     * @internal use Client::suppressions()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /suppressions.
     *
     * @param string|null                    $email   filter by address
     * @param \DateTimeInterface|string|null $since   suppressed on or after this date (Y-m-d)
     * @param int|null                       $perPage 1 to 500 (API default 100)
     * @param int|null                       $page    the first page to fetch (default 1)
     *
     * @return Page<Suppression>
     */
    public function list(
        ?string $email = null,
        SuppressionReason|string|null $reason = null,
        \DateTimeInterface|string|null $since = null,
        ?int $perPage = null,
        ?int $page = null,
    ): Page {
        $query = Validate::withoutNulls([
            'email' => $email,
            'reason' => $reason instanceof SuppressionReason ? $reason->value : $reason,
            'since' => Validate::date($since, 'since'),
            'per_page' => Validate::perPage($perPage, self::PER_PAGE_MAX),
        ]);

        return Paginator::fetch($this->transport, '/suppressions', $query, static fn(array $item): Suppression => Suppression::fromArray($item), Validate::page($page));
    }

    /**
     * GET /suppressions/{email}. An address that is not suppressed is answered
     * with 404 `not_suppressed` (NotFoundException).
     */
    public function get(string $email): Suppression
    {
        $response = $this->transport->get('/suppressions/' . rawurlencode(Validate::nonEmpty($email, 'The e-mail address')));

        return Suppression::fromArray($response->data('GET /suppressions/{email}'), $response->requestId);
    }

    /**
     * GET /suppressions/removal-requests.
     *
     * @param int|null $perPage 1 to 200 (API default 50)
     * @param int|null $page    the first page to fetch (default 1)
     *
     * @return Page<RemovalRequest>
     */
    public function removalRequests(RemovalRequestStatus|string|null $status = null, ?int $perPage = null, ?int $page = null): Page
    {
        $query = Validate::withoutNulls([
            'status' => $status instanceof RemovalRequestStatus ? $status->value : $status,
            'per_page' => Validate::perPage($perPage, self::REMOVAL_REQUESTS_PER_PAGE_MAX),
        ]);

        return Paginator::fetch($this->transport, '/suppressions/removal-requests', $query, static fn(array $item): RemovalRequest => RemovalRequest::fromArray($item), Validate::page($page));
    }

    /**
     * POST /suppressions/removal-requests: asks for an address to be removed
     * from the suppression list. The SenderTR team reviews the request. When a
     * request for the address is already pending, that request is returned
     * (RemovalRequest::$created is false).
     */
    public function requestRemoval(string $email, ?string $note = null): RemovalRequest
    {
        $response = $this->transport->send('POST', '/suppressions/removal-requests', body: Validate::withoutNulls([
            'email' => Validate::nonEmpty($email, 'The e-mail address'),
            'note' => $note,
        ]));

        return RemovalRequest::fromArray($response->data('POST /suppressions/removal-requests'), $response->requestId, $response->status === 201);
    }

    /**
     * GET /suppressions/removal-requests/{id}.
     */
    public function removalRequest(int $id): RemovalRequest
    {
        $response = $this->transport->get('/suppressions/removal-requests/' . $id);

        return RemovalRequest::fromArray($response->data('GET /suppressions/removal-requests/{id}'), $response->requestId);
    }
}

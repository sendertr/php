<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\RemovalRequestStatus;
use SenderTR\Enum\SuppressionReason;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\RemovalRequest;
use SenderTR\Model\Suppression;
use SenderTR\Model\SuppressionRemoval;
use SenderTR\Response\Page;

/**
 * The suppression list and removal requests (reading needs `suppressions:read`,
 * which `send` also grants; writing needs `send`):
 * GET/POST /suppressions, GET/DELETE /suppressions/{email},
 * GET/POST /suppressions/removal-requests, GET /suppressions/removal-requests/{id}.
 */
final class Suppressions
{
    public const int PER_PAGE_MAX = 500;
    public const int REMOVAL_REQUESTS_PER_PAGE_MAX = 200;
    /** Minimum length of the removal-request note (`RemovalRequestCreate.note`). */
    public const int REMOVAL_NOTE_MIN_LENGTH = 10;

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
     * POST /suppressions: suppresses the address (reason `manual`, source
     * `api`). No campaign, automation or transactional message is sent to it
     * afterwards. An existing, weightier suppression is not overwritten: the
     * existing entry is returned with Suppression::$created false.
     */
    public function create(string $email, ?string $note = null): Suppression
    {
        $response = $this->transport->send('POST', '/suppressions', body: Validate::withoutNulls([
            'email' => Validate::nonEmpty($email, 'The e-mail address'),
            'note' => $note,
        ]));

        return Suppression::fromArray($response->data('POST /suppressions'), $response->requestId, $response->status === 201);
    }

    /**
     * DELETE /suppressions/{email}: removes a manual suppression that you
     * added (in the panel or with create()). If the address also unsubscribed
     * earlier or has a temporary block, that one stays and is returned in
     * SuppressionRemoval::$remainingSuppression. Other suppressions are answered
     * with 422 `not_removable` (ValidationException): send a removal request
     * with requestRemoval() instead. An address that is not suppressed is
     * answered with 404 `not_suppressed` (NotFoundException).
     */
    public function delete(string $email): SuppressionRemoval
    {
        $response = $this->transport->send('DELETE', '/suppressions/' . rawurlencode(Validate::nonEmpty($email, 'The e-mail address')));

        return SuppressionRemoval::fromArray($response->data('DELETE /suppressions/{email}'), $response->requestId);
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
     *
     * @param string $note why the address should be removed, at least 10 characters
     */
    public function requestRemoval(string $email, string $note): RemovalRequest
    {
        if (preg_match_all('/./us', trim($note)) < self::REMOVAL_NOTE_MIN_LENGTH) {
            throw new InvalidArgumentException(\sprintf(
                'A removal request needs a note of at least %d characters explaining why the address should be removed.',
                self::REMOVAL_NOTE_MIN_LENGTH,
            ));
        }

        $response = $this->transport->send('POST', '/suppressions/removal-requests', body: [
            'email' => Validate::nonEmpty($email, 'The e-mail address'),
            'note' => $note,
        ]);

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

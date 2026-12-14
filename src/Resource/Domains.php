<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Deletion;
use SenderTR\Model\Domain;
use SenderTR\Model\DomainWithRecords;
use SenderTR\Response\Page;

/**
 * Sending domains (ability `domains`): GET/POST /domains,
 * GET/DELETE /domains/{id}, POST /domains/{id}/verify.
 *
 * Keys without the "all domains" scope get 403 `domain_scope_restricted` on
 * create and delete (AuthenticationException).
 */
final class Domains
{
    /**
     * @internal use Client::domains()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /domains: the domains in the key's scope with their verification
     * state. Not paginated: the Page has no meta. DNS records come from get().
     *
     * @return Page<Domain>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/domains', [], static fn(array $item): Domain => Domain::fromArray($item));
    }

    /**
     * POST /domains: adds a domain (or subdomain); a DKIM key is generated and
     * the DNS records to publish are returned. `https://`, `www.` and a trailing
     * `/` are stripped by the API; use Punycode (`xn--`) for IDN. Rate limit: 30
     * per hour. Errors: 409 `domain_exists`, 422 `domain_taken`,
     * `domain_reserved`, `domain_limit_reached`.
     */
    public function create(string $domain): DomainWithRecords
    {
        $response = $this->transport->send('POST', '/domains', body: ['domain' => Validate::nonEmpty($domain, 'The domain')]);

        return DomainWithRecords::fromArray($response->data('POST /domains'), $response->requestId);
    }

    /**
     * GET /domains/{id}: state and the records to publish.
     */
    public function get(int $id): DomainWithRecords
    {
        $response = $this->transport->get('/domains/' . $id);

        return DomainWithRecords::fromArray($response->data('GET /domains/{id}'), $response->requestId);
    }

    /**
     * POST /domains/{id}/verify: checks DKIM, DMARC, SPF and (when required)
     * the Return-Path records now, stores the result and returns the current
     * state. Rate limit: 20 per minute per domain.
     */
    public function verify(int $id): DomainWithRecords
    {
        $response = $this->transport->send('POST', '/domains/' . $id . '/verify');

        return DomainWithRecords::fromArray($response->data('POST /domains/{id}/verify'), $response->requestId);
    }

    /**
     * DELETE /domains/{id} (204 without a body). A domain with active
     * campaigns or linked SMTP credentials is not deleted: 409 `domain_in_use`
     * (ConflictException; `details` has `active_campaigns` and `smtp_credentials`).
     */
    public function delete(int $id): Deletion
    {
        $response = $this->transport->send('DELETE', '/domains/' . $id);

        return new Deletion(true, $id, null, $response->requestId);
    }
}

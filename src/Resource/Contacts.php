<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Model\Contact;
use SenderTR\Response\Page;
use SenderTR\Response\Result;

/**
 * Contacts: GET/POST /contacts, PUT/DELETE /contacts/{id}.
 *
 * Spec v1.1.0 documents no response schemas here, so results are generic.
 */
final class Contacts
{
    /**
     * @internal use Client::contacts()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /contacts.
     *
     * @return Page<array<string, mixed>>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/contacts', [], Paginator::identity());
    }

    /**
     * POST /contacts: creates or updates a contact.
     *
     * @param Contact|array<string, mixed> $contact
     */
    public function upsert(Contact|array $contact): Result
    {
        return $this->call('POST', '/contacts', $contact instanceof Contact ? $contact->toArray() : $contact);
    }

    /**
     * PUT /contacts/{id}. The spec documents no request body; the payload is
     * sent as given.
     *
     * @param Contact|array<string, mixed> $contact
     */
    public function update(int $id, Contact|array $contact): Result
    {
        return $this->call('PUT', '/contacts/' . $id, $contact instanceof Contact ? $contact->toArray() : $contact);
    }

    /**
     * DELETE /contacts/{id}.
     */
    public function delete(int $id): Result
    {
        return $this->call('DELETE', '/contacts/' . $id);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function call(string $method, string $path, ?array $body = null): Result
    {
        $response = $this->transport->send($method, $path, body: $body);

        return new Result($response->payload, $response->status, $response->requestId);
    }
}

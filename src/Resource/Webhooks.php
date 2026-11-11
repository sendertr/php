<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\WebhookEventType;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Internal\Data;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Deletion;
use SenderTR\Model\WebhookSubscription;
use SenderTR\Response\Page;
use SenderTR\Webhook\WebhookEvent;

/**
 * Webhook subscriptions (ability `webhooks`): GET/POST /webhooks,
 * GET /webhooks/sample, DELETE /webhooks/{id}. Verify the deliveries with
 * SenderTR\Webhook\WebhookSignature.
 */
final class Webhooks
{
    /**
     * @internal use Client::webhooks()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /webhooks. Not paginated: the Page has no meta.
     *
     * @return Page<WebhookSubscription>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/webhooks', [], static fn(array $item): WebhookSubscription => WebhookSubscription::fromArray($item));
    }

    /**
     * POST /webhooks. The returned subscription carries the signing secret;
     * the API returns it only this once. At most 25 active subscriptions per
     * account (422 `limit_reached`).
     *
     * @param list<WebhookEventType|string> $events
     */
    public function create(string $url, array $events): WebhookSubscription
    {
        if ($events === [] || !array_is_list($events)) {
            throw new InvalidArgumentException('A webhook subscription needs a non-empty list of events.');
        }

        $names = [];
        foreach ($events as $event) {
            if (!$event instanceof WebhookEventType && !\is_string($event)) {
                throw new InvalidArgumentException('Webhook events must be SenderTR\Enum\WebhookEventType cases or strings.');
            }
            $names[] = $event instanceof WebhookEventType ? $event->value : $event;
        }

        $response = $this->transport->send('POST', '/webhooks', body: [
            'url' => Validate::nonEmpty($url, 'The webhook URL'),
            'events' => $names,
        ]);

        return WebhookSubscription::fromArray($response->data('POST /webhooks'), $response->requestId);
    }

    /**
     * GET /webhooks/sample: an example payload of the given event type, as it
     * would be delivered (default `delivered`).
     */
    public function sample(WebhookEventType|string|null $event = null): WebhookEvent
    {
        $query = $event === null ? [] : ['event' => $event instanceof WebhookEventType ? $event->value : $event];
        $response = $this->transport->get('/webhooks/sample', $query);

        $first = \is_array($response->payload) && array_is_list($response->payload) ? ($response->payload[0] ?? null) : null;
        if (!\is_array($first)) {
            throw new SenderTRException('The SenderTR API returned an unexpected response for GET /webhooks/sample.', null, $response->status, $response->requestId);
        }

        return WebhookEvent::fromArray(Data::stringKeys($first), $response->requestId);
    }

    /**
     * DELETE /webhooks/{id} (204 without a body).
     */
    public function delete(int $id): Deletion
    {
        $response = $this->transport->send('DELETE', '/webhooks/' . $id);

        return new Deletion(true, $id, null, $response->requestId);
    }
}

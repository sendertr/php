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
use SenderTR\Response\Warning;
use SenderTR\Webhook\WebhookEvent;

/**
 * Webhook subscriptions (ability `webhooks`): GET/POST /webhooks,
 * GET /webhooks/sample, GET/PATCH/DELETE /webhooks/{id}. Verify the deliveries with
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
     * POST /webhooks. A new subscription carries the signing secret; the API
     * returns it only this once. When an active subscription with the same URL
     * and events exists, it is returned instead, without a secret
     * (WebhookSubscription::$created false). The URL must start with https://.
     * At most 25 active subscriptions per account (422 `limit_reached`).
     *
     * @param list<WebhookEventType|string> $events
     */
    public function create(string $url, array $events): WebhookSubscription
    {
        $response = $this->transport->send('POST', '/webhooks', body: [
            'url' => Validate::nonEmpty($url, 'The webhook URL'),
            'events' => self::eventNames($events),
        ]);

        return WebhookSubscription::fromArray(
            $response->data('POST /webhooks'),
            $response->requestId,
            Warning::listFrom($response->object('POST /webhooks')),
            $response->status === 201,
        );
    }

    /**
     * GET /webhooks/{id}, without the secret.
     */
    public function get(int $id): WebhookSubscription
    {
        $response = $this->transport->get('/webhooks/' . $id);

        return WebhookSubscription::fromArray($response->data('GET /webhooks/{id}'), $response->requestId);
    }

    /**
     * PATCH /webhooks/{id}: changes the given fields only; the secret stays the
     * same. $isActive true re-opens a closed subscription and resets its
     * failure count.
     *
     * @param list<WebhookEventType|string>|null $events
     */
    public function update(int $id, ?string $url = null, ?array $events = null, ?bool $isActive = null): WebhookSubscription
    {
        $body = Validate::withoutNulls([
            'url' => $url === null ? null : Validate::nonEmpty($url, 'The webhook URL'),
            'events' => $events === null ? null : self::eventNames($events),
            'is_active' => $isActive,
        ]);
        if ($body === []) {
            throw new InvalidArgumentException('Updating a webhook subscription needs a url, events or isActive.');
        }

        $response = $this->transport->send('PATCH', '/webhooks/' . $id, body: $body);

        return WebhookSubscription::fromArray(
            $response->data('PATCH /webhooks/{id}'),
            $response->requestId,
            Warning::listFrom($response->object('PATCH /webhooks/{id}')),
        );
    }

    /**
     * GET /webhooks/sample: an example of the given event type, as it would be
     * delivered (default `delivered`). For events with a transactional and a
     * campaign source this is the transactional one; see samples().
     */
    public function sample(WebhookEventType|string|null $event = null): WebhookEvent
    {
        return $this->samples($event)[0];
    }

    /**
     * GET /webhooks/sample: every example of the given event type: the
     * transactional one first, then the campaign one where the event has both.
     *
     * @return non-empty-list<WebhookEvent>
     */
    public function samples(WebhookEventType|string|null $event = null): array
    {
        $query = $event === null ? [] : ['event' => $event instanceof WebhookEventType ? $event->value : $event];
        $response = $this->transport->get('/webhooks/sample', $query);

        $samples = [];
        if (\is_array($response->payload) && array_is_list($response->payload)) {
            foreach ($response->payload as $item) {
                if (\is_array($item)) {
                    $samples[] = WebhookEvent::fromArray(Data::stringKeys($item), $response->requestId);
                }
            }
        }
        if ($samples === []) {
            throw new SenderTRException('The SenderTR API returned an unexpected response for GET /webhooks/sample.', null, $response->status, $response->requestId);
        }

        return $samples;
    }

    /**
     * DELETE /webhooks/{id} (204 without a body).
     */
    public function delete(int $id): Deletion
    {
        $response = $this->transport->send('DELETE', '/webhooks/' . $id);

        return new Deletion(true, $id, null, $response->requestId);
    }

    /**
     * @param array<mixed> $events
     *
     * @return non-empty-list<string>
     */
    private static function eventNames(array $events): array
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

        return $names;
    }
}

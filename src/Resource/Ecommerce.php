<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\EcommerceEvent;
use SenderTR\Model\EcommerceResult;

/**
 * E-commerce events (ability `contacts:write`): POST /webhooks/ecommerce.
 *
 * The key-in-URL variant POST /webhooks/ecommerce/{token}, meant for the
 * built-in webhooks of store platforms, is not part of this SDK.
 */
final class Ecommerce
{
    private const array FIELDS = ['event', 'email', 'first_name', 'last_name', 'data'];

    /**
     * @internal use Client::ecommerce()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * POST /webhooks/ecommerce: creates or updates the contact and enrols it
     * in matching automations. Check EcommerceResult::$ok: some failures are
     * answered with 202 and `ok: false`.
     *
     * @param EcommerceEvent|array<string, mixed> $event
     */
    public function track(EcommerceEvent|array $event): EcommerceResult
    {
        $body = $event instanceof EcommerceEvent
            ? $event->toArray()
            : Validate::onlyKeys(Validate::map($event, 'The e-commerce event'), self::FIELDS, 'POST /webhooks/ecommerce');
        $response = $this->transport->send('POST', '/webhooks/ecommerce', body: $body);

        return EcommerceResult::fromArray($response->object('POST /webhooks/ecommerce'), $response->requestId);
    }
}

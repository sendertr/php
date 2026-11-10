<?php

declare(strict_types=1);

namespace SenderTR\Testing;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * The recording PSR-18 client returned by FakeHttpClientFactory::create().
 */
final class FakeHttpClient implements ClientInterface
{
    /**
     * @param \Closure(RequestInterface): ResponseInterface $handler
     */
    public function __construct(private readonly \Closure $handler) {}

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return ($this->handler)($request);
    }
}

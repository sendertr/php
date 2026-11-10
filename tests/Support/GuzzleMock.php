<?php

declare(strict_types=1);

namespace SenderTR\Tests\Support;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use SenderTR\Http\GuzzleHttpClientFactory;

/**
 * Guzzle MockHandler wired through the default GuzzleHttpClientFactory, with
 * request history.
 */
final class GuzzleMock
{
    public readonly MockHandler $handler;

    /** @var list<RequestInterface> */
    private array $requests = [];

    public function __construct()
    {
        $this->handler = new MockHandler();
    }

    public function factory(): GuzzleHttpClientFactory
    {
        $stack = HandlerStack::create($this->handler);
        $stack->push(fn(callable $handler): callable => function (RequestInterface $request, array $options) use ($handler): mixed {
            $this->requests[] = $request;

            return $handler($request, $options);
        });

        return new GuzzleHttpClientFactory(['handler' => $stack]);
    }

    /**
     * @param array<string, string> $headers
     */
    public function json(int $status, mixed $body = [], array $headers = []): self
    {
        $encoded = json_encode($body === [] ? new \stdClass() : $body, \JSON_THROW_ON_ERROR);
        $this->handler->append(new Response($status, $headers + ['Content-Type' => 'application/json', 'X-Request-Id' => 'req_test'], $encoded));

        return $this;
    }

    /**
     * @param array<string, string> $headers
     */
    public function raw(int $status, string $body, array $headers = []): self
    {
        $this->handler->append(new Response($status, $headers, $body));

        return $this;
    }

    public function append(mixed ...$values): self
    {
        $this->handler->append(...$values);

        return $this;
    }

    /**
     * @return list<RequestInterface>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    public function last(): RequestInterface
    {
        $requests = $this->requests();
        if ($requests === []) {
            throw new \LogicException('No request was sent.');
        }

        return $requests[\count($requests) - 1];
    }

    public function count(): int
    {
        return \count($this->requests());
    }
}

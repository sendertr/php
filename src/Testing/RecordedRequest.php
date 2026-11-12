<?php

declare(strict_types=1);

namespace SenderTR\Testing;

use Psr\Http\Message\RequestInterface;

/**
 * One request captured by FakeHttpClientFactory.
 */
final readonly class RecordedRequest
{
    /**
     * @param string $profile the name of the profile whose client sent the request
     * @param string $path    the path below the profile's base URL, e.g. /send
     */
    public function __construct(
        public string $profile,
        public RequestInterface $request,
        public string $method,
        public string $path,
    ) {}

    public function header(string $name): ?string
    {
        return $this->request->hasHeader($name) ? $this->request->getHeaderLine($name) : null;
    }

    /**
     * @return array<string, string>
     */
    public function query(): array
    {
        parse_str($this->request->getUri()->getQuery(), $query);

        $result = [];
        foreach ($query as $key => $value) {
            if (\is_string($value)) {
                $result[(string) $key] = $value;
            }
        }

        return $result;
    }

    public function body(): string
    {
        return (string) $this->request->getBody();
    }

    /**
     * The decoded JSON body (null when the request has no body).
     */
    public function json(): mixed
    {
        $body = $this->body();

        return $body === '' ? null : json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * Whether this is the given operation, e.g. is('POST', '/send').
     */
    public function is(string $method, string $path): bool
    {
        return strcasecmp($this->method, $method) === 0 && $this->path === $path;
    }
}

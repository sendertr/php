<?php

declare(strict_types=1);

namespace SenderTR\Http;

use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Client\ClientInterface;
use SenderTR\Profile;

/**
 * The default HttpClientFactory for standalone usage, based on Guzzle.
 * It applies the profile's timeout.
 */
final class GuzzleHttpClientFactory implements HttpClientFactory
{
    /**
     * @param array<string, mixed> $options extra Guzzle request options (proxy, handler, ...).
     *                                      `timeout` defaults to the profile's timeout.
     */
    public function __construct(private readonly array $options = []) {}

    #[\Override]
    public function create(#[\SensitiveParameter] Profile $profile): ClientInterface
    {
        $config = $this->options + [
            'timeout' => $profile->timeout,
            'connect_timeout' => min($profile->timeout, 10.0),
        ];

        // The options are forwarded to Guzzle verbatim; Guzzle validates them.
        // @phpstan-ignore argument.type
        return new GuzzleClient($config);
    }
}

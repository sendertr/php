<?php

declare(strict_types=1);

namespace SenderTR\Tests\Support;

use Http\Mock\Client as MockClient;
use Psr\Http\Client\ClientInterface;
use SenderTR\Http\HttpClientFactory;
use SenderTR\Profile;

/**
 * An injected PSR-18 client (php-http/mock-client), the way framework packages
 * inject their own clients.
 */
final class PhpHttpMockFactory implements HttpClientFactory
{
    public readonly MockClient $client;

    public function __construct()
    {
        $this->client = new MockClient();
    }

    #[\Override]
    public function create(Profile $profile): ClientInterface
    {
        return $this->client;
    }
}

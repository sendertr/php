<?php

declare(strict_types=1);

namespace SenderTR\Tests\Resource;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use SenderTR\Client;
use SenderTR\ClientRegistry;
use SenderTR\Exception\NotFoundException;
use SenderTR\Message\SendRequest;
use SenderTR\Profile;
use SenderTR\StaticProfileResolver;
use SenderTR\Tests\Support\PhpHttpMockFactory;
use SenderTR\Tests\Support\SdkTestCase;

/**
 * Each resource through an injected PSR-18 client (php-http/mock-client), the
 * way framework packages plug in their own HTTP clients.
 */
final class InjectedClientTest extends SdkTestCase
{
    /**
     * @return iterable<string, array{\Closure(Client): mixed, string, string, array<mixed>|null, bool}>
     */
    public static function oneOperationPerResource(): iterable
    {
        yield 'messages' => [static fn(Client $c): mixed => $c->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), 'key-1'), 'POST', '/send', ['to' => 'a@example.com', 'subject' => 'S'], true];
        yield 'templates' => [static fn(Client $c): mixed => $c->templates()->get('welcome'), 'GET', '/templates/welcome', null, false];
        yield 'verify' => [static fn(Client $c): mixed => $c->verify('a@example.com'), 'POST', '/verify', ['email' => 'a@example.com'], false];
        yield 'checkContent' => [static fn(Client $c): mixed => $c->checkContent(['subject' => 'S', 'html' => '<p>x</p>']), 'POST', '/check/content', ['subject' => 'S', 'html' => '<p>x</p>'], false];
        yield 'account' => [static fn(Client $c): mixed => $c->account()->me(), 'GET', '/me', null, false];
        yield 'webhooks' => [static fn(Client $c): mixed => $c->webhooks()->create('https://example.com/h', ['delivered']), 'POST', '/webhooks', ['url' => 'https://example.com/h', 'events' => ['delivered']], false];
        yield 'contacts' => [static fn(Client $c): mixed => $c->contacts()->delete(7), 'DELETE', '/contacts/7', null, false];
        yield 'lists' => [static fn(Client $c): mixed => $c->lists()->list(), 'GET', '/lists', null, false];
        yield 'segments' => [static fn(Client $c): mixed => $c->segments()->list(), 'GET', '/segments', null, false];
        yield 'campaigns' => [static fn(Client $c): mixed => $c->campaigns()->createDraft(['name' => 'K']), 'POST', '/campaigns', ['name' => 'K'], false];
        yield 'suppressions' => [static fn(Client $c): mixed => $c->suppressions()->removalRequest(4), 'GET', '/suppressions/removal-requests/4', null, false];
        yield 'recipients' => [static fn(Client $c): mixed => $c->recipients()->forget('a@example.com'), 'POST', '/recipients/forget', ['email' => 'a@example.com'], false];
        yield 'ecommerce' => [static fn(Client $c): mixed => $c->ecommerce()->track(['event' => 'cart.abandoned', 'email' => 'a@example.com']), 'POST', '/webhooks/ecommerce', ['event' => 'cart.abandoned', 'email' => 'a@example.com'], false];
    }

    /**
     * @param \Closure(Client): mixed $call
     * @param array<mixed>|null       $body
     */
    #[Test]
    #[DataProvider('oneOperationPerResource')]
    public function resourcesWorkThroughAnInjectedPsr18Client(\Closure $call, string $method, string $path, ?array $body, bool $withKey): void
    {
        $factory = new PhpHttpMockFactory();
        $factory->client->addResponse(self::jsonResponse(200, ['data' => []]));

        $call($this->registry($factory)->get());

        $requests = $factory->client->getRequests();
        self::assertCount(1, $requests);
        self::assertRequest($requests[0], $method, $path, $body, $withKey ? 'key-1' : false);
    }

    #[Test]
    public function errorsAreMappedByTheCoreForInjectedClients(): void
    {
        $factory = new PhpHttpMockFactory();
        $factory->client->addResponse(new Response(404, ['X-Request-Id' => 'req_404'], '{"error":"not_found","message":"Yok"}'));

        try {
            $this->registry($factory)->get()->messages()->get('msg_missing');
            self::fail('NotFoundException expected.');
        } catch (NotFoundException $e) {
            self::assertSame('not_found', $e->errorCode);
            self::assertSame(404, $e->httpStatus);
            self::assertSame('req_404', $e->requestId);
            self::assertSame('Yok', $e->getMessage());
        }
    }

    #[Test]
    public function theInjectedFactoryReceivesTheProfile(): void
    {
        $factory = new PhpHttpMockFactory();
        $factory->client->setDefaultResponse(self::jsonResponse(200, ['data' => []]));
        $registry = $this->registry($factory);

        $client = $registry->get();
        $client->account()->me();

        self::assertSame('default', $client->profile()->name);
        $request = $factory->client->getLastRequest();
        self::assertInstanceOf(RequestInterface::class, $request);
        self::assertSame(self::API_KEY, $request->getHeaderLine('X-Api-Key'));
    }

    private function registry(PhpHttpMockFactory $factory): ClientRegistry
    {
        return new ClientRegistry(
            new StaticProfileResolver([new Profile('default', self::API_KEY)]),
            httpClientFactory: $factory,
            sleeper: $this->sleeper,
        );
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use SenderTR\ClientRegistry;
use SenderTR\EnvProfileResolver;
use SenderTR\Exception\ProfileNotFoundException;
use SenderTR\Mail\HeaderOptions;
use SenderTR\Message\SendRequest;
use SenderTR\Profile;
use SenderTR\ProfileResolver;
use SenderTR\StaticProfileResolver;
use SenderTR\Testing\FakeHttpClientFactory;
use SenderTR\Testing\RecordedRequest;
use SenderTR\Tests\Support\SdkTestCase;

final class ClientRegistryTest extends SdkTestCase
{
    #[Test]
    public function level1NeedsOnlySenderTRApiKey(): void
    {
        putenv('SENDERTR_API_KEY=str_env_only_key');

        try {
            $fake = new FakeHttpClientFactory();
            $registry = new ClientRegistry(new EnvProfileResolver(), httpClientFactory: $fake);

            $response = $registry->default()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));

            self::assertNotNull($response->id);
            self::assertSame('default', $registry->default()->profile()->name);
            self::assertSame('https://api.sendertr.com/v1', $registry->default()->profile()->baseUrl);
            $fake->assertSent(static fn(RecordedRequest $r): bool => $r->header('X-Api-Key') === 'str_env_only_key' && $r->is('POST', '/send'));
        } finally {
            putenv('SENDERTR_API_KEY');
        }
    }

    #[Test]
    public function level1WithTheDefaultGuzzleFactoryNeedsNoConfiguration(): void
    {
        putenv('SENDERTR_API_KEY=str_env_only_key');

        try {
            $client = (new ClientRegistry(new EnvProfileResolver()))->get();
            self::assertSame('str_env_only_key', $client->profile()->apiKey);
        } finally {
            putenv('SENDERTR_API_KEY');
        }
    }

    #[Test]
    public function level2NamedProfilesFromTheEnvironment(): void
    {
        $fake = new FakeHttpClientFactory();
        $registry = new ClientRegistry(
            new EnvProfileResolver(['SENDERTR_API_KEY' => 'k-default', 'SENDERTR_MARKETING_API_KEY' => 'k-marketing']),
            'marketing',
            $fake,
        );

        $registry->default()->account()->me();
        $registry->get('default')->account()->me();

        self::assertSame('marketing', $registry->default()->profile()->name);
        self::assertSame('marketing', $registry->defaultProfileName());
        $fake->assertSentWithProfile('marketing');
        $fake->assertSentWithProfile('default');
        self::assertSame('k-marketing', $fake->requests('marketing')[0]->header('X-Api-Key'));
        self::assertSame('k-default', $fake->requests('default')[0]->header('X-Api-Key'));
    }

    #[Test]
    public function level3CustomResolverAndUsing(): void
    {
        $tenants = new class implements ProfileResolver {
            public int $calls = 0;

            #[\Override]
            public function resolve(string $name): Profile
            {
                ++$this->calls;
                if (!str_starts_with($name, 'tenant-')) {
                    throw new ProfileNotFoundException($name);
                }

                return new Profile($name, 'key-of-' . $name);
            }
        };

        $fake = new FakeHttpClientFactory();
        $registry = new ClientRegistry($tenants, 'tenant-1', $fake);

        $registry->get('tenant-7')->account()->me();
        $registry->using(new Profile('tenant-99', 'ad-hoc-key'))->account()->me();

        self::assertSame('key-of-tenant-7', $fake->requests('tenant-7')[0]->header('X-Api-Key'));
        self::assertSame('ad-hoc-key', $fake->requests('tenant-99')[0]->header('X-Api-Key'));
        self::assertTrue($registry->has('tenant-3'));
        self::assertFalse($registry->has('other'));
    }

    #[Test]
    public function level4PerMessageSelectionThroughHeaders(): void
    {
        $fake = new FakeHttpClientFactory();
        $registry = new ClientRegistry(
            StaticProfileResolver::fromConfig(['default' => ['api_key' => 'k1'], 'transactional' => ['api_key' => 'k2']]),
            httpClientFactory: $fake,
        );

        $options = HeaderOptions::fromHeaders(['X-SenderTR-Profile' => 'transactional', 'X-SenderTR-Template' => 'welcome']);
        $registry->select(messageProfile: $options->profile)->messages()->send(
            $options->applyTo(new SendRequest(to: 'a@example.com')),
            $options->idempotencyKey,
        );

        $fake->assertSentWithProfile('transactional');
        $fake->assertSent(static fn(RecordedRequest $r): bool => $r->json() === ['to' => 'a@example.com', 'template' => 'welcome']);
        self::assertNotNull($options->profile);
        self::assertSame($registry->get($options->profile), $registry->select(messageProfile: $options->profile));

        // Without a per-message selector the configured default is used.
        $registry->select(messageProfile: HeaderOptions::fromHeaders([])->profile)->account()->me();
        $fake->assertSentWithProfile('default');
    }

    #[Test]
    public function theResolutionOrderIsExplicitThenMessageThenConfiguredDefault(): void
    {
        $registry = new ClientRegistry(
            StaticProfileResolver::fromConfig(['default' => ['api_key' => 'a'], 'configured' => ['api_key' => 'b'], 'message' => ['api_key' => 'c'], 'explicit' => ['api_key' => 'd']]),
            'configured',
            new FakeHttpClientFactory(),
        );

        self::assertSame('explicit', $registry->select('explicit', 'message')->profile()->name);
        self::assertSame('message', $registry->select(null, 'message')->profile()->name);
        self::assertSame('message', $registry->select('', 'message')->profile()->name);
        self::assertSame('configured', $registry->select()->profile()->name);
        self::assertSame('configured', $registry->get()->profile()->name);

        $unconfigured = new ClientRegistry(StaticProfileResolver::fromConfig(['default' => ['api_key' => 'a']]), httpClientFactory: new FakeHttpClientFactory());
        self::assertSame('default', $unconfigured->select()->profile()->name);
        self::assertSame('default', $unconfigured->selectName(null, null));
    }

    #[Test]
    public function anUnknownProfileThrowsWithoutFallback(): void
    {
        $registry = new ClientRegistry(StaticProfileResolver::fromConfig(['default' => ['api_key' => 'a']]), httpClientFactory: new FakeHttpClientFactory());

        foreach ([static fn() => $registry->get('missing'), static fn() => $registry->select(null, 'missing')] as $call) {
            try {
                $call();
                self::fail('ProfileNotFoundException expected.');
            } catch (ProfileNotFoundException $e) {
                self::assertSame('missing', $e->profileName);
            }
        }

        $noDefault = new ClientRegistry(new StaticProfileResolver(), httpClientFactory: new FakeHttpClientFactory());
        $this->expectException(ProfileNotFoundException::class);
        $noDefault->default();
    }

    #[Test]
    public function clientsAreBuiltLazilyAndCachedByName(): void
    {
        $resolver = new class implements ProfileResolver {
            /** @var list<string> */
            public array $resolved = [];

            #[\Override]
            public function resolve(string $name): Profile
            {
                $this->resolved[] = $name;

                return new Profile($name, 'k');
            }
        };
        $registry = new ClientRegistry($resolver, httpClientFactory: new FakeHttpClientFactory());

        self::assertSame([], $resolver->resolved, 'Nothing is resolved before first use.');

        $first = $registry->get('a');
        self::assertSame($first, $registry->get('a'));
        self::assertSame($registry->default(), $registry->get());
        self::assertSame($registry->get('default'), $registry->default());
        self::assertNotSame($first, $registry->get('b'));
        self::assertSame(['a', 'default', 'b'], $resolver->resolved);
    }

    #[Test]
    public function usingIsNeverCached(): void
    {
        $registry = new ClientRegistry(new StaticProfileResolver(), httpClientFactory: new FakeHttpClientFactory());
        $profile = new Profile('tenant', 'tenant-key');

        $one = $registry->using($profile);
        $two = $registry->using($profile);

        self::assertNotSame($one, $two);
        self::assertSame($profile, $one->profile());
        self::assertFalse($registry->has('tenant'), 'using() does not register the profile.');
    }

    #[Test]
    public function clientsAndRegistriesRedactTheKey(): void
    {
        $registry = new ClientRegistry(StaticProfileResolver::fromConfig(['default' => ['api_key' => self::API_KEY]]), httpClientFactory: new FakeHttpClientFactory());
        $client = $registry->get();

        ob_start();
        var_dump($client, $registry);
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString(self::API_KEY, $dump);
        self::assertStringNotContainsString(self::API_KEY, print_r($client, true));
        self::assertStringNotContainsString(self::API_KEY, print_r($registry, true));
        self::assertStringContainsString('[redacted]', print_r($client, true));
    }
}

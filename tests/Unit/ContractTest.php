<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use SenderTR\ChainProfileResolver;
use SenderTR\Client;
use SenderTR\ClientRegistry;
use SenderTR\EnvProfileResolver;
use SenderTR\Exception\MultipleRecipientsNotSupportedException;
use SenderTR\Exception\ProfileNotFoundException;
use SenderTR\Http\GuzzleHttpClientFactory;
use SenderTR\Http\HttpClientFactory;
use SenderTR\Mail\HeaderOptions;
use SenderTR\Message\SendOutcome;
use SenderTR\Message\SendRequest;
use SenderTR\Profile;
use SenderTR\ProfileResolver;
use SenderTR\Resource\Messages;
use SenderTR\StaticProfileResolver;
use SenderTR\Testing\FakeHttpClientFactory;

/**
 * The public contract (§10) that sendertr/php-symfony, sendertr/php-laravel
 * and sendertr/php-wordpress build on. Changing anything checked here is a
 * breaking change.
 */
final class ContractTest extends TestCase
{
    private static function type(?\ReflectionType $type): string
    {
        return $type === null ? '' : (string) $type;
    }

    /**
     * @param class-string $class
     *
     * @return list<array{string, string, bool}> name, type, optional
     */
    private static function parameters(string $class, string $method): array
    {
        return array_map(
            static fn(\ReflectionParameter $p): array => [$p->getName(), self::type($p->getType()), $p->isOptional()],
            (new \ReflectionMethod($class, $method))->getParameters(),
        );
    }

    #[Test]
    public function profile(): void
    {
        $class = new \ReflectionClass(Profile::class);
        self::assertTrue($class->isReadOnly());
        self::assertTrue($class->isFinal());

        $fields = [
            'name' => 'string',
            'apiKey' => 'string',
            'baseUrl' => 'string',
            'timeout' => 'float',
            'retry' => 'SenderTR\RetryConfig',
            'defaults' => 'SenderTR\ProfileDefaults',
            'splitRecipients' => 'bool',
            'webhookSecret' => '?string',
        ];
        foreach ($fields as $field => $type) {
            $property = $class->getProperty($field);
            self::assertTrue($property->isPublic(), $field);
            self::assertSame($type, self::type($property->getType()), $field);
        }

        self::assertSame(
            [['name', 'string', false], ['config', 'array', false]],
            self::parameters(Profile::class, 'fromArray'),
        );
        self::assertTrue((new \ReflectionMethod(Profile::class, 'fromArray'))->isStatic());

        $profile = Profile::fromArray('p', [
            'api_key' => 'k', 'base_url' => 'https://x.test/v1', 'timeout' => 3, 'retry' => ['max_attempts' => 2],
            'defaults' => ['from_email' => 'a@x.test', 'from_name' => 'A', 'reply_to' => 'r@x.test', 'tags' => ['t'],
                'metadata' => ['m' => 1], 'track_opens' => true, 'track_clicks' => false, 'priority' => 'normal'],
            'split_recipients' => true, 'webhook_secret' => 's',
        ]);
        self::assertSame(['from_email', 'from_name', 'reply_to', 'tags', 'metadata', 'track_opens', 'track_clicks', 'priority'], array_keys($profile->defaults->toArray()));
    }

    #[Test]
    public function profileResolvers(): void
    {
        self::assertTrue((new \ReflectionClass(ProfileResolver::class))->isInterface());
        self::assertSame([['name', 'string', false]], self::parameters(ProfileResolver::class, 'resolve'));
        self::assertSame(Profile::class, self::type((new \ReflectionMethod(ProfileResolver::class, 'resolve'))->getReturnType()));

        foreach ([StaticProfileResolver::class, EnvProfileResolver::class, ChainProfileResolver::class] as $implementation) {
            self::assertTrue((new \ReflectionClass($implementation))->implementsInterface(ProfileResolver::class), $implementation);
        }
        self::assertTrue((new \ReflectionClass(ProfileNotFoundException::class))->isSubclassOf(\SenderTR\Exception\SenderTRException::class));
    }

    #[Test]
    public function httpClientFactory(): void
    {
        self::assertTrue((new \ReflectionClass(HttpClientFactory::class))->isInterface());
        self::assertSame([['profile', Profile::class, false]], self::parameters(HttpClientFactory::class, 'create'));
        self::assertSame(ClientInterface::class, self::type((new \ReflectionMethod(HttpClientFactory::class, 'create'))->getReturnType()));
        self::assertTrue((new \ReflectionClass(GuzzleHttpClientFactory::class))->implementsInterface(HttpClientFactory::class));
        self::assertTrue((new \ReflectionClass(FakeHttpClientFactory::class))->implementsInterface(HttpClientFactory::class));
    }

    #[Test]
    public function guzzleFactoryAppliesTheProfileTimeout(): void
    {
        $client = (new GuzzleHttpClientFactory())->create(new Profile('p', 'k', timeout: 7.5));
        self::assertInstanceOf(\GuzzleHttp\Client::class, $client);

        $config = (new \ReflectionProperty(\GuzzleHttp\Client::class, 'config'))->getValue($client);
        self::assertIsArray($config);
        self::assertSame(7.5, $config['timeout']);
    }

    #[Test]
    public function clientRegistry(): void
    {
        $expected = [
            ['resolver', ProfileResolver::class, false],
            ['defaultProfile', 'string', true],
            ['httpClientFactory', '?' . HttpClientFactory::class, true],
            ['requestFactory', '?' . RequestFactoryInterface::class, true],
            ['streamFactory', '?' . StreamFactoryInterface::class, true],
            ['logger', '?' . LoggerInterface::class, true],
        ];
        self::assertSame($expected, \array_slice(self::parameters(ClientRegistry::class, '__construct'), 0, 6));
        self::assertSame('default', (new \ReflectionMethod(ClientRegistry::class, '__construct'))->getParameters()[1]->getDefaultValue());
        foreach (\array_slice((new \ReflectionMethod(ClientRegistry::class, '__construct'))->getParameters(), 2) as $parameter) {
            self::assertTrue($parameter->isDefaultValueAvailable());
            self::assertNull($parameter->getDefaultValue());
        }

        $methods = [
            'get' => [[['name', '?string', true]], Client::class],
            'default' => [[], Client::class],
            'using' => [[['profile', Profile::class, false]], Client::class],
            'has' => [[['name', 'string', false]], 'bool'],
        ];
        foreach ($methods as $method => [$parameters, $return]) {
            self::assertSame($parameters, self::parameters(ClientRegistry::class, $method), $method);
            self::assertSame($return, self::type((new \ReflectionMethod(ClientRegistry::class, $method))->getReturnType()), $method);
        }
    }

    #[Test]
    public function client(): void
    {
        $class = new \ReflectionClass(Client::class);
        self::assertSame(Profile::class, self::type($class->getMethod('profile')->getReturnType()));

        foreach (['messages', 'templates', 'account', 'webhooks', 'contacts', 'lists', 'segments', 'campaigns', 'verify', 'checkContent'] as $method) {
            self::assertTrue($class->hasMethod($method), $method);
        }
        foreach ($class->getProperties() as $property) {
            self::assertTrue($property->isReadOnly() || $property->isStatic(), 'Client is immutable: ' . $property->getName());
        }
    }

    #[Test]
    public function sendRequest(): void
    {
        $class = new \ReflectionClass(SendRequest::class);
        self::assertTrue($class->isReadOnly());
        self::assertSame([['profile', Profile::class, false]], self::parameters(SendRequest::class, 'withProfileDefaults'));
        self::assertSame('SenderTR\Message\SendRequestBuilder', (string) $class->getMethod('builder')->getReturnType());
    }

    #[Test]
    public function messagesResource(): void
    {
        self::assertSame([['request', SendRequest::class, false], ['idempotencyKey', '?string', true]], self::parameters(Messages::class, 'send'));
        self::assertSame([['messages', 'array', false], ['defaults', '?' . SendRequest::class, true], ['idempotencyKey', '?string', true]], self::parameters(Messages::class, 'sendBatch'));
        self::assertSame([['base', SendRequest::class, false], ['recipients', 'array', false], ['idempotencyKey', '?string', true]], self::parameters(Messages::class, 'sendToEach'));
        self::assertSame([['base', SendRequest::class, false], ['recipients', 'array', false], ['idempotencyKey', '?string', true]], self::parameters(Messages::class, 'sendToRecipients'));
        self::assertSame(SendOutcome::class, self::type((new \ReflectionMethod(Messages::class, 'sendToRecipients'))->getReturnType()));
        self::assertTrue(class_exists(MultipleRecipientsNotSupportedException::class));
    }

    #[Test]
    public function headerOptions(): void
    {
        self::assertSame([
            'X-SenderTR-Profile', 'X-SenderTR-Template', 'X-SenderTR-Variables', 'X-SenderTR-Priority',
            'X-SenderTR-Send-At', 'X-SenderTR-Expires-In', 'X-SenderTR-Track-Opens', 'X-SenderTR-Track-Clicks',
            'X-SenderTR-Idempotency-Key',
        ], HeaderOptions::HEADERS);
        self::assertTrue((new \ReflectionMethod(HeaderOptions::class, 'fromHeaders'))->isStatic());
        self::assertTrue((new \ReflectionClass(HeaderOptions::class))->hasProperty('headersToStrip'));
    }

    #[Test]
    public function fakeHttpClientFactory(): void
    {
        self::assertSame([['callback', 'callable', false], ['message', 'string', true]], self::parameters(FakeHttpClientFactory::class, 'assertSent'));
        self::assertSame([['profile', 'string', false], ['message', 'string', true]], self::parameters(FakeHttpClientFactory::class, 'assertSentWithProfile'));
        self::assertSame([['message', 'string', true]], self::parameters(FakeHttpClientFactory::class, 'assertNothingSent'));
    }

    /**
     * @return iterable<string, array{class-string, string, string}>
     */
    public static function sensitiveParameters(): iterable
    {
        yield 'Profile::__construct apiKey' => [Profile::class, '__construct', 'apiKey'];
        yield 'Profile::__construct webhookSecret' => [Profile::class, '__construct', 'webhookSecret'];
        yield 'Profile::fromArray config' => [Profile::class, 'fromArray', 'config'];
        yield 'StaticProfileResolver::fromConfig profiles' => [StaticProfileResolver::class, 'fromConfig', 'profiles'];
        yield 'EnvProfileResolver::__construct environment' => [EnvProfileResolver::class, '__construct', 'environment'];
        yield 'ClientRegistry::using profile' => [ClientRegistry::class, 'using', 'profile'];
        yield 'Client::__construct profile' => [Client::class, '__construct', 'profile'];
        yield 'GuzzleHttpClientFactory::create profile' => [GuzzleHttpClientFactory::class, 'create', 'profile'];
        yield 'FakeHttpClientFactory::create profile' => [FakeHttpClientFactory::class, 'create', 'profile'];
    }

    /**
     * @param class-string $class
     */
    #[Test]
    #[DataProvider('sensitiveParameters')]
    public function keyParametersAreSensitive(string $class, string $method, string $parameter): void
    {
        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $p) {
            if ($p->getName() === $parameter) {
                self::assertNotSame([], $p->getAttributes(\SensitiveParameter::class));

                return;
            }
        }

        self::fail(\sprintf('%s::%s() has no parameter $%s.', $class, $method, $parameter));
    }

    #[Test]
    public function sensitiveArgumentsAreRedactedFromTraces(): void
    {
        try {
            new Profile('', 'str_secret_key_value');
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString('str_secret_key_value', print_r($e->getTrace(), true));
        }

        $trace = (static fn(#[\SensitiveParameter] string $key): array => (new \Exception())->getTrace())('str_secret_key_value');
        self::assertStringNotContainsString('str_secret_key_value', print_r($trace, true), 'PHP redacts #[\SensitiveParameter] arguments.');
    }
}

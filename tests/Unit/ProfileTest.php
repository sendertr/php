<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SenderTR\ChainProfileResolver;
use SenderTR\Enum\Priority;
use SenderTR\EnvProfileResolver;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\ProfileNotFoundException;
use SenderTR\Profile;
use SenderTR\StaticProfileResolver;

final class ProfileTest extends TestCase
{
    private const string KEY = 'str_live_9b8a7c6d5e4f3a2b1c0d9e8f7a6b5c4d';

    #[Test]
    public function fromArrayReadsEverySnakeCaseKey(): void
    {
        $profile = Profile::fromArray('transactional', [
            'api_key' => self::KEY,
            'base_url' => 'https://api.example.test/v1/',
            'timeout' => 12,
            'retry' => ['max_attempts' => 3],
            'defaults' => [
                'from_email' => 'noreply@example.com',
                'from_name' => 'Mağaza',
                'reply_to' => 'destek@example.com',
                'tags' => ['tx'],
                'metadata' => ['env' => 'prod'],
                'track_opens' => false,
                'track_clicks' => true,
                'priority' => 'critical',
            ],
            'split_recipients' => true,
            'webhook_secret' => 'whsec_x',
            'transport' => 'framework-specific settings are ignored',
        ]);

        self::assertSame('transactional', $profile->name);
        self::assertSame(self::KEY, $profile->apiKey);
        self::assertSame('https://api.example.test/v1', $profile->baseUrl);
        self::assertSame(12.0, $profile->timeout);
        self::assertSame(3, $profile->retry->maxAttempts);
        self::assertTrue($profile->retry->enabled());
        self::assertSame('noreply@example.com', $profile->defaults->fromEmail);
        self::assertSame('Mağaza', $profile->defaults->fromName);
        self::assertSame('destek@example.com', $profile->defaults->replyTo);
        self::assertSame(['tx'], $profile->defaults->tags);
        self::assertSame(['env' => 'prod'], $profile->defaults->metadata);
        self::assertFalse($profile->defaults->trackOpens);
        self::assertTrue($profile->defaults->trackClicks);
        self::assertSame(Priority::Critical, $profile->defaults->priority);
        self::assertTrue($profile->splitRecipients);
        self::assertSame('whsec_x', $profile->webhookSecret);
    }

    #[Test]
    public function fromArrayDefaults(): void
    {
        $profile = Profile::fromArray('default', ['api_key' => self::KEY]);

        self::assertSame('https://api.sendertr.com/v1', $profile->baseUrl);
        self::assertSame(30.0, $profile->timeout);
        self::assertSame(1, $profile->retry->maxAttempts);
        self::assertFalse($profile->retry->enabled());
        self::assertSame([], $profile->defaults->toArray());
        self::assertFalse($profile->splitRecipients);
        self::assertNull($profile->webhookSecret);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfigs(): iterable
    {
        yield 'missing api_key' => [[]];
        yield 'empty api_key' => [['api_key' => ' ']];
        yield 'non-string api_key' => [['api_key' => 123]];
        yield 'relative base_url' => [['api_key' => self::KEY, 'base_url' => 'api.sendertr.com']];
        yield 'zero timeout' => [['api_key' => self::KEY, 'timeout' => 0]];
        yield 'textual timeout' => [['api_key' => self::KEY, 'timeout' => 'slow']];
        yield 'retry not an array' => [['api_key' => self::KEY, 'retry' => 3]];
        yield 'max_attempts zero' => [['api_key' => self::KEY, 'retry' => ['max_attempts' => 0]]];
        yield 'max_attempts float' => [['api_key' => self::KEY, 'retry' => ['max_attempts' => 2.5]]];
        yield 'unknown default' => [['api_key' => self::KEY, 'defaults' => ['form_email' => 'x@example.com']]];
        yield 'invalid priority' => [['api_key' => self::KEY, 'defaults' => ['priority' => 'high']]];
        yield 'tags not strings' => [['api_key' => self::KEY, 'defaults' => ['tags' => [1]]]];
        yield 'metadata a list' => [['api_key' => self::KEY, 'defaults' => ['metadata' => ['a']]]];
        yield 'track_opens not bool' => [['api_key' => self::KEY, 'defaults' => ['track_opens' => 'yes']]];
        yield 'split_recipients not bool' => [['api_key' => self::KEY, 'split_recipients' => 'yes']];
        yield 'webhook_secret not string' => [['api_key' => self::KEY, 'webhook_secret' => 1]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[Test]
    #[DataProvider('invalidConfigs')]
    public function invalidConfigurationThrows(array $config): void
    {
        try {
            Profile::fromArray('default', $config);
            self::fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringNotContainsString(self::KEY, $e->getMessage());
        }
    }

    #[Test]
    public function theKeyIsRedactedFromDumps(): void
    {
        $profile = new Profile('default', self::KEY, webhookSecret: 'whsec_secret_value');

        ob_start();
        var_dump($profile);
        $dump = (string) ob_get_clean();

        foreach ([$dump, print_r($profile, true), json_encode($profile, \JSON_THROW_ON_ERROR)] as $output) {
            self::assertStringNotContainsString(self::KEY, $output);
            self::assertStringNotContainsString('whsec_secret_value', $output);
            self::assertStringContainsString('[redacted]', $output);
            self::assertStringContainsString('default', $output);
        }
    }

    #[Test]
    public function staticResolverResolvesByName(): void
    {
        $a = new Profile('a', 'key-a');
        $resolver = new StaticProfileResolver([$a, new Profile('b', 'key-b')]);

        self::assertSame($a, $resolver->resolve('a'));
        self::assertSame(['a', 'b'], $resolver->names());

        $this->expectException(ProfileNotFoundException::class);
        $resolver->resolve('c');
    }

    #[Test]
    public function staticResolverFromConfig(): void
    {
        $resolver = StaticProfileResolver::fromConfig([
            'default' => ['api_key' => 'k1'],
            'marketing' => ['api_key' => 'k2', 'split_recipients' => true],
        ]);

        self::assertSame('k2', $resolver->resolve('marketing')->apiKey);
        self::assertTrue($resolver->resolve('marketing')->splitRecipients);
    }

    #[Test]
    public function staticResolverRejectsDuplicates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new StaticProfileResolver([new Profile('a', 'k'), new Profile('a', 'k2')]);
    }

    #[Test]
    public function envResolverReadsTheNamingConvention(): void
    {
        $resolver = new EnvProfileResolver([
            'SENDERTR_API_KEY' => 'key-default',
            'SENDERTR_MARKETING_API_KEY' => 'key-marketing',
            'SENDERTR_TRANSACTIONAL_TR_API_KEY' => 'key-tx',
            'SENDERTR_EMPTY_API_KEY' => '',
        ], ['timeout' => 5, 'retry' => ['max_attempts' => 2]]);

        self::assertSame('key-default', $resolver->resolve('default')->apiKey);
        self::assertSame('key-marketing', $resolver->resolve('marketing')->apiKey);
        self::assertSame('key-tx', $resolver->resolve('transactional-tr')->apiKey);
        self::assertSame(5.0, $resolver->resolve('marketing')->timeout);
        self::assertSame(2, $resolver->resolve('marketing')->retry->maxAttempts);

        self::assertSame('SENDERTR_API_KEY', EnvProfileResolver::variableName('default'));
        self::assertSame('SENDERTR_TRANSACTIONAL_TR_API_KEY', EnvProfileResolver::variableName('transactional-tr'));

        foreach (['empty', 'unknown', '---'] as $missing) {
            try {
                $resolver->resolve($missing);
                self::fail('ProfileNotFoundException expected.');
            } catch (ProfileNotFoundException $e) {
                self::assertSame($missing, $e->profileName);
            }
        }
    }

    #[Test]
    public function envResolverAcceptsSenderTRDefaultApiKeyForTheDefaultProfile(): void
    {
        self::assertSame('k', (new EnvProfileResolver(['SENDERTR_DEFAULT_API_KEY' => 'k']))->resolve('default')->apiKey);
        self::assertSame('k1', (new EnvProfileResolver(['SENDERTR_DEFAULT_API_KEY' => 'k2', 'SENDERTR_API_KEY' => 'k1']))->resolve('default')->apiKey);
    }

    #[Test]
    public function envResolverRedactsItsEnvironment(): void
    {
        $resolver = new EnvProfileResolver(['SENDERTR_API_KEY' => self::KEY]);

        self::assertStringNotContainsString(self::KEY, print_r($resolver, true));
    }

    #[Test]
    public function chainResolverAsksEachResolverInOrder(): void
    {
        $chain = new ChainProfileResolver(
            new StaticProfileResolver([new Profile('a', 'static-a')]),
            new EnvProfileResolver(['SENDERTR_A_API_KEY' => 'env-a', 'SENDERTR_B_API_KEY' => 'env-b']),
        );

        self::assertSame('static-a', $chain->resolve('a')->apiKey);
        self::assertSame('env-b', $chain->resolve('b')->apiKey);

        $this->expectException(ProfileNotFoundException::class);
        $chain->resolve('c');
    }
}

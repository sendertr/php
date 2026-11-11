<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\WebhookSignatureException;
use SenderTR\Profile;
use SenderTR\Tests\Support\Fixtures;
use SenderTR\Webhook\WebhookSignature;

final class WebhookSignatureTest extends TestCase
{
    private const string SECRET = 'whsec_3c1e5b2d4f6a8c0e1b3d5f7a9c1e3c1e5b2d4f6a8c0e1b3d5f7a9c1e3c1e5b';
    private const int NOW = 1_762_758_000;

    private static function verifier(int $tolerance = WebhookSignature::DEFAULT_TOLERANCE): WebhookSignature
    {
        return new WebhookSignature(self::SECRET, $tolerance, static fn(): int => self::NOW);
    }

    private static function payload(): string
    {
        return json_encode(Fixtures::webhookEvent(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    #[Test]
    public function aValidSignatureIsAcceptedAndTheEventParsed(): void
    {
        $payload = self::payload();
        $header = WebhookSignature::sign(self::SECRET, $payload, self::NOW - 10);

        // The documented algorithm: HMAC-SHA256 over "<t>.<raw body>".
        self::assertSame(
            \sprintf('t=%d,v1=%s', self::NOW - 10, hash_hmac('sha256', (self::NOW - 10) . '.' . $payload, self::SECRET)),
            $header,
        );
        self::assertTrue(self::verifier()->isValid($payload, $header));

        $event = self::verifier()->parseEvent($payload, $header);
        self::assertSame('bounced', $event->event);
        self::assertSame('evt_01K6PZ3Q9E8W2V7XJ4N0B5C8RD', $event->id);
        self::assertSame('user_unknown', $event->data?->bounceReason);
    }

    #[Test]
    public function headerPartsMayCarrySpacesAndSeveralSignatures(): void
    {
        $payload = self::payload();
        $valid = hash_hmac('sha256', self::NOW . '.' . $payload, self::SECRET);

        self::assertTrue(self::verifier()->isValid($payload, \sprintf(' t=%d , v1=%s, v1=%s', self::NOW, str_repeat('0', 64), $valid)));
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function invalidSignatures(): iterable
    {
        $p = self::payload();

        yield 'missing header' => [null, 'missing'];
        yield 'empty header' => ['  ', 'missing'];
        yield 'no timestamp' => ['v1=' . str_repeat('a', 64), 'malformed'];
        yield 'no v1' => ['t=' . self::NOW, 'malformed'];
        yield 'legacy header value' => [hash_hmac('sha256', $p, self::SECRET), 'malformed'];
        yield 'short v1' => ['t=' . self::NOW . ',v1=abc', 'malformed'];
        yield 'wrong secret' => [WebhookSignature::sign('other-secret', $p, self::NOW), 'does not match'];
        yield 'tampered body' => [WebhookSignature::sign(self::SECRET, $p . ' ', self::NOW), 'does not match'];
        yield 'too old' => [WebhookSignature::sign(self::SECRET, $p, self::NOW - 301), 'seconds away'];
        yield 'too far in the future' => [WebhookSignature::sign(self::SECRET, $p, self::NOW + 301), 'seconds away'];
    }

    #[Test]
    #[DataProvider('invalidSignatures')]
    public function invalidSignaturesAreRejected(?string $header, string $reason): void
    {
        $payload = self::payload();

        self::assertFalse(self::verifier()->isValid($payload, $header));

        try {
            self::verifier()->verify($payload, $header);
            self::fail('WebhookSignatureException expected.');
        } catch (WebhookSignatureException $e) {
            self::assertStringContainsString($reason, $e->getMessage());
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
            self::assertStringNotContainsString(self::SECRET, $e->getTraceAsString());
        }
    }

    #[Test]
    public function theToleranceIsConfigurable(): void
    {
        $payload = self::payload();
        $header = WebhookSignature::sign(self::SECRET, $payload, self::NOW - 400);

        self::assertFalse(self::verifier()->isValid($payload, $header));
        self::assertTrue(self::verifier(600)->isValid($payload, $header));
    }

    #[Test]
    public function aVerifiedPayloadThatIsNotAnObjectIsReported(): void
    {
        $this->expectException(SenderTRException::class);
        $this->expectExceptionMessage('not a JSON object');

        self::verifier()->parseEvent('[1,2]', WebhookSignature::sign(self::SECRET, '[1,2]', self::NOW));
    }

    #[Test]
    public function theVerifierIsBuiltFromTheProfileSecret(): void
    {
        $profile = new Profile('default', 'str_key', webhookSecret: self::SECRET);
        $payload = self::payload();

        self::assertTrue(WebhookSignature::fromProfile($profile)->isValid($payload, WebhookSignature::sign(self::SECRET, $payload, time())));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no webhook_secret');
        WebhookSignature::fromProfile(new Profile('marketing', 'str_key'));
    }

    #[Test]
    public function invalidConfigurationIsRejected(): void
    {
        foreach ([static fn() => new WebhookSignature(''), static fn() => new WebhookSignature(self::SECRET, 0)] as $build) {
            try {
                $build();
                self::fail('InvalidArgumentException expected.');
            } catch (InvalidArgumentException) {
            }
        }
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function theSecretIsRedactedInDumps(): void
    {
        $verifier = self::verifier();

        ob_start();
        var_dump($verifier);
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString(self::SECRET, $dump);
        self::assertStringNotContainsString(self::SECRET, print_r($verifier, true));
        self::assertStringContainsString('[redacted]', $dump);
    }
}

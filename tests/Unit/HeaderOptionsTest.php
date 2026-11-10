<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SenderTR\Enum\Priority;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Mail\HeaderOptions;
use SenderTR\Message\SendRequest;

final class HeaderOptionsTest extends TestCase
{
    #[Test]
    public function itParsesAllNineHeaders(): void
    {
        $options = HeaderOptions::fromHeaders([
            'From' => 'a@example.com',
            'X-SenderTR-Profile' => 'transactional',
            'X-SenderTR-Template' => 'order-created',
            'X-SenderTR-Variables' => '{"name":"Ayşe","order":"1001"}',
            'X-SenderTR-Priority' => 'critical',
            'X-SenderTR-Send-At' => '2026-11-10T09:30:00+03:00',
            'X-SenderTR-Expires-In' => '900',
            'X-SenderTR-Track-Opens' => 'true',
            'X-SenderTR-Track-Clicks' => 'false',
            'X-SenderTR-Idempotency-Key' => 'order-1001',
            'X-Mailer' => 'test',
        ]);

        self::assertSame('transactional', $options->profile);
        self::assertSame('order-created', $options->template);
        self::assertSame(['name' => 'Ayşe', 'order' => '1001'], $options->variables);
        self::assertSame(Priority::Critical, $options->priority);
        self::assertSame('2026-11-10T09:30:00+03:00', $options->sendAt?->format(\DATE_ATOM));
        self::assertSame(900, $options->expiresIn);
        self::assertTrue($options->trackOpens);
        self::assertFalse($options->trackClicks);
        self::assertSame('order-1001', $options->idempotencyKey);
        self::assertFalse($options->isEmpty());
        self::assertSame([
            'X-SenderTR-Profile', 'X-SenderTR-Template', 'X-SenderTR-Variables', 'X-SenderTR-Priority',
            'X-SenderTR-Send-At', 'X-SenderTR-Expires-In', 'X-SenderTR-Track-Opens', 'X-SenderTR-Track-Clicks',
            'X-SenderTR-Idempotency-Key',
        ], $options->headersToStrip);
        self::assertSame(HeaderOptions::HEADERS, $options->headersToStrip);
    }

    #[Test]
    public function namesAreCaseInsensitiveAndStrippedAsGiven(): void
    {
        $options = HeaderOptions::fromHeaders([
            'x-sendertr-profile' => ['marketing'],
            'X-SENDERTR-TRACK-OPENS' => 'Yes',
            'x-SenderTr-priority' => 'NORMAL',
            'Subject' => 'Merhaba',
        ]);

        self::assertSame('marketing', $options->profile);
        self::assertTrue($options->trackOpens);
        self::assertSame(Priority::Normal, $options->priority);
        self::assertSame(['x-sendertr-profile', 'X-SENDERTR-TRACK-OPENS', 'x-SenderTr-priority'], $options->headersToStrip);
    }

    #[Test]
    public function rawHeaderLinesAreAccepted(): void
    {
        $options = HeaderOptions::fromHeaders([
            'Content-Type: text/html; charset=UTF-8',
            'X-SenderTR-Template: welcome',
            'x-sendertr-variables: {"a":"b"}',
        ]);

        self::assertSame('welcome', $options->template);
        self::assertSame(['a' => 'b'], $options->variables);
        self::assertSame(['X-SenderTR-Template', 'x-sendertr-variables'], $options->headersToStrip);
    }

    #[Test]
    public function noSenderTRHeadersGiveEmptyOptions(): void
    {
        $options = HeaderOptions::fromHeaders(['From' => 'a@example.com']);

        self::assertTrue($options->isEmpty());
        self::assertSame([], $options->headersToStrip);
        self::assertNull($options->profile);
        self::assertTrue(HeaderOptions::isSenderTRHeader('x-sendertr-anything'));
        self::assertFalse(HeaderOptions::isSenderTRHeader('X-Sender'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function booleans(): iterable
    {
        foreach (['true', 'TRUE', '1', 'yes', 'on'] as $value) {
            yield 'true: ' . $value => [$value, 'true'];
        }
        foreach (['false', 'False', '0', 'no', 'off'] as $value) {
            yield 'false: ' . $value => [$value, 'false'];
        }
    }

    #[Test]
    #[DataProvider('booleans')]
    public function booleansAreParsed(string $value, string $expected): void
    {
        $options = HeaderOptions::fromHeaders(['X-SenderTR-Track-Clicks' => $value]);

        self::assertSame($expected === 'true', $options->trackClicks);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidHeaders(): iterable
    {
        yield 'variables: not JSON' => [['X-SenderTR-Variables' => '{name: Ayşe}']];
        yield 'variables: a list' => [['X-SenderTR-Variables' => '["a","b"]']];
        yield 'variables: a string' => [['X-SenderTR-Variables' => '"a"']];
        yield 'variables: number value' => [['X-SenderTR-Variables' => '{"order":1001}']];
        yield 'variables: nested value' => [['X-SenderTR-Variables' => '{"a":{"b":"c"}}']];
        yield 'variables: null value' => [['X-SenderTR-Variables' => '{"a":null}']];
        yield 'priority' => [['X-SenderTR-Priority' => 'urgent']];
        yield 'send-at: no time zone' => [['X-SenderTR-Send-At' => '2026-11-10T09:30:00']];
        yield 'send-at: not a date' => [['X-SenderTR-Send-At' => 'tomorrow']];
        yield 'send-at: impossible date' => [['X-SenderTR-Send-At' => '2026-02-30T09:30:00Z']];
        yield 'expires-in: too small' => [['X-SenderTR-Expires-In' => '59']];
        yield 'expires-in: too large' => [['X-SenderTR-Expires-In' => '604801']];
        yield 'expires-in: not an integer' => [['X-SenderTR-Expires-In' => '15m']];
        yield 'track-opens' => [['X-SenderTR-Track-Opens' => 'maybe']];
        yield 'idempotency-key: too long' => [['X-SenderTR-Idempotency-Key' => str_repeat('k', 129)]];
        yield 'empty profile' => [['X-SenderTR-Profile' => '  ']];
        yield 'empty template' => [['X-SenderTR-Template' => '']];
        yield 'unknown header' => [['X-SenderTR-Tempalte' => 'welcome']];
        yield 'repeated header' => [['X-SenderTR-Profile' => 'a', 'x-sendertr-profile' => 'b']];
    }

    /**
     * @param array<string, string> $headers
     */
    #[Test]
    #[DataProvider('invalidHeaders')]
    public function invalidValuesThrow(array $headers): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/X-SenderTR-|SenderTR header/');

        HeaderOptions::fromHeaders($headers);
    }

    #[Test]
    public function multipleValuesForOneHeaderThrow(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        HeaderOptions::fromHeaders(['X-SenderTR-Profile' => ['a', 'b']]);
    }

    #[Test]
    public function acceptedSendAtFormats(): void
    {
        self::assertSame('2026-11-10T06:30:00+00:00', HeaderOptions::fromHeaders(['X-SenderTR-Send-At' => '2026-11-10T06:30:00Z'])->sendAt?->format(\DATE_ATOM));
        self::assertSame('2026-11-10T09:30:00+03:00', HeaderOptions::fromHeaders(['X-SenderTR-Send-At' => '2026-11-10T09:30:00.250+0300'])->sendAt?->format(\DATE_ATOM));
    }

    #[Test]
    public function applyToSetsRequestFieldsAndHeaderValuesWin(): void
    {
        $request = new SendRequest(to: 'a@example.com', subject: 'S', template: 'old', trackOpens: true, priority: Priority::Normal);
        $options = HeaderOptions::fromHeaders([
            'X-SenderTR-Template' => 'new',
            'X-SenderTR-Variables' => '{"x":"y"}',
            'X-SenderTR-Priority' => 'critical',
            'X-SenderTR-Send-At' => '2026-11-10T09:30:00+03:00',
            'X-SenderTR-Expires-In' => '600',
            'X-SenderTR-Track-Opens' => 'false',
            'X-SenderTR-Track-Clicks' => 'true',
            'X-SenderTR-Profile' => 'p',
            'X-SenderTR-Idempotency-Key' => 'k',
        ]);

        self::assertSame([
            'to' => 'a@example.com',
            'subject' => 'S',
            'template' => 'new',
            'variables' => ['x' => 'y'],
            'track_opens' => false,
            'track_clicks' => true,
            'priority' => 'critical',
            'expires_in' => 600,
            'send_at' => '2026-11-10T09:30:00+03:00',
        ], $options->applyTo($request)->toArray());
    }

    #[Test]
    public function applyToWithoutHeadersKeepsTheRequest(): void
    {
        $request = new SendRequest(to: 'a@example.com', subject: 'S', trackClicks: true);

        self::assertSame($request->toArray(), HeaderOptions::fromHeaders([])->applyTo($request)->toArray());
    }
}

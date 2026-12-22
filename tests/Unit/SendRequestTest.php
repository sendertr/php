<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SenderTR\Enum\Priority;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Message\Attachment;
use SenderTR\Message\SendRequest;
use SenderTR\Profile;
use SenderTR\ProfileDefaults;

final class SendRequestTest extends TestCase
{
    #[Test]
    public function theBuilderProducesAnImmutableRequest(): void
    {
        $builder = SendRequest::builder()
            ->to('ayse@example.com')
            ->subject('Siparişiniz alındı')
            ->html('<p>Merhaba</p>')
            ->text('Merhaba')
            ->template('order-created', ['no' => '1001'])
            ->variable('name', 'Ayşe')
            ->from('noreply@example.com', 'Mağaza')
            ->replyTo('destek@example.com')
            ->addCc('cc@example.com')
            ->addBcc('bcc@example.com')
            ->attach(Attachment::fromContent('PDF', 'fatura.pdf', 'application/pdf'))
            ->header('X-Order', '1001')
            ->tag('order')
            ->metadata(['order_id' => 1001])
            ->trackOpens(true)
            ->trackClicks(false)
            ->priority('critical')
            ->expiresIn(900)
            ->sendAt(new \DateTime('2026-11-10T09:30:00+03:00'));

        $request = $builder->build();
        $builder->to('other@example.com');

        self::assertSame('ayse@example.com', $request->to);
        self::assertSame([
            'to' => 'ayse@example.com',
            'subject' => 'Siparişiniz alındı',
            'html' => '<p>Merhaba</p>',
            'text' => 'Merhaba',
            'template' => 'order-created',
            'variables' => ['no' => '1001', 'name' => 'Ayşe'],
            'from_email' => 'noreply@example.com',
            'from_name' => 'Mağaza',
            'reply_to' => 'destek@example.com',
            'cc' => ['cc@example.com'],
            'bcc' => ['bcc@example.com'],
            'attachments' => [['filename' => 'fatura.pdf', 'content' => base64_encode('PDF'), 'content_type' => 'application/pdf']],
            'headers' => ['X-Order' => '1001'],
            'tags' => ['order'],
            'metadata' => ['order_id' => 1001],
            'track_opens' => true,
            'track_clicks' => false,
            'priority' => 'critical',
            'expires_in' => 900,
            'send_at' => '2026-11-10T09:30:00+03:00',
        ], $request->toArray());

        self::assertEquals($request, SendRequest::fromArray($request->toArray()));
        self::assertEquals($request, $request->toBuilder()->build());
    }

    #[Test]
    public function emptyMapsAreEncodedAsJsonObjects(): void
    {
        $request = new SendRequest(to: 'a@example.com', variables: [], metadata: [], headers: []);

        self::assertSame('{"to":"a@example.com","variables":{},"headers":{},"metadata":{}}', json_encode($request->toArray()));
    }

    #[Test]
    public function withProfileDefaultsFillsOnlyUnsetFields(): void
    {
        $profile = new Profile('default', 'key', defaults: new ProfileDefaults(
            fromEmail: 'noreply@example.com',
            fromName: 'SenderTR',
            replyTo: 'destek@example.com',
            tags: ['default-tag'],
            metadata: ['source' => 'profile'],
            trackOpens: true,
            trackClicks: true,
            priority: Priority::Critical,
        ));

        $filled = (new SendRequest(to: 'a@example.com'))->withProfileDefaults($profile);
        self::assertSame([
            'to' => 'a@example.com',
            'from_email' => 'noreply@example.com',
            'from_name' => 'SenderTR',
            'reply_to' => 'destek@example.com',
            'tags' => ['default-tag'],
            'metadata' => ['source' => 'profile'],
            'track_opens' => true,
            'track_clicks' => true,
            'priority' => 'critical',
        ], $filled->toArray());

        $explicit = (new SendRequest(
            to: 'a@example.com',
            fromEmail: 'explicit@example.com',
            fromName: 'Explicit',
            replyTo: 'r@example.com',
            tags: [],
            metadata: ['source' => 'explicit'],
            trackOpens: false,
            trackClicks: false,
            priority: Priority::Normal,
        ))->withProfileDefaults($profile);
        self::assertSame('explicit@example.com', $explicit->fromEmail);
        self::assertSame('Explicit', $explicit->fromName);
        self::assertSame('r@example.com', $explicit->replyTo);
        self::assertSame([], $explicit->tags);
        self::assertSame(['source' => 'explicit'], $explicit->metadata);
        self::assertFalse($explicit->trackOpens);
        self::assertFalse($explicit->trackClicks);
        self::assertSame(Priority::Normal, $explicit->priority);
    }

    #[Test]
    public function withToReturnsACopy(): void
    {
        $base = new SendRequest(to: 'a@example.com', subject: 'S');
        $copy = $base->withTo('b@example.com');

        self::assertSame('a@example.com', $base->to);
        self::assertSame('b@example.com', $copy->to);
        self::assertSame('S', $copy->subject);
        self::assertTrue((new SendRequest())->isEmpty());
        self::assertFalse($base->isEmpty());
    }

    #[Test]
    public function variablesTakeStringNumberBooleanAndNullValues(): void
    {
        $variables = ['ad' => 'Ayşe', 'adet' => 2, 'tutar' => 249.9, 'uye' => true, 'kargo' => false, 'not' => null];
        $request = SendRequest::fromArray(['to' => 'a@example.com', 'template' => 'a1', 'variables' => $variables]);

        self::assertSame($variables, $request->variables);
        self::assertSame($variables, $request->toBuilder()->build()->variables);
        self::assertStringContainsString(
            '"variables":{"ad":"Ayşe","adet":2,"tutar":249.9,"uye":true,"kargo":false,"not":null}',
            (string) json_encode($request->toArray(), \JSON_UNESCAPED_UNICODE),
        );
        self::assertSame(['adet' => 3], SendRequest::builder()->variable('adet', 3)->build()->variables);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidData(): iterable
    {
        yield 'variables with a nested value' => [['variables' => ['a' => ['b' => 'c']]]];
        yield 'variables with a list value' => [['variables' => ['a' => [1]]]];
        yield 'variables with a non-finite number' => [['variables' => ['a' => \INF]]];
        yield 'variables as list' => [['variables' => ['a']]];
        yield 'cc not a list of strings' => [['cc' => [1]]];
        yield 'expires_in too small' => [['expires_in' => 59]];
        yield 'expires_in too large' => [['expires_in' => 604801]];
        yield 'unknown priority' => [['priority' => 'high']];
        yield 'unknown field' => [['too' => 'a@example.com']];
        yield 'bad send_at' => [['send_at' => 'not a date']];
        yield 'metadata as list' => [['metadata' => ['a', 'b']]];
        yield 'subject not a string' => [['subject' => 5]];
        yield 'track_opens not a bool' => [['track_opens' => 'yes']];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidData')]
    public function invalidValuesThrow(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);

        SendRequest::fromArray($data);
    }

    #[Test]
    public function attachmentsEncodePathsAndStreams(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'str');
        self::assertIsString($path);
        file_put_contents($path, "a,b\n1,2\n");

        try {
            $fromPath = Attachment::fromPath($path, 'rapor.csv', 'text/csv');
            self::assertSame(['filename' => 'rapor.csv', 'content' => base64_encode("a,b\n1,2\n"), 'content_type' => 'text/csv'], $fromPath->toArray());

            $detected = Attachment::fromPath($path);
            self::assertSame(basename($path), $detected->filename);

            $resource = fopen($path, 'rb');
            self::assertIsResource($resource);
            $fromResource = Attachment::fromStream($resource, 'r.csv');
            fclose($resource);
            self::assertSame(base64_encode("a,b\n1,2\n"), $fromResource->content);
            self::assertNull($fromResource->contentType);
        } finally {
            unlink($path);
        }

        $fromPsr7 = Attachment::fromStream(Utils::streamFor('binary'), 'b.bin', 'application/octet-stream');
        self::assertSame(base64_encode('binary'), $fromPsr7->content);
        self::assertEquals($fromPsr7, Attachment::fromArray($fromPsr7->toArray()));
    }

    #[Test]
    public function invalidAttachmentsThrow(): void
    {
        $failures = 0;
        foreach ([
            static fn(): Attachment => Attachment::fromPath('/nonexistent/file.pdf'),
            // @phpstan-ignore argument.type (deliberately invalid)
            static fn(): Attachment => Attachment::fromStream('not a stream', 'x'),
            static fn(): Attachment => new Attachment('x.txt', '***not base64***'),
            static fn(): Attachment => new Attachment(' ', base64_encode('x')),
            static fn(): Attachment => Attachment::fromArray(['filename' => 'x']),
        ] as $factory) {
            try {
                $factory();
            } catch (InvalidArgumentException) {
                ++$failures;
            }
        }

        self::assertSame(5, $failures);
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Webhook;

use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\WebhookSignatureException;
use SenderTR\Internal\Json;
use SenderTR\Profile;

/**
 * Verifies the signature of the webhook requests SenderTR sends to your
 * endpoint, as the spec's `webhooks.epostaOlayi` describes:
 *
 *     X-SenderTR-Signature: t=<unix seconds>,v1=<hex>
 *     v1 = HMAC-SHA256(t + "." + raw request body, secret)
 *
 * Requests whose timestamp is more than $tolerance seconds (default 300, the
 * spec's 5 minutes) away from the current time are rejected, which blocks
 * replays. Always pass the raw request body, before any JSON decoding.
 *
 * This is the only signature the API sends: the old X-Webhook-Signature header
 * (HMAC of the body without a timestamp) was removed on 1 December 2026.
 *
 *     $verifier = WebhookSignature::fromProfile($registry->get('default')->profile());
 *     $event = $verifier->parseEvent($rawBody, $request->getHeaderLine(WebhookSignature::HEADER));
 */
final class WebhookSignature
{
    public const string HEADER = 'X-SenderTR-Signature';
    public const string EVENT_ID_HEADER = 'X-Event-Id';
    public const string EVENT_TYPE_HEADER = 'X-Event-Type';
    public const int DEFAULT_TOLERANCE = 300;

    private readonly string $secret;
    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /**
     * @param string                $secret    the subscription's signing secret (returned once by POST /webhooks)
     * @param int                   $tolerance maximum age of a signature, in seconds
     * @param (\Closure(): int)|null $clock     returns the current Unix time; for tests
     */
    public function __construct(
        #[\SensitiveParameter]
        string $secret,
        private readonly int $tolerance = self::DEFAULT_TOLERANCE,
        ?\Closure $clock = null,
    ) {
        if ($secret === '') {
            throw new InvalidArgumentException('The webhook secret must not be empty.');
        }
        if ($tolerance < 1) {
            throw new InvalidArgumentException(\sprintf('The signature tolerance must be at least 1 second, %d given.', $tolerance));
        }

        $this->secret = $secret;
        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * Uses the profile's `webhook_secret`.
     */
    public static function fromProfile(#[\SensitiveParameter] Profile $profile, int $tolerance = self::DEFAULT_TOLERANCE): self
    {
        if ($profile->webhookSecret === null) {
            throw new InvalidArgumentException(\sprintf('Profile "%s" has no webhook_secret.', $profile->name));
        }

        return new self($profile->webhookSecret, $tolerance);
    }

    /**
     * Builds a signature header value; useful to test your webhook endpoint.
     */
    public static function sign(#[\SensitiveParameter] string $secret, string $payload, int $timestamp): string
    {
        return \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp . '.' . $payload, $secret));
    }

    /**
     * @throws WebhookSignatureException when the header is missing or malformed, the signature does not match or
     *                                   the timestamp is outside the tolerance window
     */
    public function verify(string $payload, ?string $signatureHeader): void
    {
        [$timestamp, $signatures] = self::parseHeader($signatureHeader);

        $now = ($this->clock)();
        if (abs($now - $timestamp) > $this->tolerance) {
            throw new WebhookSignatureException(\sprintf(
                'The webhook signature timestamp is %d seconds away from the current time (tolerance: %d).',
                abs($now - $timestamp),
                $this->tolerance,
            ));
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $this->secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new WebhookSignatureException('The webhook signature does not match the payload.');
    }

    public function isValid(string $payload, ?string $signatureHeader): bool
    {
        try {
            $this->verify($payload, $signatureHeader);

            return true;
        } catch (WebhookSignatureException) {
            return false;
        }
    }

    /**
     * Verifies the signature, then decodes the payload into a WebhookEvent.
     *
     * @throws WebhookSignatureException
     * @throws SenderTRException         when the verified payload is not a JSON object
     */
    public function parseEvent(string $payload, ?string $signatureHeader): WebhookEvent
    {
        $this->verify($payload, $signatureHeader);

        try {
            $data = Json::decode($payload);
        } catch (\JsonException) {
            $data = null;
        }

        if (!\is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new SenderTRException('The webhook payload is not a JSON object.');
        }

        return WebhookEvent::fromArray($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['secret' => '[redacted]', 'tolerance' => $this->tolerance];
    }

    /**
     * @return array{int, list<string>}
     */
    private static function parseHeader(?string $header): array
    {
        if ($header === null || trim($header) === '') {
            throw new WebhookSignatureException(\sprintf('The %s header is missing.', self::HEADER));
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_map(trim(...), explode('=', $part, 2) + [1 => '']);
            if ($name === 't' && preg_match('/^\d{1,12}$/', $value) === 1) {
                $timestamp = (int) $value;
            } elseif ($name === 'v1' && preg_match('/^[0-9a-f]{64}$/', $value) === 1) {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new WebhookSignatureException(\sprintf('The %s header is malformed; expected "t=<unix>,v1=<hex>".', self::HEADER));
        }

        return [$timestamp, $signatures];
    }
}

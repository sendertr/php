<?php

declare(strict_types=1);

namespace SenderTR\Mail;

use SenderTR\Enum\Priority;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Validate;
use SenderTR\Message\SendRequest;

/**
 * Per-message send options carried in `X-SenderTR-*` e-mail headers.
 *
 * Framework transports (Symfony Mailer, Laravel, WordPress wp_mail) parse the
 * headers of an outgoing e-mail with fromHeaders(), apply the options, and
 * remove the headers listed in $headersToStrip before sending, so that
 * per-message options behave identically everywhere.
 *
 * Header names are matched case-insensitively. Recognised headers:
 *
 *  - X-SenderTR-Profile          profile name (see ClientRegistry::select())
 *  - X-SenderTR-Template         template key
 *  - X-SenderTR-Variables        JSON object with string values
 *  - X-SenderTR-Priority         normal | critical
 *  - X-SenderTR-Send-At          ISO 8601 date-time with time zone
 *  - X-SenderTR-Expires-In       seconds, 60 to 604800
 *  - X-SenderTR-Track-Opens      true|false (also 1|0, yes|no, on|off)
 *  - X-SenderTR-Track-Clicks     true|false (also 1|0, yes|no, on|off)
 *  - X-SenderTR-Idempotency-Key  at most 128 printable ASCII characters
 *
 * Any other X-SenderTR-* header, a repeated header or an invalid value throws
 * InvalidArgumentException.
 */
final readonly class HeaderOptions
{
    public const string PREFIX = 'X-SenderTR-';

    public const string PROFILE = 'X-SenderTR-Profile';
    public const string TEMPLATE = 'X-SenderTR-Template';
    public const string VARIABLES = 'X-SenderTR-Variables';
    public const string PRIORITY = 'X-SenderTR-Priority';
    public const string SEND_AT = 'X-SenderTR-Send-At';
    public const string EXPIRES_IN = 'X-SenderTR-Expires-In';
    public const string TRACK_OPENS = 'X-SenderTR-Track-Opens';
    public const string TRACK_CLICKS = 'X-SenderTR-Track-Clicks';
    public const string IDEMPOTENCY_KEY = 'X-SenderTR-Idempotency-Key';

    /** @var list<string> */
    public const array HEADERS = [
        self::PROFILE,
        self::TEMPLATE,
        self::VARIABLES,
        self::PRIORITY,
        self::SEND_AT,
        self::EXPIRES_IN,
        self::TRACK_OPENS,
        self::TRACK_CLICKS,
        self::IDEMPOTENCY_KEY,
    ];

    private const array TRUE_VALUES = ['true', '1', 'yes', 'on'];
    private const array FALSE_VALUES = ['false', '0', 'no', 'off'];

    /**
     * @param array<string, string>|null $variables
     * @param list<string>               $headersToStrip the header names, exactly as given, that consumers must remove before sending
     */
    public function __construct(
        public ?string $profile = null,
        public ?string $template = null,
        public ?array $variables = null,
        public ?Priority $priority = null,
        public ?\DateTimeImmutable $sendAt = null,
        public ?int $expiresIn = null,
        public ?bool $trackOpens = null,
        public ?bool $trackClicks = null,
        public ?string $idempotencyKey = null,
        public array $headersToStrip = [],
    ) {}

    /**
     * Parses the X-SenderTR-* headers out of a header collection. Other
     * headers are ignored.
     *
     * Accepted shapes:
     *  - `['Name' => 'value']` or `['Name' => ['value']]`
     *  - `['Name: value', ...]` (raw header lines, e.g. from wp_mail)
     *
     * @param iterable<mixed, mixed> $headers
     *
     * @throws InvalidArgumentException
     */
    public static function fromHeaders(iterable $headers): self
    {
        $values = [];
        $strip = [];

        foreach ($headers as $name => $value) {
            if (\is_int($name)) {
                if (!\is_string($value) || !str_contains($value, ':')) {
                    continue;
                }
                [$name, $value] = explode(':', $value, 2);
            }
            if (!\is_string($name)) {
                continue;
            }

            $name = trim($name);
            if (!self::isSenderTRHeader($name)) {
                continue;
            }

            $canonical = self::canonicalName($name);
            if ($canonical === null) {
                throw new InvalidArgumentException(\sprintf(
                    'Unknown SenderTR header "%s". Supported headers: %s.',
                    $name,
                    implode(', ', self::HEADERS),
                ));
            }

            if (\is_array($value)) {
                if (\count($value) !== 1) {
                    throw new InvalidArgumentException(\sprintf('The %s header must have exactly one value.', $canonical));
                }
                $value = reset($value);
            }
            if ($value instanceof \Stringable) {
                $value = (string) $value;
            }
            if (!\is_string($value)) {
                throw new InvalidArgumentException(\sprintf('The %s header value must be a string.', $canonical));
            }

            if (\array_key_exists($canonical, $values)) {
                throw new InvalidArgumentException(\sprintf('The %s header is given more than once.', $canonical));
            }

            $values[$canonical] = trim($value);
            $strip[] = $name;
        }

        return new self(
            profile: self::nonEmpty($values, self::PROFILE),
            template: self::nonEmpty($values, self::TEMPLATE),
            variables: self::variables($values),
            priority: self::priority($values),
            sendAt: self::sendAt($values),
            expiresIn: self::expiresIn($values),
            trackOpens: self::bool($values, self::TRACK_OPENS),
            trackClicks: self::bool($values, self::TRACK_CLICKS),
            idempotencyKey: self::idempotencyKey($values),
            headersToStrip: $strip,
        );
    }

    /**
     * Whether a header name starts with X-SenderTR- (case-insensitive).
     */
    public static function isSenderTRHeader(string $name): bool
    {
        return strncasecmp(trim($name), self::PREFIX, \strlen(self::PREFIX)) === 0;
    }

    /**
     * Applies the parsed options to a request. Header values win over values
     * already set on the request. Profile and Idempotency-Key are not request
     * fields: pass them to ClientRegistry::select() and to the send method.
     */
    public function applyTo(SendRequest $request): SendRequest
    {
        $builder = $request->toBuilder();

        if ($this->template !== null) {
            $builder->template($this->template);
        }
        if ($this->variables !== null) {
            $builder->variables($this->variables);
        }
        if ($this->priority !== null) {
            $builder->priority($this->priority);
        }
        if ($this->sendAt !== null) {
            $builder->sendAt($this->sendAt);
        }
        if ($this->expiresIn !== null) {
            $builder->expiresIn($this->expiresIn);
        }
        if ($this->trackOpens !== null) {
            $builder->trackOpens($this->trackOpens);
        }
        if ($this->trackClicks !== null) {
            $builder->trackClicks($this->trackClicks);
        }

        return $builder->build();
    }

    /**
     * True when no X-SenderTR-* header was present.
     */
    public function isEmpty(): bool
    {
        return $this->headersToStrip === [];
    }

    private static function canonicalName(string $name): ?string
    {
        foreach (self::HEADERS as $header) {
            if (strcasecmp($header, $name) === 0) {
                return $header;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $values
     */
    private static function nonEmpty(array $values, string $header): ?string
    {
        if (!\array_key_exists($header, $values)) {
            return null;
        }
        if ($values[$header] === '') {
            throw new InvalidArgumentException(\sprintf('The %s header must not be empty.', $header));
        }

        return $values[$header];
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, string>|null
     */
    private static function variables(array $values): ?array
    {
        $raw = self::nonEmpty($values, self::VARIABLES);
        if ($raw === null) {
            return null;
        }

        try {
            $decoded = json_decode($raw, false, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException(\sprintf('The %s header must be valid JSON: %s.', self::VARIABLES, $e->getMessage()));
        }

        if (!$decoded instanceof \stdClass) {
            throw new InvalidArgumentException(\sprintf('The %s header must be a JSON object, e.g. {"name":"Ayşe"}.', self::VARIABLES));
        }

        $variables = [];
        foreach (get_object_vars($decoded) as $key => $value) {
            if (!\is_string($value)) {
                throw new InvalidArgumentException(\sprintf(
                    'The %s header must be a JSON object with string values; "%s" is %s.',
                    self::VARIABLES,
                    $key,
                    get_debug_type($value),
                ));
            }
            $variables[(string) $key] = $value;
        }

        return $variables;
    }

    /**
     * @param array<string, string> $values
     */
    private static function priority(array $values): ?Priority
    {
        $raw = self::nonEmpty($values, self::PRIORITY);
        if ($raw === null) {
            return null;
        }

        return Priority::tryFrom(strtolower($raw)) ?? throw new InvalidArgumentException(\sprintf(
            'The %s header must be "normal" or "critical", "%s" given.',
            self::PRIORITY,
            $raw,
        ));
    }

    /**
     * @param array<string, string> $values
     */
    private static function sendAt(array $values): ?\DateTimeImmutable
    {
        $raw = self::nonEmpty($values, self::SEND_AT);
        if ($raw === null) {
            return null;
        }

        $pattern = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})$/i';
        if (preg_match($pattern, $raw) !== 1) {
            throw new InvalidArgumentException(\sprintf(
                'The %s header must be an ISO 8601 date-time with a time zone, e.g. 2026-11-10T09:30:00+03:00; "%s" given.',
                self::SEND_AT,
                $raw,
            ));
        }

        try {
            $date = new \DateTimeImmutable($raw);
        } catch (\Exception) {
            throw new InvalidArgumentException(\sprintf('The %s header is not a valid date-time: "%s".', self::SEND_AT, $raw));
        }

        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && $errors['warning_count'] > 0) {
            throw new InvalidArgumentException(\sprintf('The %s header is not a valid date-time: "%s".', self::SEND_AT, $raw));
        }

        return $date;
    }

    /**
     * @param array<string, string> $values
     */
    private static function expiresIn(array $values): ?int
    {
        $raw = self::nonEmpty($values, self::EXPIRES_IN);
        if ($raw === null) {
            return null;
        }

        if (preg_match('/^\d{1,7}$/', $raw) !== 1
            || (int) $raw < SendRequest::EXPIRES_IN_MIN
            || (int) $raw > SendRequest::EXPIRES_IN_MAX) {
            throw new InvalidArgumentException(\sprintf(
                'The %s header must be a whole number of seconds between %d and %d, "%s" given.',
                self::EXPIRES_IN,
                SendRequest::EXPIRES_IN_MIN,
                SendRequest::EXPIRES_IN_MAX,
                $raw,
            ));
        }

        return (int) $raw;
    }

    /**
     * @param array<string, string> $values
     */
    private static function bool(array $values, string $header): ?bool
    {
        $raw = self::nonEmpty($values, $header);
        if ($raw === null) {
            return null;
        }

        $normalized = strtolower($raw);
        if (\in_array($normalized, self::TRUE_VALUES, true)) {
            return true;
        }
        if (\in_array($normalized, self::FALSE_VALUES, true)) {
            return false;
        }

        throw new InvalidArgumentException(\sprintf('The %s header must be "true" or "false", "%s" given.', $header, $raw));
    }

    /**
     * @param array<string, string> $values
     */
    private static function idempotencyKey(array $values): ?string
    {
        $raw = self::nonEmpty($values, self::IDEMPOTENCY_KEY);
        if ($raw === null) {
            return null;
        }

        try {
            return Validate::idempotencyKey($raw);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException(\sprintf('Invalid %s header: %s', self::IDEMPOTENCY_KEY, $e->getMessage()));
        }
    }
}

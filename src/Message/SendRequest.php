<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Enum\Priority;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Json;
use SenderTR\Internal\Validate;
use SenderTR\Profile;

/**
 * An immutable transactional message: the `SendRequest` schema of the OpenAPI
 * spec. Build one with the constructor's named arguments, with
 * SendRequest::builder(), or from wire-format data with fromArray().
 *
 * Every field is optional here because /send/batch also accepts a partial
 * request as `defaults`; the API validates required fields (`to`, `subject`
 * unless a `template` is given).
 */
final readonly class SendRequest
{
    public const int EXPIRES_IN_MIN = 60;
    public const int EXPIRES_IN_MAX = 604800;

    /** @var array<string, string|int|float|bool|null>|null */
    public ?array $variables;
    /** @var list<string>|null */
    public ?array $cc;
    /** @var list<string>|null */
    public ?array $bcc;
    /** @var list<Attachment>|null */
    public ?array $attachments;
    /** @var array<string, string>|null */
    public ?array $headers;
    /** @var list<string>|null */
    public ?array $tags;
    /** @var array<string, mixed>|null */
    public ?array $metadata;

    /**
     * @param array<string, string|int|float|bool|null>|null $variables template variables (flat keys; the API
     *                                   writes true as "1", false and null as an empty string)
     * @param list<string>|null          $cc
     * @param list<string>|null          $bcc
     * @param list<Attachment>|null      $attachments
     * @param array<string, string>|null $headers     custom e-mail headers
     * @param list<string>|null          $tags
     * @param array<string, mixed>|null  $metadata
     * @param int|null                   $expiresIn   message lifetime in seconds (60 to 604800)
     */
    public function __construct(
        public ?string $to = null,
        public ?string $subject = null,
        public ?string $html = null,
        public ?string $text = null,
        public ?string $template = null,
        ?array $variables = null,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $replyTo = null,
        ?array $cc = null,
        ?array $bcc = null,
        ?array $attachments = null,
        ?array $headers = null,
        ?array $tags = null,
        ?array $metadata = null,
        public ?bool $trackOpens = null,
        public ?bool $trackClicks = null,
        public ?Priority $priority = null,
        public ?int $expiresIn = null,
        public ?\DateTimeImmutable $sendAt = null,
    ) {
        $this->variables = $variables === null ? null : Validate::scalarMap($variables, 'variables');
        $this->cc = $cc === null ? null : Validate::stringList($cc, 'cc');
        $this->bcc = $bcc === null ? null : Validate::stringList($bcc, 'bcc');
        $this->headers = $headers === null ? null : Validate::stringMap($headers, 'headers');
        $this->tags = $tags === null ? null : Validate::stringList($tags, 'tags');
        $this->metadata = $metadata === null ? null : Validate::map($metadata, 'metadata');

        if ($attachments !== null) {
            if (!array_is_list($attachments)) {
                throw new InvalidArgumentException('attachments must be a list of SenderTR\Message\Attachment.');
            }
            foreach ($attachments as $attachment) {
                if (!$attachment instanceof Attachment) {
                    throw new InvalidArgumentException('attachments must be a list of SenderTR\Message\Attachment.');
                }
            }
        }
        $this->attachments = $attachments;

        if ($expiresIn !== null && ($expiresIn < self::EXPIRES_IN_MIN || $expiresIn > self::EXPIRES_IN_MAX)) {
            throw new InvalidArgumentException(\sprintf(
                'expires_in must be between %d and %d seconds, %d given.',
                self::EXPIRES_IN_MIN,
                self::EXPIRES_IN_MAX,
                $expiresIn,
            ));
        }
    }

    public static function builder(): SendRequestBuilder
    {
        return new SendRequestBuilder();
    }

    /**
     * A builder pre-filled with this request's values.
     */
    public function toBuilder(): SendRequestBuilder
    {
        return SendRequestBuilder::fromRequest($this);
    }

    /**
     * Builds a request from wire-format (snake_case) data, as accepted by the API.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $known = [
            'to', 'subject', 'html', 'text', 'template', 'variables', 'from_email', 'from_name', 'reply_to',
            'cc', 'bcc', 'attachments', 'headers', 'tags', 'metadata', 'track_opens', 'track_clicks',
            'priority', 'expires_in', 'send_at',
        ];
        $unknown = array_diff(array_map(strval(...), array_keys($data)), $known);
        if ($unknown !== []) {
            throw new InvalidArgumentException(\sprintf('Unknown SendRequest field(s): %s.', implode(', ', $unknown)));
        }

        $priority = $data['priority'] ?? null;
        if (\is_string($priority)) {
            $priority = Priority::tryFrom($priority)
                ?? throw new InvalidArgumentException(\sprintf('priority must be one of: normal, critical; "%s" given.', $priority));
        }
        if ($priority !== null && !$priority instanceof Priority) {
            throw new InvalidArgumentException('priority must be a string or a SenderTR\Enum\Priority.');
        }

        $sendAt = $data['send_at'] ?? null;
        if (\is_string($sendAt)) {
            try {
                $sendAt = new \DateTimeImmutable($sendAt);
            } catch (\Exception) {
                throw new InvalidArgumentException(\sprintf('send_at must be an ISO 8601 date-time, "%s" given.', $sendAt));
            }
        } elseif ($sendAt instanceof \DateTimeInterface) {
            $sendAt = \DateTimeImmutable::createFromInterface($sendAt);
        } elseif ($sendAt !== null) {
            throw new InvalidArgumentException('send_at must be an ISO 8601 string or a DateTimeInterface.');
        }

        $attachments = $data['attachments'] ?? null;
        if (\is_array($attachments)) {
            $list = [];
            foreach ($attachments as $attachment) {
                $list[] = match (true) {
                    $attachment instanceof Attachment => $attachment,
                    \is_array($attachment) => Attachment::fromArray($attachment),
                    default => throw new InvalidArgumentException('Each attachment must be an array or a SenderTR\Message\Attachment.'),
                };
            }
            $attachments = $list;
        } elseif ($attachments !== null) {
            throw new InvalidArgumentException('attachments must be a list.');
        }

        return new self(
            to: self::str($data, 'to'),
            subject: self::str($data, 'subject'),
            html: self::str($data, 'html'),
            text: self::str($data, 'text'),
            template: self::str($data, 'template'),
            variables: self::scalarMap($data, 'variables'),
            fromEmail: self::str($data, 'from_email'),
            fromName: self::str($data, 'from_name'),
            replyTo: self::str($data, 'reply_to'),
            cc: self::stringList($data, 'cc'),
            bcc: self::stringList($data, 'bcc'),
            attachments: $attachments,
            headers: self::stringMap($data, 'headers'),
            tags: self::stringList($data, 'tags'),
            metadata: self::arr($data, 'metadata'),
            trackOpens: self::bool($data, 'track_opens'),
            trackClicks: self::bool($data, 'track_clicks'),
            priority: $priority,
            expiresIn: self::int($data, 'expires_in'),
            sendAt: $sendAt,
        );
    }

    /**
     * Fills unset fields with the profile's defaults (from_email, from_name,
     * reply_to, tags, metadata, track_opens, track_clicks, priority). Explicit
     * values always win, including empty tags or metadata.
     */
    public function withProfileDefaults(Profile $profile): self
    {
        $defaults = $profile->defaults;

        return new self(
            to: $this->to,
            subject: $this->subject,
            html: $this->html,
            text: $this->text,
            template: $this->template,
            variables: $this->variables,
            fromEmail: $this->fromEmail ?? $defaults->fromEmail,
            fromName: $this->fromName ?? $defaults->fromName,
            replyTo: $this->replyTo ?? $defaults->replyTo,
            cc: $this->cc,
            bcc: $this->bcc,
            attachments: $this->attachments,
            headers: $this->headers,
            tags: $this->tags ?? $defaults->tags,
            metadata: $this->metadata ?? $defaults->metadata,
            trackOpens: $this->trackOpens ?? $defaults->trackOpens,
            trackClicks: $this->trackClicks ?? $defaults->trackClicks,
            priority: $this->priority ?? $defaults->priority,
            expiresIn: $this->expiresIn,
            sendAt: $this->sendAt,
        );
    }

    /**
     * A copy addressed to another recipient.
     */
    public function withTo(string $to): self
    {
        return $this->toBuilder()->to($to)->build();
    }

    public function isEmpty(): bool
    {
        return $this->toArray() === [];
    }

    /**
     * The wire-format (snake_case) body, omitting unset fields.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'to' => $this->to,
            'subject' => $this->subject,
            'html' => $this->html,
            'text' => $this->text,
            'template' => $this->template,
            'variables' => $this->variables === null ? null : Json::object($this->variables),
            'from_email' => $this->fromEmail,
            'from_name' => $this->fromName,
            'reply_to' => $this->replyTo,
            'cc' => $this->cc,
            'bcc' => $this->bcc,
            'attachments' => $this->attachments === null
                ? null
                : array_map(static fn(Attachment $attachment): array => $attachment->toArray(), $this->attachments),
            'headers' => $this->headers === null ? null : Json::object($this->headers),
            'tags' => $this->tags,
            'metadata' => $this->metadata === null ? null : Json::object($this->metadata),
            'track_opens' => $this->trackOpens,
            'track_clicks' => $this->trackClicks,
            'priority' => $this->priority?->value,
            'expires_in' => $this->expiresIn,
            'send_at' => $this->sendAt?->format(\DateTimeInterface::ATOM),
        ];

        return array_filter($data, static fn(mixed $value): bool => $value !== null);
    }

    /**
     * @param array<mixed> $data
     */
    private static function str(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !\is_string($value)) {
            throw new InvalidArgumentException(\sprintf('%s must be a string.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function bool(array $data, string $key): ?bool
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !\is_bool($value)) {
            throw new InvalidArgumentException(\sprintf('%s must be a boolean.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !\is_int($value)) {
            throw new InvalidArgumentException(\sprintf('%s must be an integer.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, string>|null
     */
    private static function stringMap(array $data, string $key): ?array
    {
        $value = self::arr($data, $key);

        return $value === null ? null : Validate::stringMap($value, $key);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, string|int|float|bool|null>|null
     */
    private static function scalarMap(array $data, string $key): ?array
    {
        $value = self::arr($data, $key);

        return $value === null ? null : Validate::scalarMap($value, $key);
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>|null
     */
    private static function stringList(array $data, string $key): ?array
    {
        $value = self::arr($data, $key);

        return $value === null ? null : Validate::stringList($value, $key);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>|null
     */
    private static function arr(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;
        if ($value instanceof \stdClass) {
            $value = (array) $value;
        }
        if ($value !== null && !\is_array($value)) {
            throw new InvalidArgumentException(\sprintf('%s must be an array.', $key));
        }

        return $value;
    }
}

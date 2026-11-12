<?php

declare(strict_types=1);

namespace SenderTR;

use SenderTR\Enum\Priority;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Validate;

/**
 * Default send options of a profile. They fill in the fields a SendRequest
 * leaves unset; explicit request values always win.
 */
final readonly class ProfileDefaults
{
    /**
     * The snake_case configuration keys accepted under `defaults`.
     *
     * @var list<string>
     */
    public const array KEYS = [
        'from_email',
        'from_name',
        'reply_to',
        'tags',
        'metadata',
        'track_opens',
        'track_clicks',
        'priority',
    ];

    /**
     * @param list<string>|null         $tags
     * @param array<string, mixed>|null $metadata
     */
    public function __construct(
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $replyTo = null,
        public ?array $tags = null,
        public ?array $metadata = null,
        public ?bool $trackOpens = null,
        public ?bool $trackClicks = null,
        public ?Priority $priority = null,
    ) {
        if ($tags !== null) {
            Validate::stringList($tags, 'defaults.tags');
        }
        if ($metadata !== null) {
            Validate::map($metadata, 'defaults.metadata');
        }
    }

    /**
     * Reads the `defaults` section of a profile configuration. Unknown keys are
     * rejected so that typos do not go unnoticed.
     *
     * @param array<mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $unknown = array_diff(array_map(strval(...), array_keys($config)), self::KEYS);
        if ($unknown !== []) {
            throw new InvalidArgumentException(\sprintf(
                'Unknown profile default(s): %s. Allowed keys: %s.',
                implode(', ', $unknown),
                implode(', ', self::KEYS),
            ));
        }

        $priority = $config['priority'] ?? null;
        if (\is_string($priority)) {
            $priority = Priority::tryFrom($priority)
                ?? throw new InvalidArgumentException(\sprintf('defaults.priority must be one of: normal, critical; "%s" given.', $priority));
        }
        if ($priority !== null && !$priority instanceof Priority) {
            throw new InvalidArgumentException('defaults.priority must be a string or a SenderTR\Enum\Priority.');
        }

        $tags = $config['tags'] ?? null;
        if ($tags !== null && !\is_array($tags)) {
            throw new InvalidArgumentException('defaults.tags must be a list of strings.');
        }

        $metadata = $config['metadata'] ?? null;
        if ($metadata !== null && !\is_array($metadata)) {
            throw new InvalidArgumentException('defaults.metadata must be an object (associative array).');
        }

        return new self(
            fromEmail: self::optionalString($config, 'from_email'),
            fromName: self::optionalString($config, 'from_name'),
            replyTo: self::optionalString($config, 'reply_to'),
            tags: $tags === null ? null : Validate::stringList($tags, 'defaults.tags'),
            metadata: $metadata === null ? null : Validate::map($metadata, 'defaults.metadata'),
            trackOpens: self::optionalBool($config, 'track_opens'),
            trackClicks: self::optionalBool($config, 'track_clicks'),
            priority: $priority,
        );
    }

    /**
     * Returns the defaults as snake_case configuration, omitting unset values.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'from_email' => $this->fromEmail,
            'from_name' => $this->fromName,
            'reply_to' => $this->replyTo,
            'tags' => $this->tags,
            'metadata' => $this->metadata,
            'track_opens' => $this->trackOpens,
            'track_clicks' => $this->trackClicks,
            'priority' => $this->priority?->value,
        ], static fn(mixed $value): bool => $value !== null);
    }

    /**
     * @param array<mixed> $config
     */
    private static function optionalString(array $config, string $key): ?string
    {
        $value = $config[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value)) {
            throw new InvalidArgumentException(\sprintf('defaults.%s must be a string.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $config
     */
    private static function optionalBool(array $config, string $key): ?bool
    {
        $value = $config[$key] ?? null;
        if ($value !== null && !\is_bool($value)) {
            throw new InvalidArgumentException(\sprintf('defaults.%s must be a boolean.', $key));
        }

        return $value;
    }
}

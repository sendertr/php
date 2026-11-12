<?php

declare(strict_types=1);

namespace SenderTR;

use SenderTR\Exception\ProfileNotFoundException;

/**
 * Resolves profiles from environment variables:
 *
 *  - `SENDERTR_API_KEY` → profile `default` (`SENDERTR_DEFAULT_API_KEY` is accepted too)
 *  - `SENDERTR_<NAME>_API_KEY` → profile `<name>`, where `<NAME>` is the profile
 *    name upper-cased with every run of non-alphanumeric characters replaced
 *    by `_` (`transactional-tr` → `SENDERTR_TRANSACTIONAL_TR_API_KEY`)
 *
 * Every other setting comes from the optional shared configuration, which uses
 * the snake_case keys of Profile::fromArray().
 */
final class EnvProfileResolver implements ProfileResolver
{
    public const string PREFIX = 'SENDERTR_';
    public const string SUFFIX = '_API_KEY';

    /**
     * @param array<string, mixed>|null $environment variables to read instead of the process environment
     * @param array<mixed>              $config      shared settings applied to every profile (api_key is ignored)
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly ?array $environment = null,
        private readonly array $config = [],
    ) {}

    /**
     * The environment variable that holds the API key of a profile.
     */
    public static function variableName(string $profile): string
    {
        if ($profile === Profile::DEFAULT_NAME) {
            return self::PREFIX . 'API_KEY';
        }

        return self::PREFIX . self::normalize($profile) . self::SUFFIX;
    }

    #[\Override]
    public function resolve(string $name): Profile
    {
        $apiKey = $this->apiKeyFor($name);

        if ($apiKey === null) {
            throw new ProfileNotFoundException($name, \sprintf(
                'SenderTR profile "%s" is not configured: set the %s environment variable.',
                $name,
                self::variableName($name),
            ));
        }

        $config = $this->config;
        $config['api_key'] = $apiKey;

        return Profile::fromArray($name, $config);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'environment' => $this->environment === null ? 'process environment' : '[redacted]',
            'config' => array_diff_key($this->config, ['api_key' => true, 'webhook_secret' => true]),
        ];
    }

    private function apiKeyFor(string $name): ?string
    {
        $variables = [];
        if ($name === Profile::DEFAULT_NAME) {
            $variables[] = self::PREFIX . 'API_KEY';
        }

        $normalized = self::normalize($name);
        if ($normalized !== '') {
            $variables[] = self::PREFIX . $normalized . self::SUFFIX;
        }

        foreach ($variables as $variable) {
            $value = $this->read($variable);
            if ($value !== null && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function read(string $variable): ?string
    {
        if ($this->environment !== null) {
            $value = $this->environment[$variable] ?? null;

            return \is_string($value) ? $value : null;
        }

        $value = getenv($variable);
        if (\is_string($value)) {
            return $value;
        }

        foreach ([$_ENV, $_SERVER] as $source) {
            if (isset($source[$variable]) && \is_string($source[$variable])) {
                return $source[$variable];
            }
        }

        return null;
    }

    private static function normalize(string $profile): string
    {
        return trim(strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $profile)), '_');
    }
}

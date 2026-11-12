<?php

declare(strict_types=1);

namespace SenderTR;

use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use SenderTR\Exception\ProfileNotFoundException;
use SenderTR\Http\GuzzleHttpClientFactory;
use SenderTR\Http\HttpClientFactory;
use SenderTR\Http\Sleeper;

/**
 * Hands out one Client per profile.
 *
 *  - get() builds clients lazily and caches them by profile name.
 *  - using() builds a client for an ad-hoc (e.g. tenant) profile and never
 *    caches it, so tenant keys cannot leak in long-running processes.
 *  - An unknown profile name throws ProfileNotFoundException; there is no
 *    silent fallback.
 *
 * Profile resolution order: explicit per-call profile → per-message selector
 * (e.g. the X-SenderTR-Profile header) → the configured default → `default`.
 * select() applies it.
 */
final class ClientRegistry
{
    /** @var array<string, Client> */
    private array $clients = [];
    private readonly HttpClientFactory $httpClientFactory;
    private readonly RequestFactoryInterface $requestFactory;
    private readonly StreamFactoryInterface $streamFactory;

    /**
     * @param string $defaultProfile the profile get() and default() use when no name is given
     */
    public function __construct(
        private readonly ProfileResolver $resolver,
        private readonly string $defaultProfile = Profile::DEFAULT_NAME,
        ?HttpClientFactory $httpClientFactory = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?Sleeper $sleeper = null,
    ) {
        $psr17 = $requestFactory === null || $streamFactory === null ? new HttpFactory() : null;
        $this->httpClientFactory = $httpClientFactory ?? new GuzzleHttpClientFactory();
        $this->requestFactory = $requestFactory ?? $psr17 ?? new HttpFactory();
        $this->streamFactory = $streamFactory ?? $psr17 ?? new HttpFactory();
    }

    /**
     * The client of a named profile (the configured default when null). Built
     * on first use, then cached by name.
     *
     * @throws ProfileNotFoundException
     */
    public function get(?string $name = null): Client
    {
        $name ??= $this->defaultProfile;

        return $this->clients[$name] ??= $this->build($this->resolver->resolve($name));
    }

    /**
     * The client of the configured default profile.
     *
     * @throws ProfileNotFoundException
     */
    public function default(): Client
    {
        return $this->get($this->defaultProfile);
    }

    /**
     * A new client for the given profile. Never cached: every call returns a
     * new instance.
     */
    public function using(#[\SensitiveParameter] Profile $profile): Client
    {
        return $this->build($profile);
    }

    /**
     * Whether a profile with this name can be resolved.
     */
    public function has(string $name): bool
    {
        if (isset($this->clients[$name])) {
            return true;
        }

        try {
            $this->resolver->resolve($name);

            return true;
        } catch (ProfileNotFoundException) {
            return false;
        }
    }

    /**
     * Applies the resolution order: explicit per-call profile → per-message
     * selector → configured default (→ `default` unless configured otherwise).
     * Null and empty names are skipped; the first given name must exist.
     *
     * @throws ProfileNotFoundException
     */
    public function select(?string $explicitProfile = null, ?string $messageProfile = null): Client
    {
        return $this->get($this->selectName($explicitProfile, $messageProfile));
    }

    /**
     * The profile name select() would use.
     */
    public function selectName(?string $explicitProfile = null, ?string $messageProfile = null): string
    {
        foreach ([$explicitProfile, $messageProfile] as $candidate) {
            if ($candidate !== null && trim($candidate) !== '') {
                return $candidate;
            }
        }

        return $this->defaultProfile;
    }

    public function defaultProfileName(): string
    {
        return $this->defaultProfile;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'defaultProfile' => $this->defaultProfile,
            'cachedProfiles' => array_keys($this->clients),
        ];
    }

    private function build(#[\SensitiveParameter] Profile $profile): Client
    {
        return new Client(
            $profile,
            $this->httpClientFactory->create($profile),
            $this->requestFactory,
            $this->streamFactory,
            $this->logger,
            $this->sleeper,
        );
    }
}

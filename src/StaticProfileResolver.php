<?php

declare(strict_types=1);

namespace SenderTR;

use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\ProfileNotFoundException;

/**
 * Resolves profiles from a fixed set of Profile objects.
 */
final class StaticProfileResolver implements ProfileResolver
{
    /** @var array<string, Profile> */
    private array $profiles = [];

    /**
     * @param iterable<Profile> $profiles
     */
    public function __construct(iterable $profiles = [])
    {
        foreach ($profiles as $profile) {
            if (!$profile instanceof Profile) {
                throw new InvalidArgumentException('StaticProfileResolver accepts SenderTR\Profile instances only.');
            }
            if (isset($this->profiles[$profile->name])) {
                throw new InvalidArgumentException(\sprintf('SenderTR profile "%s" is defined more than once.', $profile->name));
            }
            $this->profiles[$profile->name] = $profile;
        }
    }

    /**
     * Builds the resolver from a `name => config` map, where each config uses
     * the snake_case keys of Profile::fromArray().
     *
     * @param array<mixed> $profiles
     */
    public static function fromConfig(#[\SensitiveParameter] array $profiles): self
    {
        $list = [];
        foreach ($profiles as $name => $config) {
            if (!\is_array($config)) {
                throw new InvalidArgumentException(\sprintf('The configuration of SenderTR profile "%s" must be an array.', $name));
            }
            $list[] = Profile::fromArray((string) $name, $config);
        }

        return new self($list);
    }

    #[\Override]
    public function resolve(string $name): Profile
    {
        return $this->profiles[$name] ?? throw new ProfileNotFoundException($name);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->profiles));
    }
}

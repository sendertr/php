<?php

declare(strict_types=1);

namespace SenderTR;

use SenderTR\Exception\ProfileNotFoundException;

/**
 * Asks several resolvers in order and returns the first profile found.
 */
final class ChainProfileResolver implements ProfileResolver
{
    /** @var list<ProfileResolver> */
    private readonly array $resolvers;

    public function __construct(ProfileResolver ...$resolvers)
    {
        $this->resolvers = array_values($resolvers);
    }

    #[\Override]
    public function resolve(string $name): Profile
    {
        foreach ($this->resolvers as $resolver) {
            try {
                return $resolver->resolve($name);
            } catch (ProfileNotFoundException) {
                continue;
            }
        }

        throw new ProfileNotFoundException($name);
    }
}

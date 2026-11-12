<?php

declare(strict_types=1);

namespace SenderTR;

use SenderTR\Exception\ProfileNotFoundException;

/**
 * Resolves a profile name to a Profile (static config, environment, database,
 * Vault, ...).
 */
interface ProfileResolver
{
    /**
     * @throws ProfileNotFoundException when no profile with this name exists
     */
    public function resolve(string $name): Profile;
}

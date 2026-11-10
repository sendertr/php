<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * No profile with the requested name is configured. The SDK never falls back
 * to another profile silently.
 */
class ProfileNotFoundException extends SenderTRException
{
    public function __construct(public readonly string $profileName, ?string $message = null)
    {
        parent::__construct($message ?? \sprintf('SenderTR profile "%s" is not configured.', $profileName));
    }
}

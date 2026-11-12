<?php

declare(strict_types=1);

namespace SenderTR\Http;

/**
 * Sleeps for real.
 */
final class SystemSleeper implements Sleeper
{
    #[\Override]
    public function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) round($seconds * 1_000_000));
        }
    }
}

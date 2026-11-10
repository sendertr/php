<?php

declare(strict_types=1);

namespace SenderTR\Http;

/**
 * Waits between retry attempts. Inject a fake implementation in tests.
 */
interface Sleeper
{
    public function sleep(float $seconds): void;
}

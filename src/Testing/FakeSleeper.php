<?php

declare(strict_types=1);

namespace SenderTR\Testing;

use SenderTR\Http\Sleeper;

/**
 * A Sleeper that records the requested delays instead of sleeping.
 */
final class FakeSleeper implements Sleeper
{
    /** @var list<float> */
    private array $sleeps = [];

    #[\Override]
    public function sleep(float $seconds): void
    {
        $this->sleeps[] = $seconds;
    }

    /**
     * @return list<float>
     */
    public function sleeps(): array
    {
        return $this->sleeps;
    }

    public function totalSeconds(): float
    {
        return array_sum($this->sleeps);
    }
}

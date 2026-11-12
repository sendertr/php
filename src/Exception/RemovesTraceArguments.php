<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * Removes function arguments from an exception's stack trace.
 *
 * Trace arguments can hold PSR-7 requests (with the X-Api-Key header), profiles
 * or raw configuration arrays. Stripping them guarantees that dumping,
 * exporting or logging an SDK exception can never reveal an API key, whatever
 * the value of zend.exception_ignore_args.
 *
 * @internal
 */
trait RemovesTraceArguments
{
    private function removeTraceArguments(): void
    {
        $property = new \ReflectionProperty(\Exception::class, 'trace');
        $trace = $property->getValue($this);

        if (!\is_array($trace)) {
            return;
        }

        foreach ($trace as $index => $frame) {
            if (\is_array($frame) && \array_key_exists('args', $frame)) {
                unset($frame['args']);
                $trace[$index] = $frame;
            }
        }

        $property->setValue($this, $trace);
    }
}

<?php

declare(strict_types=1);

namespace SenderTR\Http;

use Psr\Http\Client\ClientInterface;
use SenderTR\Profile;

/**
 * Creates the PSR-18 client used for one profile.
 *
 * Framework packages implement this with their framework's built-in HTTP
 * client. The returned client must return a response for every HTTP status and
 * throw Psr\Http\Client\NetworkExceptionInterface on network failures: retries
 * and error mapping are done by the SDK, so the client must not retry or throw
 * on 4xx/5xx itself. It should apply the profile's timeout.
 */
interface HttpClientFactory
{
    public function create(Profile $profile): ClientInterface;
}

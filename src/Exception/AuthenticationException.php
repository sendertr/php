<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 401 Unauthorized or 403 Forbidden: the API key is missing, invalid or not allowed to perform the request.
 */
class AuthenticationException extends SenderTRException {}

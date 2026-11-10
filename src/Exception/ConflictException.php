<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 409 Conflict (for example cancelling a message that is no longer queued).
 */
class ConflictException extends SenderTRException {}

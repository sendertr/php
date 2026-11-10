<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * 402 Payment Required: the account has insufficient credit.
 */
class InsufficientCreditException extends SenderTRException {}

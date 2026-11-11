<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * A webhook request failed signature verification: the X-SenderTR-Signature
 * header is missing or malformed, the signature does not match, or its
 * timestamp is outside the tolerance window. Answer such requests with 4xx
 * and do not process them.
 */
class WebhookSignatureException extends SenderTRException {}

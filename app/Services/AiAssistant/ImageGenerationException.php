<?php

namespace App\Services\AiAssistant;

use RuntimeException;

/**
 * An image that couldn't be made, with words for the page, the HTTP status to answer with, and (when the free
 * tier asks to wait) the seconds until it may try again.
 */
class ImageGenerationException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 503, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}

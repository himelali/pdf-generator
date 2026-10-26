<?php

namespace Himelali\PdfGenerator\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when a driver cannot be set up or a generated PDF cannot be stored.
 */
class PdfGenerationException extends RuntimeException implements PdfException
{
    /**
     * Create a new exception with a sensible default message.
     */
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message ?: 'An error occurred during PDF generation.', $code, $previous);
    }
}

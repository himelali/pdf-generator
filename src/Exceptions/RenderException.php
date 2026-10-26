<?php

namespace Himelali\PdfGenerator\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when an underlying library fails while rendering a document.
 *
 * The original library exception is available through getPrevious().
 */
class RenderException extends RuntimeException implements PdfException
{
    /**
     * Create a new exception with a sensible default message.
     */
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message ?: 'An error occurred while rendering the PDF.', $code, $previous);
    }

    /**
     * Wrap a failure raised by the named driver while rendering.
     */
    public static function fromDriver(string $driver, Throwable $e): self
    {
        return new self("Error rendering PDF with the [{$driver}] driver: " . $e->getMessage(), 0, $e);
    }
}

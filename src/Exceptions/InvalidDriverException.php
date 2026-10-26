<?php

namespace Himelali\PdfGenerator\Exceptions;

use InvalidArgumentException;

/**
 * Thrown when an unknown driver is requested or a driver is registered incorrectly.
 */
class InvalidDriverException extends InvalidArgumentException implements PdfException
{
    /**
     * The requested driver name is not registered.
     */
    public static function unsupported(?string $driver): self
    {
        return new self("PDF driver [{$driver}] is not supported. Please check the configuration.");
    }

    /**
     * The registered class or factory does not produce a PdfRendererInterface.
     */
    public static function invalidRenderer(string $renderer): self
    {
        return new self("The PDF renderer [{$renderer}] must implement PdfRendererInterface.");
    }
}

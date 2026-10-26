<?php

namespace Himelali\PdfGenerator\Exceptions;

/**
 * Thrown when a driver that shells out to an executable cannot find it.
 */
class BinaryNotFoundException extends PdfGenerationException
{
    /**
     * Create a new exception for the given driver and configured binary path.
     */
    public static function forDriver(string $driver, ?string $binary = null): self
    {
        $location = $binary ? " at [{$binary}]" : '';

        return new self("The binary executable for the {$driver} driver was not found{$location}. Please check the configuration.");
    }
}

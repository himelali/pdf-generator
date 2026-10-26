<?php

namespace Himelali\PdfGenerator\Domain;

use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;

/**
 * Page orientation of a document.
 */
enum Orientation: string
{
    case Portrait = 'portrait';
    case Landscape = 'landscape';

    /**
     * Resolve an orientation from an enum case or a string such as
     * "portrait", "landscape", "P" or "L" (case-insensitive).
     *
     * @throws InvalidDocumentException When the value is not a known orientation.
     */
    public static function fromValue(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return match (strtolower(trim($value))) {
            'p', 'portrait' => self::Portrait,
            'l', 'landscape' => self::Landscape,
            default => throw new InvalidDocumentException("Invalid orientation [{$value}]. Use \"portrait\" or \"landscape\"."),
        };
    }

    /**
     * Determine whether this is the landscape orientation.
     */
    public function isLandscape(): bool
    {
        return $this === self::Landscape;
    }
}

<?php

namespace Himelali\PdfGenerator\Domain;

/**
 * Driver-independent font families.
 *
 * Font names such as "DejaVu Sans" or "Helvetica" are not available in every
 * PDF library; a generic family is mapped by each renderer to the best font
 * it has, so a shared default renders on every driver.
 */
enum GenericFont: string
{
    case SansSerif = 'sans-serif';
    case Serif = 'serif';
    case Monospace = 'monospace';

    /**
     * Resolve a generic family from a font name (case-insensitive), or null for a specific font name.
     */
    public static function fromName(string $name): ?self
    {
        return self::tryFrom(strtolower(trim($name)));
    }
}

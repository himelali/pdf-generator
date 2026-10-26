<?php

namespace Himelali\PdfGenerator\Domain;

use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;

/**
 * Page number label printed in the footer of every page.
 *
 * The format uses the driver-independent placeholders {page} and {pages};
 * each renderer swaps them for its own library's page counters.
 */
final readonly class PageNumbering
{
    public const DEFAULT_FORMAT = 'Page {page} of {pages}';

    /**
     * @throws InvalidDocumentException When the format is empty.
     */
    public function __construct(public string $format = self::DEFAULT_FORMAT)
    {
        if (trim($format) === '') {
            throw new InvalidDocumentException('The page number format cannot be empty.');
        }
    }

    /**
     * Replace the {page} and {pages} placeholders with the given values.
     */
    public function format(string|int $page, string|int $pages): string
    {
        return str_replace(['{page}', '{pages}'], [(string) $page, (string) $pages], $this->format);
    }
}

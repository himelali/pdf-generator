<?php

namespace Himelali\PdfGenerator\Testing;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;

/**
 * Renderer for tests: records every document and returns a tiny valid PDF instantly.
 */
final class FakeRenderer implements PdfRendererInterface
{
    /**
     * Minimal, valid one-page A4 PDF (with a correct cross-reference table) returned for every document.
     */
    public const CONTENT = "%PDF-1.4\n"
        . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
        . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
        . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << >> >>\nendobj\n"
        . "xref\n0 4\n"
        . "0000000000 65535 f \n"
        . "0000000009 00000 n \n"
        . "0000000058 00000 n \n"
        . "0000000115 00000 n \n"
        . "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n209\n%%EOF";

    /**
     * Documents rendered so far, in order.
     *
     * @var Document[]
     */
    private array $documents = [];

    /**
     * Record the document and return the fake PDF content.
     */
    public function render(Document $document): string
    {
        $this->documents[] = $document;

        return self::CONTENT;
    }

    /**
     * Get every document rendered so far.
     *
     * @return Document[]
     */
    public function documents(): array
    {
        return $this->documents;
    }
}

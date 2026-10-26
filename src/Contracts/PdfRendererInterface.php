<?php

namespace Himelali\PdfGenerator\Contracts;

use Himelali\PdfGenerator\Domain\Document;

/**
 * Turns a document into PDF bytes using one specific PDF library.
 *
 * Implementations must be stateless, so one instance can render any number
 * of documents (they are cached and shared by the manager).
 */
interface PdfRendererInterface
{
    /**
     * Render the document and return the raw PDF binary content.
     *
     * @throws \Throwable Any library failure; the builder wraps it in a RenderException.
     */
    public function render(Document $document): string;
}

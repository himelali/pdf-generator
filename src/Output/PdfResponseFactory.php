<?php

namespace Himelali\PdfGenerator\Output;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Builds HTTP responses that deliver PDF content to the browser.
 */
final class PdfResponseFactory
{
    /**
     * Name used when the given filename is empty or has no usable ASCII form.
     */
    private const DEFAULT_FILENAME = 'document.pdf';

    /**
     * Create a response that makes the browser download the PDF.
     */
    public function download(string $content, string $filename = self::DEFAULT_FILENAME): Response
    {
        return $this->make($content, $filename, HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    /**
     * Create a response that displays the PDF inside the browser.
     */
    public function inline(string $content, string $filename = self::DEFAULT_FILENAME): Response
    {
        return $this->make($content, $filename, HeaderUtils::DISPOSITION_INLINE);
    }

    /**
     * Create a PDF response with a safe Content-Disposition header.
     */
    private function make(string $content, string $filename, string $disposition): Response
    {
        $filename = $this->sanitize($filename);

        return new Response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $filename, $this->asciiFallback($filename)),
        ]);
    }

    /**
     * Remove path separators and control characters (which could break the header).
     */
    private function sanitize(string $filename): string
    {
        $filename = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', str_replace(['/', '\\'], '-', $filename)));

        return $filename === '' ? self::DEFAULT_FILENAME : $filename;
    }

    /**
     * Build the ASCII filename for browsers that ignore the UTF-8 "filename*" parameter.
     *
     * Transliterates where possible ("Résumé" → "Resume") and falls back to
     * "document.pdf" when nothing usable remains (e.g. Chinese or emoji names).
     */
    private function asciiFallback(string $filename): string
    {
        $fallback = str_replace('%', '', Str::ascii($filename));
        $extension = pathinfo($filename, PATHINFO_EXTENSION);

        if (trim(pathinfo($fallback, PATHINFO_FILENAME)) === '') {
            return $extension === '' ? self::DEFAULT_FILENAME : 'document.' . Str::ascii($extension);
        }

        return $fallback;
    }
}

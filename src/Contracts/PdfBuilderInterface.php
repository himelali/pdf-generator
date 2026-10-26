<?php

namespace Himelali\PdfGenerator\Contracts;

use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageSize;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fluent, driver-independent API for composing and outputting one PDF.
 */
interface PdfBuilderInterface
{
    /**
     * Load HTML content, converting it to UTF-8 from the given encoding.
     */
    public function loadHtml(string $html, string $encoding = 'UTF-8'): static;

    /**
     * Render a Blade view and load the result as HTML.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $mergeData
     */
    public function loadView(string $view, array $data = [], array $mergeData = []): static;

    /**
     * Load HTML content from a local file.
     */
    public function loadFile(string $path, string $encoding = 'UTF-8'): static;

    /**
     * Set the paper size ("A4", "Letter", or [width, height] in mm) and optionally the orientation.
     *
     * @param PageSize|string|array{0: float|int, 1: float|int} $paper
     */
    public function setPaper(PageSize|string|array $paper, Orientation|string|null $orientation = null): static;

    /**
     * Set the orientation: "portrait"/"P" or "landscape"/"L".
     */
    public function setOrientation(Orientation|string $orientation): static;

    /**
     * Switch to landscape orientation.
     */
    public function landscape(): static;

    /**
     * Switch to portrait orientation.
     */
    public function portrait(): static;

    /**
     * Set the margins in mm using CSS shorthand (1 to 4 values), or pass a Margins instance.
     */
    public function setMargins(Margins|float|int $top, float|int|null $right = null, float|int|null $bottom = null, float|int|null $left = null): static;

    /**
     * Set the HTML repeated at the top of every page, or null to remove it.
     */
    public function setHeader(?string $html): static;

    /**
     * Set the HTML repeated at the bottom of every page, or null to remove it.
     */
    public function setFooter(?string $html): static;

    /**
     * Set plain text centred at the bottom of every page, or null to remove it.
     */
    public function setFooterText(?string $text): static;

    /**
     * Enable page numbers (true), use a custom format with {page} and {pages}, or disable them (false).
     */
    public function setPageNumbers(bool|string $format = true): static;

    /**
     * Load custom fonts from the given directory.
     */
    public function setFontDirectory(string $path): static;

    /**
     * Set the font family used when the HTML does not specify one: a generic family
     * ("sans-serif", "serif", "monospace") that works on every driver, or a specific font name.
     */
    public function setDefaultFont(string $family): static;

    /**
     * Set the font size in points used when the HTML does not specify one.
     */
    public function setDefaultFontSize(float|int $points): static;

    /**
     * Set several metadata values at once (title, author, subject, keywords, creator).
     *
     * @param array<string, string|null> $metadata
     */
    public function setMetadata(array $metadata): static;

    /**
     * Set the document title.
     */
    public function setTitle(string $title): static;

    /**
     * Set the document author.
     */
    public function setAuthor(string $author): static;

    /**
     * Set the document subject.
     */
    public function setSubject(string $subject): static;

    /**
     * Set the document keywords.
     */
    public function setKeywords(string $keywords): static;

    /**
     * Set the application that created the document.
     */
    public function setCreator(string $creator): static;

    /**
     * Set one library-specific option for this document.
     */
    public function setOption(string $key, mixed $value): static;

    /**
     * Merge several library-specific options for this document.
     *
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): static;

    /**
     * Get the immutable document built so far.
     */
    public function getDocument(): Document;

    /**
     * Render the document and return the raw PDF binary content.
     */
    public function output(): string;

    /**
     * Render the document and write it to a local path, or to a path on a filesystem disk.
     */
    public function save(string $path, ?string $disk = null): static;

    /**
     * Render the document and return a response that downloads it.
     */
    public function download(string $filename = 'document.pdf'): Response;

    /**
     * Render the document and return a response that displays it in the browser.
     */
    public function stream(string $filename = 'document.pdf'): Response;
}

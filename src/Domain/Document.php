<?php

namespace Himelali\PdfGenerator\Domain;

use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;

/**
 * Immutable description of a PDF: its content, layout, decorations and metadata.
 *
 * A document knows nothing about any PDF library. Renderers translate it
 * into library calls, which keeps every driver interchangeable.
 */
final readonly class Document
{
    public PageSize $paper;
    public Margins $margins;
    public Metadata $metadata;

    /**
     * @param string $html UTF-8 encoded HTML body or full HTML document.
     * @param PageSize|null $paper Paper size, A4 when null.
     * @param Orientation $orientation Page orientation.
     * @param Margins|null $margins Page margins in mm, 10 mm on each side when null.
     * @param string|null $header HTML repeated at the top of every page.
     * @param string|null $footer HTML repeated at the bottom of every page.
     * @param string|null $footerText Plain text centred at the bottom of every page.
     * @param PageNumbering|null $pageNumbering Page number label, or null to hide it.
     * @param string|null $fontDirectory Directory holding custom fonts.
     * @param string|null $defaultFont Font family used when the HTML does not set one: a generic
     *                                 family (sans-serif, serif, monospace) or a specific font name.
     * @param Metadata|null $metadata Document properties (title, author, ...).
     * @param array<string, mixed> $options Library-specific options passed straight to the renderer.
     * @param float|null $defaultFontSize Font size in points used when the HTML does not set one.
     *
     * @throws InvalidDocumentException When the default font size is not positive.
     */
    public function __construct(
        public string $html = '',
        ?PageSize $paper = null,
        public Orientation $orientation = Orientation::Portrait,
        ?Margins $margins = null,
        public ?string $header = null,
        public ?string $footer = null,
        public ?string $footerText = null,
        public ?PageNumbering $pageNumbering = null,
        public ?string $fontDirectory = null,
        public ?string $defaultFont = null,
        ?Metadata $metadata = null,
        public array $options = [],
        public ?float $defaultFontSize = null,
    ) {
        if ($defaultFontSize !== null && $defaultFontSize <= 0) {
            throw new InvalidDocumentException('The default font size must be greater than zero.');
        }

        $this->paper = $paper ?? PageSize::named('A4');
        $this->margins = $margins ?? new Margins();
        $this->metadata = $metadata ?? new Metadata();
    }

    /**
     * Create a document from configuration defaults.
     *
     * Supported keys: paper, orientation, margins, default_font, default_font_size,
     * font_dir, page_numbers (bool or format string) and metadata (array).
     *
     * @param array<string, mixed> $defaults
     *
     * @throws InvalidDocumentException When a value is invalid.
     */
    public static function fromArray(array $defaults): self
    {
        $pageNumbers = $defaults['page_numbers'] ?? null;

        return new self(
            paper: isset($defaults['paper']) ? PageSize::from($defaults['paper']) : null,
            orientation: Orientation::fromValue($defaults['orientation'] ?? Orientation::Portrait),
            margins: isset($defaults['margins']) ? Margins::from($defaults['margins']) : null,
            pageNumbering: match (true) {
                is_string($pageNumbers) => new PageNumbering($pageNumbers),
                $pageNumbers === true => new PageNumbering(),
                default => null,
            },
            fontDirectory: $defaults['font_dir'] ?? null,
            defaultFont: $defaults['default_font'] ?? null,
            metadata: Metadata::fromArray($defaults['metadata'] ?? []),
            defaultFontSize: isset($defaults['default_font_size']) ? (float) $defaults['default_font_size'] : null,
        );
    }

    /**
     * Return a copy with the given HTML content.
     */
    public function withHtml(string $html): self
    {
        return $this->with(['html' => $html]);
    }

    /**
     * Return a copy with the given paper size.
     */
    public function withPaper(PageSize $paper): self
    {
        return $this->with(['paper' => $paper]);
    }

    /**
     * Return a copy with the given orientation.
     */
    public function withOrientation(Orientation $orientation): self
    {
        return $this->with(['orientation' => $orientation]);
    }

    /**
     * Return a copy with the given margins.
     */
    public function withMargins(Margins $margins): self
    {
        return $this->with(['margins' => $margins]);
    }

    /**
     * Return a copy with the given header HTML, or without a header when null.
     */
    public function withHeader(?string $header): self
    {
        return $this->with(['header' => $header]);
    }

    /**
     * Return a copy with the given footer HTML, or without a footer when null.
     */
    public function withFooter(?string $footer): self
    {
        return $this->with(['footer' => $footer]);
    }

    /**
     * Return a copy with the given plain footer text, or without it when null.
     */
    public function withFooterText(?string $footerText): self
    {
        return $this->with(['footerText' => $footerText]);
    }

    /**
     * Return a copy with the given page numbering, or without page numbers when null.
     */
    public function withPageNumbering(?PageNumbering $pageNumbering): self
    {
        return $this->with(['pageNumbering' => $pageNumbering]);
    }

    /**
     * Return a copy that loads custom fonts from the given directory.
     */
    public function withFontDirectory(?string $fontDirectory): self
    {
        return $this->with(['fontDirectory' => $fontDirectory]);
    }

    /**
     * Return a copy with the given default font family.
     */
    public function withDefaultFont(?string $defaultFont): self
    {
        return $this->with(['defaultFont' => $defaultFont]);
    }

    /**
     * Return a copy with the given default font size in points, or the library default when null.
     */
    public function withDefaultFontSize(?float $points): self
    {
        return $this->with(['defaultFontSize' => $points]);
    }

    /**
     * Get the default font as a generic family, or null when it is a specific font name or not set.
     */
    public function genericFont(): ?GenericFont
    {
        return $this->defaultFont === null ? null : GenericFont::fromName($this->defaultFont);
    }

    /**
     * Return a copy with the given metadata.
     */
    public function withMetadata(Metadata $metadata): self
    {
        return $this->with(['metadata' => $metadata]);
    }

    /**
     * Return a copy with the given library-specific options merged over the current ones.
     *
     * @param array<string, mixed> $options
     */
    public function withOptions(array $options): self
    {
        return $this->with(['options' => array_replace($this->options, $options)]);
    }

    /**
     * Determine whether the document has a header.
     *
     * @phpstan-assert-if-true string $this->header
     */
    public function hasHeader(): bool
    {
        return $this->header !== null && $this->header !== '';
    }

    /**
     * Determine whether anything is printed in the footer area.
     */
    public function hasFooter(): bool
    {
        return ($this->footer !== null && $this->footer !== '')
            || ($this->footerText !== null && $this->footerText !== '')
            || $this->pageNumbering !== null;
    }

    /**
     * Copy the document with some constructor arguments replaced.
     *
     * @param array<string, mixed> $changes
     */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}

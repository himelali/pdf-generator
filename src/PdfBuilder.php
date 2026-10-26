<?php

namespace Himelali\PdfGenerator;

use Himelali\PdfGenerator\Contracts\PdfBuilderInterface;
use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;
use Himelali\PdfGenerator\Exceptions\PdfException;
use Himelali\PdfGenerator\Exceptions\PdfGenerationException;
use Himelali\PdfGenerator\Exceptions\RenderException;
use Himelali\PdfGenerator\Output\PdfResponseFactory;
use Himelali\PdfGenerator\Output\PdfWriter;
use Himelali\PdfGenerator\Profiling\RenderProfiler;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Http\Response;
use Illuminate\Support\Traits\Macroable;
use Throwable;
use ValueError;

/**
 * Fluent API for composing one PDF and sending it somewhere.
 *
 * The builder only collects settings into an immutable Document; rendering,
 * storage and HTTP responses are delegated to injected collaborators.
 */
class PdfBuilder implements PdfBuilderInterface
{
    use Macroable;

    /**
     * @param PdfRendererInterface $renderer Library adapter that turns the document into PDF bytes.
     * @param ViewFactory $views Blade view factory used by loadView().
     * @param PdfWriter $writer Writes rendered PDFs for save().
     * @param PdfResponseFactory $responses Builds download() and stream() responses.
     * @param Document $document Starting document, usually built from the configured defaults.
     * @param string $driver Driver name, used in error messages and the render log.
     * @param RenderProfiler|null $profiler Records rendering time and memory when the render log is enabled.
     */
    public function __construct(
        protected readonly PdfRendererInterface $renderer,
        protected readonly ViewFactory $views,
        protected readonly PdfWriter $writer,
        protected readonly PdfResponseFactory $responses,
        protected Document $document = new Document(),
        protected readonly string $driver = 'custom',
        protected readonly ?RenderProfiler $profiler = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function loadHtml(string $html, string $encoding = 'UTF-8'): static
    {
        if (strcasecmp($encoding, 'UTF-8') !== 0) {
            try {
                $converted = mb_convert_encoding($html, 'UTF-8', $encoding);
            } catch (ValueError $e) {
                throw new InvalidDocumentException("Unsupported HTML encoding [{$encoding}].", 0, $e);
            }

            if ($converted === false) {
                throw new InvalidDocumentException("Unable to convert the HTML from [{$encoding}] to UTF-8.");
            }

            $html = $converted;
        }

        return $this->replaceDocument($this->document->withHtml($html));
    }

    /**
     * {@inheritDoc}
     */
    public function loadView(string $view, array $data = [], array $mergeData = []): static
    {
        return $this->loadHtml($this->views->make($view, $data, $mergeData)->render());
    }

    /**
     * {@inheritDoc}
     *
     * @throws PdfGenerationException When the file cannot be read.
     */
    public function loadFile(string $path, string $encoding = 'UTF-8'): static
    {
        $html = is_file($path) ? @file_get_contents($path) : false;

        if ($html === false) {
            throw new PdfGenerationException("Unable to read HTML file [{$path}].");
        }

        return $this->loadHtml($html, $encoding);
    }

    /**
     * {@inheritDoc}
     */
    public function setPaper(PageSize|string|array $paper, Orientation|string|null $orientation = null): static
    {
        // Validate both values before changing anything, so a bad orientation leaves the paper untouched.
        $document = $this->document->withPaper(PageSize::from($paper));

        if ($orientation !== null) {
            $document = $document->withOrientation(Orientation::fromValue($orientation));
        }

        return $this->replaceDocument($document);
    }

    /**
     * {@inheritDoc}
     */
    public function setOrientation(Orientation|string $orientation): static
    {
        return $this->replaceDocument($this->document->withOrientation(Orientation::fromValue($orientation)));
    }

    /**
     * {@inheritDoc}
     */
    public function landscape(): static
    {
        return $this->setOrientation(Orientation::Landscape);
    }

    /**
     * {@inheritDoc}
     */
    public function portrait(): static
    {
        return $this->setOrientation(Orientation::Portrait);
    }

    /**
     * {@inheritDoc}
     */
    public function setMargins(Margins|float|int $top, float|int|null $right = null, float|int|null $bottom = null, float|int|null $left = null): static
    {
        $margins = $top instanceof Margins ? $top : Margins::shorthand($top, $right, $bottom, $left);

        return $this->replaceDocument($this->document->withMargins($margins));
    }

    /**
     * {@inheritDoc}
     */
    public function setHeader(?string $html): static
    {
        return $this->replaceDocument($this->document->withHeader($html));
    }

    /**
     * {@inheritDoc}
     */
    public function setFooter(?string $html): static
    {
        return $this->replaceDocument($this->document->withFooter($html));
    }

    /**
     * {@inheritDoc}
     */
    public function setFooterText(?string $text): static
    {
        return $this->replaceDocument($this->document->withFooterText($text));
    }

    /**
     * {@inheritDoc}
     */
    public function setPageNumbers(bool|string $format = true): static
    {
        $numbering = match (true) {
            $format === true => new PageNumbering(),
            $format === false => null,
            default => new PageNumbering($format),
        };

        return $this->replaceDocument($this->document->withPageNumbering($numbering));
    }

    /**
     * {@inheritDoc}
     *
     * @throws PdfGenerationException When the directory does not exist.
     */
    public function setFontDirectory(string $path): static
    {
        if (! is_dir($path)) {
            throw new PdfGenerationException("Font directory does not exist: {$path}");
        }

        return $this->replaceDocument($this->document->withFontDirectory($path));
    }

    /**
     * {@inheritDoc}
     */
    public function setDefaultFont(string $family): static
    {
        return $this->replaceDocument($this->document->withDefaultFont($family));
    }

    /**
     * {@inheritDoc}
     */
    public function setDefaultFontSize(float|int $points): static
    {
        return $this->replaceDocument($this->document->withDefaultFontSize((float) $points));
    }

    /**
     * {@inheritDoc}
     */
    public function setMetadata(array $metadata): static
    {
        return $this->replaceDocument($this->document->withMetadata($this->document->metadata->with($metadata)));
    }

    /**
     * {@inheritDoc}
     */
    public function setTitle(string $title): static
    {
        return $this->setMetadata(['title' => $title]);
    }

    /**
     * {@inheritDoc}
     */
    public function setAuthor(string $author): static
    {
        return $this->setMetadata(['author' => $author]);
    }

    /**
     * {@inheritDoc}
     */
    public function setSubject(string $subject): static
    {
        return $this->setMetadata(['subject' => $subject]);
    }

    /**
     * {@inheritDoc}
     */
    public function setKeywords(string $keywords): static
    {
        return $this->setMetadata(['keywords' => $keywords]);
    }

    /**
     * {@inheritDoc}
     */
    public function setCreator(string $creator): static
    {
        return $this->setMetadata(['creator' => $creator]);
    }

    /**
     * {@inheritDoc}
     */
    public function setOption(string $key, mixed $value): static
    {
        return $this->setOptions([$key => $value]);
    }

    /**
     * {@inheritDoc}
     */
    public function setOptions(array $options): static
    {
        return $this->replaceDocument($this->document->withOptions($options));
    }

    /**
     * {@inheritDoc}
     */
    public function getDocument(): Document
    {
        return $this->document;
    }

    /**
     * {@inheritDoc}
     *
     * @throws RenderException When the underlying library fails.
     */
    public function output(): string
    {
        $render = fn (): string => $this->renderer->render($this->document);

        try {
            return $this->profiler === null
                ? $render()
                : $this->profiler->profile($this->driver, $this->document, $render);
        } catch (PdfException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw RenderException::fromDriver($this->driver, $e);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws PdfGenerationException When the file cannot be written.
     */
    public function save(string $path, ?string $disk = null): static
    {
        $this->writer->write($this->output(), $path, $disk);

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function download(string $filename = 'document.pdf'): Response
    {
        return $this->responses->download($this->output(), $filename);
    }

    /**
     * {@inheritDoc}
     */
    public function stream(string $filename = 'document.pdf'): Response
    {
        return $this->responses->inline($this->output(), $filename);
    }

    /**
     * Replace the current document and return the builder for chaining.
     */
    protected function replaceDocument(Document $document): static
    {
        $this->document = $document;

        return $this;
    }
}

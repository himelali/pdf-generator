<?php

namespace Himelali\PdfGenerator\Renderers;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Renderers\Fpdf\FpdfDocument;
use Himelali\PdfGenerator\Support\Html;

/**
 * Renders documents with FPDF (https://www.fpdf.org).
 *
 * FPDF cannot lay out HTML: markup is reduced to plain text with line breaks,
 * and text is converted to Windows-1252 for the core fonts.
 */
final class FpdfRenderer implements PdfRendererInterface
{
    /**
     * Default options. A null line height follows the font size.
     */
    private const DEFAULTS = [
        'font' => 'Helvetica',
        'font_size' => 12,
        'line_height' => null,
        'compress' => true,
    ];

    /**
     * Core fonts for each generic family.
     */
    private const GENERIC_FONTS = [
        'sans-serif' => 'Helvetica',
        'serif' => 'Times',
        'monospace' => 'Courier',
    ];

    /**
     * Line height as a multiple of the font size, matching the "normal" line height of browsers.
     */
    private const LINE_HEIGHT_RATIO = 1.2;

    /**
     * FPDF setter for each PDF Info name.
     */
    private const METADATA_SETTERS = [
        'Title' => 'SetTitle',
        'Author' => 'SetAuthor',
        'Subject' => 'SetSubject',
        'Keywords' => 'SetKeywords',
        'Creator' => 'SetCreator',
    ];

    /**
     * Total page count alias that FPDF replaces when the document is closed.
     */
    private const TOTAL_PAGES_ALIAS = '{nb}';

    /**
     * @var array{font: string, font_size: int|float, line_height: int|float|null, compress: bool}
     */
    private readonly array $options;

    /**
     * @param array<string, mixed> $options font and font_size (fallbacks when the document sets none),
     *                                      line_height in mm (null follows the font size) and compress.
     */
    public function __construct(array $options = [])
    {
        $this->options = array_merge(self::DEFAULTS, $options);
    }

    /**
     * Render the document with FPDF.
     */
    public function render(Document $document): string
    {
        $options = array_merge($this->options, $document->options);

        // FPDF normalises the size to portrait and rotates it for "L".
        [$width, $height] = $document->paper->dimensions($document->orientation);
        $pdf = new FpdfDocument($width > $height ? 'L' : 'P', 'mm', [min($width, $height), max($width, $height)]);

        if ($document->fontDirectory !== null) {
            $pdf->setCustomFontDirectory($document->fontDirectory);
        }

        $font = $this->fontName($document, $pdf, $options['font']);
        $fontSize = $document->defaultFontSize ?? (float) $options['font_size'];
        $lineHeight = $options['line_height'] ?? $fontSize * self::LINE_HEIGHT_RATIO / PageSize::POINTS_PER_MM;

        $pdf->SetCompression((bool) $options['compress']);

        foreach ($document->metadata->toPdfInfo() as $name => $value) {
            $pdf->{self::METADATA_SETTERS[$name]}($value, true);
        }

        $pdf->decorate(
            $this->text((string) $document->header),
            $this->text((string) $document->footer),
            $this->encode((string) $document->footerText),
            $document->pageNumbering ? $this->encode($document->pageNumbering->format('{page}', self::TOTAL_PAGES_ALIAS)) : null,
            $font,
        );

        $margins = $document->margins;
        $bottom = $pdf->hasFooter() ? max($margins->bottom, $document->footer ? 30 : 20) : $margins->bottom;

        $pdf->SetMargins($margins->left, $margins->top, $margins->right);
        $pdf->SetAutoPageBreak(true, $bottom);
        $pdf->AliasNbPages(self::TOTAL_PAGES_ALIAS);
        $pdf->AddPage();
        $pdf->SetFont($font, '', $fontSize);
        $pdf->MultiCell(0, $lineHeight, $this->text($document->html));

        return $pdf->Output('S');
    }

    /**
     * Resolve the document's default font to a font FPDF can use.
     *
     * Generic families map to core fonts. A specific font that FPDF does not have
     * (e.g. "DejaVu Sans" shared with the HTML drivers) falls back to the configured font.
     */
    private function fontName(Document $document, FpdfDocument $pdf, string $fallback): string
    {
        $generic = $document->genericFont();

        if ($generic !== null) {
            return self::GENERIC_FONTS[$generic->value];
        }

        return $document->defaultFont !== null && $pdf->supportsFont($document->defaultFont)
            ? $document->defaultFont
            : $fallback;
    }

    /**
     * Reduce HTML to text encoded for FPDF's core fonts.
     */
    private function text(string $html): string
    {
        return $this->encode(Html::toText($html));
    }

    /**
     * Convert UTF-8 text to Windows-1252; unsupported characters become "?".
     */
    private function encode(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }
}

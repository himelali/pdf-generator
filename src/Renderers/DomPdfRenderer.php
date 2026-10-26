<?php

namespace Himelali\PdfGenerator\Renderers;

use Dompdf\Dompdf;
use Dompdf\Options;
use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Support\Html;
use RuntimeException;

/**
 * Renders documents with DomPDF (https://dompdf.github.io).
 */
final class DomPdfRenderer implements PdfRendererInterface
{
    /**
     * Safe defaults: embedded PHP and remote resources are disabled.
     */
    private const DEFAULTS = [
        'isHtml5ParserEnabled' => true,
        'isRemoteEnabled' => false,
        'isPhpEnabled' => false,
        'isFontSubsettingEnabled' => true,
        'defaultFont' => 'DejaVu Sans',
    ];

    /**
     * Unicode fonts bundled with DomPDF for each generic family.
     */
    private const GENERIC_FONTS = [
        'sans-serif' => 'DejaVu Sans',
        'serif' => 'DejaVu Serif',
        'monospace' => 'DejaVu Sans Mono',
    ];

    /**
     * Font size in points of the page number label.
     */
    private const PAGE_NUMBER_SIZE = 9;

    /**
     * Base options, built once and cloned for each document.
     */
    private readonly Options $options;

    /**
     * @param array<string, mixed> $options DomPDF options; camelCase ("isRemoteEnabled") or snake_case ("is_remote_enabled").
     */
    public function __construct(array $options = [])
    {
        $this->options = new Options(array_merge(self::DEFAULTS, $options));
    }

    /**
     * Render the document with DomPDF.
     */
    public function render(Document $document): string
    {
        $dompdf = new Dompdf($this->optionsFor($document));
        $dompdf->setPaper([0, 0, ...$document->paper->dimensionsInPoints($document->orientation)]);
        $dompdf->loadHtml($this->compose($document), 'UTF-8');
        $dompdf->render();

        // Applied after rendering so explicit metadata wins over a <title> tag.
        foreach ($document->metadata->toPdfInfo() as $name => $value) {
            $dompdf->addInfo($name, $value);
        }

        if ($document->pageNumbering !== null) {
            $this->drawPageNumbers($dompdf, $document->pageNumbering, $document->margins);
        }

        return (string) $dompdf->output();
    }

    /**
     * Build the DomPDF options for one document from the shared base options.
     */
    private function optionsFor(Document $document): Options
    {
        $options = clone $this->options;

        $font = $this->fontName($document);
        if ($font !== null) {
            $options->setDefaultFont($font);
        }

        if ($document->fontDirectory !== null) {
            // Installed fonts and their metrics cache live in the custom directory,
            // and @font-face rules may load font files from it.
            $options->setFontDir($document->fontDirectory);
            $options->setFontCache($document->fontDirectory);
            $options->setChroot(array_merge((array) $options->getChroot(), [$document->fontDirectory]));
        }

        if ($document->options !== []) {
            $options->set($document->options);
        }

        return $options;
    }

    /**
     * Add the page margins and the fixed header/footer blocks to the HTML.
     */
    private function compose(Document $document): string
    {
        $margins = $document->margins;
        $insetTop = $this->inset($margins->top);
        $insetBottom = $this->inset($margins->bottom);

        $font = $this->fontName($document);
        $head = Html::baseStyle($font === null ? null : Html::cssFontFamily($font), $document->defaultFontSize)
            . '<style>'
            . "@page { margin: {$margins->top}mm {$margins->right}mm {$margins->bottom}mm {$margins->left}mm; }"
            . '.pdf-generator-header { position: fixed; left: 0; right: 0; top: -' . ($margins->top - $insetTop) . 'mm; }'
            . '.pdf-generator-footer { position: fixed; left: 0; right: 0; bottom: -' . ($margins->bottom - $insetBottom) . 'mm; font-size: 10px; }'
            . '</style>';

        // Fixed elements must precede the content to repeat on every page.
        $chrome = '';
        if ($document->hasHeader()) {
            $chrome .= '<div class="pdf-generator-header">' . $document->header . '</div>';
        }

        // Page numbers are drawn on the canvas, as DomPDF cannot count pages in HTML.
        $footer = Html::footer($document->withPageNumbering(null));
        if ($footer !== '') {
            $chrome .= '<div class="pdf-generator-footer">' . $footer . '</div>';
        }

        return Html::document($document->html, $head, $chrome);
    }

    /**
     * Draw the page number label at the bottom right of every page.
     */
    private function drawPageNumbers(Dompdf $dompdf, PageNumbering $numbering, Margins $margins): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont($dompdf->getOptions()->getDefaultFont())
            ?? $metrics->getFont(self::DEFAULTS['defaultFont'])
            ?? throw new RuntimeException('DomPDF has no font available to draw page numbers.');

        // Reserve room for three-digit values; DomPDF substitutes the placeholders per page.
        $width = $metrics->getTextWidth($numbering->format('000', '000'), $font, self::PAGE_NUMBER_SIZE);
        $x = $canvas->get_width() - ($margins->right * PageSize::POINTS_PER_MM) - $width;
        $y = $canvas->get_height() - ($this->inset($margins->bottom) * PageSize::POINTS_PER_MM) - self::PAGE_NUMBER_SIZE * 1.2;

        $canvas->page_text($x, $y, $numbering->format('{PAGE_NUM}', '{PAGE_COUNT}'), $font, self::PAGE_NUMBER_SIZE);
    }

    /**
     * Resolve the document's default font to a DomPDF font name.
     */
    private function fontName(Document $document): ?string
    {
        $generic = $document->genericFont();

        return $generic !== null ? self::GENERIC_FONTS[$generic->value] : $document->defaultFont;
    }

    /**
     * Distance in mm between the paper edge and the header/footer blocks.
     */
    private function inset(float $margin): float
    {
        return min(5.0, $margin / 3);
    }
}

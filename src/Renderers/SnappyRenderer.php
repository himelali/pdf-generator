<?php

namespace Himelali\PdfGenerator\Renderers;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Support\Html;
use Knp\Snappy\GeneratorInterface;

/**
 * Renders documents with wkhtmltopdf through KnpLabs Snappy (https://github.com/KnpLabs/snappy).
 */
final class SnappyRenderer implements PdfRendererInterface
{
    /**
     * Fills the page placeholders that wkhtmltopdf passes to header/footer pages in the query string.
     */
    private const SUBSTITUTE_SCRIPT = '<script>(function(){var v={},q=document.location.search.substring(1).split("&");'
        . 'for(var i=0;i<q.length;i++){var z=q[i].split("=",2);v[z[0]]=decodeURIComponent(z[1]||"");}'
        . 'var k=["page","topage"];for(var n=0;n<k.length;n++){var e=document.getElementsByClassName(k[n]);'
        . 'for(var j=0;j<e.length;j++){e[j].textContent=v[k[n]];}}})();</script>';

    /**
     * Named sizes whose wkhtmltopdf (Qt) definition matches PageSize exactly.
     * Ledger and Executive are excluded because Qt defines them differently.
     */
    private const NATIVE_SIZES = [
        'A0' => 'A0', 'A1' => 'A1', 'A2' => 'A2', 'A3' => 'A3', 'A4' => 'A4',
        'A5' => 'A5', 'A6' => 'A6', 'A7' => 'A7', 'A8' => 'A8', 'A9' => 'A9',
        'B0' => 'B0', 'B1' => 'B1', 'B2' => 'B2', 'B3' => 'B3', 'B4' => 'B4', 'B5' => 'B5',
        'B6' => 'B6', 'B7' => 'B7', 'B8' => 'B8', 'B9' => 'B9', 'B10' => 'B10',
        'LETTER' => 'Letter', 'LEGAL' => 'Legal', 'TABLOID' => 'Tabloid', 'FOLIO' => 'Folio',
    ];

    /**
     * System font fallbacks for each generic family (wkhtmltopdf uses the fonts installed on the server).
     */
    private const GENERIC_FONTS = [
        'sans-serif' => ['DejaVu Sans', 'Arial', 'Helvetica', 'sans-serif'],
        'serif' => ['DejaVu Serif', 'Times New Roman', 'Times', 'serif'],
        'monospace' => ['DejaVu Sans Mono', 'Courier New', 'Courier', 'monospace'],
    ];

    /**
     * @param GeneratorInterface $generator Configured Snappy PDF generator; reused for every document.
     */
    public function __construct(private readonly GeneratorInterface $generator)
    {
    }

    /**
     * Render the document with wkhtmltopdf.
     */
    public function render(Document $document): string
    {
        return $this->generator->getOutputFromHtml($this->compose($document), $this->optionsFor($document));
    }

    /**
     * Build the per-document wkhtmltopdf options; they override the generator's configured options.
     *
     * @return array<string, mixed>
     */
    private function optionsFor(Document $document): array
    {
        $margins = $document->margins;

        $options = [
            'encoding' => 'UTF-8',
            ...$this->paperOptions($document),
            'margin-top' => $margins->top . 'mm',
            'margin-right' => $margins->right . 'mm',
            'margin-bottom' => $margins->bottom . 'mm',
            'margin-left' => $margins->left . 'mm',
        ];

        // wkhtmltopdf only supports the title property.
        if ($document->metadata->title !== null) {
            $options['title'] = $document->metadata->title;
        }

        // Snappy writes HTML strings for these options to temporary files and removes them afterwards.
        // They are separate pages, so they get the default font family as well.
        $fontStyle = Html::baseStyle($this->fontFamily($document), null);

        if ($document->hasHeader()) {
            $options['header-html'] = Html::document($document->header, $fontStyle);
        }

        $footer = Html::footer($document, '<span class="page"></span>', '<span class="topage"></span>');
        if ($footer !== '') {
            $options['footer-html'] = Html::document($footer . self::SUBSTITUTE_SCRIPT, $fontStyle);
        }

        return array_merge($options, $document->options);
    }

    /**
     * Build the paper options.
     *
     * Sizes that wkhtmltopdf knows by name use its native page-size and orientation
     * options; any other size is passed as the final width and height.
     *
     * @return array<string, string>
     */
    private function paperOptions(Document $document): array
    {
        $name = $document->paper->name;

        if ($name !== null && isset(self::NATIVE_SIZES[$name])) {
            return [
                'page-size' => self::NATIVE_SIZES[$name],
                'orientation' => $document->orientation->isLandscape() ? 'Landscape' : 'Portrait',
            ];
        }

        [$width, $height] = $document->paper->dimensions($document->orientation);

        return [
            'page-width' => $width . 'mm',
            'page-height' => $height . 'mm',
            'orientation' => 'Portrait',
        ];
    }

    /**
     * Apply the default font family and size, if any, to the HTML.
     */
    private function compose(Document $document): string
    {
        $baseStyle = Html::baseStyle($this->fontFamily($document), $document->defaultFontSize);

        return $baseStyle === '' ? $document->html : Html::document($document->html, $baseStyle);
    }

    /**
     * Resolve the document's default font to a CSS font-family value with fallbacks.
     */
    private function fontFamily(Document $document): ?string
    {
        if ($document->defaultFont === null) {
            return null;
        }

        $generic = $document->genericFont();

        return Html::cssFontFamily(...($generic !== null ? self::GENERIC_FONTS[$generic->value] : [$document->defaultFont]));
    }
}

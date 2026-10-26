<?php

namespace Himelali\PdfGenerator\Renderers;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Exceptions\PdfGenerationException;
use Himelali\PdfGenerator\Support\Html;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Renders documents with mPDF (https://mpdf.github.io).
 */
final class MpdfRenderer implements PdfRendererInterface
{
    /**
     * mPDF setter for each PDF Info name.
     */
    private const METADATA_SETTERS = [
        'Title' => 'SetTitle',
        'Author' => 'SetAuthor',
        'Subject' => 'SetSubject',
        'Keywords' => 'SetKeywords',
        'Creator' => 'SetCreator',
    ];

    /**
     * Unicode fonts bundled with mPDF for each generic family.
     */
    private const GENERIC_FONTS = [
        'sans-serif' => 'dejavusans',
        'serif' => 'dejavuserif',
        'monospace' => 'dejavusansmono',
    ];

    /**
     * Base mPDF configuration shared by every document.
     *
     * @var array<string, mixed>
     */
    private readonly array $config;

    /**
     * mPDF's bundled font directories, computed once per process.
     *
     * @var string[]|null
     */
    private static ?array $defaultFontDirectories = null;

    /**
     * mPDF's bundled font definitions, computed once per process.
     *
     * @var array<string, array<string, string>>|null
     */
    private static ?array $defaultFontData = null;

    /**
     * @param array<string, mixed> $config Extra mPDF constructor configuration.
     * @param string|null $tempDir Writable directory for mPDF's temporary files; created when missing.
     *
     * @throws PdfGenerationException When the temporary directory cannot be created.
     */
    public function __construct(array $config = [], ?string $tempDir = null)
    {
        if ($tempDir !== null && ! is_dir($tempDir) && ! @mkdir($tempDir, 0775, true) && ! is_dir($tempDir)) {
            throw new PdfGenerationException("mPDF temp directory could not be created: {$tempDir}");
        }

        $this->config = array_merge(['mode' => 'utf-8'], array_filter(['tempDir' => $tempDir]), $config);
    }

    /**
     * Render the document with mPDF.
     */
    public function render(Document $document): string
    {
        $mpdf = new Mpdf($this->configFor($document));

        foreach ($document->metadata->toPdfInfo() as $name => $value) {
            $mpdf->{self::METADATA_SETTERS[$name]}($value);
        }

        if ($document->hasHeader()) {
            $mpdf->SetHTMLHeader($document->header);
        }

        $footer = Html::footer($document, '{PAGENO}', '{nbpg}');
        if ($footer !== '') {
            $mpdf->SetHTMLFooter($footer);
        }

        $font = $this->fontName($document);
        // mPDF tables inherit the body font natively and mPDF does not understand "inherit".
        $baseStyle = Html::baseStyle($font === null ? null : Html::cssFontFamily($font), $document->defaultFontSize, false);

        $mpdf->WriteHTML($baseStyle === '' ? $document->html : Html::document($document->html, $baseStyle));

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * Build the mPDF configuration for one document.
     *
     * Order of precedence: base configuration, then the document layout, then the document options.
     *
     * @return array<string, mixed>
     */
    private function configFor(Document $document): array
    {
        $margins = $document->margins;

        $config = array_merge($this->config, [
            'format' => $document->paper->dimensions($document->orientation),
            'orientation' => 'P',
            'margin_top' => $margins->top,
            'margin_right' => $margins->right,
            'margin_bottom' => $margins->bottom,
            'margin_left' => $margins->left,
            // Grow the margins so the header/footer never overlaps the content.
            'setAutoTopMargin' => $document->hasHeader() ? 'stretch' : false,
            'setAutoBottomMargin' => $document->hasFooter() ? 'stretch' : false,
        ]);

        $font = $this->fontName($document);
        if ($font !== null) {
            $config['default_font'] = $font;
        }

        if ($document->defaultFontSize !== null) {
            $config['default_font_size'] = $document->defaultFontSize;
        }

        if ($document->fontDirectory !== null) {
            $directories = self::$defaultFontDirectories ??= (new ConfigVariables())->getDefaults()['fontDir'];
            $config['fontDir'] = array_merge($directories, [$document->fontDirectory]);
        }

        $config = array_merge($config, $document->options);

        // Custom font definitions extend the bundled ones instead of replacing them.
        if (! empty($config['fontdata'])) {
            $fontData = self::$defaultFontData ??= (new FontVariables())->getDefaults()['fontdata'];
            $config['fontdata'] = $config['fontdata'] + $fontData;
        }

        return $config;
    }

    /**
     * Resolve the document's default font to an mPDF font name.
     */
    private function fontName(Document $document): ?string
    {
        $generic = $document->genericFont();

        return $generic !== null ? self::GENERIC_FONTS[$generic->value] : $document->defaultFont;
    }
}

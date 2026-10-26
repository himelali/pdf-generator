<?php

namespace Himelali\PdfGenerator\Renderers\Fpdf;

use FPDF;

/**
 * FPDF document that prints a header and footer on every page and can load
 * custom fonts from an extra directory.
 *
 * All text must already be encoded for the selected font (Windows-1252 for the core fonts).
 *
 * @internal Used by \Himelali\PdfGenerator\Renderers\FpdfRenderer.
 */
final class FpdfDocument extends FPDF
{
    /**
     * Fonts that FPDF always provides (Arial is an alias of Helvetica).
     */
    private const CORE_FONTS = ['courier', 'helvetica', 'arial', 'times', 'symbol', 'zapfdingbats'];

    private ?string $customFontDirectory = null;
    private string $headerText = '';
    private string $footerBlock = '';
    private string $footerText = '';
    private ?string $pageLabel = null;
    private string $decorationFont = 'Helvetica';

    /**
     * Load custom font definitions from this directory, in addition to FPDF's bundled core fonts.
     */
    public function setCustomFontDirectory(string $directory): void
    {
        $this->customFontDirectory = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR;
    }

    /**
     * Determine whether the font family can be used: a core font, or a
     * definition file (made with FPDF's makefont utility) in the custom directory.
     */
    public function supportsFont(string $family): bool
    {
        return in_array(strtolower($family), self::CORE_FONTS, true) || $this->customFontFile($family, '') !== null;
    }

    /**
     * Configure the text printed in the header and footer of every page.
     *
     * @param string|null $pageLabel Page label where "{page}" is replaced per page; null hides it.
     */
    public function decorate(string $header, string $footerBlock, string $footerText, ?string $pageLabel, string $font): void
    {
        $this->headerText = $header;
        $this->footerBlock = $footerBlock;
        $this->footerText = $footerText;
        $this->pageLabel = $pageLabel;
        $this->decorationFont = $font;
    }

    /**
     * Determine whether anything is printed in the footer area.
     */
    public function hasFooter(): bool
    {
        return $this->footerBlock !== '' || $this->footerText !== '' || $this->pageLabel !== null;
    }

    /**
     * Select a font, registering it from the custom font directory first when needed.
     *
     * @param string $family
     * @param string $style
     * @param float|int $size
     */
    public function SetFont($family, $style = '', $size = 0): void
    {
        $variant = $this->fontVariant($style);

        if ($family !== '' && ! in_array(strtolower($family), self::CORE_FONTS, true)
            && ! isset($this->fonts[strtolower($family) . $variant])
            && $this->customFontDirectory !== null
            && ($file = $this->customFontFile($family, $variant)) !== null) {
            $this->AddFont($family, $variant, basename($file), $this->customFontDirectory);
        }

        parent::SetFont($family, $style, $size);
    }

    /**
     * Print the header; called by FPDF at the start of every page.
     */
    public function Header(): void
    {
        if ($this->headerText === '') {
            return;
        }

        $this->SetFont($this->decorationFont, '', 10);
        $this->MultiCell(0, 5, $this->headerText);
        $this->Ln(4);
    }

    /**
     * Print the footer; called by FPDF at the end of every page.
     */
    public function Footer(): void
    {
        if (! $this->hasFooter()) {
            return;
        }

        $this->SetFont($this->decorationFont, '', 8);

        if ($this->footerBlock !== '') {
            $this->SetY(-25);
            $this->MultiCell(0, 4, $this->footerBlock);
        }

        $y = $this->GetPageHeight() - 15;

        if ($this->footerText !== '') {
            $this->SetXY($this->lMargin, $y);
            $this->Cell(0, 10, $this->footerText, 0, 0, 'C');
        }

        if ($this->pageLabel !== null) {
            $this->SetXY($this->lMargin, $y);
            $this->Cell(0, 10, str_replace('{page}', (string) $this->PageNo(), $this->pageLabel), 0, 0, 'R');
        }
    }

    /**
     * Find the definition file of a custom font variant in a format the installed FPDF can read:
     * FPDF 1.9+ reads .json and .php definitions, older versions only .php.
     */
    private function customFontFile(string $family, string $variant): ?string
    {
        if ($this->customFontDirectory === null) {
            return null;
        }

        $base = $this->customFontDirectory . str_replace(' ', '', strtolower($family)) . strtolower($variant);
        // FPDF versions are decimals ("1.86" is older than "1.9"), so version_compare() does not apply.
        $extensions = (float) FPDF::VERSION >= 1.9 ? ['.json', '.php'] : ['.php'];

        foreach ($extensions as $extension) {
            if (is_file($base . $extension)) {
                return $base . $extension;
            }
        }

        return null;
    }

    /**
     * Normalise an FPDF style to the variant used in font keys ("", "B", "I" or "BI").
     */
    private function fontVariant(string $style): string
    {
        $variant = str_replace('U', '', strtoupper($style));

        return $variant === 'IB' ? 'BI' : $variant;
    }
}

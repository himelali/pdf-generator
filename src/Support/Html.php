<?php

namespace Himelali\PdfGenerator\Support;

use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\PageNumbering;
use RuntimeException;

/**
 * Pure HTML helpers shared by the renderers.
 */
final class Html
{
    /**
     * Turn HTML into a complete document, injecting markup into <head> and at the start of <body>.
     *
     * Injected head markup comes first, so the document's own CSS can override it.
     * Fragments without a <body> tag are wrapped in a minimal UTF-8 document.
     */
    public static function document(string $html, string $head = '', string $bodyStart = ''): string
    {
        if (! preg_match('/<body\b[^>]*>/i', $html)) {
            return '<!DOCTYPE html><html><head><meta charset="UTF-8">' . $head . '</head><body>'
                . $bodyStart . $html . '</body></html>';
        }

        if ($head !== '') {
            $html = preg_match('/<head\b[^>]*>/i', $html)
                ? self::insertAfter('/<head\b[^>]*>/i', $html, $head)
                : self::insertBefore('/<body\b[^>]*>/i', $html, '<head>' . $head . '</head>');
        }

        return $bodyStart === '' ? $html : self::insertAfter('/<body\b[^>]*>/i', $html, $bodyStart);
    }

    /**
     * Build the base CSS for the default font and size.
     *
     * It is injected before the document's own CSS, so any font rule in the
     * HTML wins; it only applies to text without its own styling.
     *
     * @param string|null $fontFamily A CSS font-family value, see cssFontFamily().
     * @param float|null $fontSize Font size in points.
     * @param bool $tablesInherit Add a rule making tables inherit the font, for engines that
     *                            follow browser quirks mode (tables do not inherit there).
     */
    public static function baseStyle(?string $fontFamily, ?float $fontSize, bool $tablesInherit = true): string
    {
        $rules = [];

        if ($fontFamily !== null && $fontFamily !== '') {
            $rules[] = "font-family: {$fontFamily};";
        }

        if ($fontSize !== null) {
            $rules[] = 'font-size: ' . self::number($fontSize) . 'pt;';
        }

        if ($rules === []) {
            return '';
        }

        $tables = $tablesInherit ? ' table { font-family: inherit; font-size: inherit; }' : '';

        return '<style>body { ' . implode(' ', $rules) . ' }' . $tables . '</style>';
    }

    /**
     * Build a CSS font-family value from font names, quoting names and keeping generic keywords bare.
     */
    public static function cssFontFamily(string ...$names): string
    {
        $families = array_map(static function (string $name): string {
            $name = trim(str_replace(['"', "'", '<', '>', ';', '{', '}', '\\'], '', $name));

            return in_array(strtolower($name), ['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy'], true)
                ? strtolower($name)
                : '"' . $name . '"';
        }, $names);

        return implode(', ', array_filter($families, static fn (string $family): bool => $family !== '""'));
    }

    /**
     * Format a number for CSS without needless decimals (12.0 → "12", 10.5 → "10.5").
     */
    public static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.2F', $value), '0'), '.');
    }

    /**
     * Build the footer markup: footer HTML, then the escaped footer text, then the page number label.
     *
     * @param string $page Markup that the library replaces with the current page number.
     * @param string $pages Markup that the library replaces with the total page count.
     */
    public static function footer(Document $document, string $page = '', string $pages = ''): string
    {
        $footer = (string) $document->footer;

        if ($document->footerText !== null && $document->footerText !== '') {
            $footer .= '<div style="text-align: center;">' . self::escape($document->footerText) . '</div>';
        }

        if ($document->pageNumbering !== null) {
            $footer .= '<div style="text-align: right;">' . self::pageNumbers($document->pageNumbering, $page, $pages) . '</div>';
        }

        return $footer;
    }

    /**
     * Escape a page number format and swap its placeholders for library-specific markup.
     */
    public static function pageNumbers(PageNumbering $numbering, string $page, string $pages): string
    {
        return str_replace(['{page}', '{pages}'], [$page, $pages], self::escape($numbering->format));
    }

    /**
     * Reduce HTML to UTF-8 plain text, keeping line breaks for block elements.
     */
    public static function toText(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $html = self::replace('#<(script|style|head|title)\b[^>]*>.*?</\1>#is', '', $html);
        $html = self::replace('#<br\s*/?>#i', "\n", $html);
        $html = self::replace('#</(p|div|h[1-6]|li|tr|table|ul|ol|blockquote|pre|section|article|header|footer)>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = array_map(
            static fn (string $line): string => trim(self::replace('/[ \t\x{00A0}]+/u', ' ', $line)),
            explode("\n", $text)
        );

        return trim(self::replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * Escape text for safe inclusion in HTML.
     */
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Insert markup after the first match of the pattern.
     */
    private static function insertAfter(string $pattern, string $html, string $markup): string
    {
        return self::checked(preg_replace_callback($pattern, static fn (array $m): string => $m[0] . $markup, $html, 1));
    }

    /**
     * Insert markup before the first match of the pattern.
     */
    private static function insertBefore(string $pattern, string $html, string $markup): string
    {
        return self::checked(preg_replace_callback($pattern, static fn (array $m): string => $markup . $m[0], $html, 1));
    }

    /**
     * Replace every match of the pattern.
     */
    private static function replace(string $pattern, string $replacement, string $subject): string
    {
        return self::checked(preg_replace($pattern, $replacement, $subject));
    }

    /**
     * Fail loudly when PCRE could not process the input (e.g. invalid UTF-8 or backtrack limit).
     *
     * @throws RuntimeException
     */
    private static function checked(?string $result): string
    {
        return $result ?? throw new RuntimeException('Unable to process the HTML: ' . preg_last_error_msg());
    }
}

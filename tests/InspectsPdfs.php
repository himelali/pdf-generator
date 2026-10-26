<?php

namespace Himelali\PdfGenerator\Tests;

/**
 * Lightweight assertions on raw PDF bytes.
 */
trait InspectsPdfs
{
    protected function assertIsPdf(string $content): void
    {
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertStringContainsString('%%EOF', substr($content, -32));
    }

    /**
     * Assert the first MediaBox in the PDF has the given size in points (1 pt tolerance).
     */
    protected function assertPageSize(float $width, float $height, string $content): void
    {
        $pattern = '#/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)\s+([\d.]+)\s*\]#';

        $this->assertMatchesRegularExpression($pattern, $content);
        preg_match($pattern, $content, $match);

        $this->assertEqualsWithDelta($width, (float) $match[1], 1.0, 'Unexpected page width.');
        $this->assertEqualsWithDelta($height, (float) $match[2], 1.0, 'Unexpected page height.');
    }

    /**
     * Get the distinct font sizes (in points) set by "Tf" operators in the PDF's content streams.
     *
     * @return list<float>
     */
    protected function pdfFontSizes(string $content): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $content, $streams);

        $sizes = [];
        foreach ($streams[1] as $stream) {
            $decoded = @gzuncompress($stream);
            preg_match_all('/\s([\d.]+)\s+Tf\b/', $decoded === false ? $stream : $decoded, $matches);

            foreach ($matches[1] as $size) {
                $sizes[] = round((float) $size, 2);
            }
        }

        $sizes = array_values(array_unique($sizes));
        sort($sizes);

        return $sizes;
    }

    /**
     * Assert the PDF contains an ASCII string, either as-is or UTF-16BE encoded (as used for metadata).
     */
    protected function assertPdfContainsString(string $needle, string $content): void
    {
        $utf16 = mb_convert_encoding($needle, 'UTF-16BE', 'UTF-8');
        $hex = strtoupper(bin2hex($utf16));

        $this->assertTrue(
            str_contains($content, $needle)
                || str_contains($content, $utf16)
                || str_contains(strtoupper($content), $hex),
            "The PDF does not contain [{$needle}]."
        );
    }
}

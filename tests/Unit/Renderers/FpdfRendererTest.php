<?php

namespace Himelali\PdfGenerator\Tests\Unit\Renderers;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Renderers\FpdfRenderer;

class FpdfRendererTest extends RendererTestCase
{
    protected function renderer(): PdfRendererInterface
    {
        // Uncompressed output keeps the page text searchable in assertions.
        return new FpdfRenderer(['compress' => false]);
    }

    public function test_html_is_printed_as_text(): void
    {
        $content = $this->render(new Document('<style>p{}</style><h1>Title</h1><p>One &amp; Two</p>'));

        $this->assertStringContainsString('(Title) Tj', $content);
        $this->assertStringContainsString('(One & Two) Tj', $content);
        $this->assertStringNotContainsString('p{}', $content);
    }

    public function test_a_short_document_has_exactly_one_page(): void
    {
        $content = $this->render(new Document('<p>Only page</p>', PageSize::named('A5')));

        $this->assertSame(1, preg_match_all('#/Type /Page\b#', $content));
    }

    public function test_core_fonts_still_work_with_a_custom_font_directory(): void
    {
        $document = (new Document('<p>Core font</p>'))->withFontDirectory(__DIR__ . '/../../fixtures/fonts');

        $this->assertStringContainsString('/BaseFont /Helvetica', $this->render($document));
    }

    public function test_it_loads_a_default_font_from_the_custom_directory(): void
    {
        $document = (new Document('<p>Custom font</p>'))
            ->withFontDirectory(__DIR__ . '/../../fixtures/fonts')
            ->withDefaultFont('Brand');

        $content = $this->render($document);

        $this->assertStringContainsString('(Custom font) Tj', $content);
    }

    public function test_an_unavailable_default_font_falls_back_to_the_configured_font(): void
    {
        $content = (new FpdfRenderer(['compress' => false, 'font' => 'Courier']))
            ->render((new Document('<p>Fallback</p>'))->withDefaultFont('DejaVu Sans'));

        $this->assertIsPdf($content);
        $this->assertStringContainsString('/BaseFont /Courier', $content);
    }

    public function test_page_numbers_show_the_total_page_count(): void
    {
        $document = (new Document(str_repeat('<p>Line</p>', 120)))
            ->withPageNumbering(new \Himelali\PdfGenerator\Domain\PageNumbering('{page} of {pages}'));

        $content = $this->render($document);

        $this->assertStringContainsString('(1 of 3) Tj', $content);
        $this->assertStringContainsString('(3 of 3) Tj', $content);
    }
}

<?php

namespace Himelali\PdfGenerator\Tests\Unit\Renderers;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\Metadata;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Tests\InspectsPdfs;
use PHPUnit\Framework\TestCase;

/**
 * Contract every library renderer must honour with real output.
 */
abstract class RendererTestCase extends TestCase
{
    use InspectsPdfs;

    abstract protected function renderer(): PdfRendererInterface;

    protected function render(Document $document): string
    {
        $content = $this->renderer()->render($document);
        $this->assertIsPdf($content);

        return $content;
    }

    public function test_it_renders_a_fragment(): void
    {
        $this->render(new Document('<h1>Hello PDF</h1>'));
    }

    public function test_it_renders_a_full_utf8_document(): void
    {
        $this->render(new Document('<!DOCTYPE html><html><head><title>T</title></head><body><p>Café – naïve €</p></body></html>'));
    }

    public function test_it_uses_the_paper_size(): void
    {
        $this->assertPageSize(595.28, 841.89, $this->render(new Document('<p>A4</p>')));
    }

    public function test_it_uses_landscape_orientation(): void
    {
        $content = $this->render(new Document('<p>Wide</p>', PageSize::named('A4'), Orientation::Landscape));

        $this->assertPageSize(841.89, 595.28, $content);
    }

    public function test_it_uses_custom_paper_sizes(): void
    {
        $content = $this->render(new Document('<p>Custom</p>', PageSize::custom(100, 150)));

        $this->assertPageSize(283.46, 425.2, $content);
    }

    public function test_it_writes_metadata(): void
    {
        $content = $this->render(new Document('<p>Meta</p>', metadata: new Metadata(title: 'Quarterly Report', author: 'Acme Corp')));

        $this->assertPdfContainsString('Quarterly Report', $content);
        $this->assertPdfContainsString('Acme Corp', $content);
    }

    public function test_the_default_font_size_applies_to_unstyled_text(): void
    {
        $document = (new Document('<p>Paragraph</p><table><tr><td>Cell</td></tr></table>'))
            ->withDefaultFont('sans-serif')
            ->withDefaultFontSize(10);

        $this->assertSame([10.0], $this->pdfFontSizes($this->render($document)));
    }

    public function test_every_generic_font_family_renders(): void
    {
        foreach (['sans-serif', 'serif', 'monospace'] as $family) {
            $this->render((new Document('<p>Généric €</p>'))->withDefaultFont($family)->withDefaultFontSize(12));
        }
    }

    public function test_it_renders_every_decoration_over_several_pages(): void
    {
        $document = new Document(
            html: '<h1>Report</h1>' . str_repeat('<p>Lorem ipsum dolor sit amet.</p>', 150),
            margins: new Margins(25, 15, 25, 15),
            header: '<strong>Header</strong>',
            footer: '<em>Footer</em>',
            footerText: 'Confidential',
            pageNumbering: new PageNumbering('{page} / {pages}'),
        );

        $this->render($document);
    }
}

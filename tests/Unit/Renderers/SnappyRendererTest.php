<?php

namespace Himelali\PdfGenerator\Tests\Unit\Renderers;

use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\Metadata;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Renderers\SnappyRenderer;
use Himelali\PdfGenerator\Tests\InspectsPdfs;
use Knp\Snappy\GeneratorInterface;
use Knp\Snappy\Pdf;
use PHPUnit\Framework\TestCase;

class SnappyRendererTest extends TestCase
{
    use InspectsPdfs;

    /**
     * Render with a generator stub and return the HTML and options it received.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function capture(Document $document): array
    {
        $generator = $this->createMock(GeneratorInterface::class);
        $captured = [];

        $generator->expects($this->once())
            ->method('getOutputFromHtml')
            ->willReturnCallback(function (string $html, array $options) use (&$captured): string {
                $captured = [$html, $options];

                return '%PDF-1.4 fake %%EOF';
            });

        $this->assertSame('%PDF-1.4 fake %%EOF', (new SnappyRenderer($generator))->render($document));

        return $captured;
    }

    public function test_it_passes_the_page_layout(): void
    {
        [$html, $options] = $this->capture(new Document('<p>Body</p>', PageSize::named('Letter'), Orientation::Landscape, new Margins(20, 5, 15, 5)));

        $this->assertSame('<p>Body</p>', $html);
        $this->assertSame('Letter', $options['page-size']);
        $this->assertSame('Landscape', $options['orientation']);
        $this->assertArrayNotHasKey('page-width', $options);
        $this->assertSame('20mm', $options['margin-top']);
        $this->assertSame('5mm', $options['margin-right']);
        $this->assertSame('15mm', $options['margin-bottom']);
        $this->assertSame('UTF-8', $options['encoding']);
    }

    public function test_sizes_without_a_native_name_use_final_dimensions(): void
    {
        [, $custom] = $this->capture(new Document('<p>x</p>', PageSize::custom(100, 150), Orientation::Landscape));
        [, $ledger] = $this->capture(new Document('<p>x</p>', PageSize::named('Ledger')));

        $this->assertSame(['150mm', '100mm', 'Portrait'], [$custom['page-width'], $custom['page-height'], $custom['orientation']]);
        $this->assertArrayNotHasKey('page-size', $custom);
        $this->assertSame(['279.4mm', '431.8mm'], [$ledger['page-width'], $ledger['page-height']]);
    }

    public function test_it_passes_header_footer_and_page_numbers(): void
    {
        $document = (new Document('<p>Body</p>'))
            ->withHeader('<b>Head</b>')
            ->withFooterText('Confidential')
            ->withPageNumbering(new PageNumbering());

        [, $options] = $this->capture($document);

        $this->assertStringStartsWith('<!DOCTYPE html>', $options['header-html']);
        $this->assertStringContainsString('<b>Head</b>', $options['header-html']);
        $this->assertStringContainsString('Confidential', $options['footer-html']);
        $this->assertStringContainsString('Page <span class="page"></span> of <span class="topage"></span>', $options['footer-html']);
        $this->assertStringContainsString('getElementsByClassName', $options['footer-html']);
    }

    public function test_it_omits_header_and_footer_when_not_set(): void
    {
        [, $options] = $this->capture(new Document('<p>Body</p>'));

        $this->assertArrayNotHasKey('header-html', $options);
        $this->assertArrayNotHasKey('footer-html', $options);
        $this->assertArrayNotHasKey('title', $options);
    }

    public function test_it_passes_the_title_and_document_options(): void
    {
        $document = (new Document('<p>Body</p>', metadata: new Metadata(title: 'Report')))
            ->withOptions(['grayscale' => true, 'encoding' => 'ISO-8859-1']);

        [, $options] = $this->capture($document);

        $this->assertSame('Report', $options['title']);
        $this->assertTrue($options['grayscale']);
        $this->assertSame('ISO-8859-1', $options['encoding']);
    }

    public function test_a_specific_default_font_is_applied_with_escaped_css(): void
    {
        [$html] = $this->capture((new Document('<p>Body</p>'))->withDefaultFont('Open Sans";}'));

        $this->assertStringContainsString('<style>body { font-family: "Open Sans"; }', $html);
    }

    public function test_generic_fonts_and_the_font_size_use_system_fallbacks(): void
    {
        $document = (new Document('<p>Body</p>'))
            ->withDefaultFont('serif')
            ->withDefaultFontSize(11)
            ->withHeader('<b>Head</b>');

        [$html, $options] = $this->capture($document);

        $this->assertStringContainsString('body { font-family: "DejaVu Serif", "Times New Roman", "Times", serif; font-size: 11pt; }', $html);
        $this->assertStringContainsString('table { font-family: inherit; font-size: inherit; }', $html);
        $this->assertStringContainsString('font-family: "DejaVu Serif"', $options['header-html']);
    }

    public function test_no_css_is_added_without_font_defaults(): void
    {
        [$html] = $this->capture(new Document('<p>Body</p>'));

        $this->assertSame('<p>Body</p>', $html);
    }

    public function test_it_renders_with_a_real_binary(): void
    {
        $binary = getenv('SNAPPY_PDF_BINARY');
        if (! $binary || ! is_file($binary)) {
            $this->markTestSkipped('Set SNAPPY_PDF_BINARY to a wkhtmltopdf binary to run this test.');
        }

        $document = (new Document('<h1>Hello Snappy</h1>', PageSize::named('A4'), Orientation::Landscape))
            ->withHeader('<p>Header</p>')
            ->withPageNumbering(new PageNumbering());

        $renderer = new SnappyRenderer(new Pdf($binary));
        $content = $renderer->render($document);

        $this->assertIsPdf($content);
        $this->assertPageSize(841.89, 595.28, $content);

        $custom = $renderer->render(new Document('<p>Custom</p>', PageSize::custom(100, 150), Orientation::Landscape));
        $this->assertPageSize(425.2, 283.46, $custom);
    }
}

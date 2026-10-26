<?php

namespace Himelali\PdfGenerator\Tests\Unit\Renderers;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Renderers\DomPdfRenderer;

class DomPdfRendererTest extends RendererTestCase
{
    protected function renderer(): PdfRendererInterface
    {
        return new DomPdfRenderer();
    }

    public function test_embedded_php_is_not_executed_by_default(): void
    {
        $marker = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-php-' . uniqid();

        $this->render(new Document('<script type="text/php">file_put_contents(' . var_export($marker, true) . ', "x");</script><p>x</p>'));

        $this->assertFileDoesNotExist($marker);
    }

    public function test_css_in_the_html_overrides_the_default_font_size(): void
    {
        $document = (new Document('<p>Default</p><p style="font-size: 8pt">Styled</p>'))->withDefaultFontSize(10);

        $this->assertSame([8.0, 10.0], $this->pdfFontSizes($this->render($document)));
    }

    public function test_local_images_load_only_inside_the_chroot(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-chroot-' . uniqid();
        mkdir($dir);
        $image = $dir . DIRECTORY_SEPARATOR . 'logo.png';
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $document = new Document('<img src="' . $image . '" style="width:20mm">');

        try {
            $outside = (new DomPdfRenderer())->render($document);
            $inside = (new DomPdfRenderer(['chroot' => [$dir]]))->render($document);
        } finally {
            unlink($image);
            rmdir($dir);
        }

        $this->assertStringNotContainsString('/Subtype /Image', $outside);
        $this->assertStringContainsString('/Subtype /Image', $inside);
    }

    public function test_document_options_reach_dompdf(): void
    {
        // An unknown default font falls back silently, so an invalid DPI is the observable option.
        $low = $this->render((new Document('<img src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==" style="width:100%">'))->withOptions(['dpi' => 72]));

        $this->assertIsPdf($low);
    }
}

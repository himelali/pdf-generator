<?php

namespace Himelali\PdfGenerator\Tests\Unit\Renderers;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Renderers\MpdfRenderer;

class MpdfRendererTest extends RendererTestCase
{
    protected function renderer(): PdfRendererInterface
    {
        return new MpdfRenderer([], sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-mpdf');
    }

    public function test_css_in_the_html_overrides_the_default_font_size(): void
    {
        $document = (new Document('<p>Default</p><p style="font-size: 8pt">Styled</p>'))->withDefaultFontSize(10);

        $this->assertSame([8.0, 10.0], $this->pdfFontSizes($this->render($document)));
    }

    public function test_it_creates_the_temp_directory(): void
    {
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-mpdf-' . uniqid();

        new MpdfRenderer([], $tempDir);

        $this->assertDirectoryExists($tempDir);
        rmdir($tempDir);
    }
}

<?php

namespace Himelali\PdfGenerator\Tests\Unit;

use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;
use Himelali\PdfGenerator\Exceptions\PdfGenerationException;
use Himelali\PdfGenerator\Exceptions\RenderException;
use Himelali\PdfGenerator\Output\PdfResponseFactory;
use Himelali\PdfGenerator\Output\PdfWriter;
use Himelali\PdfGenerator\PdfBuilder;
use Himelali\PdfGenerator\Testing\FakeRenderer;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PdfBuilderTest extends TestCase
{
    protected FakeRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->renderer = new FakeRenderer();
    }

    protected function builder(?PdfRendererInterface $renderer = null, ?ViewFactory $views = null, ?Document $document = null): PdfBuilder
    {
        return new PdfBuilder(
            $renderer ?? $this->renderer,
            $views ?? $this->createStub(ViewFactory::class),
            new PdfWriter($this->createStub(FilesystemFactory::class)),
            new PdfResponseFactory(),
            $document ?? new Document(),
            'test',
        );
    }

    public function test_setters_build_the_document(): void
    {
        $document = $this->builder()
            ->loadHtml('<p>Hi</p>')
            ->setPaper('Letter', 'landscape')
            ->setMargins(20, 10)
            ->setHeader('<b>H</b>')
            ->setFooter('<i>F</i>')
            ->setFooterText('T')
            ->setPageNumbers('{page}/{pages}')
            ->setFontDirectory(__DIR__)
            ->setDefaultFont('Courier')
            ->setTitle('Title')
            ->setAuthor('Author')
            ->setSubject('Subject')
            ->setKeywords('a, b')
            ->setCreator('App')
            ->setOption('dpi', 96)
            ->setOptions(['debug' => false])
            ->getDocument();

        $this->assertSame('<p>Hi</p>', $document->html);
        $this->assertSame('LETTER', $document->paper->name);
        $this->assertSame(Orientation::Landscape, $document->orientation);
        $this->assertEquals(new Margins(20, 10, 20, 10), $document->margins);
        $this->assertSame('<b>H</b>', $document->header);
        $this->assertSame('<i>F</i>', $document->footer);
        $this->assertSame('T', $document->footerText);
        $this->assertSame('{page}/{pages}', $document->pageNumbering->format);
        $this->assertSame(__DIR__, $document->fontDirectory);
        $this->assertSame('Courier', $document->defaultFont);
        $this->assertSame(
            ['Title' => 'Title', 'Author' => 'Author', 'Subject' => 'Subject', 'Keywords' => 'a, b', 'Creator' => 'App'],
            $document->metadata->toPdfInfo()
        );
        $this->assertSame(['dpi' => 96, 'debug' => false], $document->options);
    }

    public function test_it_starts_from_the_given_document(): void
    {
        $defaults = new Document(orientation: Orientation::Landscape);

        $this->assertSame($defaults, $this->builder(document: $defaults)->getDocument());
    }

    public function test_orientation_shortcuts(): void
    {
        $this->assertSame(Orientation::Landscape, $this->builder()->landscape()->getDocument()->orientation);
        $this->assertSame(Orientation::Portrait, $this->builder()->landscape()->portrait()->getDocument()->orientation);
    }

    public function test_margins_accept_a_value_object(): void
    {
        $margins = new Margins(1, 2, 3, 4);

        $this->assertSame($margins, $this->builder()->setMargins($margins)->getDocument()->margins);
    }

    public function test_page_numbers_can_be_toggled(): void
    {
        $builder = $this->builder()->setPageNumbers();
        $this->assertSame(PageNumbering::DEFAULT_FORMAT, $builder->getDocument()->pageNumbering->format);

        $this->assertNull($builder->setPageNumbers(false)->getDocument()->pageNumbering);
    }

    public function test_html_is_converted_to_utf8(): void
    {
        $latin1 = mb_convert_encoding('<p>Café</p>', 'ISO-8859-1', 'UTF-8');

        $this->assertSame('<p>Café</p>', $this->builder()->loadHtml($latin1, 'ISO-8859-1')->getDocument()->html);
    }

    public function test_an_unknown_encoding_throws_a_domain_exception(): void
    {
        $this->expectException(InvalidDocumentException::class);
        $this->expectExceptionMessage('Unsupported HTML encoding [NOT-AN-ENCODING]');

        $this->builder()->loadHtml('<p>x</p>', 'NOT-AN-ENCODING');
    }

    public function test_an_invalid_orientation_leaves_the_paper_untouched(): void
    {
        $builder = $this->builder();

        try {
            $builder->setPaper('Letter', 'sideways');
            $this->fail('Expected an InvalidDocumentException.');
        } catch (InvalidDocumentException) {
            $this->assertSame('A4', $builder->getDocument()->paper->name);
        }
    }

    public function test_it_loads_a_view(): void
    {
        $view = $this->createStub(View::class);
        $view->method('render')->willReturn('<h1>Invoice 7</h1>');

        $views = $this->createMock(ViewFactory::class);
        $views->expects($this->once())->method('make')->with('invoice', ['number' => 7], [])->willReturn($view);

        $this->assertSame('<h1>Invoice 7</h1>', $this->builder(views: $views)->loadView('invoice', ['number' => 7])->getDocument()->html);
    }

    public function test_it_loads_a_file(): void
    {
        $this->assertStringContainsString('Invoice #{{ $number }}', $this->builder()->loadFile(__DIR__ . '/../fixtures/views/invoice.blade.php')->getDocument()->html);
    }

    public function test_loading_a_missing_file_throws(): void
    {
        $this->expectException(PdfGenerationException::class);

        $this->builder()->loadFile(__DIR__ . '/missing.html');
    }

    public function test_a_missing_font_directory_throws(): void
    {
        $this->expectException(PdfGenerationException::class);

        $this->builder()->setFontDirectory(__DIR__ . '/missing');
    }

    public function test_invalid_settings_throw_domain_exceptions(): void
    {
        $this->expectException(InvalidDocumentException::class);

        $this->builder()->setPaper('A99');
    }

    public function test_output_renders_the_current_document(): void
    {
        $content = $this->builder()->loadHtml('<p>x</p>')->output();

        $this->assertSame(FakeRenderer::CONTENT, $content);
        $this->assertSame('<p>x</p>', $this->renderer->documents()[0]->html);
    }

    public function test_library_failures_become_render_exceptions(): void
    {
        $renderer = $this->createStub(PdfRendererInterface::class);
        $renderer->method('render')->willThrowException(new RuntimeException('library exploded'));

        try {
            $this->builder($renderer)->output();
            $this->fail('Expected a RenderException.');
        } catch (RenderException $e) {
            $this->assertStringContainsString('[test] driver: library exploded', $e->getMessage());
            $this->assertInstanceOf(RuntimeException::class, $e->getPrevious());
        }
    }

    public function test_package_exceptions_are_not_wrapped(): void
    {
        $renderer = $this->createStub(PdfRendererInterface::class);
        $renderer->method('render')->willThrowException(new PdfGenerationException('original'));

        $this->expectException(PdfGenerationException::class);
        $this->expectExceptionMessage('original');

        $this->builder($renderer)->output();
    }

    public function test_download_and_stream_return_pdf_responses(): void
    {
        $download = $this->builder()->download('a.pdf');
        $stream = $this->builder()->stream('b.pdf');

        $this->assertSame('attachment; filename=a.pdf', $download->headers->get('Content-Disposition'));
        $this->assertSame('inline; filename=b.pdf', $stream->headers->get('Content-Disposition'));
        $this->assertSame(FakeRenderer::CONTENT, $stream->getContent());
    }

    public function test_save_writes_the_pdf(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-builder-' . uniqid() . '.pdf';

        $builder = $this->builder();
        $this->assertSame($builder, $builder->save($path));
        $this->assertStringEqualsFile($path, FakeRenderer::CONTENT);

        unlink($path);
    }

    public function test_it_is_macroable(): void
    {
        PdfBuilder::macro('invoice', function () {
            /** @var PdfBuilder $this */
            return $this->setPaper('A5')->setTitle('Invoice');
        });

        $document = $this->builder()->invoice()->getDocument();

        $this->assertSame('A5', $document->paper->name);
        $this->assertSame('Invoice', $document->metadata->title);

        PdfBuilder::flushMacros();
    }
}

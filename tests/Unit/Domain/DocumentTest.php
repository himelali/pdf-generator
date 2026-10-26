<?php

namespace Himelali\PdfGenerator\Tests\Unit\Domain;

use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\GenericFont;
use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\Metadata;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;
use PHPUnit\Framework\TestCase;

class DocumentTest extends TestCase
{
    public function test_it_has_sensible_defaults(): void
    {
        $document = new Document();

        $this->assertSame('', $document->html);
        $this->assertSame('A4', $document->paper->name);
        $this->assertSame(Orientation::Portrait, $document->orientation);
        $this->assertEquals(new Margins(), $document->margins);
        $this->assertNull($document->pageNumbering);
        $this->assertFalse($document->hasHeader());
        $this->assertFalse($document->hasFooter());
    }

    public function test_withers_return_modified_copies(): void
    {
        $original = new Document();

        $changed = $original
            ->withHtml('<p>Hi</p>')
            ->withPaper(PageSize::named('Letter'))
            ->withOrientation(Orientation::Landscape)
            ->withMargins(new Margins(5, 5, 5, 5))
            ->withHeader('<b>H</b>')
            ->withFooter('<i>F</i>')
            ->withFooterText('T')
            ->withPageNumbering(new PageNumbering())
            ->withFontDirectory('/fonts')
            ->withDefaultFont('Helvetica')
            ->withMetadata(new Metadata(title: 'Doc'))
            ->withOptions(['dpi' => 150]);

        $this->assertEquals(new Document(), $original);
        $this->assertSame('<p>Hi</p>', $changed->html);
        $this->assertSame('LETTER', $changed->paper->name);
        $this->assertSame(Orientation::Landscape, $changed->orientation);
        $this->assertSame(5.0, $changed->margins->top);
        $this->assertSame('<b>H</b>', $changed->header);
        $this->assertSame('<i>F</i>', $changed->footer);
        $this->assertSame('T', $changed->footerText);
        $this->assertSame('/fonts', $changed->fontDirectory);
        $this->assertSame('Helvetica', $changed->defaultFont);
        $this->assertSame('Doc', $changed->metadata->title);
        $this->assertSame(['dpi' => 150], $changed->options);
        $this->assertTrue($changed->hasHeader());
        $this->assertTrue($changed->hasFooter());
    }

    public function test_options_are_merged(): void
    {
        $document = (new Document())->withOptions(['a' => 1, 'b' => 2])->withOptions(['b' => 3]);

        $this->assertSame(['a' => 1, 'b' => 3], $document->options);
    }

    public function test_page_numbers_alone_count_as_a_footer(): void
    {
        $this->assertTrue((new Document())->withPageNumbering(new PageNumbering())->hasFooter());
    }

    public function test_it_is_created_from_config_defaults(): void
    {
        $document = Document::fromArray([
            'paper' => 'A5',
            'orientation' => 'L',
            'margins' => [15, 20],
            'page_numbers' => '{page}/{pages}',
            'default_font' => 'Courier',
            'font_dir' => '/fonts',
            'metadata' => ['creator' => 'My App'],
        ]);

        $this->assertSame('A5', $document->paper->name);
        $this->assertSame(Orientation::Landscape, $document->orientation);
        $this->assertEquals(new Margins(15, 20, 15, 20), $document->margins);
        $this->assertSame('{page}/{pages}', $document->pageNumbering->format);
        $this->assertSame('Courier', $document->defaultFont);
        $this->assertSame('/fonts', $document->fontDirectory);
        $this->assertSame('My App', $document->metadata->creator);
    }

    public function test_font_defaults_are_read_from_config(): void
    {
        $document = Document::fromArray(['default_font' => 'Serif', 'default_font_size' => '11']);

        $this->assertSame('Serif', $document->defaultFont);
        $this->assertSame(GenericFont::Serif, $document->genericFont());
        $this->assertSame(11.0, $document->defaultFontSize);
    }

    public function test_specific_font_names_are_not_generic(): void
    {
        $this->assertNull((new Document())->withDefaultFont('DejaVu Sans')->genericFont());
        $this->assertNull((new Document())->genericFont());
        $this->assertSame(GenericFont::Monospace, GenericFont::fromName(' MONOSPACE '));
    }

    public function test_the_default_font_size_must_be_positive(): void
    {
        $this->expectException(InvalidDocumentException::class);

        (new Document())->withDefaultFontSize(0);
    }

    public function test_page_numbers_true_uses_the_default_format(): void
    {
        $this->assertSame(PageNumbering::DEFAULT_FORMAT, Document::fromArray(['page_numbers' => true])->pageNumbering->format);
        $this->assertNull(Document::fromArray(['page_numbers' => false])->pageNumbering);
    }
}

<?php

namespace Himelali\PdfGenerator\Tests\Unit\Domain;

use Himelali\PdfGenerator\Domain\Margins;
use Himelali\PdfGenerator\Domain\Metadata;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValueObjectsTest extends TestCase
{
    public static function orientations(): array
    {
        return [
            ['portrait', Orientation::Portrait],
            ['P', Orientation::Portrait],
            ['LANDSCAPE', Orientation::Landscape],
            ['l', Orientation::Landscape],
        ];
    }

    #[DataProvider('orientations')]
    public function test_orientation_accepts_common_spellings(string $value, Orientation $expected): void
    {
        $this->assertSame($expected, Orientation::fromValue($value));
    }

    public function test_orientation_rejects_unknown_values(): void
    {
        $this->expectException(InvalidDocumentException::class);

        Orientation::fromValue('sideways');
    }

    public static function marginShorthands(): array
    {
        return [
            'one value' => [[5], [5, 5, 5, 5]],
            'two values' => [[5, 10], [5, 10, 5, 10]],
            'three values' => [[5, 10, 15], [5, 10, 15, 10]],
            'four values' => [[1, 2, 3, 4], [1, 2, 3, 4]],
        ];
    }

    #[DataProvider('marginShorthands')]
    public function test_margins_follow_css_shorthand(array $values, array $expected): void
    {
        $margins = Margins::shorthand(...$values);

        $this->assertSame(array_map('floatval', $expected), [$margins->top, $margins->right, $margins->bottom, $margins->left]);
    }

    public function test_margins_accept_numbers_lists_and_keyed_arrays(): void
    {
        $this->assertEquals(new Margins(7, 7, 7, 7), Margins::from(7));
        $this->assertEquals(new Margins(1, 2, 1, 2), Margins::from([1, 2]));
        $this->assertEquals(new Margins(20, 10, 10, 10), Margins::from(['top' => 20]));
    }

    public function test_negative_margins_are_rejected(): void
    {
        $this->expectException(InvalidDocumentException::class);

        new Margins(-1);
    }

    public function test_too_many_margin_values_are_rejected(): void
    {
        $this->expectException(InvalidDocumentException::class);

        Margins::from([1, 2, 3, 4, 5]);
    }

    public function test_page_numbering_replaces_placeholders(): void
    {
        $this->assertSame('Page 2 of 9', (new PageNumbering())->format(2, 9));
        $this->assertSame('2/{nb}', (new PageNumbering('{page}/{pages}'))->format(2, '{nb}'));
    }

    public function test_page_numbering_rejects_an_empty_format(): void
    {
        $this->expectException(InvalidDocumentException::class);

        new PageNumbering(' ');
    }

    public function test_metadata_maps_to_pdf_info_names(): void
    {
        $metadata = Metadata::fromArray(['title' => 'Report', 'author' => 'Acme', 'subject' => '']);

        $this->assertSame(['Title' => 'Report', 'Author' => 'Acme'], $metadata->toPdfInfo());
    }

    public function test_metadata_is_immutable(): void
    {
        $original = new Metadata(title: 'First');
        $changed = $original->with(['title' => 'Second', 'creator' => 'App']);

        $this->assertSame('First', $original->title);
        $this->assertSame('Second', $changed->title);
        $this->assertSame('App', $changed->creator);
    }

    public function test_metadata_rejects_unknown_keys(): void
    {
        $this->expectException(InvalidDocumentException::class);

        Metadata::fromArray(['colour' => 'red']);
    }
}

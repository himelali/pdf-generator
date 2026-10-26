<?php

namespace Himelali\PdfGenerator\Tests\Unit\Domain;

use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageSizeTest extends TestCase
{
    public static function namedSizes(): array
    {
        return [
            'A4' => ['A4', 210.0, 297.0],
            'lower case' => ['letter', 215.9, 279.4],
            'B5' => ['B5', 176.0, 250.0],
            'padded' => [' a3 ', 297.0, 420.0],
        ];
    }

    #[DataProvider('namedSizes')]
    public function test_it_resolves_named_sizes(string $name, float $width, float $height): void
    {
        $size = PageSize::named($name);

        $this->assertSame([$width, $height], $size->dimensions(Orientation::Portrait));
        $this->assertSame(strtoupper(trim($name)), $size->name);
    }

    public function test_landscape_swaps_to_the_long_side(): void
    {
        $this->assertSame([297.0, 210.0], PageSize::named('A4')->dimensions(Orientation::Landscape));
    }

    public function test_sizes_defined_in_landscape_are_normalised(): void
    {
        $this->assertSame([279.4, 431.8], PageSize::named('Ledger')->dimensions(Orientation::Portrait));
    }

    public function test_it_converts_to_points(): void
    {
        [$width, $height] = PageSize::named('A4')->dimensionsInPoints(Orientation::Portrait);

        $this->assertEqualsWithDelta(595.28, $width, 0.01);
        $this->assertEqualsWithDelta(841.89, $height, 0.01);
    }

    public function test_it_creates_custom_sizes(): void
    {
        $size = PageSize::from([100, 150]);

        $this->assertNull($size->name);
        $this->assertSame([100.0, 150.0], $size->dimensions(Orientation::Portrait));
    }

    public function test_from_returns_existing_instances(): void
    {
        $size = PageSize::named('A5');

        $this->assertSame($size, PageSize::from($size));
    }

    public function test_unknown_names_are_rejected(): void
    {
        $this->expectException(InvalidDocumentException::class);
        $this->expectExceptionMessage('Unknown paper size [A99]');

        PageSize::named('A99');
    }

    public function test_non_positive_dimensions_are_rejected(): void
    {
        $this->expectException(InvalidDocumentException::class);

        PageSize::custom(0, 100);
    }

    public function test_custom_sizes_need_two_values(): void
    {
        $this->expectException(InvalidDocumentException::class);

        PageSize::from([100]);
    }

    public function test_it_lists_supported_sizes(): void
    {
        $this->assertContains('A4', PageSize::supported());
        $this->assertContains('LETTER', PageSize::supported());
    }
}

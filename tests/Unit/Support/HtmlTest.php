<?php

namespace Himelali\PdfGenerator\Tests\Unit\Support;

use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\PageNumbering;
use Himelali\PdfGenerator\Support\Html;
use PHPUnit\Framework\TestCase;

class HtmlTest extends TestCase
{
    public function test_fragments_are_wrapped_in_a_document(): void
    {
        $this->assertSame(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>a{}</style></head><body><div>H</div><p>x</p></body></html>',
            Html::document('<p>x</p>', '<style>a{}</style>', '<div>H</div>')
        );
    }

    public function test_markup_is_injected_into_full_documents(): void
    {
        $html = Html::document(
            '<html><head><style>p{color:red}</style></head><body class="x"><p>Body</p></body></html>',
            '<style>a{}</style>',
            '<div>$1 H</div>'
        );

        $this->assertSame('<html><head><style>a{}</style><style>p{color:red}</style></head><body class="x"><div>$1 H</div><p>Body</p></body></html>', $html);
    }

    public function test_a_head_is_created_when_missing(): void
    {
        $this->assertSame(
            '<html><head><style>a{}</style></head><body><p>x</p></body></html>',
            Html::document('<html><body><p>x</p></body></html>', '<style>a{}</style>')
        );
    }

    public function test_documents_are_untouched_without_markup(): void
    {
        $html = '<html><body><p>x</p></body></html>';

        $this->assertSame($html, Html::document($html));
    }

    public function test_base_style_sets_the_font_for_body_and_tables(): void
    {
        $this->assertSame(
            '<style>body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5pt; } table { font-family: inherit; font-size: inherit; }</style>',
            Html::baseStyle(Html::cssFontFamily('DejaVu Sans', 'sans-serif'), 10.5)
        );
        $this->assertSame('<style>body { font-size: 12pt; }</style>', Html::baseStyle(null, 12.0, false));
        $this->assertSame('', Html::baseStyle(null, null));
    }

    public function test_css_font_family_quotes_names_and_strips_unsafe_characters(): void
    {
        $this->assertSame('"Open Sans", serif', Html::cssFontFamily('Open "Sans"; }', 'SERIF'));
    }

    public function test_numbers_drop_needless_decimals(): void
    {
        $this->assertSame('12', Html::number(12.0));
        $this->assertSame('10.5', Html::number(10.50));
    }

    public function test_footer_combines_html_text_and_page_numbers(): void
    {
        $document = (new Document())
            ->withFooter('<i>F</i>')
            ->withFooterText('A & B')
            ->withPageNumbering(new PageNumbering('<{page}/{pages}>'));

        $this->assertSame(
            '<i>F</i><div style="text-align: center;">A &amp; B</div><div style="text-align: right;">&lt;P/T&gt;</div>',
            Html::footer($document, 'P', 'T')
        );
    }

    public function test_footer_is_empty_without_decorations(): void
    {
        $this->assertSame('', Html::footer(new Document()));
    }

    public function test_html_is_reduced_to_text(): void
    {
        $text = Html::toText('<head><title>T</title></head><style>p{}</style><h1>Title</h1><p>One<br>Two &amp;&nbsp;Three</p><script>x()</script>');

        $this->assertSame("Title\nOne\nTwo & Three", $text);
    }
}

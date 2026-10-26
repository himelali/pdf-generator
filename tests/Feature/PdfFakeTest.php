<?php

namespace Himelali\PdfGenerator\Tests\Feature;

use Himelali\PdfGenerator\Contracts\PdfBuilderInterface;
use Himelali\PdfGenerator\Contracts\PdfFactoryInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Exceptions\InvalidDriverException;
use Himelali\PdfGenerator\Facades\Pdf;
use Himelali\PdfGenerator\Testing\FakeRenderer;
use Himelali\PdfGenerator\Testing\PdfFake;
use Himelali\PdfGenerator\Tests\TestCase;
use PHPUnit\Framework\AssertionFailedError;

class PdfFakeTest extends TestCase
{
    public function test_fake_replaces_the_manager_everywhere(): void
    {
        $fake = Pdf::fake();

        $this->assertInstanceOf(PdfFake::class, $fake);
        $this->assertSame($fake, $this->app->make(PdfFactoryInterface::class));
    }

    public function test_it_records_documents_instead_of_rendering(): void
    {
        $fake = Pdf::fake();

        $response = Pdf::loadHtml('<h1>Invoice</h1>')->setTitle('Invoice 7')->download('invoice.pdf');
        $this->app->make(PdfBuilderInterface::class)->loadHtml('<p>Injected</p>')->output();

        $this->assertSame(FakeRenderer::CONTENT, $response->getContent());
        $fake->assertRenderedCount(2)
            ->assertRendered()
            ->assertRendered(fn (Document $document) => $document->metadata->title === 'Invoice 7');
        $this->assertCount(1, $fake->rendered(fn (Document $document) => $document->html === '<p>Injected</p>'));
    }

    public function test_every_known_driver_is_faked(): void
    {
        $fake = Pdf::fake();

        Pdf::driver('snappy')->loadHtml('<p>No binary needed</p>')->output();

        $fake->assertRenderedCount(1);
    }

    public function test_custom_drivers_and_the_runtime_default_survive_faking(): void
    {
        Pdf::extend('gotenberg', fn () => throw new \LogicException('The real renderer must not be built.'));
        Pdf::setDefaultDriver('gotenberg');

        $fake = Pdf::fake();
        Pdf::loadHtml('<p>Custom</p>')->output();

        $this->assertSame('gotenberg', $fake->getDefaultDriver());
        $fake->assertRenderedCount(1);
    }

    public function test_the_fake_returns_a_valid_pdf(): void
    {
        $content = FakeRenderer::CONTENT;
        $xref = (int) substr($content, strrpos($content, 'startxref') + 10);

        $this->assertIsPdf($content);
        $this->assertStringStartsWith('xref', substr($content, $xref));

        // Every object offset in the cross-reference table must point at that object.
        preg_match_all('/^(\d{10}) 00000 n $/m', $content, $offsets);
        foreach ($offsets[1] as $index => $offset) {
            $this->assertStringStartsWith(($index + 1) . ' 0 obj', substr($content, (int) $offset));
        }
    }

    public function test_unknown_drivers_still_throw(): void
    {
        Pdf::fake();

        $this->expectException(InvalidDriverException::class);

        Pdf::driver('nope');
    }

    public function test_assert_nothing_rendered(): void
    {
        Pdf::fake()->assertNothingRendered();
    }

    public function test_failed_assertions_are_reported(): void
    {
        $fake = Pdf::fake();

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No PDF was rendered.');

        $fake->assertRendered();
    }
}

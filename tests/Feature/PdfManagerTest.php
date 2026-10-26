<?php

namespace Himelali\PdfGenerator\Tests\Feature;

use Himelali\PdfGenerator\Contracts\PdfBuilderInterface;
use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Exceptions\BinaryNotFoundException;
use Himelali\PdfGenerator\Exceptions\InvalidDriverException;
use Himelali\PdfGenerator\Exceptions\PdfException;
use Himelali\PdfGenerator\PdfManager;
use Himelali\PdfGenerator\Renderers\DomPdfRenderer;
use Himelali\PdfGenerator\Renderers\FpdfRenderer;
use Himelali\PdfGenerator\Renderers\MpdfRenderer;
use Himelali\PdfGenerator\Renderers\SnappyRenderer;
use Himelali\PdfGenerator\Testing\FakeRenderer;
use Himelali\PdfGenerator\Tests\TestCase;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

class PdfManagerTest extends TestCase
{
    protected function manager(array $config = []): PdfManager
    {
        return new PdfManager($this->app, array_replace_recursive(config('pdf-generator'), $config));
    }

    public static function builtInDrivers(): array
    {
        return [
            'dompdf' => ['dompdf', DomPdfRenderer::class],
            'mpdf' => ['mpdf', MpdfRenderer::class],
            'fpdf' => ['fpdf', FpdfRenderer::class],
        ];
    }

    #[DataProvider('builtInDrivers')]
    public function test_it_creates_built_in_renderers(string $driver, string $class): void
    {
        $this->assertInstanceOf($class, $this->manager()->renderer($driver));
    }

    public static function renderableDrivers(): array
    {
        return array_map(fn (array $row) => [$row[0]], self::builtInDrivers());
    }

    #[DataProvider('renderableDrivers')]
    public function test_every_driver_renders_through_the_same_api(string $driver): void
    {
        $content = $this->manager()->driver($driver)
            ->setPaper('A4', 'landscape')
            ->setMargins(20, 15)
            ->setHeader('<b>Header</b>')
            ->setFooterText('Confidential')
            ->setPageNumbers()
            ->setTitle('Generic API')
            ->loadView('invoice', ['number' => 1, 'customer' => 'Acme'])
            ->output();

        $this->assertIsPdf($content);
        $this->assertPageSize(841.89, 595.28, $content);
    }

    public function test_it_creates_the_snappy_renderer(): void
    {
        $renderer = $this->manager(['drivers' => ['snappy' => ['binary' => PHP_BINARY]]])->renderer('snappy');

        $this->assertInstanceOf(SnappyRenderer::class, $renderer);
    }

    public function test_snappy_accepts_a_command_name_on_path(): void
    {
        $this->assertInstanceOf(SnappyRenderer::class, $this->manager(['drivers' => ['snappy' => ['binary' => 'wkhtmltopdf']]])->renderer('snappy'));
    }

    public function test_a_missing_snappy_binary_throws_when_the_driver_is_used(): void
    {
        $manager = $this->manager(['default' => 'snappy', 'drivers' => ['snappy' => ['binary' => '/missing/wkhtmltopdf']]]);

        $this->expectException(BinaryNotFoundException::class);
        $this->expectExceptionMessage('/missing/wkhtmltopdf');

        $manager->driver();
    }

    public function test_renderers_are_cached_and_builders_are_fresh(): void
    {
        $manager = $this->manager();

        $this->assertSame($manager->renderer('dompdf'), $manager->renderer('dompdf'));
        $this->assertNotSame($manager->driver('dompdf'), $manager->driver('dompdf'));
    }

    public function test_builder_settings_never_leak_between_documents(): void
    {
        $manager = $this->manager();
        $manager->driver()->setTitle('First')->landscape();

        $fresh = $manager->driver()->getDocument();

        $this->assertNull($fresh->metadata->title);
        $this->assertSame(Orientation::Portrait, $fresh->orientation);
    }

    public function test_forgetting_renderers_rebuilds_them(): void
    {
        $manager = $this->manager();
        $renderer = $manager->renderer('dompdf');

        $manager->forgetRenderers('dompdf');
        $this->assertNotSame($renderer, $manager->renderer('dompdf'));

        $renderer = $manager->renderer('dompdf');
        $manager->forgetRenderers();
        $this->assertNotSame($renderer, $manager->renderer('dompdf'));
    }

    public function test_documents_start_from_shared_and_driver_defaults(): void
    {
        $manager = $this->manager([
            'defaults' => ['paper' => 'A5', 'orientation' => 'landscape', 'page_numbers' => true, 'metadata' => ['creator' => 'My App']],
            'drivers' => ['fpdf' => ['defaults' => ['paper' => 'Letter']]],
        ]);

        $dompdf = $manager->driver('dompdf')->getDocument();
        $fpdf = $manager->driver('fpdf')->getDocument();

        $this->assertSame('A5', $dompdf->paper->name);
        $this->assertSame(Orientation::Landscape, $dompdf->orientation);
        $this->assertNotNull($dompdf->pageNumbering);
        $this->assertSame('My App', $dompdf->metadata->creator);
        $this->assertSame('LETTER', $fpdf->paper->name);
    }

    public function test_a_missing_font_directory_in_config_is_ignored(): void
    {
        $document = $this->manager(['defaults' => ['font_dir' => __DIR__ . '/missing']])->driver()->getDocument();

        $this->assertNull($document->fontDirectory);
    }

    public function test_the_default_driver_can_be_changed(): void
    {
        $manager = $this->manager()->setDefaultDriver('fpdf');

        $this->assertSame('fpdf', $manager->getDefaultDriver());
        $this->assertInstanceOf(FpdfRenderer::class, $manager->renderer());
    }

    public function test_unknown_drivers_throw(): void
    {
        $this->expectException(InvalidDriverException::class);
        $this->expectExceptionMessage('PDF driver [nope] is not supported.');

        $this->manager()->driver('nope');
    }

    public function test_driver_exceptions_can_be_caught_generically(): void
    {
        try {
            $this->manager()->renderer('nope');
            $this->fail('Expected an exception.');
        } catch (PdfException $e) {
            $this->assertInstanceOf(InvalidArgumentException::class, $e);
        }
    }

    public function test_it_can_be_extended_with_a_closure(): void
    {
        $manager = $this->manager(['drivers' => ['fake' => ['options' => ['a' => 1]]]]);

        $manager->extend('fake', function (array $config, Container $container) {
            $this->assertSame(['options' => ['a' => 1]], $config);
            $this->assertSame($this->app, $container);

            return new FakeRenderer();
        });

        $this->assertContains('fake', $manager->getDrivers());
        $this->assertTrue($manager->hasDriver('fake'));
        $this->assertSame(FakeRenderer::CONTENT, $manager->driver('fake')->output());
    }

    public function test_it_can_be_extended_with_a_class(): void
    {
        $manager = $this->manager()->extend('fake', FakeRenderer::class);

        $this->assertInstanceOf(FakeRenderer::class, $manager->renderer('fake'));
    }

    public function test_a_built_in_driver_can_be_replaced(): void
    {
        $manager = $this->manager();
        $manager->renderer('dompdf');

        $manager->extend('dompdf', FakeRenderer::class);

        $this->assertInstanceOf(FakeRenderer::class, $manager->renderer('dompdf'));
    }

    public function test_extending_with_an_invalid_class_throws(): void
    {
        $this->expectException(InvalidDriverException::class);

        $this->manager()->extend('bad', stdClass::class);
    }

    public function test_a_closure_returning_an_invalid_renderer_throws(): void
    {
        $manager = $this->manager()->extend('bad', fn () => new stdClass());

        $this->expectException(InvalidDriverException::class);
        $this->expectExceptionMessage('[stdClass]');

        $manager->renderer('bad');
    }

    public function test_builder_methods_are_forwarded_to_a_new_default_document(): void
    {
        $builder = $this->manager()->setTitle('Forwarded');

        $this->assertInstanceOf(PdfBuilderInterface::class, $builder);
        $this->assertSame('Forwarded', $builder->getDocument()->metadata->title);
    }

    public function test_renderers_satisfy_the_contract(): void
    {
        $this->assertInstanceOf(PdfRendererInterface::class, $this->manager()->renderer());
    }
}

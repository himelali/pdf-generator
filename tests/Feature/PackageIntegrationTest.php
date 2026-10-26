<?php

namespace Himelali\PdfGenerator\Tests\Feature;

use Himelali\PdfGenerator\Contracts\PdfBuilderInterface;
use Himelali\PdfGenerator\Contracts\PdfFactoryInterface;
use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Facades\Pdf;
use Himelali\PdfGenerator\PdfManager;
use Himelali\PdfGenerator\Renderers\DomPdfRenderer;
use Himelali\PdfGenerator\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;

class PackageIntegrationTest extends TestCase
{
    public function test_the_config_is_merged(): void
    {
        $this->assertSame('dompdf', config('pdf-generator.default'));
        $this->assertSame('A4', config('pdf-generator.defaults.paper'));
        $this->assertSame(['dompdf', 'snappy', 'mpdf', 'fpdf'], array_keys(config('pdf-generator.drivers')));
    }

    public function test_dompdf_can_read_public_assets_by_default(): void
    {
        $chroot = config('pdf-generator.drivers.dompdf.options.chroot');

        $this->assertContains(public_path(), $chroot);
        $this->assertContains(storage_path('app/public'), $chroot);
    }

    public function test_the_manager_is_a_singleton_bound_to_its_contract(): void
    {
        $manager = $this->app->make(PdfManager::class);

        $this->assertSame($manager, $this->app->make(PdfFactoryInterface::class));
        $this->assertSame($manager, $this->app->make('pdf.generator'));
    }

    public function test_contracts_resolve_the_default_driver(): void
    {
        $this->assertInstanceOf(PdfBuilderInterface::class, $this->app->make(PdfBuilderInterface::class));
        $this->assertNotSame($this->app->make(PdfBuilderInterface::class), $this->app->make(PdfBuilderInterface::class));
        $this->assertInstanceOf(DomPdfRenderer::class, $this->app->make(PdfRendererInterface::class));
    }

    public function test_the_version_is_available_like_laravels(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', PdfManager::VERSION);
        $this->assertSame(PdfManager::VERSION, Pdf::VERSION);
        $this->assertSame(PdfManager::VERSION, Pdf::version());
        $this->assertSame(PdfManager::VERSION, $this->app->make(PdfFactoryInterface::class)->version());
    }

    public function test_the_version_matches_the_changelog(): void
    {
        $changelog = (string) file_get_contents(__DIR__ . '/../../CHANGELOG.md');

        $this->assertStringContainsString('## ' . PdfManager::VERSION, $changelog);
    }

    public function test_the_package_is_listed_by_the_about_command(): void
    {
        $this->artisan('about', ['--only' => 'pdf_generator'])
            ->expectsOutputToContain('PDF Generator')
            ->expectsOutputToContain(PdfManager::VERSION)
            ->expectsOutputToContain('dompdf')
            ->assertSuccessful();
    }

    public function test_the_config_can_be_published(): void
    {
        $paths = array_map('realpath', array_keys(ServiceProvider::pathsToPublish(null, 'pdf-generator-config')));

        $this->assertContains(realpath(__DIR__ . '/../../config/pdf-generator.php'), $paths);
    }

    public function test_the_facade_builds_documents(): void
    {
        $content = Pdf::loadHtml('<h1>Facade</h1>')->setPaper('A5')->output();

        $this->assertIsPdf($content);
        $this->assertPageSize(419.53, 595.28, $content);
    }

    public function test_the_facade_starts_a_new_document_on_every_call(): void
    {
        $this->assertNotSame(Pdf::driver(), Pdf::driver());
    }

    public function test_a_response_can_be_returned_from_a_route(): void
    {
        $this->app['router']->get('/invoice', fn () => Pdf::loadView('invoice', ['number' => 7, 'customer' => 'Acme'])->stream('invoice.pdf'));

        $response = $this->get('/invoice');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', 'inline; filename=invoice.pdf');
        $this->assertIsPdf($response->getContent());
    }

    public function test_it_saves_to_a_filesystem_disk(): void
    {
        Storage::fake('local');

        Pdf::driver('fpdf')->loadHtml('<p>Saved</p>')->save('pdfs/file.pdf', 'local');

        Storage::disk('local')->assertExists('pdfs/file.pdf');
        $this->assertIsPdf(Storage::disk('local')->get('pdfs/file.pdf'));
    }

    public function test_the_builder_contract_can_be_injected(): void
    {
        $this->app['router']->get('/report', fn (PdfBuilderInterface $pdf) => $pdf->loadHtml('<p>Injected</p>')->download('report.pdf'));

        $this->get('/report')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=report.pdf');
    }
}

<?php

namespace Himelali\PdfGenerator\Tests\Feature;

use Himelali\PdfGenerator\Facades\Pdf;
use Himelali\PdfGenerator\PdfManager;
use Himelali\PdfGenerator\Profiling\RenderProfiler;
use Himelali\PdfGenerator\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RenderLogTest extends TestCase
{
    protected string $logFile;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-log-' . uniqid() . '.log';
        $app['config']->set('logging.channels.pdf', ['driver' => 'single', 'path' => $this->logFile, 'level' => 'debug']);
        $app['config']->set('logging.default', 'pdf');
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }

        parent::tearDown();
    }

    protected function logContents(): string
    {
        return is_file($this->logFile) ? (string) file_get_contents($this->logFile) : '';
    }

    protected function refreshManager(): void
    {
        $this->app->forgetInstance(PdfManager::class);
        $this->app->forgetInstance(RenderProfiler::class);
        Pdf::clearResolvedInstances();
    }

    public function test_the_render_log_is_disabled_by_default(): void
    {
        Pdf::driver('fpdf')->loadHtml('<p>x</p>')->output();

        $this->assertFalse(Pdf::isRenderLogEnabled());
        $this->assertSame([], Pdf::getRenderLog());
        $this->assertSame('', $this->logContents());
    }

    public function test_it_records_renders_per_driver_like_the_query_log(): void
    {
        Pdf::enableRenderLog();

        Pdf::driver('dompdf')->loadHtml('<p>DomPDF</p>')->output();
        Pdf::driver('fpdf')->loadHtml('<p>FPDF</p>')->download('a.pdf');
        Pdf::driver('fpdf')->loadHtml('<p>FPDF</p>')->stream('b.pdf');

        $this->assertTrue(Pdf::isRenderLogEnabled());
        $this->assertCount(3, Pdf::getRenderLog());
        $this->assertCount(2, Pdf::getRenderLog('fpdf'));

        $entry = Pdf::getRenderLog('dompdf')[0];
        $this->assertSame(['driver', 'time', 'memory', 'memory_retained', 'size', 'html_size', 'paper', 'orientation', 'rendered_at'], array_keys($entry));
        $this->assertGreaterThan(0, $entry['time']);
        $this->assertGreaterThan(0, $entry['memory']);
        $this->assertGreaterThan(0, $entry['size']);

        $summary = Pdf::getRenderSummary();
        $this->assertSame(1, $summary['dompdf']['count']);
        $this->assertSame(2, $summary['fpdf']['count']);
    }

    public function test_entries_are_written_to_the_default_log_channel(): void
    {
        Pdf::enableRenderLog();

        Pdf::driver('mpdf')->loadHtml('<p>Logged</p>')->output();

        $this->assertMatchesRegularExpression('/DEBUG: PDF rendered with \[mpdf\] in [\d.]+ ms using [\d.]+ (B|KB|MB) memory/', $this->logContents());
        $this->assertStringContainsString('"driver":"mpdf"', $this->logContents());
    }

    public function test_a_channel_can_be_chosen_when_enabling(): void
    {
        $other = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-other-' . uniqid() . '.log';
        config(['logging.channels.other' => ['driver' => 'single', 'path' => $other]]);

        Pdf::enableRenderLog('other');
        Pdf::driver('fpdf')->loadHtml('<p>x</p>')->output();

        $this->assertStringContainsString('PDF rendered with [fpdf]', (string) file_get_contents($other));
        $this->assertSame('', $this->logContents());
        unlink($other);
    }

    public function test_memory_only_mode_does_not_write_to_the_log(): void
    {
        config(['pdf-generator.log.channel' => false]);
        $this->refreshManager();

        Pdf::enableRenderLog();
        Pdf::driver('fpdf')->loadHtml('<p>x</p>')->output();

        $this->assertCount(1, Pdf::getRenderLog());
        $this->assertSame('', $this->logContents());
    }

    public function test_it_can_be_enabled_from_config(): void
    {
        config(['pdf-generator.log.enabled' => true, 'pdf-generator.log.level' => 'info']);
        $this->refreshManager();

        Pdf::driver('fpdf')->loadHtml('<p>x</p>')->output();

        $this->assertTrue(Pdf::isRenderLogEnabled());
        $this->assertStringContainsString('INFO: PDF rendered with [fpdf]', $this->logContents());
    }

    public function test_it_can_be_disabled_and_flushed(): void
    {
        Pdf::enableRenderLog();
        Pdf::driver('fpdf')->loadHtml('<p>x</p>')->output();

        Pdf::disableRenderLog();
        Pdf::driver('fpdf')->loadHtml('<p>x</p>')->output();
        $this->assertCount(1, Pdf::getRenderLog());

        Pdf::flushRenderLog();
        $this->assertSame([], Pdf::getRenderLog());
    }

    public function test_only_the_pdf_library_call_is_measured(): void
    {
        // A renderer that allocates almost nothing: everything heavy happens outside the library call.
        Pdf::extend('light', \Himelali\PdfGenerator\Testing\FakeRenderer::class);
        Pdf::enableRenderLog();

        $html = str_repeat('<p>Large HTML loaded before rendering.</p>', 50_000); // ~2 MB
        Pdf::driver('light')->loadHtml($html)->download('big.pdf');

        $entry = Pdf::getRenderLog('light')[0];
        $this->assertGreaterThan(2_000_000, $entry['html_size']);
        $this->assertLessThan(100_000, $entry['memory'], 'Loading the HTML or building the response must not be counted.');
    }

    public function test_failed_renders_are_not_recorded(): void
    {
        Pdf::enableRenderLog();
        Pdf::extend('broken', fn () => new class () implements \Himelali\PdfGenerator\Contracts\PdfRendererInterface {
            public function render(\Himelali\PdfGenerator\Domain\Document $document): string
            {
                throw new \RuntimeException('boom');
            }
        });

        try {
            Pdf::driver('broken')->output();
        } catch (\Himelali\PdfGenerator\Exceptions\RenderException) {
        }

        $this->assertSame([], Pdf::getRenderLog());
    }

    public function test_the_fake_keeps_the_render_log(): void
    {
        Pdf::enableRenderLog();
        Pdf::fake();

        Pdf::loadHtml('<p>x</p>')->output();

        $this->assertTrue(Pdf::isRenderLogEnabled());
        $this->assertCount(1, Pdf::getRenderLog());
    }

    public function test_the_about_command_shows_the_log_status(): void
    {
        $this->artisan('about', ['--only' => 'pdf_generator'])
            ->expectsOutputToContain('Render Log')
            ->assertSuccessful();
    }

    public static function htmlDrivers(): array
    {
        return [['dompdf'], ['mpdf'], ['fpdf']];
    }

    #[DataProvider('htmlDrivers')]
    public function test_the_shared_defaults_give_every_driver_the_same_font_size(string $driver): void
    {
        $content = Pdf::driver($driver)->loadHtml('<p>Paragraph</p><table><tr><td>Cell</td></tr></table>')->output();

        $this->assertSame('sans-serif', config('pdf-generator.defaults.default_font'));
        $this->assertSame([12.0], $this->pdfFontSizes($content));
    }
}

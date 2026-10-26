<?php

namespace Himelali\PdfGenerator\Tests;

use Himelali\PdfGenerator\Facades\Pdf;
use Himelali\PdfGenerator\PdfServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use InspectsPdfs;

    protected string $outputDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->outputDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-tests-' . uniqid();
        $this->app['view']->addLocation(__DIR__ . '/fixtures/views');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->outputDir)) {
            $this->app['files']->deleteDirectory($this->outputDir);
        }

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [PdfServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Pdf' => Pdf::class];
    }

    protected function defineEnvironment($app): void
    {
        // Keep mPDF scratch files out of the testbench skeleton.
        $app['config']->set('pdf-generator.drivers.mpdf.temp_dir', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-generator-mpdf');
    }
}

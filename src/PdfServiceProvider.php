<?php

namespace Himelali\PdfGenerator;

use Himelali\PdfGenerator\Contracts\PdfBuilderInterface;
use Himelali\PdfGenerator\Contracts\PdfFactoryInterface;
use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Output\PdfResponseFactory;
use Himelali\PdfGenerator\Output\PdfWriter;
use Himelali\PdfGenerator\Profiling\RenderProfiler;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the PDF manager, its collaborators and the package configuration.
 */
class PdfServiceProvider extends ServiceProvider
{
    /**
     * Path of the package configuration file.
     */
    private const CONFIG = __DIR__ . '/../config/pdf-generator.php';

    /**
     * Register the container bindings.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'pdf-generator');

        $this->app->singleton(RenderProfiler::class, static function (Application $app): RenderProfiler {
            $config = $app->make(Repository::class)->get('pdf-generator.log', []);

            // Loggers are resolved only when an entry is written, so a disabled log costs nothing.
            return new RenderProfiler(
                static fn (?string $channel): LoggerInterface => $app->make('log')->channel($channel),
                $config['level'] ?? 'debug',
            );
        });

        $this->app->singleton(PdfManager::class, static function (Application $app): PdfManager {
            $manager = new PdfManager($app, $app->make(Repository::class)->get('pdf-generator', []), $app->make(RenderProfiler::class));

            return $app->make(Repository::class)->get('pdf-generator.log.enabled', false)
                ? $manager->enableRenderLog()
                : $manager;
        });
        $this->app->alias(PdfManager::class, PdfFactoryInterface::class);
        $this->app->alias(PdfManager::class, 'pdf.generator');

        $this->app->singleton(PdfResponseFactory::class);
        $this->app->singleton(PdfWriter::class);

        // Type-hinting a contract injects a fresh builder or the shared renderer of the default driver.
        $this->app->bind(PdfBuilderInterface::class, static function (Application $app): PdfBuilderInterface {
            return $app->make(PdfFactoryInterface::class)->driver();
        });
        $this->app->bind(PdfRendererInterface::class, static function (Application $app): PdfRendererInterface {
            return $app->make(PdfFactoryInterface::class)->renderer();
        });
    }

    /**
     * Register the publishable configuration file and the "php artisan about" section.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            self::CONFIG => $this->app->configPath('pdf-generator.php'),
        ], ['pdf-generator-config', 'pdf-generator']);

        // The about command ships with laravel/framework, not with the illuminate/* components.
        if (class_exists(AboutCommand::class)) {
            AboutCommand::add('PDF Generator', fn (): array => $this->aboutInformation());
        }
    }

    /**
     * Details listed under "PDF Generator" by "php artisan about".
     *
     * @return array<string, string>
     */
    private function aboutInformation(): array
    {
        $manager = $this->app->make(PdfManager::class);

        return [
            'Version' => $manager->version(),
            'Default Driver' => $manager->getDefaultDriver(),
            'Drivers' => implode(', ', $manager->getDrivers()),
            'Render Log' => $manager->isRenderLogEnabled() ? 'ENABLED' : 'OFF',
        ];
    }
}

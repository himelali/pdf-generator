<?php

namespace Himelali\PdfGenerator;

use Closure;
use Himelali\PdfGenerator\Contracts\PdfBuilderInterface;
use Himelali\PdfGenerator\Contracts\PdfFactoryInterface;
use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Exceptions\BinaryNotFoundException;
use Himelali\PdfGenerator\Exceptions\InvalidDriverException;
use Himelali\PdfGenerator\Output\PdfResponseFactory;
use Himelali\PdfGenerator\Output\PdfWriter;
use Himelali\PdfGenerator\Profiling\RenderMetrics;
use Himelali\PdfGenerator\Profiling\RenderProfiler;
use Himelali\PdfGenerator\Renderers\DomPdfRenderer;
use Himelali\PdfGenerator\Renderers\FpdfRenderer;
use Himelali\PdfGenerator\Renderers\MpdfRenderer;
use Himelali\PdfGenerator\Renderers\SnappyRenderer;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Knp\Snappy\Pdf as SnappyGenerator;

/**
 * Resolves drivers and starts new documents.
 *
 * Renderers are stateless, so each one is created once and reused; every
 * call to driver() still returns a fresh builder, keeping documents isolated
 * (safe under Octane and in queue workers).
 *
 * @mixin PdfBuilderInterface
 */
class PdfManager implements PdfFactoryInterface
{
    /**
     * The package version.
     */
    public const VERSION = '2.0.0';

    /**
     * Built-in drivers and the method that creates each renderer.
     */
    protected const BUILT_IN = [
        'dompdf' => 'createDompdfRenderer',
        'snappy' => 'createSnappyRenderer',
        'mpdf' => 'createMpdfRenderer',
        'fpdf' => 'createFpdfRenderer',
    ];

    /**
     * Resolved renderers, keyed by driver name.
     *
     * @var array<string, PdfRendererInterface>
     */
    protected array $renderers = [];

    /**
     * Default documents, keyed by driver name. Documents are immutable, so they can be shared.
     *
     * @var array<string, Document>
     */
    protected array $documents = [];

    /**
     * Custom drivers registered through extend().
     *
     * @var array<string, string|Closure>
     */
    protected array $customCreators = [];

    /**
     * @param Container $container Service container, used to resolve collaborators and custom renderers.
     * @param array<string, mixed> $config The "pdf-generator" configuration array.
     * @param RenderProfiler $profiler Records rendering time and memory when the render log is enabled.
     */
    public function __construct(
        protected readonly Container $container,
        protected array $config = [],
        protected readonly RenderProfiler $profiler = new RenderProfiler(),
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function driver(?string $name = null): PdfBuilderInterface
    {
        $name = $this->resolveName($name);

        return new PdfBuilder(
            $this->renderer($name),
            $this->container->make(ViewFactory::class),
            $this->container->make(PdfWriter::class),
            $this->container->make(PdfResponseFactory::class),
            $this->defaultDocument($name),
            $name,
            $this->profiler,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function renderer(?string $name = null): PdfRendererInterface
    {
        $name = $this->resolveName($name);

        return $this->renderers[$name] ??= $this->createRenderer($name);
    }

    /**
     * Register a custom driver.
     *
     * Pass a renderer class name (resolved from the container with a "config" argument)
     * or a closure receiving the driver config and the container and returning a renderer.
     *
     * @param string|Closure(array<string, mixed>, Container): PdfRendererInterface $renderer
     *
     * @throws InvalidDriverException When the class does not implement PdfRendererInterface.
     */
    public function extend(string $name, string|Closure $renderer): static
    {
        if (is_string($renderer) && ! is_a($renderer, PdfRendererInterface::class, true)) {
            throw InvalidDriverException::invalidRenderer($renderer);
        }

        $this->customCreators[$name] = $renderer;
        $this->forgetRenderers($name);

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function version(): string
    {
        return static::VERSION;
    }

    /**
     * Start recording the time and memory of every render.
     *
     * Entries are kept in memory (see getRenderLog()) and written to a log channel:
     * the given channel, or else the configured "log.channel" (null means the
     * application's default channel, false means memory only).
     */
    public function enableRenderLog(?string $channel = null): static
    {
        $this->profiler->enable($channel ?? $this->configuredLogChannel());

        return $this;
    }

    /**
     * Stop recording renders. Entries recorded so far are kept.
     */
    public function disableRenderLog(): static
    {
        $this->profiler->disable();

        return $this;
    }

    /**
     * Determine whether renders are being recorded.
     */
    public function isRenderLogEnabled(): bool
    {
        return $this->profiler->isEnabled();
    }

    /**
     * Get the recorded renders, optionally only those of one driver.
     *
     * Each entry holds: driver, time (ms), memory (peak bytes), memory_retained (bytes),
     * size (PDF bytes), html_size (bytes), paper, orientation and rendered_at.
     *
     * @return list<array{driver: string, time: float, memory: int, memory_retained: int, size: int, html_size: int, paper: string, orientation: string, rendered_at: string}>
     */
    public function getRenderLog(?string $driver = null): array
    {
        return array_map(static fn (RenderMetrics $entry): array => $entry->toArray(), $this->profiler->entries($driver));
    }

    /**
     * Get the recorded renders aggregated per driver, to compare drivers.
     *
     * Values use readable units, such as "1.23 ms" or "413.38 KB". The raw numbers
     * of each render are available from getRenderLog().
     *
     * @return array<string, array{count: int, total_time: string, average_time: string, max_time: string, max_memory: string, total_size: string}>
     */
    public function getRenderSummary(): array
    {
        return $this->profiler->summary();
    }

    /**
     * Remove all recorded renders.
     */
    public function flushRenderLog(): static
    {
        $this->profiler->flush();

        return $this;
    }

    /**
     * Get the default driver name.
     */
    public function getDefaultDriver(): string
    {
        return (string) ($this->config['default'] ?? 'dompdf');
    }

    /**
     * Change the default driver name.
     */
    public function setDefaultDriver(string $name): static
    {
        $this->config['default'] = $name;

        return $this;
    }

    /**
     * Get the names of all available drivers.
     *
     * @return list<string>
     */
    public function getDrivers(): array
    {
        // PHP turns numeric-string array keys into integers, so normalise them back to names.
        $names = array_map('strval', [...array_keys(static::BUILT_IN), ...array_keys($this->customCreators)]);

        return array_values(array_unique($names));
    }

    /**
     * Determine whether the driver is available.
     */
    public function hasDriver(string $name): bool
    {
        return isset(static::BUILT_IN[$name]) || isset($this->customCreators[$name]);
    }

    /**
     * Forget cached renderers so they are rebuilt from the configuration; all of them when no name is given.
     */
    public function forgetRenderers(string ...$names): static
    {
        if ($names === []) {
            $this->renderers = [];
            $this->documents = [];

            return $this;
        }

        foreach ($names as $name) {
            unset($this->renderers[$name], $this->documents[$name]);
        }

        return $this;
    }

    /**
     * Start a new document with the default driver and call the given builder method on it.
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->driver()->{$method}(...$arguments);
    }

    /**
     * Resolve and validate a driver name.
     *
     * @throws InvalidDriverException When the driver is unknown.
     */
    protected function resolveName(?string $name): string
    {
        $name ??= $this->getDefaultDriver();

        if (! $this->hasDriver($name)) {
            throw InvalidDriverException::unsupported($name);
        }

        return $name;
    }

    /**
     * Create the renderer for a driver.
     *
     * @throws InvalidDriverException When the result is not a PdfRendererInterface.
     */
    protected function createRenderer(string $name): PdfRendererInterface
    {
        $config = $this->driverConfig($name);

        if (isset($this->customCreators[$name])) {
            $creator = $this->customCreators[$name];
            $renderer = $creator instanceof Closure
                ? $creator($config, $this->container)
                : $this->container->make($creator, ['config' => $config]);
        } else {
            $renderer = $this->{static::BUILT_IN[$name]}($config);
        }

        if (! $renderer instanceof PdfRendererInterface) {
            throw InvalidDriverException::invalidRenderer(get_debug_type($renderer));
        }

        return $renderer;
    }

    /**
     * Create the DomPDF renderer.
     *
     * @param array<string, mixed> $config
     */
    protected function createDompdfRenderer(array $config): PdfRendererInterface
    {
        return new DomPdfRenderer($config['options'] ?? []);
    }

    /**
     * Create the Snappy (wkhtmltopdf) renderer.
     *
     * A bare command name such as "wkhtmltopdf" is resolved through PATH at run time.
     *
     * @param array<string, mixed> $config
     *
     * @throws BinaryNotFoundException When the configured binary path does not exist.
     */
    protected function createSnappyRenderer(array $config): PdfRendererInterface
    {
        $binary = (string) ($config['binary'] ?? '');
        $isPath = str_contains($binary, '/') || str_contains($binary, '\\');

        if ($binary === '' || ($isPath && ! is_file($binary))) {
            throw BinaryNotFoundException::forDriver('snappy', $binary);
        }

        $generator = new SnappyGenerator($binary, $config['options'] ?? []);
        if (! empty($config['timeout'])) {
            $generator->setTimeout((int) $config['timeout']);
        }

        return new SnappyRenderer($generator);
    }

    /**
     * Create the mPDF renderer.
     *
     * @param array<string, mixed> $config
     */
    protected function createMpdfRenderer(array $config): PdfRendererInterface
    {
        return new MpdfRenderer($config['options'] ?? [], $config['temp_dir'] ?? null);
    }

    /**
     * Create the FPDF renderer.
     *
     * @param array<string, mixed> $config
     */
    protected function createFpdfRenderer(array $config): PdfRendererInterface
    {
        return new FpdfRenderer($config['options'] ?? []);
    }

    /**
     * Build the starting document for a driver from the shared and driver-level defaults.
     */
    protected function defaultDocument(string $name): Document
    {
        return $this->documents[$name] ??= (function () use ($name): Document {
            $defaults = array_replace($this->config['defaults'] ?? [], $this->driverConfig($name)['defaults'] ?? []);

            // A configured font directory is optional: only use it once it exists.
            if (isset($defaults['font_dir']) && ! is_dir($defaults['font_dir'])) {
                unset($defaults['font_dir']);
            }

            return Document::fromArray($defaults);
        })();
    }

    /**
     * Get the configured render log channel: a name, null for the default channel, or false for memory only.
     */
    protected function configuredLogChannel(): string|false|null
    {
        $channel = $this->config['log']['channel'] ?? null;

        return $channel === false || is_string($channel) ? $channel : null;
    }

    /**
     * Get the configuration array of a driver.
     *
     * @return array<string, mixed>
     */
    protected function driverConfig(string $name): array
    {
        return $this->config['drivers'][$name] ?? [];
    }
}

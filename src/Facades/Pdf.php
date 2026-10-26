<?php

namespace Himelali\PdfGenerator\Facades;

use Himelali\PdfGenerator\PdfManager;
use Himelali\PdfGenerator\Testing\PdfFake;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Facade;
use RuntimeException;

/**
 * Static access to the PDF manager.
 *
 * Every builder method called statically starts a new document with the default driver.
 *
 * @method static string version()
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface driver(string|null $name = null)
 * @method static \Himelali\PdfGenerator\Contracts\PdfRendererInterface renderer(string|null $name = null)
 * @method static \Himelali\PdfGenerator\PdfManager extend(string $name, string|\Closure $renderer)
 * @method static string getDefaultDriver()
 * @method static \Himelali\PdfGenerator\PdfManager setDefaultDriver(string $name)
 * @method static string[] getDrivers()
 * @method static bool hasDriver(string $name)
 * @method static \Himelali\PdfGenerator\PdfManager forgetRenderers(string ...$names)
 * @method static \Himelali\PdfGenerator\PdfManager enableRenderLog(string|null $channel = null)
 * @method static \Himelali\PdfGenerator\PdfManager disableRenderLog()
 * @method static bool isRenderLogEnabled()
 * @method static list<array{driver: string, time: float, memory: int, memory_retained: int, size: int, html_size: int, paper: string, orientation: string, rendered_at: string}> getRenderLog(string|null $driver = null)
 * @method static array<string, array{count: int, total_time: string, average_time: string, max_time: string, max_memory: string, total_size: string}> getRenderSummary()
 * @method static \Himelali\PdfGenerator\PdfManager flushRenderLog()
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface loadHtml(string $html, string $encoding = 'UTF-8')
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface loadView(string $view, array<string, mixed> $data = [], array<string, mixed> $mergeData = [])
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface loadFile(string $path, string $encoding = 'UTF-8')
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setPaper(\Himelali\PdfGenerator\Domain\PageSize|string|array<int, float|int> $paper, \Himelali\PdfGenerator\Domain\Orientation|string|null $orientation = null)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setOrientation(\Himelali\PdfGenerator\Domain\Orientation|string $orientation)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface landscape()
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface portrait()
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setMargins(\Himelali\PdfGenerator\Domain\Margins|float|int $top, float|int|null $right = null, float|int|null $bottom = null, float|int|null $left = null)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setHeader(string|null $html)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setFooter(string|null $html)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setFooterText(string|null $text)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setPageNumbers(bool|string $format = true)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setFontDirectory(string $path)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setDefaultFont(string $family)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setDefaultFontSize(float|int $points)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setMetadata(array<string, string|null> $metadata)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setTitle(string $title)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setAuthor(string $author)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setSubject(string $subject)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setKeywords(string $keywords)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setCreator(string $creator)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setOption(string $key, mixed $value)
 * @method static \Himelali\PdfGenerator\Contracts\PdfBuilderInterface setOptions(array<string, mixed> $options)
 *
 * @see \Himelali\PdfGenerator\PdfManager
 * @see \Himelali\PdfGenerator\PdfBuilder
 */
class Pdf extends Facade
{
    /**
     * The package version.
     */
    public const VERSION = PdfManager::VERSION;

    /**
     * Replace the manager with a fake that records documents instead of rendering them.
     *
     * Drivers registered with extend() and a default driver changed at runtime are kept.
     */
    public static function fake(): PdfFake
    {
        $app = static::getFacadeApplication()
            ?? throw new RuntimeException('A facade root has not been set; Pdf::fake() needs a Laravel application.');
        $manager = static::getFacadeRoot();

        $fake = $manager instanceof PdfManager
            ? PdfFake::fromManager($manager)
            : new PdfFake($app, $app->make(Repository::class)->get('pdf-generator', []));

        static::swap($fake);

        return $fake;
    }

    /**
     * Get the container binding of the manager.
     */
    protected static function getFacadeAccessor(): string
    {
        return PdfManager::class;
    }
}

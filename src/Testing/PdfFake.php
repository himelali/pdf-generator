<?php

namespace Himelali\PdfGenerator\Testing;

use Closure;
use Himelali\PdfGenerator\Contracts\PdfRendererInterface;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\PdfManager;
use Himelali\PdfGenerator\Profiling\RenderProfiler;
use Illuminate\Contracts\Container\Container;
use PHPUnit\Framework\Assert;

/**
 * Drop-in replacement for the manager in tests, installed with Pdf::fake().
 *
 * Every driver renders through one FakeRenderer, so no PDF library runs,
 * and the rendered documents can be inspected with the assertion helpers.
 */
class PdfFake extends PdfManager
{
    /**
     * Renderer shared by every driver.
     */
    protected readonly FakeRenderer $fake;

    /**
     * @param Container $container Service container.
     * @param array<string, mixed> $config The "pdf-generator" configuration array.
     */
    public function __construct(Container $container, array $config = [], RenderProfiler $profiler = new RenderProfiler())
    {
        parent::__construct($container, $config, $profiler);

        $this->fake = new FakeRenderer();
    }

    /**
     * Create a fake that keeps the configuration, default driver, custom drivers and render log of an existing manager.
     */
    public static function fromManager(PdfManager $manager): self
    {
        $fake = new self($manager->container, $manager->config, $manager->profiler);
        $fake->customCreators = $manager->customCreators;

        return $fake;
    }

    /**
     * Return the fake renderer for any known driver.
     */
    public function renderer(?string $name = null): PdfRendererInterface
    {
        $this->resolveName($name);

        return $this->fake;
    }

    /**
     * Get the documents that were rendered, optionally filtered by a callback.
     *
     * @param (Closure(Document): bool)|null $callback
     *
     * @return Document[]
     */
    public function rendered(?Closure $callback = null): array
    {
        $documents = $this->fake->documents();

        return $callback === null ? $documents : array_values(array_filter($documents, $callback));
    }

    /**
     * Assert that at least one document was rendered, optionally matching a callback.
     *
     * @param (Closure(Document): bool)|null $callback
     */
    public function assertRendered(?Closure $callback = null): static
    {
        Assert::assertNotEmpty(
            $this->rendered($callback),
            $callback === null ? 'No PDF was rendered.' : 'No rendered PDF matched the given callback.'
        );

        return $this;
    }

    /**
     * Assert that exactly the given number of documents were rendered.
     */
    public function assertRenderedCount(int $count): static
    {
        $actual = count($this->rendered());
        Assert::assertSame($count, $actual, "Expected {$count} rendered PDF(s), but {$actual} were rendered.");

        return $this;
    }

    /**
     * Assert that no document was rendered.
     */
    public function assertNothingRendered(): static
    {
        return $this->assertRenderedCount(0);
    }
}

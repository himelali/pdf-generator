<?php

namespace Himelali\PdfGenerator\Contracts;

/**
 * Creates PDF builders and resolves the renderer behind each driver.
 */
interface PdfFactoryInterface
{
    /**
     * Get the version number of the package.
     */
    public function version(): string;

    /**
     * Start a new document with the given driver, or the default driver when null.
     *
     * @throws \Himelali\PdfGenerator\Exceptions\InvalidDriverException
     */
    public function driver(?string $name = null): PdfBuilderInterface;

    /**
     * Get the (shared) renderer for the given driver, or the default driver when null.
     *
     * @throws \Himelali\PdfGenerator\Exceptions\InvalidDriverException
     */
    public function renderer(?string $name = null): PdfRendererInterface;
}

<?php

namespace Himelali\PdfGenerator\Output;

use Himelali\PdfGenerator\Exceptions\PdfGenerationException;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;

/**
 * Writes PDF content to the local filesystem or to a Laravel filesystem disk.
 */
final class PdfWriter
{
    /**
     * @param FilesystemFactory $filesystem Laravel's filesystem manager, used for disk writes.
     */
    public function __construct(private readonly FilesystemFactory $filesystem)
    {
    }

    /**
     * Write the content to a path on the given disk, or to a local path when no disk is given.
     *
     * Missing local directories are created.
     *
     * @throws PdfGenerationException When the file cannot be written.
     */
    public function write(string $content, string $path, ?string $disk = null): void
    {
        if ($disk !== null) {
            if (! $this->filesystem->disk($disk)->put($path, $content)) {
                throw new PdfGenerationException("Unable to write PDF to [{$path}] on disk [{$disk}].");
            }

            return;
        }

        $directory = dirname($path);
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new PdfGenerationException("Unable to create directory [{$directory}].");
        }

        if (@file_put_contents($path, $content) === false) {
            throw new PdfGenerationException("Unable to write PDF to [{$path}].");
        }
    }
}

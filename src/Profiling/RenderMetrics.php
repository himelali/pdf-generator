<?php

namespace Himelali\PdfGenerator\Profiling;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Measurements of one rendered PDF.
 */
final readonly class RenderMetrics
{
    /**
     * @param string $driver Driver that rendered the document.
     * @param float $time Rendering time in milliseconds.
     * @param int $memory Peak memory used while rendering, in bytes (above the usage before rendering).
     * @param int $memoryRetained Memory still in use after rendering, in bytes (can be negative).
     * @param int $size Size of the generated PDF in bytes.
     * @param int $htmlSize Size of the input HTML in bytes.
     * @param string $paper Paper name ("A4") or "WIDTHxHEIGHTmm".
     * @param string $orientation "portrait" or "landscape".
     * @param DateTimeImmutable $renderedAt When rendering finished.
     */
    public function __construct(
        public string $driver,
        public float $time,
        public int $memory,
        public int $memoryRetained,
        public int $size,
        public int $htmlSize,
        public string $paper,
        public string $orientation,
        public DateTimeImmutable $renderedAt,
    ) {
    }

    /**
     * Get the measurements as an array, the format returned by Pdf::getRenderLog().
     *
     * @return array{driver: string, time: float, memory: int, memory_retained: int, size: int, html_size: int, paper: string, orientation: string, rendered_at: string}
     */
    public function toArray(): array
    {
        return [
            'driver' => $this->driver,
            'time' => round($this->time, 2),
            'memory' => $this->memory,
            'memory_retained' => $this->memoryRetained,
            'size' => $this->size,
            'html_size' => $this->htmlSize,
            'paper' => $this->paper,
            'orientation' => $this->orientation,
            'rendered_at' => $this->renderedAt->format(DateTimeInterface::RFC3339_EXTENDED),
        ];
    }

    /**
     * Get a one-line, human-readable summary for log files.
     */
    public function describe(): string
    {
        return sprintf(
            'PDF rendered with [%s] in %s using %s memory (%s PDF, %s HTML, %s %s)',
            $this->driver,
            HumanReadable::duration($this->time),
            HumanReadable::bytes($this->memory),
            HumanReadable::bytes($this->size),
            HumanReadable::bytes($this->htmlSize),
            $this->paper,
            $this->orientation,
        );
    }
}

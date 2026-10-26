<?php

namespace Himelali\PdfGenerator\Profiling;

use Closure;
use DateTimeImmutable;
use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Support\Html;
use Psr\Log\LoggerInterface;

/**
 * Measures rendering time and memory for the render log.
 *
 * Disabled by default; when disabled, rendering runs without any measuring overhead.
 * Entries are kept in memory and, optionally, written to a log channel.
 */
final class RenderProfiler
{
    /**
     * Whether renders are being recorded.
     */
    private bool $enabled = false;

    /**
     * Log channel for entries: null for the default channel, false to keep them in memory only.
     */
    private string|false|null $channel = false;

    /**
     * Recorded entries, in order.
     *
     * @var list<RenderMetrics>
     */
    private array $entries = [];

    /**
     * @param (Closure(string|null): LoggerInterface)|null $loggerResolver Returns the logger for a channel name.
     * @param string $level Log level used for entries.
     */
    public function __construct(
        private readonly ?Closure $loggerResolver = null,
        private readonly string $level = 'debug',
    ) {
    }

    /**
     * Start recording renders.
     *
     * @param string|false|null $channel Log channel to write entries to (null for the default channel,
     *                                   false to keep them in memory only).
     */
    public function enable(string|false|null $channel = null): void
    {
        $this->enabled = true;
        $this->channel = $channel;
    }

    /**
     * Stop recording renders. Entries recorded so far are kept.
     */
    public function disable(): void
    {
        $this->enabled = false;
    }

    /**
     * Determine whether renders are being recorded.
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Run the render callback, recording its time and memory when enabled.
     *
     * @param Closure(): string $render Produces the PDF bytes.
     */
    public function profile(string $driver, Document $document, Closure $render): string
    {
        if (! $this->enabled) {
            return $render();
        }

        $memoryBefore = memory_get_usage();
        memory_reset_peak_usage();
        $start = hrtime(true);

        $output = $render();

        $time = (hrtime(true) - $start) / 1_000_000;
        $metrics = new RenderMetrics(
            driver: $driver,
            time: $time,
            memory: max(0, memory_get_peak_usage() - $memoryBefore),
            memoryRetained: memory_get_usage() - $memoryBefore,
            size: strlen($output),
            htmlSize: strlen($document->html),
            paper: $document->paper->name ?? $this->customPaper($document),
            orientation: $document->orientation->value,
            renderedAt: new DateTimeImmutable(),
        );

        $this->entries[] = $metrics;
        $this->write($metrics);

        return $output;
    }

    /**
     * Get the recorded entries, optionally only those of one driver.
     *
     * @return list<RenderMetrics>
     */
    public function entries(?string $driver = null): array
    {
        if ($driver === null) {
            return $this->entries;
        }

        return array_values(array_filter($this->entries, static fn (RenderMetrics $entry): bool => $entry->driver === $driver));
    }

    /**
     * Get totals per driver with readable units: count, total/average/max time
     * ("1.23 ms", "1.53 s"), max memory and total output size ("413.38 KB").
     *
     * @return array<string, array{count: int, total_time: string, average_time: string, max_time: string, max_memory: string, total_size: string}>
     */
    public function summary(): array
    {
        $totals = [];

        foreach ($this->entries as $entry) {
            $total = $totals[$entry->driver] ?? ['count' => 0, 'time' => 0.0, 'max_time' => 0.0, 'max_memory' => 0, 'size' => 0];

            $total['count']++;
            $total['time'] += $entry->time;
            $total['max_time'] = max($total['max_time'], $entry->time);
            $total['max_memory'] = max($total['max_memory'], $entry->memory);
            $total['size'] += $entry->size;

            $totals[$entry->driver] = $total;
        }

        $summary = [];

        foreach ($totals as $driver => $total) {
            $summary[$driver] = [
                'count' => $total['count'],
                'total_time' => HumanReadable::duration($total['time']),
                'average_time' => HumanReadable::duration($total['time'] / $total['count']),
                'max_time' => HumanReadable::duration($total['max_time']),
                'max_memory' => HumanReadable::bytes($total['max_memory']),
                'total_size' => HumanReadable::bytes($total['size']),
            ];
        }

        return $summary;
    }

    /**
     * Remove all recorded entries.
     */
    public function flush(): void
    {
        $this->entries = [];
    }

    /**
     * Write an entry to the log channel, if one is configured.
     */
    private function write(RenderMetrics $metrics): void
    {
        if ($this->channel === false || $this->loggerResolver === null) {
            return;
        }

        ($this->loggerResolver)($this->channel)->log($this->level, $metrics->describe(), $metrics->toArray());
    }

    /**
     * Describe a custom paper size as "WIDTHxHEIGHTmm".
     */
    private function customPaper(Document $document): string
    {
        [$width, $height] = $document->paper->dimensions($document->orientation);

        return Html::number($width) . 'x' . Html::number($height) . 'mm';
    }
}

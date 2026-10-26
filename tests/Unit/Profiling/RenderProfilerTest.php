<?php

namespace Himelali\PdfGenerator\Tests\Unit\Profiling;

use Himelali\PdfGenerator\Domain\Document;
use Himelali\PdfGenerator\Domain\Orientation;
use Himelali\PdfGenerator\Domain\PageSize;
use Himelali\PdfGenerator\Profiling\HumanReadable;
use Himelali\PdfGenerator\Profiling\RenderMetrics;
use Himelali\PdfGenerator\Profiling\RenderProfiler;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

class RenderProfilerTest extends TestCase
{
    protected function render(RenderProfiler $profiler, string $driver = 'dompdf', ?Document $document = null): string
    {
        return $profiler->profile($driver, $document ?? new Document('<p>Hello</p>'), function (): string {
            str_repeat('x', 200_000); // allocate some memory

            return '%PDF-fake';
        });
    }

    public function test_it_is_disabled_by_default_and_records_nothing(): void
    {
        $profiler = new RenderProfiler();

        $this->assertFalse($profiler->isEnabled());
        $this->assertSame('%PDF-fake', $this->render($profiler));
        $this->assertSame([], $profiler->entries());
    }

    public function test_it_records_time_memory_and_sizes(): void
    {
        $profiler = new RenderProfiler();
        $profiler->enable(false);

        $this->assertSame('%PDF-fake', $this->render($profiler));

        [$entry] = $profiler->entries();
        $this->assertSame('dompdf', $entry->driver);
        $this->assertGreaterThan(0, $entry->time);
        $this->assertGreaterThanOrEqual(200_000, $entry->memory);
        $this->assertSame(9, $entry->size);
        $this->assertSame(12, $entry->htmlSize);
        $this->assertSame('A4', $entry->paper);
        $this->assertSame('portrait', $entry->orientation);
    }

    public function test_custom_paper_sizes_are_described_in_millimetres(): void
    {
        $profiler = new RenderProfiler();
        $profiler->enable(false);

        $this->render($profiler, 'fpdf', new Document('<p>x</p>', PageSize::custom(100, 150), Orientation::Landscape));

        $this->assertSame('150x100mm', $profiler->entries()[0]->paper);
    }

    public function test_entries_can_be_filtered_by_driver_and_flushed(): void
    {
        $profiler = new RenderProfiler();
        $profiler->enable(false);

        $this->render($profiler, 'dompdf');
        $this->render($profiler, 'mpdf');
        $this->render($profiler, 'mpdf');

        $this->assertCount(3, $profiler->entries());
        $this->assertCount(2, $profiler->entries('mpdf'));
        $this->assertSame([], $profiler->entries('fpdf'));

        $profiler->flush();
        $this->assertSame([], $profiler->entries());
        $this->assertTrue($profiler->isEnabled());
    }

    public function test_disabling_keeps_recorded_entries(): void
    {
        $profiler = new RenderProfiler();
        $profiler->enable(false);
        $this->render($profiler);

        $profiler->disable();
        $this->render($profiler);

        $this->assertFalse($profiler->isEnabled());
        $this->assertCount(1, $profiler->entries());
    }

    public function test_summary_aggregates_per_driver(): void
    {
        $profiler = new RenderProfiler();
        $profiler->enable(false);

        $this->render($profiler, 'dompdf');
        $this->render($profiler, 'dompdf');
        $this->render($profiler, 'fpdf');

        $summary = $profiler->summary();

        $this->assertSame(['dompdf', 'fpdf'], array_keys($summary));
        $this->assertSame(['count', 'total_time', 'average_time', 'max_time', 'max_memory', 'total_size'], array_keys($summary['dompdf']));
        $this->assertSame(2, $summary['dompdf']['count']);
        $this->assertSame('18 B', $summary['dompdf']['total_size']);
        $this->assertSame(1, $summary['fpdf']['count']);
        $this->assertSame('9 B', $summary['fpdf']['total_size']);

        foreach (['total_time', 'average_time', 'max_time'] as $key) {
            $this->assertMatchesRegularExpression('/^\d+\.\d{2} (ms|s)$/', $summary['dompdf'][$key]);
        }
        $this->assertMatchesRegularExpression('/^[\d.]+ (B|KB|MB)$/', $summary['dompdf']['max_memory']);
    }

    public function test_summary_values_are_computed_from_the_entries(): void
    {
        $profiler = new RenderProfiler();
        $profiler->enable(false);
        $profiler->profile('fpdf', new Document('<p>x</p>'), fn () => str_repeat('x', 1401));
        $profiler->profile('fpdf', new Document('<p>x</p>'), fn () => str_repeat('x', 1401));

        [$first, $second] = $profiler->entries('fpdf');
        $row = $profiler->summary()['fpdf'];

        $this->assertSame('2.74 KB', $row['total_size']);
        $this->assertSame(HumanReadable::duration($first->time + $second->time), $row['total_time']);
        $this->assertSame(HumanReadable::duration(($first->time + $second->time) / 2), $row['average_time']);
        $this->assertSame(HumanReadable::duration(max($first->time, $second->time)), $row['max_time']);
        $this->assertSame(HumanReadable::bytes(max($first->memory, $second->memory)), $row['max_memory']);
    }

    public function test_human_readable_units(): void
    {
        $this->assertSame('2.22 ms', HumanReadable::duration(2.2214));
        $this->assertSame('999.99 ms', HumanReadable::duration(999.99));
        $this->assertSame('1.53 s', HumanReadable::duration(1534.2));
        $this->assertSame('512 B', HumanReadable::bytes(512));
        $this->assertSame('1.37 KB', HumanReadable::bytes(1401));
        $this->assertSame('413.38 KB', HumanReadable::bytes(423296));
        $this->assertSame('6.50 MB', HumanReadable::bytes(6815744));
        $this->assertSame('-10 B', HumanReadable::bytes(-10));
    }

    public function test_entries_are_written_to_the_resolved_log_channel(): void
    {
        $logger = $this->logger();
        $channels = [];
        $profiler = new RenderProfiler(function (?string $channel) use ($logger, &$channels) {
            $channels[] = $channel;

            return $logger;
        }, 'info');

        $profiler->enable('pdf');
        $this->render($profiler, 'mpdf');

        $this->assertSame(['pdf'], $channels);
        $this->assertCount(1, $logger->records);
        [$level, $message, $context] = $logger->records[0];
        $this->assertSame('info', $level);
        $this->assertStringStartsWith('PDF rendered with [mpdf] in ', $message);
        $this->assertSame('mpdf', $context['driver']);
        $this->assertArrayHasKey('memory', $context);
    }

    public function test_memory_only_mode_does_not_write_logs(): void
    {
        $logger = $this->logger();
        $profiler = new RenderProfiler(fn () => $logger);

        $profiler->enable(false);
        $this->render($profiler);

        $this->assertSame([], $logger->records);
    }

    public function test_metrics_format_as_array_and_text(): void
    {
        $metrics = new RenderMetrics('fpdf', 1.23456, 2_097_152, -10, 1536, 100, 'A4', 'portrait', new \DateTimeImmutable('2026-10-27 10:00:00'));

        $this->assertSame(1.23, $metrics->toArray()['time']);
        $this->assertSame(-10, $metrics->toArray()['memory_retained']);
        $this->assertStringStartsWith('2026-10-27T10:00:00', $metrics->toArray()['rendered_at']);
        $this->assertSame('PDF rendered with [fpdf] in 1.23 ms using 2.00 MB memory (1.50 KB PDF, 100 B HTML, A4 portrait)', $metrics->describe());
    }

    /**
     * @return AbstractLogger&object{records: array<int, array{0: mixed, 1: string, 2: array<string, mixed>}>}
     */
    protected function logger(): AbstractLogger
    {
        return new class () extends AbstractLogger {
            /** @var array<int, array{0: mixed, 1: string, 2: array<string, mixed>}> */
            public array $records = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
    }
}

<?php

namespace Himelali\PdfGenerator\Profiling;

/**
 * Formats render measurements with human-readable units.
 */
final class HumanReadable
{
    /**
     * Format a duration in milliseconds as "ms" below one second, otherwise as "s".
     */
    public static function duration(float $milliseconds): string
    {
        return abs($milliseconds) >= 1000
            ? sprintf('%.2f s', $milliseconds / 1000)
            : sprintf('%.2f ms', $milliseconds);
    }

    /**
     * Format a byte count as B, KB or MB (1 KB = 1024 bytes).
     */
    public static function bytes(int $bytes): string
    {
        return match (true) {
            abs($bytes) >= 1048576 => sprintf('%.2f MB', $bytes / 1048576),
            abs($bytes) >= 1024 => sprintf('%.2f KB', $bytes / 1024),
            default => $bytes . ' B',
        };
    }
}

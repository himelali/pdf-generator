<?php

namespace Himelali\PdfGenerator\Domain;

use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;

/**
 * Paper size of a document, stored in millimetres in portrait form.
 *
 * Every driver receives the same physical dimensions, so a named size
 * renders identically with DomPDF, Snappy, mPDF and FPDF.
 */
final readonly class PageSize
{
    /**
     * Supported named sizes as [width, height] in millimetres.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const SIZES = [
        'A0' => [841.0, 1189.0], 'A1' => [594.0, 841.0], 'A2' => [420.0, 594.0],
        'A3' => [297.0, 420.0], 'A4' => [210.0, 297.0], 'A5' => [148.0, 210.0],
        'A6' => [105.0, 148.0], 'A7' => [74.0, 105.0], 'A8' => [52.0, 74.0],
        'A9' => [37.0, 52.0], 'A10' => [26.0, 37.0],
        'B0' => [1000.0, 1414.0], 'B1' => [707.0, 1000.0], 'B2' => [500.0, 707.0],
        'B3' => [353.0, 500.0], 'B4' => [250.0, 353.0], 'B5' => [176.0, 250.0],
        'B6' => [125.0, 176.0], 'B7' => [88.0, 125.0], 'B8' => [62.0, 88.0],
        'B9' => [44.0, 62.0], 'B10' => [31.0, 44.0],
        'C4' => [229.0, 324.0], 'C5' => [162.0, 229.0], 'C6' => [114.0, 162.0],
        'DL' => [110.0, 220.0],
        'LETTER' => [215.9, 279.4], 'LEGAL' => [215.9, 355.6],
        'TABLOID' => [279.4, 431.8], 'LEDGER' => [431.8, 279.4],
        'EXECUTIVE' => [184.15, 266.7], 'FOLIO' => [210.0, 330.0],
    ];

    /**
     * Points per millimetre (1 pt = 1/72 inch).
     */
    public const POINTS_PER_MM = 72 / 25.4;

    /**
     * @param float $width Width in millimetres.
     * @param float $height Height in millimetres.
     * @param string|null $name Upper-case size name, or null for a custom size.
     */
    private function __construct(
        public float $width,
        public float $height,
        public ?string $name = null,
    ) {
    }

    /**
     * Create a size from a name ("A4"), a [width, height] array in mm, or an existing instance.
     *
     * @param self|string|array<array-key, float|int> $value A custom size must contain exactly [width, height].
     *
     * @throws InvalidDocumentException
     */
    public static function from(self|string|array $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_string($value)) {
            return self::named($value);
        }

        if (count($value) !== 2) {
            throw new InvalidDocumentException('A custom paper size must be [width, height] in millimetres.');
        }

        return self::custom(...array_values($value));
    }

    /**
     * Create a size from a standard name such as "A4", "letter" or "B5" (case-insensitive).
     *
     * @throws InvalidDocumentException When the name is unknown.
     */
    public static function named(string $name): self
    {
        $key = strtoupper(trim($name));

        if (! isset(self::SIZES[$key])) {
            throw new InvalidDocumentException(
                "Unknown paper size [{$name}]. Supported sizes: " . implode(', ', self::supported()) . ', or [width, height] in mm.'
            );
        }

        return new self(self::SIZES[$key][0], self::SIZES[$key][1], $key);
    }

    /**
     * Create a custom size in millimetres.
     *
     * @throws InvalidDocumentException When a dimension is not positive.
     */
    public static function custom(float|int $width, float|int $height): self
    {
        if ($width <= 0 || $height <= 0) {
            throw new InvalidDocumentException('Paper width and height must be greater than zero.');
        }

        return new self((float) $width, (float) $height);
    }

    /**
     * Get the names of all supported standard sizes.
     *
     * @return string[]
     */
    public static function supported(): array
    {
        return array_keys(self::SIZES);
    }

    /**
     * Get [width, height] in millimetres for the given orientation.
     *
     * Landscape always yields the longer side as the width, portrait the shorter.
     *
     * @return array{0: float, 1: float}
     */
    public function dimensions(Orientation $orientation): array
    {
        $short = min($this->width, $this->height);
        $long = max($this->width, $this->height);

        return $orientation->isLandscape() ? [$long, $short] : [$short, $long];
    }

    /**
     * Get [width, height] in PDF points for the given orientation.
     *
     * @return array{0: float, 1: float}
     */
    public function dimensionsInPoints(Orientation $orientation): array
    {
        [$width, $height] = $this->dimensions($orientation);

        return [$width * self::POINTS_PER_MM, $height * self::POINTS_PER_MM];
    }
}

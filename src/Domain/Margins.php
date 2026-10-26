<?php

namespace Himelali\PdfGenerator\Domain;

use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;

/**
 * Page margins in millimetres.
 */
final readonly class Margins
{
    /**
     * @throws InvalidDocumentException When a margin is negative.
     */
    public function __construct(
        public float $top = 10.0,
        public float $right = 10.0,
        public float $bottom = 10.0,
        public float $left = 10.0,
    ) {
        if (min($top, $right, $bottom, $left) < 0) {
            throw new InvalidDocumentException('Margins cannot be negative.');
        }
    }

    /**
     * Create margins using CSS shorthand rules:
     * one value for all sides, two for vertical/horizontal,
     * three for top/horizontal/bottom, or four for top/right/bottom/left.
     *
     * @throws InvalidDocumentException
     */
    public static function shorthand(float|int $top, float|int|null $right = null, float|int|null $bottom = null, float|int|null $left = null): self
    {
        $right ??= $top;
        $bottom ??= $top;
        $left ??= $right;

        return new self((float) $top, (float) $right, (float) $bottom, (float) $left);
    }

    /**
     * Create margins from a single number, a shorthand list, a keyed array
     * (top/right/bottom/left), or an existing instance.
     *
     * @param self|float|int|array<int|string, float|int> $value
     *
     * @throws InvalidDocumentException
     */
    public static function from(self|float|int|array $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (! is_array($value)) {
            return self::shorthand($value);
        }

        if (array_is_list($value)) {
            if ($value === [] || count($value) > 4) {
                throw new InvalidDocumentException('Margins accept between one and four values.');
            }

            return self::shorthand(...$value);
        }

        return new self(
            (float) ($value['top'] ?? 10),
            (float) ($value['right'] ?? 10),
            (float) ($value['bottom'] ?? 10),
            (float) ($value['left'] ?? 10),
        );
    }
}

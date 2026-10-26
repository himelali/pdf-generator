<?php

namespace Himelali\PdfGenerator\Domain;

use Himelali\PdfGenerator\Exceptions\InvalidDocumentException;

/**
 * Document information (title, author, ...) written to the PDF properties.
 */
final readonly class Metadata
{
    /**
     * Supported keys, mapped to the PDF Info dictionary names.
     */
    public const KEYS = [
        'title' => 'Title',
        'author' => 'Author',
        'subject' => 'Subject',
        'keywords' => 'Keywords',
        'creator' => 'Creator',
    ];

    public function __construct(
        public ?string $title = null,
        public ?string $author = null,
        public ?string $subject = null,
        public ?string $keywords = null,
        public ?string $creator = null,
    ) {
    }

    /**
     * Create metadata from an array keyed by title, author, subject, keywords and creator.
     *
     * @param array<string, string|null> $values
     *
     * @throws InvalidDocumentException When an unknown key is given.
     */
    public static function fromArray(array $values): self
    {
        return (new self())->with($values);
    }

    /**
     * Return a copy with the given values changed. Null removes a value.
     *
     * @param array<string, string|null> $values
     *
     * @throws InvalidDocumentException When an unknown key is given.
     */
    public function with(array $values): self
    {
        $unknown = array_diff(array_keys($values), array_keys(self::KEYS));
        if ($unknown !== []) {
            throw new InvalidDocumentException('Unknown metadata key(s): ' . implode(', ', $unknown) . '.');
        }

        return new self(...array_merge(get_object_vars($this), $values));
    }

    /**
     * Get the non-empty values keyed by their PDF Info names (Title, Author, ...).
     *
     * @return array<string, string>
     */
    public function toPdfInfo(): array
    {
        $info = [];
        foreach (self::KEYS as $property => $name) {
            if ($this->{$property} !== null && $this->{$property} !== '') {
                $info[$name] = $this->{$property};
            }
        }

        return $info;
    }
}

<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

/**
 * Value of a Firmao dictionary (status, customer type, industry, stage, ...).
 *
 * Depending on the organization and the data format, Firmao returns such
 * values either as a plain key ("PARTNER") or as an object with the key,
 * a label, translated labels (label_en, label_de, ...), a color and, for
 * task statuses, a group (OPEN, CLOSED).
 */
final readonly class Dictionary
{
    /**
     * @param array<string, string> $labels Translated labels keyed by language code (en, de, ...).
     */
    public function __construct(
        public string $key,
        public ?string $label = null,
        public array $labels = [],
        public ?string $color = null,
        public ?string $group = null,
    ) {}

    /**
     * Label in the given language, falling back to the default label and to the key.
     */
    public function label(?string $language = null): string
    {
        if ($language !== null && isset($this->labels[$language])) {
            return $this->labels[$language];
        }

        return $this->label ?? $this->key;
    }

    public function is(string $key): bool
    {
        return strcasecmp($this->key, $key) === 0;
    }
}

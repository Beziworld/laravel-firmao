<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;

/**
 * Document numbering series (seria numeracyjna, invoicenumbers) with its patterns and last numbers per document type.
 */
final readonly class NumberingSeries
{
    /**
     * @param array<string, string> $patterns Numbering patterns keyed by document kind (invoice, proforma, order, ...).
     * @param array<string, string> $lastNumbers Last issued numbers keyed by document kind.
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $name,
        public array $patterns,
        public array $lastNumbers,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $patterns = [];
        $numbers = [];

        foreach ($data as $key => $value) {
            $value = Cast::string($value);

            if ($value === null || str_starts_with($key, 'current')) {
                continue;
            }

            if (str_ends_with($key, 'Pattern')) {
                $patterns[substr($key, 0, -7)] = $value;
            } elseif (str_ends_with($key, 'Number')) {
                $numbers[substr($key, 0, -6)] = $value;
            }
        }

        return new self(
            id: Cast::int($data['id'] ?? null) ?? 0,
            name: Cast::string($data['name'] ?? null),
            patterns: $patterns,
            lastNumbers: $numbers,
            raw: $data,
        );
    }
}

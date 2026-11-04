<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

/**
 * Link to another record embedded in a response, for example {"id": 50, "label": "Internet Center"}.
 */
final readonly class Reference
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $label,
        public array $raw = [],
    ) {}

    public function __toString(): string
    {
        return $this->label ?? (string) $this->id;
    }
}

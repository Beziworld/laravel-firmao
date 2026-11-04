<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;

/**
 * Stock of a product in one warehouse (an element of "warehouseStates"); quantities are decimal strings.
 */
final readonly class WarehouseState
{
    public function __construct(
        public ?Reference $warehouse,
        public string $quantity,
        public ?string $warningQuantity,
        public bool $overrun,
    ) {}

    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data)) {
            return null;
        }

        return new self(
            warehouse: Cast::reference($data['warehouse'] ?? null),
            quantity: Cast::decimal($data['currentStoreState'] ?? null, 3) ?? '0.000',
            warningQuantity: Cast::decimal($data['warningStoreState'] ?? null, 3),
            overrun: Cast::bool($data['overrunState'] ?? null) ?? false,
        );
    }
}

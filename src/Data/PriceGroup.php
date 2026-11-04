<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;

/**
 * Purchase price or a sale price group (A, B, ...) of a product; amounts are decimal strings.
 */
final readonly class PriceGroup
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public string $name,
        public ?string $netPrice,
        public ?string $grossPrice,
        public ?string $vatRate,
        public ?string $currency,
        public ?string $netPriceInPln,
        public ?string $margin,
        public ?string $profitMargin,
        public ?string $unit,
        public ?string $minSaleQuantity,
        public array $raw = [],
    ) {}

    public static function fromArray(string $name, mixed $data): ?self
    {
        if (! is_array($data) || $data === []) {
            return null;
        }

        /** @var array<string, mixed> $data */
        return new self(
            name: $name,
            netPrice: Cast::decimal($data['netPrice'] ?? null),
            grossPrice: Cast::decimal($data['grossPrice'] ?? null),
            vatRate: Cast::decimal($data['vat'] ?? null),
            currency: Cast::string($data['currency'] ?? null),
            netPriceInPln: Cast::decimal($data['netPriceInPLN'] ?? null),
            margin: Cast::decimal($data['margin'] ?? null),
            profitMargin: Cast::decimal($data['profitMargin'] ?? null),
            unit: Cast::string($data['unit'] ?? null),
            minSaleQuantity: Cast::decimal($data['minSaleQuantity'] ?? null, 3),
            raw: $data,
        );
    }
}

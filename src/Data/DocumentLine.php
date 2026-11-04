<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Decimal;

/**
 * Line of a new invoice, offer, order, agreement or stock document.
 *
 * "product" is the id of a catalogue product or, as a string, the name of
 * a free-text line that is not linked to any product. Prices are net
 * unless the document is calculated from gross.
 */
final readonly class DocumentLine
{
    /**
     * @param array<string, mixed> $extra Additional entry properties (salePriceGroup, warehouse, classificationNumber, ...).
     */
    public function __construct(
        public int|string $product,
        public string $quantity,
        public string $unitNetPrice,
        public string $vatRate,
        public ?string $unit = null,
        public ?string $productCode = null,
        public ?string $discount = null,
        public array $extra = [],
    ) {}

    /**
     * Line of a catalogue product.
     *
     * @param array<string, mixed> $extra
     */
    public static function product(int $productId, string|int|float $quantity, string|int|float $unitNetPrice, string|int $vatRate, ?string $unit = null, ?string $productCode = null, array $extra = []): self
    {
        return new self($productId, Decimal::normalize($quantity, 3), Decimal::normalize($unitNetPrice), (string) $vatRate, $unit, $productCode, null, $extra);
    }

    /**
     * Free-text line not linked to any product.
     *
     * @param array<string, mixed> $extra
     */
    public static function text(string $name, string|int|float $quantity, string|int|float $unitNetPrice, string|int $vatRate, ?string $unit = null, array $extra = []): self
    {
        return new self($name, Decimal::normalize($quantity, 3), Decimal::normalize($unitNetPrice), (string) $vatRate, $unit, null, null, $extra);
    }

    public function netAmount(): string
    {
        return Decimal::mul($this->quantity, $this->unitNetPrice);
    }

    /**
     * Numeric VAT rate; exempt rates ("zw", "np") count as zero.
     */
    public function numericVatRate(): string
    {
        return is_numeric($this->vatRate) ? $this->vatRate : '0';
    }

    /**
     * Entry in the shape of the Firmao documentation.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'product' => $this->product,
            'productCode' => $this->productCode,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'unitNettoPrice' => $this->unitNetPrice,
            'vatPercent' => $this->vatRate,
            'discount' => $this->discount,
        ], static fn(mixed $value): bool => $value !== null) + $this->extra;
    }
}

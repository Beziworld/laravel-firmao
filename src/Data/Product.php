<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Beziworld\Firmao\Support\Decimal;
use Carbon\CarbonImmutable;

/**
 * Product or service with prices and stock.
 *
 * Prices are read from "purchasePriceGroup" and the sale price groups
 * ("salePriceGroupA", "salePriceGroupB", ...). Responses in the older flat
 * shape (netPrice, grossPrice, vat, saleNetPrice, saleGrossPrice) are
 * mapped to the same structure, the flat sale price becoming group A.
 * Stock is the organization total ("totalStoreState", or
 * "currentStoreState") with a per-warehouse breakdown ("warehouseStates").
 */
final readonly class Product
{
    /**
     * @param array<string, PriceGroup> $salePrices Sale price groups keyed by letter (A, B, ...).
     * @param list<WarehouseState> $warehouseStates
     * @param list<Dictionary> $tags
     * @param array<string, string> $customFields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $code,
        public ?string $ean,
        public ?string $unit,
        public ?string $vatRate,
        public ?bool $saleable,
        public ?bool $isProduct,
        public ?string $description,
        public ?string $classificationNumber,
        public ?string $cnCode,
        public ?string $gtu,
        public ?Dictionary $type,
        public ?PriceGroup $purchasePrice,
        public array $salePrices,
        public ?string $stock,
        public ?string $reservedStock,
        public ?string $orderedStock,
        public ?string $warningStock,
        public bool $overrun,
        public array $warehouseStates,
        public ?Reference $parent,
        public array $tags,
        public array $customFields,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $updatedAt,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = Cast::TIMEZONE): self
    {
        $purchase = PriceGroup::fromArray('purchase', $data['purchasePriceGroup'] ?? null);

        if ($purchase === null && (isset($data['netPrice']) || isset($data['grossPrice']))) {
            $purchase = PriceGroup::fromArray('purchase', ['netPrice' => $data['netPrice'] ?? null, 'grossPrice' => $data['grossPrice'] ?? null, 'vat' => $data['vat'] ?? null, 'unit' => $data['unit'] ?? null]);
        }

        $salePrices = [];

        foreach ($data as $key => $value) {
            if (preg_match('/^salePriceGroup([A-Z])$/', $key, $match) === 1 && ($group = PriceGroup::fromArray($match[1], $value)) !== null) {
                $salePrices[$match[1]] = $group;
            }
        }

        if ($salePrices === [] && (isset($data['saleNetPrice']) || isset($data['saleGrossPrice']))) {
            $group = PriceGroup::fromArray('A', ['netPrice' => $data['saleNetPrice'] ?? null, 'grossPrice' => $data['saleGrossPrice'] ?? null, 'vat' => $data['vat'] ?? null, 'unit' => $data['unit'] ?? null]);

            if ($group !== null) {
                $salePrices['A'] = $group;
            }
        }

        ksort($salePrices);

        $states = [];

        foreach (is_array($data['warehouseStates'] ?? null) ? $data['warehouseStates'] : [] as $state) {
            $state = WarehouseState::fromArray($state);

            if ($state !== null) {
                $states[] = $state;
            }
        }

        $overrun = Cast::bool($data['overrunState'] ?? null) ?? false;

        foreach ($states as $state) {
            $overrun = $overrun || $state->overrun;
        }

        $stock = Cast::decimal($data['totalStoreState'] ?? $data['currentStoreState'] ?? null, 3);

        if ($stock !== null && Decimal::compare($stock, '0') < 0) {
            $overrun = true;
        }

        return new self(
            id: Cast::int($data['id'] ?? null) ?? 0,
            name: Cast::string($data['name'] ?? null),
            code: Cast::string($data['productCode'] ?? null),
            ean: Cast::string($data['ean'] ?? null),
            unit: Cast::string($data['unit'] ?? null) ?? $purchase->unit ?? (isset($salePrices['A']) ? $salePrices['A']->unit : null),
            vatRate: Cast::decimal($data['vat'] ?? null) ?? $purchase->vatRate ?? (isset($salePrices['A']) ? $salePrices['A']->vatRate : null),
            saleable: Cast::bool($data['saleable'] ?? null),
            isProduct: Cast::bool($data['product'] ?? null),
            description: Cast::string($data['description'] ?? null),
            classificationNumber: Cast::string($data['classificationNumber'] ?? null),
            cnCode: Cast::string($data['codeCN'] ?? null),
            gtu: Cast::string($data['gtu'] ?? null),
            type: Cast::dictionary($data['type'] ?? null),
            purchasePrice: $purchase,
            salePrices: $salePrices,
            stock: $stock,
            reservedStock: Cast::decimal($data['reservedStoreState'] ?? null, 3),
            orderedStock: Cast::decimal($data['orderedStoreState'] ?? null, 3),
            warningStock: Cast::decimal($data['warningStoreState'] ?? null, 3),
            overrun: $overrun,
            warehouseStates: $states,
            parent: Cast::reference($data['parent'] ?? null),
            tags: Cast::dictionaries($data['tags'] ?? null),
            customFields: Cast::customFields($data['customFields'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    /**
     * Sale price group by letter; group A (the default retail group) when no letter is given.
     */
    public function salePrice(string $group = 'A'): ?PriceGroup
    {
        return $this->salePrices[strtoupper($group)] ?? null;
    }

    /**
     * Stock that can still be sold: total minus reserved quantity.
     */
    public function availableStock(): ?string
    {
        if ($this->stock === null) {
            return null;
        }

        return Decimal::sub($this->stock, $this->reservedStock ?? '0', 3);
    }

    /**
     * Stock in one warehouse; null when the product has no state for that warehouse.
     */
    public function stockIn(int $warehouseId): ?string
    {
        foreach ($this->warehouseStates as $state) {
            if ($state->warehouse?->id === $warehouseId) {
                return $state->quantity;
            }
        }

        return null;
    }
}

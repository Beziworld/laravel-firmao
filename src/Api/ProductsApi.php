<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\Product;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Decimal;
use Beziworld\Firmao\Support\Query;

/**
 * Products and services (/products) with prices and stock.
 *
 * @extends ResourceApi<Product>
 */
final class ProductsApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'products', static fn(array $data): Product => Product::fromArray($data, $client->config()->timezone));
    }

    /**
     * Product by its code (productCode).
     */
    public function findByCode(string $code): ?Product
    {
        return $this->first(Query::make()->where('productCode', 'eq', $code));
    }

    public function findByEan(string $ean): ?Product
    {
        return $this->first(Query::make()->where('ean', 'eq', $ean));
    }

    /**
     * Product matching a shop SKU: by product code first, then by EAN.
     */
    public function findBySku(string $sku): ?Product
    {
        return $this->findByCode($sku) ?? $this->findByEan($sku);
    }

    /**
     * Sets the stock of a product (PUT currentStoreState).
     *
     * Requires the organization setting "Bezpośrednia modyfikacja stanów
     * magazynowych" (direct modification of stock levels); otherwise stock
     * changes only through stock documents.
     */
    public function setStock(int $productId, string|int|float $quantity): ChangeLog
    {
        return $this->update($productId, ['currentStoreState' => (float) Decimal::normalize($quantity, 3)]);
    }

    /**
     * Changes the net and/or gross price of a sale price group ("salePriceGroupA.netPrice", ...).
     */
    public function setSalePrice(int $productId, ?string $netPrice = null, ?string $grossPrice = null, string $group = 'A'): ChangeLog
    {
        $prefix = 'salePriceGroup' . strtoupper($group);

        return $this->update($productId, array_filter([
            $prefix . '.netPrice' => $netPrice !== null ? (float) Decimal::normalize($netPrice) : null,
            $prefix . '.grossPrice' => $grossPrice !== null ? (float) Decimal::normalize($grossPrice) : null,
        ], static fn(?float $value): bool => $value !== null));
    }
}

<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

/**
 * Net, VAT and gross totals of the lines sharing one VAT rate.
 */
final readonly class VatRateTotal
{
    public function __construct(
        public string $rate,
        public string $net,
        public string $vat,
        public string $gross,
    ) {}
}

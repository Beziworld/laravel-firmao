<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Data\VatRateTotal;

/**
 * Net, VAT and gross totals of new document lines, with VAT calculated per rate from the summed net amounts.
 *
 * @internal
 */
final readonly class DocumentTotals
{
    /**
     * @param list<VatRateTotal> $rates
     */
    public function __construct(
        public string $net,
        public string $vat,
        public string $gross,
        public array $rates,
    ) {}

    /**
     * @param list<DocumentLine> $lines
     */
    public static function of(array $lines): self
    {
        /** @var array<string, string> $nets */
        $nets = [];

        foreach ($lines as $line) {
            $rate = Decimal::normalize($line->numericVatRate());
            $nets[$rate] = Decimal::add($nets[$rate] ?? '0.00', $line->netAmount());
        }

        $net = '0.00';
        $vat = '0.00';
        $rates = [];

        foreach ($nets as $rate => $amount) {
            $rateVat = Decimal::percent($amount, $rate);
            $rates[] = new VatRateTotal($rate, $amount, $rateVat, Decimal::add($amount, $rateVat));
            $net = Decimal::add($net, $amount);
            $vat = Decimal::add($vat, $rateVat);
        }

        return new self($net, $vat, Decimal::add($net, $vat), $rates);
    }
}

<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use Beziworld\Firmao\Data\TransactionEntry;
use Beziworld\Firmao\Data\VatRateTotal;

/**
 * VAT breakdown of document lines.
 *
 * Lines are grouped by VAT rate; the VAT of each group is calculated from
 * the sum of its net amounts (the method used on Polish invoices calculated
 * "from net"), so it may differ by a grosz from the sum of per-line VAT.
 *
 * @internal
 */
final class Vat
{
    /**
     * @param list<TransactionEntry> $entries
     * @return list<VatRateTotal>
     */
    public static function summarize(array $entries): array
    {
        /** @var array<string, string> $nets */
        $nets = [];

        foreach ($entries as $entry) {
            $net = $entry->netPrice ?? (
                $entry->unitNetPrice !== null ? Decimal::mul($entry->quantity, $entry->unitNetPrice) : '0.00'
            );
            $rate = $entry->vatRate ?? '0.00';
            $nets[$rate] = Decimal::add($nets[$rate] ?? '0.00', $net);
        }

        uksort($nets, static fn(string $a, string $b): int => Decimal::compare($b, $a));

        $totals = [];

        foreach ($nets as $rate => $net) {
            $vat = Decimal::percent($net, $rate);
            $totals[] = new VatRateTotal($rate, $net, $vat, Decimal::add($net, $vat));
        }

        return $totals;
    }
}

<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Prepares request bodies for create and update calls.
 *
 * Firmao addresses nested properties with dotted keys
 * ("officeAddress.city", "purchasePriceGroup.netPrice",
 * "customFields.custom5"). Nested associative arrays are flattened to that
 * form; lists (entries, tags, team members) are kept as they are. Dates
 * are formatted as Firmao expects: calendar-date fields such as
 * invoiceDate as "Y-m-d", other date-times as ISO 8601 with the Warsaw
 * offset ("2012-07-17T00:00:00+02:00").
 *
 * @internal
 */
final class Payload
{
    /**
     * Properties holding a calendar date rather than a moment in time.
     */
    public const array DATE_FIELDS = [
        'agreementDate', 'connectedDocDate', 'documentDate', 'endSellingDate', 'entryDate', 'exchangeRateDate',
        'invoiceDate', 'invoiceReceptionDate', 'offerDate', 'paymentDate', 'salesDate', 'startSellingDate',
        'storagedocDate', 'transactionDate', 'validFrom', 'validTo', 'actualPaymentDate', 'dateForExchangeRate',
        'expenseStartDate', 'expenseEndDate',
    ];

    /**
     * @param array<array-key, mixed> $payload
     * @return array<string, mixed>
     */
    public static function prepare(array $payload, string $timezone = Cast::TIMEZONE): array
    {
        $prepared = [];
        self::flatten($payload, '', $prepared, $timezone);

        return $prepared;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param array<string, mixed> $into
     */
    private static function flatten(array $values, string $prefix, array &$into, string $timezone): void
    {
        foreach ($values as $key => $value) {
            $name = $prefix . $key;

            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                self::flatten($value, $name . '.', $into, $timezone);

                continue;
            }

            $into[$name] = self::value($value, (string) $key, $timezone);
        }
    }

    private static function value(mixed $value, string $key, string $timezone): mixed
    {
        if ($value instanceof DateTimeInterface) {
            $local = CarbonImmutable::instance($value)->setTimezone($timezone);

            return in_array($key, self::DATE_FIELDS, true) ? $local->format('Y-m-d') : $local->format('Y-m-d\TH:i:sP');
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if (is_array($value)) {
            return array_map(static fn(mixed $item): mixed => is_array($item) && ! array_is_list($item)
                ? self::prepare($item, $timezone)
                : self::value($item, '', $timezone), $value);
        }

        return $value;
    }
}

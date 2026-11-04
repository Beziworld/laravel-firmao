<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use Beziworld\Firmao\Data\Dictionary;
use Beziworld\Firmao\Data\Reference;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Tolerant conversions of decoded Firmao JSON values.
 *
 * Firmao returns amounts as JSON numbers (818.85), sometimes as strings
 * ("1000.00") and in change logs with a decimal comma ("2,00"). Date-times
 * are UTC ("2017-09-21T13:08:59Z"), plain dates have no time ("2017-09-21").
 *
 * @internal
 */
final class Cast
{
    public const string TIMEZONE = 'Europe/Warsaw';

    public static function string(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value === '' ? null : $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    public static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    public static function bool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 'true' || $value === 1 || $value === '1') {
            return true;
        }

        if ($value === 'false' || $value === 0 || $value === '0') {
            return false;
        }

        return null;
    }

    /**
     * Decimal string with a fixed scale, for example "818.85"; null for missing or non-numeric values.
     */
    public static function decimal(mixed $value, int $scale = 2): ?string
    {
        if (is_string($value)) {
            $value = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($value));
        }

        if (! is_numeric($value)) {
            return null;
        }

        if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
            return Decimal::normalize($value, $scale);
        }

        return Decimal::normalize(number_format(round((float) $value, $scale), $scale, '.', ''), $scale);
    }

    /**
     * Instant converted to the given time zone; accepts ISO 8601 date-times and epoch milliseconds.
     */
    public static function dateTime(mixed $value, string $timezone = self::TIMEZONE): ?CarbonImmutable
    {
        if (is_int($value) || is_float($value)) {
            return CarbonImmutable::createFromTimestampMs((int) $value)->setTimezone($timezone);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return self::date($value, $timezone);
        }

        try {
            return CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Calendar date (midnight in the given time zone); a date-time value keeps its local date.
     */
    public static function date(mixed $value, string $timezone = self::TIMEZONE): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $value, $match) === 1) {
            try {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $match[1], $timezone);

                return $date instanceof CarbonImmutable ? $date : null;
            } catch (Throwable) {
                return null;
            }
        }

        return self::dateTime($value, $timezone)?->startOfDay();
    }

    /**
     * Dictionary value given either as a plain key ("PARTNER") or as an object with key and labels.
     */
    public static function dictionary(mixed $value): ?Dictionary
    {
        if (is_string($value) && $value !== '') {
            return new Dictionary($value);
        }

        if (is_int($value)) {
            return new Dictionary((string) $value);
        }

        if (! is_array($value)) {
            return null;
        }

        $key = self::string($value['key'] ?? null);

        if ($key === null) {
            return null;
        }

        $labels = [];

        foreach ($value as $name => $label) {
            if (is_string($name) && str_starts_with($name, 'label_') && is_string($label)) {
                $labels[substr($name, 6)] = $label;
            }
        }

        return new Dictionary(
            key: $key,
            label: self::string($value['label'] ?? null),
            labels: $labels,
            color: self::string($value['color'] ?? null),
            group: self::string($value['group'] ?? null),
        );
    }

    /**
     * Reference to another record: {"id": 50, "label": "Internet Center"} or {"id": 1, "name": "Magazyn 1"}; a bare id is accepted.
     */
    public static function reference(mixed $value): ?Reference
    {
        if (is_numeric($value)) {
            return new Reference((int) $value, null, []);
        }

        if (! is_array($value) || ! is_numeric($value['id'] ?? null)) {
            return null;
        }

        $label = self::string($value['label'] ?? null)
            ?? self::string($value['name'] ?? null)
            ?? self::string($value['transactionNumber'] ?? null);

        if ($label === null && (isset($value['firstName']) || isset($value['lastName']))) {
            $full = trim((self::string($value['firstName'] ?? null) ?? '') . ' ' . (self::string($value['lastName'] ?? null) ?? ''));
            $label = $full !== '' ? $full : null;
        }

        /** @var array<string, mixed> $value */
        return new Reference((int) $value['id'], $label, $value);
    }

    /**
     * @return list<Reference>
     */
    public static function references(mixed $value): array
    {
        $references = [];

        foreach (is_array($value) ? $value : [] as $item) {
            $reference = self::reference($item);

            if ($reference !== null) {
                $references[] = $reference;
            }
        }

        return $references;
    }

    /**
     * @return list<string>
     */
    public static function strings(mixed $value): array
    {
        $strings = [];

        foreach (is_array($value) ? $value : [] as $item) {
            $string = self::string($item);

            if ($string !== null) {
                $strings[] = $string;
            }
        }

        return $strings;
    }

    /**
     * @return list<Dictionary>
     */
    public static function dictionaries(mixed $value): array
    {
        $items = [];

        foreach (is_array($value) ? $value : [] as $item) {
            $dictionary = self::dictionary($item);

            if ($dictionary === null && is_array($item) && is_numeric($item['id'] ?? null)) {
                $dictionary = new Dictionary((string) $item['id'], self::string($item['label'] ?? $item['name'] ?? null), color: self::string($item['color'] ?? null));
            }

            if ($dictionary !== null) {
                $items[] = $dictionary;
            }
        }

        return $items;
    }

    /**
     * Custom field values ("customFields": {"custom1": null, "custom3": "5643"}) without empty entries.
     *
     * @return array<string, string>
     */
    public static function customFields(mixed $value): array
    {
        $fields = [];

        foreach (is_array($value) ? $value : [] as $name => $field) {
            $field = self::string($field);

            if (is_string($name) && $field !== null) {
                $fields[$name] = $field;
            }
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    public static function map(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function rows(mixed $value): array
    {
        $rows = [];

        foreach (is_array($value) ? $value : [] as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }
        }

        return $rows;
    }
}

<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use InvalidArgumentException;

/**
 * Exact decimal arithmetic on strings for amounts, quantities and VAT rates.
 *
 * Values are converted to integers scaled by a power of ten, so no
 * floating-point rounding is involved. Rounding is half away from zero,
 * as used on Polish invoices. Suitable for document amounts (up to about
 * 10^12 with six decimal places).
 */
final class Decimal
{
    /**
     * Rounds a numeric string to the given number of decimal places, for example ("1.005", 2) to "1.01".
     */
    public static function normalize(string|int|float $value, int $scale = 2): string
    {
        [$units, $from] = self::parse($value);

        return self::format(self::rescale($units, $from, $scale), $scale);
    }

    public static function add(string|int|float $a, string|int|float $b, int $scale = 2): string
    {
        [$ua, $sa] = self::parse($a);
        [$ub, $sb] = self::parse($b);
        $common = max($sa, $sb);

        return self::format(self::rescale(self::rescale($ua, $sa, $common) + self::rescale($ub, $sb, $common), $common, $scale), $scale);
    }

    public static function sub(string|int|float $a, string|int|float $b, int $scale = 2): string
    {
        [$ua, $sa] = self::parse($a);
        [$ub, $sb] = self::parse($b);
        $common = max($sa, $sb);

        return self::format(self::rescale(self::rescale($ua, $sa, $common) - self::rescale($ub, $sb, $common), $common, $scale), $scale);
    }

    public static function mul(string|int|float $a, string|int|float $b, int $scale = 2): string
    {
        [$ua, $sa] = self::parse($a);
        [$ub, $sb] = self::parse($b);

        return self::format(self::rescale($ua * $ub, $sa + $sb, $scale), $scale);
    }

    /**
     * Percentage of an amount, for example the VAT of a net amount: percent("100.00", "23") is "23.00".
     */
    public static function percent(string|int|float $amount, string|int|float $rate, int $scale = 2): string
    {
        [$ua, $sa] = self::parse($amount);
        [$ur, $sr] = self::parse($rate);

        return self::format(self::rescale($ua * $ur, $sa + $sr + 2, $scale), $scale);
    }

    public static function compare(string|int|float $a, string|int|float $b): int
    {
        [$ua, $sa] = self::parse($a);
        [$ub, $sb] = self::parse($b);
        $common = max($sa, $sb);

        return self::rescale($ua, $sa, $common) <=> self::rescale($ub, $sb, $common);
    }

    public static function isZero(string|int|float $value): bool
    {
        return self::compare($value, '0') === 0;
    }

    /**
     * @return array{int, int} Integer units and the scale they are expressed in.
     */
    private static function parse(string|int|float $value): array
    {
        if (is_int($value)) {
            return [$value, 0];
        }

        if (is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        }

        $value = str_replace(',', '.', trim($value));

        if (preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $value, $match) !== 1 || ($match[2] === '' && ($match[3] ?? '') === '')) {
            throw new InvalidArgumentException(sprintf('"%s" is not a decimal number.', $value));
        }

        $fraction = $match[3] ?? '';
        $units = (int) (($match[2] === '' ? '0' : $match[2]) . $fraction);

        return [$match[1] === '-' ? -$units : $units, strlen($fraction)];
    }

    private static function rescale(int $units, int $from, int $to): int
    {
        if ($to >= $from) {
            return $units * 10 ** ($to - $from);
        }

        $divisor = 10 ** ($from - $to);
        $quotient = intdiv(abs($units), $divisor);

        if ((abs($units) % $divisor) * 2 >= $divisor) {
            $quotient++;
        }

        return $units < 0 ? -$quotient : $quotient;
    }

    private static function format(int $units, int $scale): string
    {
        $sign = $units < 0 ? '-' : '';
        $digits = str_pad((string) abs($units), $scale + 1, '0', STR_PAD_LEFT);

        if ($scale === 0) {
            return $sign . $digits;
        }

        return $sign . substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
    }
}

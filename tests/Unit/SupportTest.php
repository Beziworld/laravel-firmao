<?php

declare(strict_types=1);

use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Support\Cast;
use Beziworld\Firmao\Support\Decimal;
use Beziworld\Firmao\Support\DocumentTotals;
use Beziworld\Firmao\Support\Payload;
use Carbon\CarbonImmutable;

it('calculates exactly with decimal strings', function (): void {
    expect(Decimal::normalize('1.005'))->toBe('1.01')
        ->and(Decimal::normalize(-1.005))->toBe('-1.01')
        ->and(Decimal::add('0.10', '0.20'))->toBe('0.30')
        ->and(Decimal::sub('32.000', '2', 3))->toBe('30.000')
        ->and(Decimal::mul('3', '818.85'))->toBe('2456.55')
        ->and(Decimal::percent('818.85', '23'))->toBe('188.34')
        ->and(Decimal::compare('1.50', '1.5'))->toBe(0)
        ->and(Decimal::isZero('0.000'))->toBeTrue();
});

it('converts JSON numbers, decimal commas and strings to decimal strings', function (): void {
    expect(Cast::decimal(818.85))->toBe('818.85')
        ->and(Cast::decimal(61.5))->toBe('61.50')
        ->and(Cast::decimal('1 000,5'))->toBe('1000.50')
        ->and(Cast::decimal(26.000000000, 3))->toBe('26.000')
        ->and(Cast::decimal(null))->toBeNull()
        ->and(Cast::decimal('n/a'))->toBeNull();
});

it('converts UTC date-times and plain dates to Warsaw time', function (): void {
    $start = Cast::dateTime('2012-07-16T22:00:00Z');
    $date = Cast::date('2017-09-21');

    expect($start?->format('Y-m-d H:i:s T'))->toBe('2012-07-17 00:00:00 CEST')
        ->and($date?->format('Y-m-d H:i e'))->toBe('2017-09-21 00:00 Europe/Warsaw')
        ->and(Cast::dateTime(''))->toBeNull();
});

it('reads dictionaries given as keys or as objects', function (): void {
    $plain = Cast::dictionary('PARTNER');
    $object = Cast::dictionary(['key' => 'WAITING', 'label' => 'Oczekujące', 'label_en' => 'Waiting', 'group' => 'OPEN']);

    expect($plain?->key)->toBe('PARTNER')
        ->and($plain?->label())->toBe('PARTNER')
        ->and($object?->label('en'))->toBe('Waiting')
        ->and($object?->label())->toBe('Oczekujące')
        ->and($object?->group)->toBe('OPEN');
});

it('flattens nested payloads to dotted keys and keeps lists', function (): void {
    $payload = Payload::prepare([
        'name' => 'KOMP-SERVICE',
        'officeAddress' => ['city' => 'Pruszków', 'postCode' => '05-800'],
        'customFields' => ['custom5' => 'VIP'],
        'emails' => ['a@example.test', 'b@example.test'],
        'teamMembers' => [['id' => 6]],
        'invoiceDate' => CarbonImmutable::parse('2026-01-15 23:30', 'UTC'),
        'startDate' => CarbonImmutable::parse('2012-07-16 22:00', 'UTC'),
    ]);

    expect($payload)->toBe([
        'name' => 'KOMP-SERVICE',
        'officeAddress.city' => 'Pruszków',
        'officeAddress.postCode' => '05-800',
        'customFields.custom5' => 'VIP',
        'emails' => ['a@example.test', 'b@example.test'],
        'teamMembers' => [['id' => 6]],
        'invoiceDate' => '2026-01-16',
        'startDate' => '2012-07-17T00:00:00+02:00',
    ]);
});

it('sums document lines per VAT rate', function (): void {
    $totals = DocumentTotals::of([
        DocumentLine::product(52, 3, '0.99', 23),
        DocumentLine::product(53, 1, '0.99', 23),
        DocumentLine::text('Dostawa', 1, '10', '8'),
        DocumentLine::text('Usługa zwolniona', 1, '100', 'zw'),
    ]);

    expect($totals->net)->toBe('113.96')
        ->and($totals->vat)->toBe('1.71')
        ->and($totals->gross)->toBe('115.67')
        ->and(array_map(static fn($rate): string => $rate->rate . ':' . $rate->vat, $totals->rates))->toBe(['23.00:0.91', '8.00:0.80', '0.00:0.00']);
});

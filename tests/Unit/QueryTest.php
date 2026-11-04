<?php

declare(strict_types=1);

use Beziworld\Firmao\Support\Operator;
use Beziworld\Firmao\Support\Query;
use Carbon\CarbonImmutable;

it('produces the documented filter syntax with literal parentheses', function (): void {
    $query = Query::make()
        ->start(0)
        ->limit(50)
        ->orderBy('name')
        ->where('name', 'contains', 'przy')
        ->with('dataFormat', 'MEDIUM');

    expect($query->toQueryString())->toBe('start=0&limit=50&sort=name&dir=ASC&name(contains)=przy&dataFormat=MEDIUM');
});

it('maps symbols and two-argument equality to Firmao operators', function (): void {
    $query = Query::make()->where('id', '>=', 15)->where('customer', 10)->where('id', '!=', 3);

    expect($query->toArray())->toBe(['id(ge)' => '15', 'customer(eq)' => '10', 'id(ne)' => '3']);
});

it('joins list values with semicolons', function (): void {
    $query = Query::make()->whereIn('id', [1, 3, 5])->whereNotIn('status', ['A', 'B']);

    expect($query->toQueryString())->toBe('id(in)=1;3;5&status(notin)=A;B');
});

it('formats dates as UTC date-times and booleans as words', function (): void {
    $query = Query::make()
        ->modifiedSince(CarbonImmutable::parse('2026-03-05 11:10:16', 'Europe/Warsaw'))
        ->where('saleable', Operator::Eq, true);

    expect($query->toArray())->toBe(['lastUpdateDate(ge)' => '2026-03-05T10:10:16Z', 'saleable(eq)' => 'true']);
});

it('addresses custom fields and inclusive ranges', function (): void {
    $query = Query::make()->whereCustomField(5, 'eq', 'VIP')->whereBetween('invoiceDate', '2026-01-01', '2026-01-31');

    expect($query->toArray())->toBe([
        'customFields.custom5(eq)' => 'VIP',
        'invoiceDate(ge)' => '2026-01-01',
        'invoiceDate(le)' => '2026-01-31',
    ]);
});

it('reads raw parameter arrays', function (): void {
    $query = Query::fromArray(['start' => 100, 'limit' => '50', 'sort' => 'id', 'dir' => 'desc', 'box(eq)' => 'INBOX']);

    expect($query->getStart())->toBe(100)
        ->and($query->getLimit())->toBe(50)
        ->and($query->toQueryString())->toBe('start=100&limit=50&sort=id&dir=DESC&box(eq)=INBOX');
});

it('rejects unknown operators', function (): void {
    Query::make()->where('id', 'between', 1);
})->throws(ValueError::class);

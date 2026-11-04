<?php

declare(strict_types=1);

use Beziworld\Firmao\Data\Customer;
use Beziworld\Firmao\Events\RecordChanged;
use Beziworld\Firmao\Events\SyncCompleted;
use Beziworld\Firmao\Events\SyncFailed;
use Beziworld\Firmao\Sync\ChangeSynchronizer;
use Beziworld\Firmao\Sync\SyncStateStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-04 12:00:00', 'Europe/Warsaw'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('dispatches typed events for changed records and stores the newest modification date', function (): void {
    Event::fake();
    Http::fake([API . 'customers*' => Http::response(loadFixture('customers'))]);

    $result = app(ChangeSynchronizer::class)->sync('customers');

    expect($result->changed)->toBe(2)
        ->and($result->from->toIso8601String())->toBe('2026-11-03T12:00:00+01:00')
        ->and(app(SyncStateStore::class)->get('default', 'customers')?->utc()->format('Y-m-d\TH:i:s\Z'))->toBe('2026-03-05T10:10:16Z');

    Event::assertDispatched(RecordChanged::class, fn(RecordChanged $event): bool => $event->id === 7001
        && $event->record instanceof Customer
        && $event->resource === 'customers'
        && $event->connection === 'default');
    Event::assertDispatched(SyncCompleted::class);
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'sort=lastUpdateDate&dir=ASC&lastUpdateDate(ge)=2026-11-03T11:00:00Z'));
});

it('continues from the stored cursor minus the overlap', function (): void {
    Event::fake();
    app(SyncStateStore::class)->put('default', 'products', CarbonImmutable::parse('2026-11-04T10:00:00Z'));
    Http::fake([API . 'products*' => Http::response(['data' => [], 'totalSize' => 0])]);

    $result = app(ChangeSynchronizer::class)->sync('products');

    expect($result->changed)->toBe(0)
        ->and($result->cursor?->utc()->toIso8601String())->toBe('2026-11-04T10:00:00+00:00');
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'lastUpdateDate(ge)=2026-11-04T09:55:00Z'));
});

it('leaves the cursor unchanged and dispatches SyncFailed on errors', function (): void {
    Event::fake();
    Http::fake([API . 'tasks*' => Http::response(['errorCode' => 'userNotFound'], 401)]);

    expect(fn() => app(ChangeSynchronizer::class)->sync('tasks'))->toThrow(Beziworld\Firmao\Exceptions\ApiException::class);

    Event::assertDispatched(SyncFailed::class, fn(SyncFailed $event): bool => $event->resource === 'tasks');
    expect(app(SyncStateStore::class)->get('default', 'tasks'))->toBeNull();
});

it('skips a run while another one holds the lock', function (): void {
    cache()->lock('firmao:sync:default:offers', 60)->get();

    $result = app(ChangeSynchronizer::class)->sync('offers');

    expect($result->skipped)->toBeTrue();
    Http::assertNothingSent();
});

it('runs the scheduler command for configured resources', function (): void {
    Event::fake();
    config()->set('firmao.sync.resources', ['customers', 'products']);
    Http::fake([
        API . 'customers*' => Http::response(loadFixture('customers')),
        API . 'products*' => Http::response(['data' => [], 'totalSize' => 0]),
    ]);

    $this->artisan('firmao:sync')
        ->expectsOutputToContain('default/customers: 2 changed records')
        ->expectsOutputToContain('default/products: 0 changed records')
        ->assertSuccessful();
});

it('resets cursors and accepts an explicit start date', function (): void {
    Event::fake();
    app(SyncStateStore::class)->put('default', 'contacts', CarbonImmutable::parse('2026-11-04T10:00:00Z'));
    Http::fake([API . 'contacts*' => Http::response(['data' => [], 'totalSize' => 0])]);

    $this->artisan('firmao:sync', ['resource' => ['contacts'], '--reset' => true, '--since' => '2026-01-01T00:00:00Z'])->assertSuccessful();

    expect(app(SyncStateStore::class)->get('default', 'contacts'))->toBeNull();
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'lastUpdateDate(ge)=2026-01-01T00:00:00Z'));
});
